<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';
require_once __DIR__ . '/cau_hinh/nang_cap_tai_khoan.php';
yeu_cau_dang_nhap();

// Tự thêm cột hồ sơ (so_dien_thoai, dia_chi, ngay_sinh) nếu CSDL chưa có
nang_cap_truong_nguoi_dung();

$tieu_de = 'Tài khoản của tôi';
$duong_dan_goc = '/website_ban_quan_ao';

// ===== Nạp hồ sơ mới nhất từ CSDL (không dựa vào session cũ) =====
$id_nd = (int) ($_SESSION['nguoi_dung']['id'] ?? 0);
if ($id_nd < 1) {
    http_response_code(419);
    exit('Phiên đăng nhập không hợp lệ. Vui lòng <a href="dang_nhap.php">đăng nhập lại</a>.');
}

$nd = null;
$co_cot_ho_so = true; // CSDL đã có cột so_dien_thoai / dia_chi / ngay_sinh chưa
try {
    $stmt = $conn->prepare(
        'SELECT id, ho_ten, email, vai_tro, ngay_tao, so_dien_thoai, dia_chi, ngay_sinh
         FROM nguoi_dung
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$id_nd]);
    $nd = $stmt->fetch();
} catch (Throwable $e) {
    // CSDL chưa được nâng cấp cột hồ sơ → dùng bộ cột cũ
    $co_cot_ho_so = false;
    $stmt = $conn->prepare(
        'SELECT id, ho_ten, email, vai_tro, ngay_tao
         FROM nguoi_dung
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$id_nd]);
    $nd = $stmt->fetch();
}

if (!$nd) {
    // Tài khoản trong session đã bị xóa khỏi CSDL
    unset($_SESSION['nguoi_dung']);
    thong_bao('loi', 'Tài khoản không còn tồn tại. Vui lòng đăng nhập lại.');
    header('Location: dang_nhap.php');
    exit;
}

// ===== Thống kê mua sắm của tài khoản =====
$tk = ['so_don' => 0, 'don_hoan_thanh' => 0, 'tong_tien' => 0];
try {
    $stmt_tk = $conn->prepare(
        "SELECT COUNT(*) AS so_don,
                COALESCE(SUM(CASE WHEN trang_thai = 'hoan_thanh' THEN 1 ELSE 0 END), 0) AS don_hoan_thanh,
                COALESCE(SUM(tong_tien), 0) AS tong_tien
         FROM don_hang
         WHERE nguoi_dung_id = ?"
    );
    $stmt_tk->execute([$id_nd]);
    $tk = $stmt_tk->fetch() ?: $tk;
} catch (Throwable $e) {
    // Bảng don_hang lỗi bất thường → hiển thị 0
}

// ===== Giá trị form (ưu tiên POST để giữ lại khi có lỗi) =====
$ho_ten = trim((string) ($_POST['ho_ten']        ?? ($nd['ho_ten'] ?? '')));
$email  = trim((string) ($_POST['email']         ?? ($nd['email'] ?? '')));
$sdt    = trim((string) ($_POST['so_dien_thoai'] ?? ($nd['so_dien_thoai'] ?? '')));
$dc     = trim((string) ($_POST['dia_chi']       ?? ($nd['dia_chi'] ?? '')));
$ns     = trim((string) ($_POST['ngay_sinh']     ?? ($nd['ngay_sinh'] ?? '')));

/**
 * Chuẩn hóa số điện thoại Việt Nam về dạng "0xxxxxxxxx".
 * Nhận: 0912345678, 091 234 5678, +84 912 345 678, 84912345678...
 * Trả về: '' nếu rỗng | chuỗi đã chuẩn hóa | null nếu không hợp lệ.
 */
function chuan_hoa_sdt(string $sdt): ?string
{
    $sdt = preg_replace('/[^0-9+]/', '', $sdt); // bỏ khoảng trắng, dấu chấm, gạch, ngoặc

    if ($sdt === '') {
        return ''; // không nhập — trường tùy chọn
    }
    if (preg_match('/^\+84(\d{8,10})$/', $sdt, $m)) {
        return '0' . $m[1]; // +84xxxxxxxxx -> 0xxxxxxxxx
    }
    if (preg_match('/^84(\d{8,10})$/', $sdt, $m)) {
        return '0' . $m[1]; // 84xxxxxxxxx (nhập thiếu +) -> 0xxxxxxxxx
    }
    if (preg_match('/^0\d{8,10}$/', $sdt)) {
        return $sdt; // đã ở dạng 0... (di động 10 số, cố định 9-11 số)
    }

    return null; // không đúng định dạng số điện thoại Việt Nam
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();

    try {
        // ----- Kiểm tra dữ liệu -----
        if ($ho_ten === '') {
            throw new RuntimeException('Vui lòng nhập họ tên.');
        }
        if (mb_strlen($ho_ten) > 100) {
            throw new RuntimeException('Họ tên không được vượt quá 100 ký tự.');
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Vui lòng nhập email hợp lệ.');
        }
        if (mb_strlen($email) > 150) {
            throw new RuntimeException('Email không được vượt quá 150 ký tự.');
        }

        // Email phải là duy nhất (không tính chính tài khoản đang sửa)
        $stmt_email = $conn->prepare(
            'SELECT COUNT(*) FROM nguoi_dung WHERE email = ? AND id <> ?'
        );
        $stmt_email->execute([$email, $id_nd]);
        if ((int) $stmt_email->fetchColumn() > 0) {
            throw new RuntimeException('Email này đã được tài khoản khác sử dụng.');
        }

        // Số điện thoại (tùy chọn) — chuẩn hóa về 0xxxxxxxxx
        $sdt_chuan = chuan_hoa_sdt($sdt);
        if ($sdt_chuan === null) {
            throw new RuntimeException(
                'Số điện thoại không hợp lệ. Ví dụ đúng: 0912345678 hoặc +84 912 345 678.'
            );
        }

        // Địa chỉ (tùy chọn)
        if (mb_strlen($dc) > 255) {
            throw new RuntimeException('Địa chỉ không được vượt quá 255 ký tự.');
        }

        // Ngày sinh (tùy chọn) — đúng định dạng, không ở tương lai, sau năm 1900
        if ($ns !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ns) || strtotime($ns) === false) {
                throw new RuntimeException('Ngày sinh không hợp lệ (định dạng YYYY-MM-DD).');
            }
            [$nam, $thang, $ngay] = array_map('intval', explode('-', $ns));
            if (!checkdate($thang, $ngay, $nam)) {
                throw new RuntimeException('Ngày sinh không tồn tại (kiểm tra lại ngày/tháng).');
            }
            if ($ns > date('Y-m-d')) {
                throw new RuntimeException('Ngày sinh không thể là ngày trong tương lai.');
            }
            if ($ns < '1900-01-01') {
                throw new RuntimeException('Ngày sinh phải sau ngày 01/01/1900.');
            }
        }

        // ----- Cập nhật CSDL -----
        if (!$co_cot_ho_so && ($sdt_chuan !== '' || $dc !== '' || $ns !== '')) {
            // CSDL thiếu cột hồ sơ (thiếu quyền ALTER) — chỉ lưu được tên/email
            throw new RuntimeException(
                'CSDL chưa có cột so_dien_thoai/dia_chi/ngay_sinh nên không lưu được '
                . 'các thông tin này. Vui lòng cấp quyền ALTER TABLE rồi tải lại trang.'
            );
        }

        try {
            if ($co_cot_ho_so) {
                $stmt_update = $conn->prepare(
                    'UPDATE nguoi_dung
                     SET ho_ten = ?, email = ?, so_dien_thoai = ?, dia_chi = ?, ngay_sinh = ?
                     WHERE id = ?'
                );
                $stmt_update->execute([
                    $ho_ten,
                    $email,
                    $sdt_chuan !== '' ? $sdt_chuan : null,
                    $dc !== '' ? $dc : null,
                    $ns !== '' ? $ns : null,
                    $id_nd,
                ]);
            } else {
                $stmt_update = $conn->prepare(
                    'UPDATE nguoi_dung SET ho_ten = ?, email = ? WHERE id = ?'
                );
                $stmt_update->execute([$ho_ten, $email, $id_nd]);
            }
        } catch (PDOException $e_pdo) {
            // Vi phạm UNIQUE(email) (mã 1062) — phòng hờ cho race condition
            if (($e_pdo->errorInfo[1] ?? 0) == 1062) {
                throw new RuntimeException('Email này đã được tài khoản khác sử dụng.');
            }
            throw $e_pdo;
        }

        // ----- Làm mới session để header/menu hiển thị đúng ngay -----
        try {
            $stmt_moi = $conn->prepare(
                'SELECT id, ho_ten, email, vai_tro, ngay_tao, so_dien_thoai, dia_chi, ngay_sinh
                 FROM nguoi_dung WHERE id = ? LIMIT 1'
            );
            $stmt_moi->execute([$id_nd]);
            $nd_moi = $stmt_moi->fetch();
        } catch (Throwable $e) {
            $stmt_moi = $conn->prepare(
                'SELECT id, ho_ten, email, vai_tro, ngay_tao
                 FROM nguoi_dung WHERE id = ? LIMIT 1'
            );
            $stmt_moi->execute([$id_nd]);
            $nd_moi = $stmt_moi->fetch();
        }

        if ($nd_moi) {
            unset($nd_moi['mat_khau']); // luôn không giữ mật khẩu trong session
            $_SESSION['nguoi_dung'] = $nd_moi;
        }

        // PRG: chuyển hướng để tránh gửi lại form khi refresh
        thong_bao('ok', 'Đã cập nhật thông tin tài khoản thành công.');
        header('Location: tai_khoan.php');
        exit;

    } catch (RuntimeException $e) {
        thong_bao('loi', $e->getMessage());
    } catch (Throwable $e) {
        error_log('Lỗi cập nhật tài khoản: ' . $e->getMessage());
        thong_bao('loi', 'Không thể cập nhật thông tin. Vui lòng thử lại.');
    }
}

// ===== Giá trị hiển thị =====
$ngay_sinh_db = $nd['ngay_sinh'] ?? null;
$sdt_db       = $nd['so_dien_thoai'] ?? null;
$dc_db        = $nd['dia_chi'] ?? null;

// Chữ cái đầu làm avatar (tối đa 2 chữ)
$chu_cai_dau = '';
foreach (preg_split('/\s+/', trim((string) ($nd['ho_ten'] ?? ''))) as $tu) {
    if ($tu === '') {
        continue;
    }
    $chu_cai_dau .= mb_strtoupper(mb_substr($tu, 0, 1, 'UTF-8'), 'UTF-8');
    if (mb_strlen($chu_cai_dau) >= 2) {
        break;
    }
}
if ($chu_cai_dau === '') {
    $chu_cai_dau = 'F';
}

$ten_vai_tro = ($nd['vai_tro'] ?? '') === 'admin' ? 'Quản trị viên' : 'Khách hàng';
$ngay_tham_gia = !empty($nd['ngay_tao'])
    ? date('d/m/Y', strtotime((string) $nd['ngay_tao']))
    : '';

// Giá trị ngày sinh đưa vào input type=date (chỉ nhận đúng YYYY-MM-DD)
$ns_input = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ns) ? $ns : '';

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<style>
/* =====================================================
   FASHION SHOP — GIAO DIỆN TÀI KHOẢN CỦA TÔI
   (bám sát phong cách trang đăng nhập: card trắng,
   viền --mau-vien, gradient thương hiệu)
   ===================================================== */
.tk-layout {
    display: grid;
    grid-template-columns: 320px 1fr;
    gap: 22px;
    max-width: 1060px;
    margin: 30px auto 50px;
    align-items: start;
}

/* ---------- Cột trái: thẻ danh thiếp ---------- */
.tk-card {
    background: var(--mau-trang, #fff);
    border: 1px solid var(--mau-vien, #e8e2dc);
    border-radius: 18px;
    box-shadow: 0 14px 40px rgba(41, 41, 41, 0.08);
    overflow: hidden;
}

.tk-dau {
    padding: 30px 26px 24px;
    text-align: center;
    background: linear-gradient(155deg, rgba(176, 106, 90, 0.10), rgba(122, 70, 57, 0.16));
    border-bottom: 1px solid var(--mau-vien, #e8e2dc);
}

.tk-avatar {
    width: 92px;
    height: 92px;
    margin: 0 auto 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: linear-gradient(135deg, #b06a5a, #7a4639);
    color: #fff;
    font-size: 30px;
    font-weight: 800;
    letter-spacing: 1px;
    box-shadow: 0 10px 24px rgba(122, 70, 57, 0.30);
    user-select: none;
}

.tk-dau h1 {
    margin: 0 0 4px;
    font-size: 21px;
    color: var(--mau-chu, #292929);
    word-break: break-word;
}

.tk-dau .tk-email {
    margin: 0;
    font-size: 13.5px;
    color: #777;
    word-break: break-all;
}

.tk-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 12px;
    padding: 5px 14px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
}
.tk-badge.khach {
    background: #f0e8e2;
    color: #7a4639;
}
.tk-badge.admin {
    background: linear-gradient(135deg, #b06a5a, #7a4639);
    color: #fff;
}

.tk-tham-gia {
    margin: 12px 0 0;
    font-size: 12.5px;
    color: #999;
}
.tk-tham-gia i { color: #b08b7e; margin-right: 5px; }

/* Liên kết nhanh */
.tk-lien-ket {
    padding: 16px;
    display: grid;
    gap: 10px;
    border-top: 1px solid var(--mau-vien, #e8e2dc);
}
.tk-lien-ket a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border: 1px solid var(--mau-vien, #e8e2dc);
    border-radius: 10px;
    background: #fff;
    font-size: 14px;
    font-weight: 600;
    color: var(--mau-chu, #292929);
    transition: border-color .15s, background .15s, transform .15s;
}
.tk-lien-ket a:hover {
    border-color: var(--mau-chinh, #a35d4e);
    background: #fdf8f5;
    transform: translateX(2px);
}
.tk-lien-ket a i {
    width: 20px;
    color: var(--mau-chinh, #a35d4e);
    text-align: center;
}

/* ---------- Cột phải ---------- */
.tk-phai { display: grid; gap: 22px; }

/* Dải thống kê */
.tk-thong-ke {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 14px;
}
.tk-thong-ke .tk-stat {
    background: var(--mau-trang, #fff);
    border: 1px solid var(--mau-vien, #e8e2dc);
    border-radius: 14px;
    padding: 16px 18px;
    box-shadow: 0 8px 24px rgba(41, 41, 41, 0.06);
}
.tk-stat .so {
    font-size: 22px;
    font-weight: 800;
    color: var(--mau-chinh, #a35d4e);
    line-height: 1.2;
}
.tk-stat .ten {
    margin-top: 2px;
    font-size: 12.5px;
    color: #888;
}

/* Khối thông tin cá nhân */
.tk-khoi { padding: 26px 28px; }
.tk-koi-tieu-de {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 0 6px;
    font-size: 18px;
    color: var(--mau-chu, #292929);
}
.tk-koi-tieu-de i { color: var(--mau-chinh, #a35d4e); }
.tk-koi-mo-ta {
    margin: 0 0 18px;
    font-size: 13.5px;
    color: #888;
}

.tk-thong-tin {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}
.tk-muc {
    display: flex;
    gap: 12px;
    padding: 13px 14px;
    border: 1px solid var(--mau-vien, #e8e2dc);
    border-radius: 12px;
    background: #fdfcfb;
    min-width: 0;
}
.tk-muc.dai { grid-column: 1 / -1; }
.tk-muc > i {
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: #f0e8e2;
    color: #7a4639;
    font-size: 15px;
}
.tk-muc .tk-gia-tri {
    min-width: 0;
}
.tk-muc .tk-nhan {
    font-size: 11.5px;
    text-transform: uppercase;
    letter-spacing: .6px;
    color: #a39b92;
    font-weight: 700;
}
.tk-muc .tk-noi-dung {
    font-size: 14.5px;
    font-weight: 600;
    color: var(--mau-chu, #292929);
    word-break: break-word;
}
.tk-muc .tk-noi-dung.trong {
    color: #b6b0a9;
    font-weight: 500;
    font-style: italic;
}

/* ---------- Biểu mẫu cập nhật ---------- */
.tk-form { display: grid; gap: 0; }
.tk-hang {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}
.tk-field { margin-bottom: 16px; min-width: 0; }
.tk-field label {
    display: block;
    margin: 0 0 7px;
    font-size: 13px;
    font-weight: 600;
    color: var(--mau-chu, #292929);
}
.tk-field label .bat-buoc { color: var(--mau-chinh, #a35d4e); }
.tk-field input,
.tk-field textarea {
    box-sizing: border-box;
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #d8d0ca;
    border-radius: 8px;
    background: #fff;
    font: inherit;
    font-size: 14px;
    color: var(--mau-chu, #292929);
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}
.tk-field input:focus,
.tk-field textarea:focus {
    border-color: var(--mau-chinh, #a35d4e);
    box-shadow: 0 0 0 3px rgba(163, 93, 78, 0.12);
}
.tk-field textarea { resize: vertical; min-height: 76px; }
.tk-field .goi-y {
    margin: 5px 0 0;
    font-size: 12px;
    color: #a39b92;
}

.tk-submit {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 13px 30px;
    border: none;
    border-radius: 8px;
    background: linear-gradient(135deg, #b06a5a, #7a4639);
    color: #fff;
    font-size: 15px;
    font-weight: 700;
    letter-spacing: .4px;
    cursor: pointer;
    box-shadow: 0 8px 18px rgba(122, 70, 57, 0.22);
    transition: transform .2s, box-shadow .2s;
}
.tk-submit:hover {
    transform: translateY(-1px);
    box-shadow: 0 11px 22px rgba(122, 70, 57, 0.30);
}

.tk-ghi-chu {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin: 14px 0 0;
    font-size: 12.5px;
    color: #999;
}
.tk-ghi-chu i { margin-top: 2px; color: #b08b7e; }

/* ---------- Responsive ---------- */
@media (max-width: 880px) {
    .tk-layout { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .tk-thong-tin { grid-template-columns: 1fr; }
    .tk-hang { grid-template-columns: 1fr; }
    .tk-thong-ke { grid-template-columns: repeat(3, 1fr); gap: 10px; }
    .tk-stat { padding: 12px 12px; }
    .tk-stat .so { font-size: 18px; }
    .tk-khoi { padding: 20px 18px; }
}
</style>

<section class="tk-layout">

    <!-- ===== CỘT TRÁI: DANH THIẸP TÀI KHOẢN ===== -->
    <div class="tk-card">
        <div class="tk-dau">
            <div class="tk-avatar"><?= e($chu_cai_dau) ?></div>
            <h1><?= e($nd['ho_ten']) ?></h1>
            <p class="tk-email"><?= e($nd['email']) ?></p>

            <span class="tk-badge <?= ($nd['vai_tro'] ?? '') === 'admin' ? 'admin' : 'khach' ?>">
                <i class="fa-solid <?= ($nd['vai_tro'] ?? '') === 'admin' ? 'fa-user-shield' : 'fa-user' ?>"></i>
                <?= e($ten_vai_tro) ?>
            </span>

            <?php if ($ngay_tham_gia !== ''): ?>
                <p class="tk-tham-gia">
                    <i class="fa-solid fa-calendar-check"></i>
                    Thành viên từ <?= e($ngay_tham_gia) ?>
                </p>
            <?php endif; ?>
        </div>

        <!-- Liên kết nhanh -->
        <div class="tk-lien-ket">
            <a href="<?= e($duong_dan_goc) ?>/don_hang.php">
                <i class="fa-solid fa-truck-fast"></i> Đơn hàng của tôi
            </a>
            <a href="<?= e($duong_dan_goc) ?>/gio_hang.php">
                <i class="fa-solid fa-cart-shopping"></i> Giỏ hàng
            </a>
            <?php if (la_admin()): ?>
                <a href="<?= e($duong_dan_goc) ?>/quan_tri/index.php">
                    <i class="fa-solid fa-gauge-high"></i> Trang quản trị
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== CỘT PHẢI ===== -->
    <div class="tk-phai">

        <!-- Thống kê -->
        <div class="tk-thong-ke">
            <div class="tk-stat">
                <div class="so"><?= (int) $tk['so_don'] ?></div>
                <div class="ten">Đơn hàng</div>
            </div>
            <div class="tk-stat">
                <div class="so"><?= (int) $tk['don_hoan_thanh'] ?></div>
                <div class="ten">Đơn hoàn thành</div>
            </div>
            <div class="tk-stat">
                <div class="so"><?= e(tien($tk['tong_tien'])) ?></div>
                <div class="ten">Tổng chi tiêu</div>
            </div>
        </div>

        <!-- Thông tin cá nhân -->
        <div class="tk-card tk-khoi">
            <h2 class="tk-koi-tieu-de">
                <i class="fa-solid fa-id-card"></i> Thông tin cá nhân
            </h2>
            <p class="tk-koi-mo-ta">Thông tin này được dùng để điền nhanh khi bạn đặt hàng.</p>

            <div class="tk-thong-tin">
                <div class="tk-muc dai">
                    <i class="fa-solid fa-envelope"></i>
                    <div class="tk-gia-tri">
                        <div class="tk-nhan">Email</div>
                        <div class="tk-noi-dung"><?= e($nd['email']) ?></div>
                    </div>
                </div>

                <div class="tk-muc">
                    <i class="fa-solid fa-phone"></i>
                    <div class="tk-gia-tri">
                        <div class="tk-nhan">Số điện thoại</div>
                        <div class="tk-noi-dung <?= $sdt_db ? '' : 'trong' ?>">
                            <?= $sdt_db ? e($sdt_db) : 'Chưa cập nhật' ?>
                        </div>
                    </div>
                </div>

                <div class="tk-muc">
                    <i class="fa-solid fa-cake-candles"></i>
                    <div class="tk-gia-tri">
                        <div class="tk-nhan">Ngày sinh</div>
                        <div class="tk-noi-dung <?= $ngay_sinh_db ? '' : 'trong' ?>">
                            <?= $ngay_sinh_db ? e(date('d/m/Y', strtotime((string) $ngay_sinh_db))) : 'Chưa cập nhật' ?>
                        </div>
                    </div>
                </div>

                <div class="tk-muc dai">
                    <i class="fa-solid fa-location-dot"></i>
                    <div class="tk-gia-tri">
                        <div class="tk-nhan">Địa chỉ</div>
                        <div class="tk-noi-dung <?= $dc_db ? '' : 'trong' ?>">
                            <?= $dc_db ? e($dc_db) : 'Chưa cập nhật' ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Form cập nhật hồ sơ -->
        <div class="tk-card tk-khoi">
            <h2 class="tk-koi-tieu-de">
                <i class="fa-solid fa-user-pen"></i> Cập nhật thông tin
            </h2>
            <p class="tk-koi-mo-ta">Sửa họ tên, email, số điện thoại, địa chỉ và ngày sinh của bạn.</p>

            <form class="tk-form" method="post" action="<?= e($duong_dan_goc) ?>/tai_khoan.php">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

                <div class="tk-field">
                    <label for="ho_ten">Họ tên <span class="bat-buoc">*</span></label>
                    <input id="ho_ten" type="text" name="ho_ten" maxlength="100" required
                           autocomplete="name" placeholder="Nguyễn Văn A"
                           value="<?= e($ho_ten) ?>">
                </div>

                <div class="tk-field">
                    <label for="email">Email <span class="bat-buoc">*</span></label>
                    <input id="email" type="email" name="email" maxlength="150" required
                           autocomplete="email" placeholder="ban@email.com"
                           value="<?= e($email) ?>">
                    <p class="goi-y">Email dùng để đăng nhập — phải là email duy nhất trong hệ thống.</p>
                </div>

                <div class="tk-hang">
                    <div class="tk-field">
                        <label for="so_dien_thoai">Số điện thoại</label>
                        <input id="so_dien_thoai" type="tel" name="so_dien_thoai" maxlength="20"
                               autocomplete="tel" placeholder="0912 345 678"
                               value="<?= e($sdt) ?>">
                        <p class="goi-y">Định dạng Việt Nam: 0912345678 hoặc +84 912 345 678.</p>
                    </div>

                    <div class="tk-field">
                        <label for="ngay_sinh">Ngày sinh</label>
                        <input id="ngay_sinh" type="date" name="ngay_sinh"
                               min="1900-01-01" max="<?= e(date('Y-m-d')) ?>"
                               value="<?= e($ns_input) ?>">
                    </div>
                </div>

                <div class="tk-field">
                    <label for="dia_chi">Địa chỉ</label>
                    <textarea id="dia_chi" name="dia_chi" maxlength="255"
                              autocomplete="street-address"
                              placeholder="Số nhà, đường, phường/xã, tỉnh/thành phố..."><?= e($dc) ?></textarea>
                </div>

                <button type="submit" class="tk-submit">
                    <i class="fa-solid fa-floppy-disk"></i> Lưu thông tin
                </button>

                <p class="tk-ghi-chu">
                    <i class="fa-solid fa-circle-info"></i>
                    Các trường không có dấu * là tùy chọn. Thông tin được lưu an toàn
                    và chỉ hiển thị cho chính bạn.
                </p>
            </form>
        </div>

    </div>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>