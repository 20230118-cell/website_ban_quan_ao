
<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
require_once __DIR__ . '/../cau_hinh/nang_cap_san_pham.php';
yeu_cau_admin();

// Tự tạo bảng biến thể (size/màu) + thư viện ảnh nếu CSDL chưa có,
// để trang không chết trên database cũ chỉ có 5 bảng gốc.
nang_cap_bien_the_anh();

$tieu_de = 'Thêm sản phẩm';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_quan_tri = $duong_dan_goc . '/quan_tri';

// Lấy danh sách danh mục
$danh_muc = $conn->query(
    'SELECT id, ten_danh_muc FROM danh_muc ORDER BY ten_danh_muc'
)->fetchAll();

// Lấy danh sách kích thước & màu sắc (để admin chọn)
// (try/catch: thiếu bảng → danh sách rỗng, trang vẫn mở được)
try {
    $kich_thuoc = $conn->query(
        'SELECT id, ma, ten FROM kich_thuoc ORDER BY thu_tu, ten'
    )->fetchAll();
} catch (Throwable $e) {
    $kich_thuoc = [];
}

try {
    $mau_sac = $conn->query(
        'SELECT id, ten, ma_mau FROM mau_sac ORDER BY thu_tu, ten'
    )->fetchAll();
} catch (Throwable $e) {
    $mau_sac = [];
}

// Giữ lại dữ liệu đã nhập nếu có lỗi
$ten = trim($_POST['ten_san_pham'] ?? '');
$mo_ta = trim($_POST['mo_ta'] ?? '');
$gia_nhap = $_POST['gia'] ?? '';
$dm = (int) ($_POST['danh_muc_id'] ?? 0);
// mảng size/màu đã chọn (để tick lại khi lỗi)
$size_chon = $_POST['kich_thuoc'] ?? [];
$mau_chon = $_POST['mau_sac'] ?? [];
if (!is_array($size_chon)) $size_chon = [];
if (!is_array($mau_chon)) $mau_chon = [];
$size_chon = array_map('intval', $size_chon);
$mau_chon = array_map('intval', $mau_chon);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();

        $gia = filter_var($gia_nhap, FILTER_VALIDATE_FLOAT);

        $anh = null;
        $ds_anh_da_luu = []; // các file ảnh đã lưu trong lần POST này (để dọn dẹp khi lỗi)

        try {
            if ($ten === '') {
                throw new RuntimeException('Vui lòng nhập tên sản phẩm.');
            }
            if (mb_strlen($ten) > 200) {
                throw new RuntimeException('Tên sản phẩm không được vượt quá 200 ký tự.');
            }
            if ($gia === false || $gia < 0) {
                throw new RuntimeException('Giá bán phải là số không âm hợp lệ.');
            }
            if ($dm > 0) {
                $stmt = $conn->prepare('SELECT COUNT(*) FROM danh_muc WHERE id = ?');
                $stmt->execute([$dm]);
                if ((int) $stmt->fetchColumn() === 0) {
                    throw new RuntimeException('Danh mục được chọn không tồn tại.');
                }
            } else {
                $dm = 0;
            }
            if (mb_strlen($mo_ta) > 10000) {
                throw new RuntimeException('Mô tả sản phẩm quá dài.');
            }

            // ===== Xử lý NHIỀU ảnh sản phẩm (input anh_dinh_kem[]) =====
            $ds_anh_da_luu = admin_luu_nhieu_anh('anh_dinh_kem');
            // Ảnh đầu tiên làm ảnh đại diện (đồng bộ cột anh cũ để tương thích ngược)
            $anh = $ds_anh_da_luu[0] ?? null;

        // ----- Xử lý biến thể (size + màu + tồn kho theo tổ hợp) -----
        // $_POST['bien_the'] = [ size_id => [ color_id => so_luong ] ]
        // size_id=0 / color_id=0 nghĩa là "không có" (biến thể mặc định / chỉ size / chỉ màu)
        $bien_the_gui = $_POST['bien_the'] ?? [];
        if (!is_array($bien_the_gui)) {
            $bien_the_gui = [];
        }

        // Tập hợp id size/màu hợp lệ để kiểm tra
        $id_size_hop_le = array_column($kich_thuoc, 'id');
        $id_mau_hop_le = array_column($mau_sac, 'id');

        $danh_sach_bien_the = []; // [ [kich_thuoc_id, mau_sac_id, so_luong] ]
        $tong_ton_kho = 0;

        foreach ($bien_the_gui as $sid_raw => $mau_arr) {
            $sid = (int) $sid_raw;
            if ($sid !== 0 && !in_array($sid, $id_size_hop_le, true)) {
                continue; // size không hợp lệ -> bỏ qua
            }
            if (!is_array($mau_arr)) continue;

            foreach ($mau_arr as $mid_raw => $sl_raw) {
                $mid = (int) $mid_raw;
                if ($mid !== 0 && !in_array($mid, $id_mau_hop_le, true)) {
                    continue;
                }
                $sl = filter_var($sl_raw, FILTER_VALIDATE_INT);
                if ($sl === false || $sl < 0) {
                    $sl = 0;
                }
                $danh_sach_bien_the[] = [
                    $sid > 0 ? $sid : null,
                    $mid > 0 ? $mid : null,
                    $sl
                ];
                $tong_ton_kho += $sl;
            }
        }

        if (empty($danh_sach_bien_the)) {
            throw new RuntimeException('Vui lòng chọn ít nhất một kích thước/màu và nhập tồn kho cho tổ hợp đó.');
        }

        // ===== Ghi toàn bộ trong 1 giao dịch: sản phẩm + biến thể + thư viện ảnh.
        // Lỗi bất kỳ ở giữa -> rollback hết, tránh còn lại sản phẩm thiếu ảnh/biến thể.
        $conn->beginTransaction();

        // Thêm sản phẩm (so_luong = tổng tồn kho biến thể, đồng bộ)
        $stmt = $conn->prepare(
            'INSERT INTO san_pham
             (danh_muc_id, ten_san_pham, mo_ta, gia, so_luong, anh)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $dm > 0 ? $dm : null,
            $ten,
            $mo_ta,
            $gia,
            $tong_ton_kho,
            $anh
        ]);
        $san_pham_id = (int) $conn->lastInsertId();

        // Thêm các biến thể
        $ins_bt = $conn->prepare(
            'INSERT INTO san_pham_bien_the
             (san_pham_id, kich_thuoc_id, mau_sac_id, so_luong)
             VALUES (?, ?, ?, ?)'
        );
        foreach ($danh_sach_bien_the as $bt) {
            $ins_bt->execute([$san_pham_id, $bt[0], $bt[1], $bt[2]]);
        }

        // ===== Lưu thư viện nhiều ảnh (bảng san_pham_anh) =====
        if (!empty($ds_anh_da_luu)) {
            $ins_anh = $conn->prepare(
                'INSERT INTO san_pham_anh
                 (san_pham_id, ten_anh, la_anh_chinh, thu_tu)
                 VALUES (?, ?, ?, ?)'
            );
            foreach ($ds_anh_da_luu as $thu_tu => $ten_anh) {
                $ins_anh->execute([
                    $san_pham_id,
                    $ten_anh,
                    $thu_tu === 0 ? 1 : 0, // ảnh đầu tiên là ảnh đại diện
                    $thu_tu,
                ]);
            }
        }

        $conn->commit();

        thong_bao(
            'ok',
            'Đã thêm sản phẩm thành công ('
            . count($danh_sach_bien_the) . ' biến thể, '
            . count($ds_anh_da_luu) . ' ảnh).'
        );
        header('Location: ' . $duong_dan_quan_tri . '/san_pham.php');
        exit;

    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        // Dọn dẹp tất cả ảnh đã lưu trong lần POST này
        foreach ($ds_anh_da_luu as $ten_anh) {
            admin_xoa_file_anh($ten_anh);
        }
        if ($e instanceof RuntimeException) {
            thong_bao('loi', $e->getMessage());
        } else {
            error_log('Lỗi thêm sản phẩm: ' . $e->getMessage());
            thong_bao('loi', 'Không thể thêm sản phẩm. Vui lòng kiểm tra dữ liệu và thử lại.');
        }
    }
}

require __DIR__ . '/giao_dien/dau_trang.php';
?>
<style>
.bt-section{border:1px solid var(--mau-vien,#e8e2dc);border-radius:12px;padding:18px;margin:14px 0;background:#fff;}
.bt-section h3{margin:0 0 6px;font-size:16px;color:#292929;}
.bt-section .bt-hint{margin:0 0 14px;color:#777;font-size:13px;}
.bt-opts{display:flex;flex-wrap:wrap;gap:10px;}
.bt-opt{display:inline-flex;align-items:center;gap:8px;padding:9px 14px;border:1px solid #d8d0ca;border-radius:30px;cursor:pointer;background:#fff;font-size:14px;transition:border-color .15s,background .15s;}
.bt-opt input{position:absolute;opacity:0;width:0;height:0;}
.bt-opt:has(input:checked){background:linear-gradient(135deg,#b06a5a,#7a4639);border-color:transparent;color:#fff;}
.bt-opt:hover{border-color:#e2c9bd;}
.bt-swatch{display:inline-block;width:16px;height:16px;border-radius:50%;border:1px solid #ccc;vertical-align:middle;}
.bt-table-wrap{overflow-x:auto;margin-top:8px;}
.bt-table{width:100%;border-collapse:collapse;font-size:14px;}
.bt-table th{background:#f7f3ef;color:#6b6157;text-align:left;padding:10px;border-bottom:2px solid #e8e2dc;font-size:12px;text-transform:uppercase;letter-spacing:.5px;}
.bt-table td{padding:9px;border-bottom:1px solid #f0ece6;}
.bt-table input[type=number]{width:90px;padding:7px;border:1px solid #d8d0ca;border-radius:7px;font:inherit;}
.bt-empty{padding:18px;text-align:center;color:#999;font-size:13px;}
</style>

<section class="admin-form">
    <div class="qt-flex" style="gap:12px;margin-bottom:14px">
        <span class="qt-stat-ico cam" style="width:42px;height:42px;font-size:18px"><i class="fa-solid fa-plus"></i></span>
        <div>
            <h2 style="margin:0">Thêm sản phẩm mới</h2>
            <p class="muted" style="margin:4px 0 0">Nhập thông tin, chọn kích thước &amp; màu sắc, nhập tồn kho cho từng tổ hợp.</p>
        </div>
    </div>

    <form class="form-card" method="post"
          action="<?= e($duong_dan_quan_tri) ?>/them_san_pham.php"
          enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label for="ten_san_pham"><i class="fa-solid fa-tag"></i> Tên sản phẩm</label>
        <input id="ten_san_pham" type="text" name="ten_san_pham" maxlength="200" value="<?= e($ten) ?>" required>

        <label for="danh_muc_id"><i class="fa-solid fa-folder"></i> Danh mục</label>
        <select id="danh_muc_id" name="danh_muc_id">
            <option value="0">Chưa phân loại</option>
            <?php foreach ($danh_muc as $d): ?>
                <option value="<?= (int) $d['id'] ?>" <?= $dm === (int) $d['id'] ? 'selected' : '' ?>>
                    <?= e($d['ten_danh_muc']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="mo_ta"><i class="fa-solid fa-align-left"></i> Mô tả sản phẩm</label>
        <textarea id="mo_ta" name="mo_ta" rows="4" maxlength="10000"><?= e($mo_ta) ?></textarea>

        <label for="gia"><i class="fa-solid fa-money-bill-wave"></i> Giá bán (VNĐ)</label>
        <input id="gia" type="number" name="gia" min="0" step="1000" value="<?= e((string) $gia_nhap) ?>" required>

        <label for="anh_dinh_kem"><i class="fa-solid fa-upload"></i> Ảnh sản phẩm — chọn được NHIỀU ảnh cùng lúc (JPG, PNG, WEBP; mỗi ảnh tối đa 3 MB; tối đa 8 ảnh/lần)</label>
        <input id="anh_dinh_kem" type="file" name="anh_dinh_kem[]"
               accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple>
        <p class="muted" style="margin:6px 0 0"><i class="fa-solid fa-circle-info"></i> Ảnh đầu tiên sẽ được dùng làm ảnh đại diện của sản phẩm. Sau khi thêm, bạn có thể thêm bớt ảnh và chọn ảnh chính ở trang "Sửa sản phẩm".</p>

        <!-- ====== KÍCH THƯỚC ====== -->
        <div class="bt-section">
            <h3><i class="fa-solid fa-ruler"></i> Kích thước</h3>
            <p class="bt-hint">Quản trị viên có thể chọn nhiều kích thước.</p>
            <div class="bt-opts" id="bt-size-opts">
                <?php foreach ($kich_thuoc as $kt): ?>
                    <label class="bt-opt">
                        <input type="checkbox" name="kich_thuoc[]" value="<?= (int) $kt['id'] ?>"
                               <?= in_array((int)$kt['id'], $size_chon, true) ? 'checked' : '' ?>>
                        <?= e($kt['ten']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ====== MÀU SẮC ====== -->
        <div class="bt-section">
            <h3><i class="fa-solid fa-palette"></i> Màu sắc</h3>
            <p class="bt-hint">Chọn những màu mà sản phẩm này có. Mỗi tổ hợp size × màu sẽ có một ô tồn kho riêng bên dưới.</p>
            <div class="bt-opts" id="bt-mau-opts">
                <?php foreach ($mau_sac as $ms): ?>
                    <label class="bt-opt">
                        <input type="checkbox" name="mau_sac[]" value="<?= (int) $ms['id'] ?>"
                               <?= in_array((int)$ms['id'], $mau_chon, true) ? 'checked' : '' ?>>
                        <span class="bt-swatch" style="background:<?= e($ms['ma_mau']) ?>"></span>
                        <?= e($ms['ten']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ====== BẢNG TỒN KHO THEO TỔ HỢP ====== -->
        <div class="bt-section">
            <h3><i class="fa-solid fa-warehouse"></i> Bảng tồn kho theo từng tổ hợp</h3>
            <p class="bt-hint">Ví dụ minh hoạ với các lựa chọn đã chọn ở trên. Nhập số lượng tồn kho cho từng tổ hợp size &amp; màu.</p>
            <div class="bt-table-wrap">
                <table class="bt-table">
                    <thead>
                        <tr><th>Size</th><th>Màu sắc</th><th>Tồn kho</th></tr>
                    </thead>
                    <tbody id="bt-rows">
                        <!-- JS điền vào đây -->
                    </tbody>
                </table>
            </div>
        </div>

        <div class="form-actions qt-flex" style="gap:10px">
            <button class="qt-btn qt-btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Lưu sản phẩm</button>
            <a class="qt-btn" href="<?= e($duong_dan_quan_tri) ?>/san_pham.php"><i class="fa-solid fa-arrow-left"></i> Quay lại</a>
        </div>
    </form>
</section>

<script>
(function () {
    var sizeEls = Array.prototype.slice.call(document.querySelectorAll('#bt-size-opts input[type=checkbox]'));
    var mauEls  = Array.prototype.slice.call(document.querySelectorAll('#bt-mau-opts input[type=checkbox]'));
    var tbody   = document.getElementById('bt-rows');
    // Lưu giá trị đã nhập để giữ lại khi rebuild
    var cache = {};
    function readCache() {
        tbody.querySelectorAll('input[name^="bien_the"]').forEach(function (inp) {
            var k = inp.getAttribute('data-key');
            if (k) cache[k] = inp.value;
        });
    }
    function selectedBoxes(els) {
        return els.filter(function (e) { return e.checked; }).map(function (e) {
            var label = e.closest('.bt-opt');
            return {
                id: e.value,
                text: label ? label.textContent.trim() : e.value,
                color: label ? (label.querySelector('.bt-swatch') ? label.querySelector('.bt-swatch').style.background : null) : null
            };
        });
    }
    function row(sizeTxt, mauHtml, sid, mid) {
        var key = sid + ':' + mid;
        var val = cache[key] !== undefined ? cache[key] : '';
        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td>' + sizeTxt + '</td>' +
            '<td>' + mauHtml + '</td>' +
            '<td><input type="number" min="0" step="1" name="bien_the[' + sid + '][' + mid + ']"'
                + ' data-key="' + key + '" value="' + val + '" placeholder="0"></td>';
        return tr;
    }
    function rebuild() {
        readCache();
        var sizes  = selectedBoxes(sizeEls);
        var colors = selectedBoxes(mauEls);
        tbody.innerHTML = '';
        var frag = document.createDocumentFragment();

        function mauCell(c) {
            if (!c) return '<span class="muted">—</span>';
            return '<span style="display:inline-flex;align-items:center;gap:7px;">'
                + (c.color ? '<span class="bt-swatch" style="background:' + c.color + '"></span>' : '')
                + '<span>' + c.text + '</span></span>';
        }

        if (sizes.length && colors.length) {
            sizes.forEach(function (s) {
                colors.forEach(function (c) {
                    frag.appendChild(row(s.text, mauCell(c), s.id, c.id));
                });
            });
        } else if (sizes.length) {
            sizes.forEach(function (s) {
                frag.appendChild(row(s.text, mauCell(null), s.id, 0));
            });
        } else if (colors.length) {
            colors.forEach(function (c) {
                frag.appendChild(row('<span class="muted">—</span>', mauCell(c), 0, c.id));
            });
        } else {
            // Không chọn size/màu: 1 biến thể mặc định
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td>Mặc định</td><td>Mặc định</td>' +
                '<td><input type="number" min="0" step="1" name="bien_the[0][0]" data-key="0:0" value="' + (cache['0:0'] !== undefined ? cache['0:0'] : '') + '" placeholder="0"></td>';
            frag.appendChild(tr);
        }
        tbody.appendChild(frag);
    }
    sizeEls.concat(mauEls).forEach(function (el) { el.addEventListener('change', rebuild); });
    rebuild();
})();
</script>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>