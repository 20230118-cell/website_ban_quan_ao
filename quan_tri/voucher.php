<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/voucher.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
yeu_cau_admin();

// Tự tạo bảng voucher nếu chưa có (giống index.php / thanh_toan.php)
voucher_ensure();

$tieu_de       = 'Voucher';
$tieu_de_icon  = 'ticket';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_qt  = $duong_dan_goc . '/quan_tri';

$loai_hop_le   = ['giam_gia', 'van_chuyen'];
$kieu_hop_le   = ['phan_tram', 'tien_mat', 'freeship', 'giam_phi'];

/* ---------- POST handler ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();
    $hanh_dong = $_POST['hanh_dong'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    try {
        if ($hanh_dong === 'kich_hoat') {
            // Bật / tắt voucher
            if ($id <= 0) throw new RuntimeException('Voucher không hợp lệ.');

            $stmt = $conn->prepare('SELECT kich_hoat FROM voucher WHERE id = ?');
            $stmt->execute([$id]);
            $hien_tai = $stmt->fetchColumn();

            if ($hien_tai === false) throw new RuntimeException('Không tìm thấy voucher.');

            $conn->prepare('UPDATE voucher SET kich_hoat = ? WHERE id = ?')
                 ->execute([(int) $hien_tai === 1 ? 0 : 1, $id]);

            thong_bao('ok', 'Đã cập nhật trạng thái voucher #' . $id . '.');
        } elseif ($hanh_dong === 'xoa') {
            if ($id <= 0) throw new RuntimeException('Voucher không hợp lệ.');
            $conn->prepare('DELETE FROM voucher WHERE id = ?')->execute([$id]);
            thong_bao('ok', 'Đã xóa voucher #' . $id . '.');
        } elseif ($hanh_dong === 'them' || $hanh_dong === 'sua') {

            $ma = strtoupper(trim($_POST['ma'] ?? ''));
            $loai = $_POST['loai'] ?? '';
            $kieu = $_POST['kieu_giam'] ?? '';
            $gia_tri = (float) ($_POST['gia_tri'] ?? 0);
            $giam_toi_da = trim($_POST['giam_toi_da'] ?? '');
            $don_toi_thieu = (float) ($_POST['don_toi_thieu'] ?? 0);
            $so_luong = (int) ($_POST['so_luong'] ?? 0);
            $het_han = trim($_POST['ngay_het_han'] ?? '');
            $ghi_chu = trim($_POST['ghi_chu'] ?? '');

            // Kiểm tra dữ liệu
            if ($ma === '' || !preg_match('/^[A-Z0-9_-]{2,30}$/', $ma)) {
                throw new RuntimeException(
                    'Mã voucher chỉ gồm chữ HOA, số, gạch ngang, dài 2-30 ký tự.'
                );
            }
            if (!in_array($loai, $loai_hop_le, true)) {
                throw new RuntimeException('Loại voucher không hợp lệ.');
            }
            if (!in_array($kieu, $kieu_hop_le, true)) {
                throw new RuntimeException('Kiểu giảm không hợp lệ.');
            }
            if ($loai === 'giam_gia' && !in_array($kieu, ['phan_tram', 'tien_mat'], true)) {
                throw new RuntimeException('Mã giảm giá chỉ dùng kiểu "phan_tram" hoặc "tien_mat".');
            }
            if ($loai === 'van_chuyen' && !in_array($kieu, ['freeship', 'giam_phi'], true)) {
                throw new RuntimeException('Mã vận chuyển chỉ dùng kiểu "freeship" hoặc "giam_phi".');
            }
            if ($kieu === 'phan_tram' && ($gia_tri <= 0 || $gia_tri > 100)) {
                throw new RuntimeException('Phần trăm giảm phải từ 1 đến 100.');
            }
            if (in_array($kieu, ['tien_mat', 'giam_phi'], true) && $gia_tri <= 0) {
                throw new RuntimeException('Số tiền giảm phải lớn hơn 0.');
            }
            if ($kieu === 'freeship') {
                $gia_tri = 0; // freeship không cần giá trị
            }

            $giam_toi_da_db = null;
            if ($kieu === 'phan_tram' && $giam_toi_da !== '') {
                $giam_toi_da_db = (float) $giam_toi_da;
                if ($giam_toi_da_db <= 0) {
                    throw new RuntimeException('Giảm tối đa phải lớn hơn 0.');
                }
            }

            $het_han_db = null;
            if ($het_han !== '') {
                $ngay = DateTime::createFromFormat('Y-m-d', $het_han);
                if (!$ngay || $ngay->format('Y-m-d') !== $het_han) {
                    throw new RuntimeException('Ngày hết hạn không hợp lệ (dạng YYYY-MM-DD).');
                }
                $het_han_db = $het_han;
            }

            if ($so_luong < 0 || $don_toi_thieu < 0) {
                throw new RuntimeException('Số lượng / đơn tối thiểu không được âm.');
            }
            if (mb_strlen($ghi_chu) > 255) {
                throw new RuntimeException('Mô tả tối đa 255 ký tự.');
            }

            if ($hanh_dong === 'them') {
                $kiem = $conn->prepare('SELECT id FROM voucher WHERE ma = ? LIMIT 1');
                $kiem->execute([$ma]);
                if ($kiem->fetch()) {
                    throw new RuntimeException('Mã voucher "' . $ma . '" đã tồn tại.');
                }

                $conn->prepare(
                    'INSERT INTO voucher
                     (ma, loai, kieu_giam, gia_tri, giam_toi_da, don_toi_thieu,
                      so_luong, ngay_het_han, ghi_chu)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $ma, $loai, $kieu, $gia_tri, $giam_toi_da_db,
                    $don_toi_thieu, $so_luong, $het_han_db,
                    $ghi_chu !== '' ? $ghi_chu : null
                ]);

                thong_bao('ok', 'Đã thêm voucher "' . e($ma) . '".');
            } else {
                if ($id <= 0) throw new RuntimeException('Voucher không hợp lệ.');

                $kiem = $conn->prepare(
                    'SELECT id FROM voucher WHERE ma = ? AND id <> ? LIMIT 1'
                );
                $kiem->execute([$ma, $id]);
                if ($kiem->fetch()) {
                    throw new RuntimeException('Mã voucher "' . $ma . '" đã tồn tại ở voucher khác.');
                }

                $conn->prepare(
                    'UPDATE voucher
                     SET ma = ?, loai = ?, kieu_giam = ?, gia_tri = ?,
                         giam_toi_da = ?, don_toi_thieu = ?, so_luong = ?,
                         ngay_het_han = ?, ghi_chu = ?
                     WHERE id = ?'
                )->execute([
                    $ma, $loai, $kieu, $gia_tri, $giam_toi_da_db,
                    $don_toi_thieu, $so_luong, $het_han_db,
                    $ghi_chu !== '' ? $ghi_chu : null, $id
                ]);

                thong_bao('ok', 'Đã cập nhật voucher "' . e($ma) . '".');
            }
        } else {
            throw new RuntimeException('Hành động không hợp lệ.');
        }
    } catch (Throwable $e) {
        thong_bao('loi', $e->getMessage());
    }

    header('Location: ' . $duong_dan_qt . '/voucher.php');
    exit;
}

/* ---------- Dữ liệu hiển thị ---------- */
$ds = [];
try {
    $ds = $conn->query(
        "SELECT id, ma, loai, kieu_giam, gia_tri, giam_toi_da,
                don_toi_thieu, so_luong, da_dung, ngay_het_han,
                ghi_chu, kich_hoat
         FROM voucher
         ORDER BY kich_hoat DESC, loai ASC, id DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $ds = [];
}

// Voucher đang được sửa (đổ lại form bên phải)
$sua_voucher = null;
$sua_id = (int) ($_GET['sua'] ?? 0);
if ($sua_id > 0) {
    foreach ($ds as $v) {
        if ((int) $v['id'] === $sua_id) {
            $sua_voucher = $v;
            break;
        }
    }
}

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<div class="qt-grid" style="grid-template-columns:minmax(0,1fr) 360px;gap:24px">

    <!-- DANH SÁCH -->
    <section class="qt-card">
        <h2><i class="fa-solid fa-ticket"></i> Danh sách voucher (<?= count($ds) ?>)</h2>

        <div class="qt-hint" style="margin-bottom:14px">
            <i class="fa-solid fa-circle-info"></i>
            <b>Mã giảm giá</b> trừ vào tiền hàng · <b>Mã vận chuyển</b> giảm/miễn phí ship
            (phí ship cơ bản 30.000đ, đơn từ 500.000đ đã tự động freeship).
            Voucher sẽ tự hiển thị trên trang chủ và trang thanh toán.
        </div>

        <?php if (!$ds): ?>
            <div class="qt-empty">
                <i class="fa-solid fa-ticket"></i>
                <b>Chưa có voucher nào</b>
                <span>Thêm voucher đầu tiên ở ô bên phải.</span>
            </div>
        <?php else: ?>
            <div class="qt-table-wrap">
                <table class="qt-table">
                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Loại</th>
                            <th>Giá trị</th>
                            <th>Đơn tối thiểu</th>
                            <th>Lượt dùng</th>
                            <th>Hết hạn</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($ds as $v): ?>
                        <tr>
                            <td class="qt-id">
                                <b style="letter-spacing:1px"><?= e($v['ma']) ?></b>
                                <?php if (!empty($v['ghi_chu'])): ?>
                                    <div style="font-size:11.5px;color:#8b93b0;font-weight:400;max-width:220px">
                                        <?= e($v['ghi_chu']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($v['loai'] === 'giam_gia'): ?>
                                    <span class="qt-badge info"><i class="fa-solid fa-tags"></i> Giảm giá</span>
                                <?php else: ?>
                                    <span class="qt-badge ok"><i class="fa-solid fa-truck-fast"></i> Vận chuyển</span>
                                <?php endif; ?>
                                <div style="font-size:11.5px;color:#8b93b0"><?= e($v['kieu_giam']) ?></div>
                            </td>
                            <td>
                                <?php
                                if ($v['kieu_giam'] === 'phan_tram') {
                                    echo e(number_format((float) $v['gia_tri'], 0, ',', '.') . '%');
                                    if ($v['giam_toi_da'] !== null) {
                                        echo '<br><small style="color:#8b93b0">tối đa ' . tien($v['giam_toi_da']) . '</small>';
                                    }
                                } elseif ($v['kieu_giam'] === 'freeship') {
                                    echo 'Freeship';
                                } else {
                                    echo tien($v['gia_tri']);
                                }
                                ?>
                            </td>
                            <td><?= (float) $v['don_toi_thieu'] > 0 ? tien($v['don_toi_thieu']) : '—' ?></td>
                            <td>
                                <?php if ((int) $v['so_luong'] > 0): ?>
                                    <?= (int) $v['da_dung'] ?> / <?= (int) $v['so_luong'] ?>
                                <?php else: ?>
                                    <?= (int) $v['da_dung'] ?> (vô hạn)
                                <?php endif; ?>
                            </td>
                            <td><?= $v['ngay_het_han'] ? e(date('d/m/Y', strtotime((string) $v['ngay_het_han']))) : '—' ?></td>
                            <td>
                                <form method="post" action="voucher.php" style="display:inline">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="hanh_dong" value="kich_hoat">
                                    <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                                    <button type="submit" class="qt-btn qt-btn-sm" style="padding:4px 10px">
                                        <?php if ((int) $v['kich_hoat'] === 1): ?>
                                            <span class="qt-badge ok"><i class="fa-solid fa-toggle-on"></i> Đang chạy</span>
                                        <?php else: ?>
                                            <span class="qt-badge muted"><i class="fa-solid fa-toggle-off"></i> Đang tắt</span>
                                        <?php endif; ?>
                                    </button>
                                </form>
                            </td>
                            <td>
                                <div style="display:flex;gap:6px">
                                    <a class="qt-btn qt-btn-sm qt-btn-primary"
                                       href="voucher.php?sua=<?= (int) $v['id'] ?>"
                                       title="Sửa"><i class="fa-solid fa-pen"></i></a>
                                    <form method="post" action="voucher.php"
                                          onsubmit="return confirm('Xóa voucher này?');"
                                          style="display:inline">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="hanh_dong" value="xoa">
                                        <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                                        <button class="qt-btn qt-btn-sm qt-btn-danger" title="Xóa">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- THÊM / SỬA -->
    <section class="qt-card">
        <?php if ($sua_voucher): ?>
            <h2><i class="fa-solid fa-pen"></i> Sửa voucher: <?= e($sua_voucher['ma']) ?></h2>
        <?php else: ?>
            <h2><i class="fa-solid fa-plus"></i> Thêm voucher</h2>
        <?php endif; ?>

        <form method="post" action="voucher.php">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="hanh_dong" value="<?= $sua_voucher ? 'sua' : 'them' ?>">
            <input type="hidden" name="id" value="<?= $sua_voucher ? (int) $sua_voucher['id'] : 0 ?>">

            <div class="qt-field">
                <label>Mã voucher <span class="req">*</span></label>
                <input class="qt-input" type="text" name="ma" maxlength="30" required
                       placeholder="VD: SALE50, FREESHIP..."
                       value="<?= e($sua_voucher['ma'] ?? '') ?>"
                       style="text-transform:uppercase;letter-spacing:1px">
                <div class="qt-hint">Chữ HOA, số, gạch ngang — 2-30 ký tự.</div>
            </div>

            <div class="qt-field">
                <label>Loại voucher <span class="req">*</span></label>
                <select class="qt-input" name="loai" id="vc-loai">
                    <option value="giam_gia" <?= ($sua_voucher['loai'] ?? '') === 'giam_gia' ? 'selected' : '' ?>>Mã giảm giá (trừ tiền hàng)</option>
                    <option value="van_chuyen" <?= ($sua_voucher['loai'] ?? '') === 'van_chuyen' ? 'selected' : '' ?>>Mã vận chuyển (giảm phí ship)</option>
                </select>
            </div>

            <div class="qt-field">
                <label>Kiểu giảm <span class="req">*</span></label>
                <select class="qt-input" name="kieu_giam" id="vc-kieu">
                    <option value="phan_tram" <?= ($sua_voucher['kieu_giam'] ?? '') === 'phan_tram' ? 'selected' : '' ?>>Giảm theo phần trăm (%)</option>
                    <option value="tien_mat" <?= ($sua_voucher['kieu_giam'] ?? '') === 'tien_mat' ? 'selected' : '' ?>>Giảm số tiền cố định</option>
                    <option value="freeship" <?= ($sua_voucher['kieu_giam'] ?? '') === 'freeship' ? 'selected' : '' ?>>Miễn phí vận chuyển</option>
                    <option value="giam_phi" <?= ($sua_voucher['kieu_giam'] ?? '') === 'giam_phi' ? 'selected' : '' ?>>Giảm số tiền phí ship</option>
                </select>
            </div>

            <div class="qt-field">
                <label>Giá trị (số % hoặc số tiền) <span class="req">*</span></label>
                <input class="qt-input" type="number" name="gia_tri" min="0" step="0.01" required
                       value="<?= e($sua_voucher['gia_tri'] ?? '10') ?>">
                <div class="qt-hint">VD: 10 (=10%) hoặc 30000 (=giảm 30.000đ). Freeship để 0.</div>
            </div>

            <div class="qt-field">
                <label>Giảm tối đa (chỉ cho giảm %)</label>
                <input class="qt-input" type="number" name="giam_toi_da" min="0" step="0.01"
                       placeholder="Bỏ trống nếu không giới hạn"
                       value="<?= e($sua_voucher['giam_toi_da'] ?? '') ?>">
            </div>

            <div class="qt-field">
                <label>Đơn hàng tối thiểu (đ)</label>
                <input class="qt-input" type="number" name="don_toi_thieu" min="0" step="0.01"
                       value="<?= e($sua_voucher['don_toi_thieu'] ?? '0') ?>">
            </div>

            <div class="qt-field">
                <label>Số lượt (0 = không giới hạn)</label>
                <input class="qt-input" type="number" name="so_luong" min="0" step="1"
                       value="<?= e($sua_voucher['so_luong'] ?? '0') ?>">
            </div>

            <div class="qt-field">
                <label>Ngày hết hạn</label>
                <input class="qt-input" type="date" name="ngay_het_han"
                       value="<?= e($sua_voucher['ngay_het_han'] ?? '') ?>">
                <div class="qt-hint">Bỏ trống nếu không giới hạn thời gian.</div>
            </div>

            <div class="qt-field">
                <label>Mô tả ngắn</label>
                <input class="qt-input" type="text" name="ghi_chu" maxlength="255"
                       placeholder="VD: Giảm 10% tối đa 50.000đ cho đơn từ 200.000đ"
                       value="<?= e($sua_voucher['ghi_chu'] ?? '') ?>">
            </div>

            <button class="qt-btn qt-btn-primary" type="submit">
                <i class="fa-solid fa-<?= $sua_voucher ? 'floppy-disk' : 'plus' ?>"></i>
                <?= $sua_voucher ? 'Lưu thay đổi' : 'Thêm voucher' ?>
            </button>

            <?php if ($sua_voucher): ?>
                <a class="qt-btn qt-btn-sm" href="voucher.php"
                   style="margin-left:8px"><i class="fa-solid fa-xmark"></i> Hủy sửa</a>
            <?php endif; ?>
        </form>
    </section>
</div>

<script>
/* Gợi ý: khi đổi "Loại voucher" thì nhảy sang kiểu giảm phù hợp */
(function () {
    const loai = document.getElementById('vc-loai');
    const kieu = document.getElementById('vc-kieu');
    if (!loai || !kieu) return;

    loai.addEventListener('change', () => {
        if (loai.value === 'giam_gia') {
            kieu.value = 'phan_tram';
        } else {
            kieu.value = 'freeship';
        }
    });
})();
</script>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>