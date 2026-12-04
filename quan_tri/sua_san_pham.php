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

$tieu_de = 'Sửa sản phẩm';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_quan_tri = $duong_dan_goc . '/quan_tri';
$thu_muc_anh = __DIR__ . '/../uploads/san_pham/';

// Lấy ID sản phẩm
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    http_response_code(400);
    exit('ID sản phẩm không hợp lệ.');
}

// Lấy thông tin sản phẩm
$stmt = $conn->prepare('SELECT * FROM san_pham WHERE id = ?');
$stmt->execute([$id]);
$sp = $stmt->fetch();

if (!$sp) {
    http_response_code(404);
    exit('Không tìm thấy sản phẩm.');
}

// Lấy danh sách danh mục / kích thước / màu
// (try/catch: thiếu bảng → danh sách rỗng, trang vẫn mở được)
try {
    $danh_muc = $conn->query('SELECT id, ten_danh_muc FROM danh_muc ORDER BY ten_danh_muc')->fetchAll();
} catch (Throwable $e) {
    $danh_muc = [];
}
try {
    $kich_thuoc = $conn->query('SELECT id, ma, ten FROM kich_thuoc ORDER BY thu_tu, ten')->fetchAll();
} catch (Throwable $e) {
    $kich_thuoc = [];
}
try {
    $mau_sac = $conn->query('SELECT id, ten, ma_mau FROM mau_sac ORDER BY thu_tu, ten')->fetchAll();
} catch (Throwable $e) {
    $mau_sac = [];
}

// ===== Biến thể hiện có: key "sid:mid" (0 cho NULL) => [id, so_luong] =====
// Giữ nguyên id biến thể khi sửa để giỏ hàng (key = bien_the_id) và lịch sử
// đơn hàng không bị đứt tham chiếu. Dòng trùng tổ hợp (dữ liệu cũ lỗi)
// được ghi nhận để dọn dẹp khi lưu.
$bt_cu = [];
$bt_trung_ids = [];
try {
    $stmt_bt = $conn->prepare(
        'SELECT id, kich_thuoc_id, mau_sac_id, so_luong
         FROM san_pham_bien_the
         WHERE san_pham_id = ?
         ORDER BY id ASC'
    );
    $stmt_bt->execute([$id]);
    foreach ($stmt_bt->fetchAll() as $row_bt) {
        $k_bt = (($row_bt['kich_thuoc_id'] !== null) ? (int) $row_bt['kich_thuoc_id'] : 0)
              . ':' . (($row_bt['mau_sac_id'] !== null) ? (int) $row_bt['mau_sac_id'] : 0);
        if (isset($bt_cu[$k_bt])) {
            $bt_trung_ids[] = (int) $row_bt['id'];
        } else {
            $bt_cu[$k_bt] = ['id' => (int) $row_bt['id'], 'so_luong' => (int) $row_bt['so_luong']];
        }
    }
} catch (Throwable $e) {
    $bt_cu = []; // CSDL chưa có bảng biến thể
}

// ===== Nhập ảnh cũ (cột anh) vào thư viện nếu thư viện còn trống =====
// Sau bước này, ảnh đại diện cũ cũng có nút "Đặt làm chính" / "Xóa" như ảnh thường.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    try {
        $anh_cu_sp = basename((string) ($sp['anh'] ?? ''));
        if ($anh_cu_sp !== '' && is_file($thu_muc_anh . $anh_cu_sp)) {
            $cnt_anh = $conn->prepare('SELECT COUNT(*) FROM san_pham_anh WHERE san_pham_id = ?');
            $cnt_anh->execute([$id]);
            if ((int) $cnt_anh->fetchColumn() === 0) {
                $conn->prepare(
                    'INSERT INTO san_pham_anh (san_pham_id, ten_anh, la_anh_chinh, thu_tu)
                     VALUES (?, ?, 1, 0)'
                )->execute([$id, $anh_cu_sp]);
            }
        }
    } catch (Throwable $e) {
        // Bảng ảnh chưa có / lỗi bất kỳ → bỏ qua, hiển thị theo cách cũ
    }
}

// ===== Thư viện ảnh hiện có của sản phẩm (bảng san_pham_anh) =====
$thu_vien_anh = [];
try {
    $stmt_anh = $conn->prepare(
        'SELECT id, ten_anh, la_anh_chinh, thu_tu
         FROM san_pham_anh
         WHERE san_pham_id = ?
         ORDER BY la_anh_chinh DESC, thu_tu ASC, id ASC'
    );
    $stmt_anh->execute([$id]);
    $thu_vien_anh = $stmt_anh->fetchAll();
} catch (Throwable $e) {
    $thu_vien_anh = []; // Bảng san_pham_anh chưa tồn tại → dùng cột anh cũ
}

// size/màu đang dùng (từ biến thể hiện có) — để tick sẵn khi mở trang lần đầu
$size_dang_co = [];
$mau_dang_co = [];
foreach ($bt_cu as $k_bt => $info_bt) {
    [$sid_bt, $mid_bt] = explode(':', $k_bt);
    $sid_bt = (int) $sid_bt;
    $mid_bt = (int) $mid_bt;
    if ($sid_bt > 0 && !in_array($sid_bt, $size_dang_co, true)) $size_dang_co[] = $sid_bt;
    if ($mid_bt > 0 && !in_array($mid_bt, $mau_dang_co, true)) $mau_dang_co[] = $mid_bt;
}

// Giá trị form (ưu tiên POST để giữ lại khi lỗi)
$ten = trim((string)($_POST['ten_san_pham'] ?? $sp['ten_san_pham']));
$mo_ta = trim((string)($_POST['mo_ta'] ?? $sp['mo_ta']));
$gia_nhap = $_POST['gia'] ?? (string) $sp['gia'];
$dm = (int) ($_POST['danh_muc_id'] ?? ($sp['danh_muc_id'] ?? 0));

// size/màu đã chọn (POST ưu tiên, ngược lại = đang có)
$size_chon = $_POST['kich_thuoc'] ?? ($size_dang_co);
$mau_chon  = $_POST['mau_sac'] ?? ($mau_dang_co);
if (!is_array($size_chon)) $size_chon = [];
if (!is_array($mau_chon))  $mau_chon = [];
$size_chon = array_map('intval', $size_chon);
$mau_chon  = array_map('intval', $mau_chon);

// ===== Map tồn kho khởi tạo cho JS (bảng tổ hợp) =====
$bt_map = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Lưu thất bại → giữ lại đúng số đã nhập trong form
    $bt_gui = $_POST['bien_the'] ?? [];
    if (is_array($bt_gui)) {
        foreach ($bt_gui as $sid_raw => $mau_arr) {
            if (!is_array($mau_arr)) continue;
            foreach ($mau_arr as $mid_raw => $sl_raw) {
                $sl = filter_var($sl_raw, FILTER_VALIDATE_INT);
                $bt_map[(int) $sid_raw . ':' . (int) $mid_raw] = ($sl === false || $sl < 0) ? 0 : $sl;
            }
        }
    }
} else {
    foreach ($bt_cu as $k_bt => $info_bt) {
        $bt_map[$k_bt] = $info_bt['so_luong'];
    }
    if (empty($bt_map)) {
        // Sản phẩm cũ không có biến thể: giữ nguyên tồn kho hiện có,
        // tránh việc lưu form làm tồn kho tụt về 0.
        $bt_map['0:0'] = (int) $sp['so_luong'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();

    $gia = filter_var($gia_nhap, FILTER_VALIDATE_FLOAT);
    $anh = $sp['anh']; // ảnh đại diện do thư viện ảnh quản lý; giữ nguyên nếu không đổi
    $ds_anh_da_luu = []; // các file ảnh mới lưu trong lần POST này (dọn dẹp khi lỗi)
    $so_anh_moi = 0;

    try {
        if ($ten === '') {
            throw new RuntimeException('Vui lòng nhập tên sản phẩm.');
        }
        if (mb_strlen($ten) > 200) {
            throw new RuntimeException('Tên sản phẩm không được vượt quá 200 ký tự.');
        }
        if ($gia === false || $gia < 0) {
            throw new RuntimeException('Giá bán không hợp lệ.');
        }
        if (mb_strlen($mo_ta) > 10000) {
            throw new RuntimeException('Mô tả sản phẩm quá dài.');
        }
        if ($dm > 0) {
            $stmt_dm = $conn->prepare('SELECT COUNT(*) FROM danh_muc WHERE id = ?');
            $stmt_dm->execute([$dm]);
            if ((int) $stmt_dm->fetchColumn() === 0) {
                throw new RuntimeException('Danh mục được chọn không tồn tại.');
            }
        } else {
            $dm = 0;
        }

        // ===== Thêm NHIỀU ảnh mới vào thư viện (không xóa ảnh cũ) =====
        $ds_anh_da_luu = admin_luu_nhieu_anh('anh_dinh_kem');

        // ----- Xử lý biến thể (replace theo tổ hợp, giữ id tổ hợp còn giữ) -----
        $bien_the_gui = $_POST['bien_the'] ?? [];
        if (!is_array($bien_the_gui)) $bien_the_gui = [];

        $id_size_hop_le = array_column($kich_thuoc, 'id');
        $id_mau_hop_le  = array_column($mau_sac, 'id');

        $danh_sach_bien_the = []; // [ [kich_thuoc_id|null, mau_sac_id|null, so_luong] ]
        $tong_ton_kho = 0;
        foreach ($bien_the_gui as $sid_raw => $mau_arr) {
            $sid = (int) $sid_raw;
            if ($sid !== 0 && !in_array($sid, $id_size_hop_le, true)) continue;
            if (!is_array($mau_arr)) continue;
            foreach ($mau_arr as $mid_raw => $sl_raw) {
                $mid = (int) $mid_raw;
                if ($mid !== 0 && !in_array($mid, $id_mau_hop_le, true)) continue;
                $sl = filter_var($sl_raw, FILTER_VALIDATE_INT);
                if ($sl === false || $sl < 0) $sl = 0;
                $danh_sach_bien_the[] = [$sid > 0 ? $sid : null, $mid > 0 ? $mid : null, $sl];
                $tong_ton_kho += $sl;
            }
        }
        if (empty($danh_sach_bien_the)) {
            throw new RuntimeException('Vui lòng chọn ít nhất một kích thước/màu và nhập tồn kho cho tổ hợp đó.');
        }

        $conn->beginTransaction();

        // ----- 1) Kiểm tra thư viện ảnh (chỉ để quyết định ảnh đại diện) -----
        $thu_tu_max = -1;
        $chua_co_anh = true;
        try {
            $chk_anh = $conn->prepare(
                'SELECT COALESCE(MAX(thu_tu), -1), COUNT(*) FROM san_pham_anh WHERE san_pham_id = ?'
            );
            $chk_anh->execute([$id]);
            [$thu_tu_max, $so_anh_hien_co] = $chk_anh->fetch(PDO::FETCH_NUM);
            $chua_co_anh = (int) $so_anh_hien_co === 0;
        } catch (Throwable $e_anh) {
            // Bảng ảnh chưa có → coi như chưa có ảnh, việc lưu vẫn tiếp tục
            $chua_co_anh = true;
        }

        // Nếu sản phẩm chưa có ảnh nào mà có ảnh mới -> ảnh đầu tiên làm ảnh đại diện
        if ($chua_co_anh && !empty($ds_anh_da_luu)) {
            $anh = $ds_anh_da_luu[0];
        }

        // ----- 2) Cập nhật sản phẩm (so_luong = tổng tồn kho biến thể) -----
        $stmt = $conn->prepare(
            'UPDATE san_pham
             SET danh_muc_id = ?, ten_san_pham = ?, mo_ta = ?, gia = ?, so_luong = ?, anh = ?
             WHERE id = ?'
        );
        $stmt->execute([$dm > 0 ? $dm : null, $ten, $mo_ta, $gia, $tong_ton_kho, $anh, $id]);

        // ----- 3) Đồng bộ biến thể: UPDATE tổ hợp cũ / INSERT tổ hợp mới /
        //          DELETE đúng những tổ hợp bị bỏ tick (giữ nguyên id còn giữ) -----
        $stmt_upd_bt = $conn->prepare('UPDATE san_pham_bien_the SET so_luong = ? WHERE id = ?');
        $stmt_ins_bt = $conn->prepare(
            'INSERT INTO san_pham_bien_the (san_pham_id, kich_thuoc_id, mau_sac_id, so_luong)
             VALUES (?, ?, ?, ?)'
        );
        $keys_giu = [];
        foreach ($danh_sach_bien_the as $bt) {
            $k_moi = ((int) ($bt[0] ?? 0)) . ':' . ((int) ($bt[1] ?? 0));
            $keys_giu[$k_moi] = true;
            if (isset($bt_cu[$k_moi])) {
                // Tổ hợp đã có: chỉ cập nhật tồn kho, GIỮ NGUYÊN id biến thể
                if ($bt_cu[$k_moi]['so_luong'] !== $bt[2]) {
                    $stmt_upd_bt->execute([$bt[2], $bt_cu[$k_moi]['id']]);
                }
            } else {
                // Tổ hợp mới: thêm dòng mới
                $stmt_ins_bt->execute([$id, $bt[0], $bt[1], $bt[2]]);
            }
        }

        $ids_xoa = [];
        foreach ($bt_cu as $k_cu => $info_cu) {
            if (!isset($keys_giu[$k_cu])) {
                $ids_xoa[] = $info_cu['id']; // tổ hợp bị bỏ tick khi lưu
            }
        }
        foreach ($bt_trung_ids as $dup_id) {
            $ids_xoa[] = $dup_id; // dọn dẹp dòng trùng tổ hợp của dữ liệu cũ
        }
        if (!empty($ids_xoa)) {
            $ph_xoa = implode(',', array_fill(0, count($ids_xoa), '?'));
            $stmt_xoa_bt = $conn->prepare(
                "DELETE FROM san_pham_bien_the WHERE san_pham_id = ? AND id IN ($ph_xoa)"
            );
            $stmt_xoa_bt->execute(array_merge([$id], $ids_xoa));
        }

        // ----- 4) Lưu các ảnh mới vào thư viện san_pham_anh (nối tiếp ảnh cũ) -----
        // Lỗi thư viện ảnh (thiếu bảng/quyền CREATE) không chặn việc lưu sản phẩm.
        try {
            if (!empty($ds_anh_da_luu)) {
                $ins_anh = $conn->prepare(
                    'INSERT INTO san_pham_anh (san_pham_id, ten_anh, la_anh_chinh, thu_tu)
                     VALUES (?, ?, ?, ?)'
                );
                foreach ($ds_anh_da_luu as $vi_tri => $ten_anh) {
                    $ins_anh->execute([
                        $id,
                        $ten_anh,
                        ($chua_co_anh && $vi_tri === 0) ? 1 : 0,
                        (int) $thu_tu_max + 1 + $vi_tri,
                    ]);
                }
                $so_anh_moi = count($ds_anh_da_luu);
            }
        } catch (Throwable $e_anh2) {
            // Bảng ảnh chưa có → ảnh mới đã lưu vào uploads nhưng chưa vào thư viện.
            // (Không ném lỗi để thông tin + biến thể vẫn được lưu.)
            $so_anh_moi = 0;
        }

        $conn->commit();

        thong_bao(
            'ok',
            'Đã lưu thay đổi sản phẩm #' . $id . ': '
            . count($danh_sach_bien_the) . ' biến thể'
            . ($so_anh_moi > 0 ? ', thêm ' . $so_anh_moi . ' ảnh mới' : '')
            . '.'
        );
        // Ở lại trang sửa để xem ngay thư viện ảnh / biến thể vừa cập nhật
        header('Location: ' . $duong_dan_quan_tri . '/sua_san_pham.php?id=' . $id);
        exit;

    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        foreach ($ds_anh_da_luu as $ten_anh) {
            admin_xoa_file_anh($ten_anh);
        }
        if ($e instanceof RuntimeException) {
            thong_bao('loi', $e->getMessage());
        } else {
            error_log('Lỗi sửa sản phẩm: ' . $e->getMessage());
            thong_bao('loi', 'Không thể cập nhật sản phẩm. Vui lòng thử lại.');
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
.bt-opt{display:inline-flex;align-items:center;gap:8px;padding:9px 14px;border:1px solid #d8d0ca;border-radius:30px;cursor:pointer;background:#fff;font-size:14px;}
.bt-opt input{position:absolute;opacity:0;width:0;height:0;}
.bt-opt:has(input:checked){background:linear-gradient(135deg,#b06a5a,#7a4639);border-color:transparent;color:#fff;}
.bt-swatch{display:inline-block;width:16px;height:16px;border-radius:50%;border:1px solid #ccc;}
.bt-table-wrap{overflow-x:auto;margin-top:8px;}
.bt-table{width:100%;border-collapse:collapse;font-size:14px;}
.bt-table th{background:#f7f3ef;color:#6b6157;text-align:left;padding:10px;border-bottom:2px solid #e8e2dc;font-size:12px;text-transform:uppercase;}
.bt-table td{padding:9px;border-bottom:1px solid #f0ece6;}
.bt-table input[type=number]{width:90px;padding:7px;border:1px solid #d8d0ca;border-radius:7px;font:inherit;}
/* ===== Thư viện nhiều ảnh ===== */
.gallery-qt{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px;margin-top:8px;}
.gallery-item{position:relative;border:2px solid #e8e2dc;border-radius:10px;padding:8px;background:#fff;display:flex;flex-direction:column;gap:8px;min-width:0;}
.gallery-item.la-chinh{border-color:#a35d4e;box-shadow:0 4px 14px rgba(163,93,78,.14);}
.gallery-item img{width:100%;height:110px;object-fit:cover;border-radius:6px;background:#f7f3ef;display:block;}
.gallery-chinh-badge{position:absolute;top:12px;left:12px;display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:14px;background:#a35d4e;color:#fff;font-size:11px;font-weight:700;}
.gallery-actions{display:flex;gap:6px;flex-wrap:wrap;}
.gallery-actions form{margin:0;flex:1;min-width:60px;}
.gallery-btn{width:100%;padding:6px 8px;border:1px solid #d8d0ca;border-radius:7px;background:#fff;color:#555;font-size:12px;font-weight:600;cursor:pointer;transition:.15s;white-space:nowrap;}
.gallery-btn:hover{border-color:#a35d4e;color:#a35d4e;}
.gallery-btn-xoa:hover{border-color:#c0392b;color:#c0392b;}
</style>

<section class="admin-form">
    <div class="qt-flex" style="gap:12px;margin-bottom:14px">
        <span class="qt-stat-ico cam" style="width:42px;height:42px;font-size:18px"><i class="fa-solid fa-pen"></i></span>
        <div>
            <h2 style="margin:0">Sửa sản phẩm</h2>
            <p class="muted" style="margin:4px 0 0">Chỉnh sửa thông tin sản phẩm <strong>#<?= (int) $sp['id'] ?></strong> và biến thể (size/màu/tồn kho).</p>
        </div>
    </div>

    <form class="form-card" method="post"
          action="<?= e($duong_dan_quan_tri) ?>/sua_san_pham.php?id=<?= (int) $id ?>"
          enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label for="ten_san_pham"><i class="fa-solid fa-tag"></i> Tên sản phẩm</label>
        <input id="ten_san_pham" type="text" name="ten_san_pham" maxlength="200" value="<?= e((string) $ten) ?>" required>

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
        <textarea id="mo_ta" name="mo_ta" rows="5" maxlength="10000"><?= e((string) $mo_ta) ?></textarea>

        <label for="gia"><i class="fa-solid fa-money-bill-wave"></i> Giá bán (VNĐ)</label>
        <input id="gia" type="number" name="gia" min="0" step="1000" value="<?= e((string) $gia_nhap) ?>" required>

        <!-- Thêm ảnh mới vào thư viện (khối hiển thị thư viện ở cuối trang,
             tách khỏi form này để nút "Đặt làm chính"/"Xóa" không submit nhầm form sửa) -->
        <label for="anh_dinh_kem"><i class="fa-solid fa-upload"></i> Thêm nhiều ảnh (JPG, PNG, WEBP; mỗi ảnh tối đa 3 MB; tối đa 8 ảnh/lần)</label>
        <input id="anh_dinh_kem" type="file" name="anh_dinh_kem[]"
               accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple>
        <p class="muted" style="margin:6px 0 0">Ảnh mới sẽ được nối vào cuối thư viện bên dưới khi bạn bấm <strong>Lưu thay đổi</strong>. Nếu sản phẩm chưa có ảnh nào, ảnh đầu tiên sẽ làm ảnh đại diện.</p>

        <!-- ====== KÍCH THƯỚC ====== -->
        <div class="bt-section">
            <h3><i class="fa-solid fa-ruler"></i> Kích thước</h3>
            <p class="bt-hint">Tick lại để giữ nguyên tổ hợp; bỏ tick tổ hợp liên quan sẽ bị xoá khi lưu.</p>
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
            <p class="bt-hint">Chọn những màu mà sản phẩm này có.</p>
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
            <p class="bt-hint">Sửa số lượng tồn kho cho từng tổ hợp. Bỏ tổ hợp (bỏ tick size/màu) sẽ xoá biến thể đó khi lưu.</p>
            <div class="bt-table-wrap">
                <table class="bt-table">
                    <thead><tr><th>Size</th><th>Màu sắc</th><th>Tồn kho</th></tr></thead>
                    <tbody id="bt-rows"></tbody>
                </table>
            </div>
        </div>

        <div class="form-actions qt-flex" style="gap:10px">
            <button class="qt-btn qt-btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Lưu thay đổi</button>
            <a class="qt-btn" href="<?= e($duong_dan_quan_tri) ?>/san_pham.php"><i class="fa-solid fa-arrow-left"></i> Quay lại</a>
        </div>
    </form>

    <!-- ====== THƯ VIỆN ẢNH — nằm NGOÀI form sửa sản phẩm ======
         Mỗi ảnh là một form nhỏ độc lập (đặt làm chính / xóa) gửi thẳng tới
         xu_ly_anh_san_pham.php; nếu đặt bên trong form lớn, trình duyệt sẽ
         bỏ thẻ form con và các nút này submit nhầm form sửa sản phẩm. -->
    <div class="bt-section" style="margin-top:18px">
        <h3><i class="fa-solid fa-images"></i> Thư viện ảnh sản phẩm</h3>
        <p class="bt-hint">
            Bấm <strong>Đặt làm chính</strong> để chọn ảnh đại diện, bấm <strong>Xóa</strong> để gỡ ảnh khỏi sản phẩm.
            Muốn thêm ảnh, dùng ô tải lên trong form phía trên rồi bấm <strong>Lưu thay đổi</strong>.
        </p>

        <?php if (empty($thu_vien_anh) && empty($sp['anh'])): ?>
            <p class="muted"><i class="fa-solid fa-image" style="color:#c7cdd9"></i> Sản phẩm chưa có ảnh. Hãy tải ảnh lên trong form phía trên.</p>
        <?php else: ?>
            <div class="gallery-qt">
                <?php if (!empty($thu_vien_anh)): ?>
                    <?php foreach ($thu_vien_anh as $anh_item): ?>
                        <?php $la_chinh = (int) $anh_item['la_anh_chinh'] === 1; ?>
                        <div class="gallery-item <?= $la_chinh ? 'la-chinh' : '' ?>">
                            <img src="<?= e($duong_dan_goc . '/uploads/san_pham/' . rawurlencode(basename($anh_item['ten_anh']))) ?>"
                                 alt="Ảnh sản phẩm" loading="lazy">
                            <?php if ($la_chinh): ?>
                                <span class="gallery-chinh-badge"><i class="fa-solid fa-star"></i> Ảnh chính</span>
                            <?php endif; ?>
                            <div class="gallery-actions">
                                <?php if (!$la_chinh): ?>
                                    <form method="post" action="<?= e($duong_dan_quan_tri) ?>/xu_ly_anh_san_pham.php">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="hanh_dong" value="dat_chinh">
                                        <input type="hidden" name="anh_id" value="<?= (int) $anh_item['id'] ?>">
                                        <input type="hidden" name="san_pham_id" value="<?= (int) $id ?>">
                                        <button type="submit" class="gallery-btn" title="Đặt làm ảnh chính">
                                            <i class="fa-solid fa-star"></i> Đặt làm chính
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= e($duong_dan_quan_tri) ?>/xu_ly_anh_san_pham.php"
                                      onsubmit="return confirm('Xóa ảnh này khỏi sản phẩm?');">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="hanh_dong" value="xoa">
                                    <input type="hidden" name="anh_id" value="<?= (int) $anh_item['id'] ?>">
                                    <input type="hidden" name="san_pham_id" value="<?= (int) $id ?>">
                                    <button type="submit" class="gallery-btn gallery-btn-xoa" title="Xóa ảnh">
                                        <i class="fa-solid fa-trash"></i> Xóa
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php elseif (!empty($sp['anh'])): ?>
                    <div class="gallery-item la-chinh">
                        <img src="<?= e($duong_dan_goc . '/uploads/san_pham/' . rawurlencode(basename($sp['anh']))) ?>"
                             alt="Ảnh sản phẩm" loading="lazy">
                        <span class="gallery-chinh-badge"><i class="fa-solid fa-star"></i> Ảnh chính</span>
                        <p class="qt-hint" style="margin:6px 0 0;font-size:12px">Ảnh lưu ở cột cũ — thêm ảnh mới trong form phía trên để quản lý thư viện đầy đủ.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    // Dữ liệu tồn kho khởi tạo từ PHP: { "sid:mid": so_luong }
    var init = <?= json_encode($bt_map) ?>;
    var cache = {};
    for (var k in init) { if (Object.prototype.hasOwnProperty.call(init, k)) cache[k] = init[k]; }

    var sizeEls = Array.prototype.slice.call(document.querySelectorAll('#bt-size-opts input[type=checkbox]'));
    var mauEls  = Array.prototype.slice.call(document.querySelectorAll('#bt-mau-opts input[type=checkbox]'));
    var tbody   = document.getElementById('bt-rows');

    function readCache() {
        tbody.querySelectorAll('input[name^="bien_the"]').forEach(function (inp) {
            var kk = inp.getAttribute('data-key');
            if (kk) cache[kk] = inp.value;
        });
    }
    function selectedBoxes(els) {
        return els.filter(function (e) { return e.checked; }).map(function (e) {
            var label = e.closest('.bt-opt');
            return {
                id: e.value,
                text: label ? label.textContent.trim() : e.value,
                color: label && label.querySelector('.bt-swatch') ? label.querySelector('.bt-swatch').style.background : null
            };
        });
    }
    function row(sizeTxt, mauHtml, sid, mid) {
        var key = sid + ':' + mid;
        var val = cache[key] !== undefined ? cache[key] : '';
        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td>' + sizeTxt + '</td><td>' + mauHtml + '</td>' +
            '<td><input type="number" min="0" step="1" name="bien_the[' + sid + '][' + mid + ']"'
            + ' data-key="' + key + '" value="' + val + '" placeholder="0"></td>';
        return tr;
    }
    function mauCell(c) {
        if (!c) return '<span class="muted">—</span>';
        return '<span style="display:inline-flex;align-items:center;gap:7px;">'
            + (c.color ? '<span class="bt-swatch" style="background:' + c.color + '"></span>' : '')
            + '<span>' + c.text + '</span></span>';
    }
    function rebuild() {
        readCache();
        var sizes = selectedBoxes(sizeEls);
        var colors = selectedBoxes(mauEls);
        tbody.innerHTML = '';
        var frag = document.createDocumentFragment();
        if (sizes.length && colors.length) {
            sizes.forEach(function (s) { colors.forEach(function (c) { frag.appendChild(row(s.text, mauCell(c), s.id, c.id)); }); });
        } else if (sizes.length) {
            sizes.forEach(function (s) { frag.appendChild(row(s.text, mauCell(null), s.id, 0)); });
        } else if (colors.length) {
            colors.forEach(function (c) { frag.appendChild(row('<span class="muted">—</span>', mauCell(c), 0, c.id)); });
        } else {
            var tr = document.createElement('tr');
            tr.innerHTML = '<td>Mặc định</td><td>Mặc định</td>'
                + '<td><input type="number" min="0" step="1" name="bien_the[0][0]" data-key="0:0" value="' + (cache['0:0'] !== undefined ? cache['0:0'] : '') + '" placeholder="0"></td>';
            frag.appendChild(tr);
        }
        tbody.appendChild(frag);
    }
    sizeEls.concat(mauEls).forEach(function (el) { el.addEventListener('change', rebuild); });
    rebuild();
})();
</script>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>