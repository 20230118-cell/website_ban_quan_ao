<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/cau_hinh/ket_noi.php';
require_once __DIR__ . '/cau_hinh/voucher.php';
require_once __DIR__ . '/cau_hinh/nang_cap_don_hang.php';

// Đảm bảo don_hang có đủ ENUM trạng thái + cột thanh toán (qr_het_han...)
don_hang_ensure();

// Dữ liệu 34 tỉnh/thành 2025 cho dropdown địa chỉ giao hàng
$ds_tinh_2025 = [];
if (is_file(__DIR__ . '/cau_hinh/dia_chi_2025.php')) {
    $ds_tinh_2025 = require __DIR__ . '/cau_hinh/dia_chi_2025.php';
}

yeu_cau_dang_nhap();

$tieu_de = 'Thanh toán';
$duong_dan_goc = '/website_ban_quan_ao';

// Thời gian tối đa để quét QR thanh toán (phút)
define('TT_QR_HAN_PHUT', 15);

$phuong_thuc_hop_le = ['COD', 'QR', 'MOMO', 'ZALOPAY'];

$ten_phuong_thuc = [
    'COD' => 'Thanh toán khi nhận hàng (COD)',
    'QR' => 'Chuyển khoản ngân hàng bằng mã QR',
    'MOMO' => 'Ví MoMo',
    'ZALOPAY' => 'Ví ZaloPay'
];

/*
|--------------------------------------------------------------------------
| CẤU HÌNH TÀI KHOẢN NHẬN TIỀN (chuyển khoản QR + MoMo)
| Chỉnh thông tin tại đây, không cần sửa phần code bên dưới.
|--------------------------------------------------------------------------
*/
$cfg_ngan_hang     = 'MB Bank';            // Tên ngân hàng hiển thị
$cfg_vietqr_ma     = 'MB';                 // Mã ngân hàng cho API VietQR (MB, VCB, TCB, BIDV, ...)
$cfg_so_tai_khoan  = '0971128774';         // Số tài khoản nhận
$cfg_chu_tai_khoan = 'NGUYỄN VĂN HOÀNG';   // Tên chủ tài khoản (VIẾT HOA KHÔNG DẤU cho QR)

$cfg_momo_sdt      = '0963436534';         // SĐT ví MoMo nhận tiền (rỗng = chưa cấu hình)
$cfg_momo_ten      = 'NGUYEN VAN HOANG';   // Tên chủ ví MoMo (không dấu)

$cfg_zalopay_sdt   = '0963436534';         // SĐT ví ZaloPay nhận tiền (rỗng = chưa cấu hình)
$cfg_zalopay_ten   = 'NGUYEN VAN HOANG';   // Tên chủ ví ZaloPay (không dấu)

// Nhãn trạng thái thanh toán hiển thị cho khách
$tt_tt_khach = [
    'cho_thanh_toan'  => ['Chờ thanh toán', 'ttt-cho'],
    'da_chuyen_khoan' => ['Đã gửi xác nhận thanh toán — chờ shop kiểm tra', 'ttt-doi'],
    'da_nhan_tien'    => ['Đã nhận tiền thành công', 'ttt-ok'],
    'da_thanh_toan'   => ['Đã thanh toán', 'ttt-ok'],
    'chua_thanh_toan' => ['Chưa thanh toán', 'ttt-loi'],
    'da_hoan_tien'    => ['Đã hoàn tiền', 'ttt-doi'],
];

// Trả JSON cho fetch (voucher / địa chỉ tự lưu)
function tra_json(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/*
|--------------------------------------------------------------------------
| TRƯỜNG HỢP ĐÃ TẠO ĐƠN: HƯỚNG DẪN THANH TOÁN + QUÉT QR
|--------------------------------------------------------------------------
*/
$don_hang_id = (int) ($_GET['don_hang_id'] ?? 0);

/*
 | Xử lý POST trên trang đơn đã tạo (trước khi render HTML):
 |   - tao_lai_qr              : cấp lại mã QR, gia hạn qr_het_han
 |   - xac_nhan_da_chuyen_khoan: khách bấm "Tôi đã chuyển khoản"
 */
if ($don_hang_id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();
    $hanh_dong_don = $_POST['hanh_dong'] ?? '';

    if ($hanh_dong_don === 'tao_lai_qr' || $hanh_dong_don === 'xac_nhan_da_chuyen_khoan') {
        $stmt = $conn->prepare(
            'SELECT id, trang_thai_thanh_toan, phuong_thuc_thanh_toan
             FROM don_hang
             WHERE id = ? AND nguoi_dung_id = ?
             LIMIT 1'
        );
        $stmt->execute([$don_hang_id, (int) $_SESSION['nguoi_dung']['id']]);
        $don_xl = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$don_xl) {
            thong_bao('loi', 'Không tìm thấy đơn hàng của bạn.');
            header('Location: ' . $duong_dan_goc . '/don_hang.php');
            exit;
        }

        $pt_hien = (string) ($don_xl['trang_thai_thanh_toan'] ?? 'cho_thanh_toan');

        if ($pt_hien === 'da_nhan_tien' || $pt_hien === 'da_thanh_toan') {
            thong_bao('ok', 'Đơn hàng này đã được nhận tiền thành công.');
        } elseif ($hanh_dong_don === 'tao_lai_qr') {
            if ($pt_hien !== 'cho_thanh_toan') {
                thong_bao('loi', 'Mã chỉ cấp lại khi đơn đang chờ thanh toán.');
            } else {
                try {
                    $conn->prepare(
                        'UPDATE don_hang
                         SET qr_het_han = DATE_ADD(NOW(), INTERVAL ' . TT_QR_HAN_PHUT . ' MINUTE)
                         WHERE id = ?'
                    )->execute([$don_hang_id]);
                    thong_bao(
                        'ok',
                        'Đã tạo mã QR mới. Bạn có ' . TT_QR_HAN_PHUT
                        . ' phút để quét và chuyển khoản.'
                    );
                } catch (Throwable $e) {
                    error_log('Tao lai QR loi: ' . $e->getMessage());
                    thong_bao('loi', 'Không tạo lại được mã QR. Vui lòng thử lại.');
                }
            }
        } elseif ($hanh_dong_don === 'xac_nhan_da_chuyen_khoan') {
            if ($pt_hien !== 'cho_thanh_toan') {
                thong_bao(
                    'ok',
                    'Bạn đã gửi xác nhận thanh toán trước đó. Vui lòng chờ shop kiểm tra.'
                );
            } else {
                $stmt_up = $conn->prepare(
                    "UPDATE don_hang
                     SET trang_thai_thanh_toan = 'da_chuyen_khoan'
                     WHERE id = ? AND trang_thai_thanh_toan = 'cho_thanh_toan'"
                );
                $stmt_up->execute([$don_hang_id]);

                if ($stmt_up->rowCount() === 1) {
                    thong_bao(
                        'ok',
                        '🎉 Thanh toán thành công! Chúng tôi đã nhận được xác nhận '
                        . 'chuyển khoản của bạn. Shop sẽ kiểm tra sao kê và xác nhận '
                        . 'đã nhận tiền trong thời gian sớm nhất.'
                    );
                } else {
                    thong_bao('loi', 'Không thể xác nhận. Vui lòng tải lại trang.');
                }
            }
        }

        header(
            'Location: ' . $duong_dan_goc
            . '/thanh_toan.php?don_hang_id=' . $don_hang_id
        );
        exit;
    }
}

if ($don_hang_id > 0) {
    $stmt = $conn->prepare(
        'SELECT id, nguoi_dung_id, ho_ten_nhan, tong_tien,
                phuong_thuc_thanh_toan, trang_thai_thanh_toan, qr_het_han
         FROM don_hang
         WHERE id = ? AND nguoi_dung_id = ?
         LIMIT 1'
    );

    $stmt->execute([
        $don_hang_id,
        (int) $_SESSION['nguoi_dung']['id']
    ]);

    $don = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$don) {
        thong_bao('loi', 'Không tìm thấy đơn hàng của bạn.');
        header('Location: ' . $duong_dan_goc . '/don_hang.php');
        exit;
    }

    // Giây còn lại của mã QR (null = CSDL chưa có qr_het_han → coi như còn hạn)
    $qr_con_giay = null;
    if (!empty($don['qr_het_han'])) {
        $qr_con_giay = max(
            0,
            strtotime((string) $don['qr_het_han']) - time()
        );
    }

    // Tra cứu trạng thái thanh toán dạng JSON cho JS tự cập nhật (polling).
    // SELECT phía trên đã lọc theo nguoi_dung_id nên chỉ chủ đơn mới đọc được.
    if (isset($_GET['kiem_tra_tt'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            ['ok' => true, 'trang_thai' => (string) $don['trang_thai_thanh_toan']],
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }

    require __DIR__ . '/giao_dien/dau_trang.php';
    ?>
    <style>
        .tt-page { max-width: 780px; margin: 28px auto; padding: 0 16px; color: #202638; }
        .tt-hero { background: linear-gradient(135deg, #171b35, #3547a5); color: #fff;
                   padding: 24px; border-radius: 18px; margin-bottom: 20px; }
        .tt-hero h1 { margin: 0 0 8px; }
        .tt-hero p { margin: 0; opacity: .85; }
        .tt-card { background: #fff; border: 1px solid #e7eaf2; border-radius: 16px;
                   padding: 22px; margin-bottom: 20px; box-shadow: 0 8px 24px #1720440b; }
        .tt-title { display: flex; gap: 10px; align-items: center; margin-top: 0; color: #222b4a; }
        .tt-icon { display: inline-flex; align-items: center; justify-content: center;
                   width: 38px; height: 38px; border-radius: 12px; background: #eef1ff;
                   font-size: 20px; flex-shrink: 0; }
        .tt-detail { padding: 11px; background: #f8f9fc; border-radius: 10px;
                     margin: 7px 0; overflow-wrap: anywhere; }
        .tt-info { display: flex; gap: 10px; padding: 13px; background: #f5f7ff;
                   border-radius: 11px; color: #4c5677; margin: 14px 0; }
        .tt-status { display: inline-block; border-radius: 999px; padding: 6px 14px;
                     font-weight: 700; }
        .ttt-cho  { background: #fff2d8; color: #855b08; }
        .ttt-doi  { background: #e7f0ff; color: #2b4ea2; }
        .ttt-ok   { background: #e3f7ec; color: #147a46; }
        .ttt-loi  { background: #ffe7e7; color: #a33333; }
        /* ===== CỔNG THANH TOÁN 2 CỘT (theo mẫu gateway MoMo/ZaloPay) ===== */
        .tt-gw-luoi { display: grid; grid-template-columns: 280px 1fr;
                      gap: 16px; align-items: stretch; }
        .tt-gw-trai { border: 1px solid #e7eaf2; border-radius: 14px;
                      padding: 18px 16px; background: #fbfcff; }
        .tt-gw-trai h3 { margin: 0 0 10px; font-size: 15px; color: #222b4a; }
        .tt-gw-ds { margin: 0; }
        .tt-gw-ds > div { padding: 8px 0; border-bottom: 1px dashed #e7eaf2; }
        .tt-gw-ds > div:last-child { border-bottom: 0; }
        .tt-gw-ds dt { font-size: 12px; color: #8a90a6; margin: 0 0 2px; font-weight: 600; }
        .tt-gw-ds dd { margin: 0; font-size: 14px; font-weight: 700;
                       color: #202638; overflow-wrap: anywhere; }
        .tt-gw-ds .tt-gw-tien dd { font-size: 22px; color: #d63e5b; font-weight: 800; }
        .tt-gw-phai { border-radius: 14px; padding: 20px 18px 22px;
                      color: #fff; text-align: center; }
        .tt-gw-phai h3 { margin: 0 0 10px; font-size: 16.5px; }
        .tt-gw-bank { background: linear-gradient(160deg, #2b4ea2, #141c4d); }
        .tt-gw-momo { background: linear-gradient(160deg, #cf0a7f, #8e0d63); }
        .tt-gw-zlp  { background: linear-gradient(160deg, #0168ff, #0040a0); }
        .tt-gw-cod  { background: linear-gradient(160deg, #1f8a70, #14523f); }
        .tt-gw-dem { display: flex; gap: 8px; justify-content: center; margin: 6px 0 4px;
                     flex-wrap: wrap; }
        .tt-gw-box { background: rgba(255,255,255,.16); border-radius: 10px;
                     padding: 7px 0; min-width: 58px; }
        .tt-gw-box b { display: block; font-size: 19px; font-variant-numeric: tabular-nums; }
        .tt-gw-box small { font-size: 10.5px; opacity: .9; }
        .tt-gw-qr { margin: 12px auto 6px; }
        .tt-gw-qr img { width: 236px; max-width: 100%; background: #fff; padding: 10px;
                        border-radius: 14px; display: block; margin: 0 auto; }
        .tt-gw-phai.het-han img { filter: grayscale(1); opacity: .35; }
        .tt-gw-phai .tt-qr-loi { position: static; margin: 10px auto 0; max-width: 420px;
                                 background: #fff; border: 1px solid #e7eaf2;
                                 border-radius: 12px; padding: 12px;
                                 font-weight: 700; color: #a33333; }
        .tt-gw-hang-khung { margin-top: 12px; text-align: left; }
        .tt-gw-hang { display: flex; justify-content: space-between; gap: 10px;
                      padding: 8px 12px; background: rgba(255,255,255,.13);
                      border-radius: 9px; margin: 6px 0; font-size: 13.5px;
                      overflow-wrap: anywhere; }
        .tt-gw-hang b { text-align: right; }
        .tt-gw-buoc { margin: 14px 0 4px; padding-left: 20px; text-align: left;
                      font-size: 13px; line-height: 1.85; opacity: .95; }
        .tt-gw-thanh-cong { background: #fff; border-radius: 14px;
                            padding: 26px 18px; color: #202638; }
        .tt-gw-check { width: 64px; height: 64px; border-radius: 50%;
                       background: #e3f7ec; color: #2eaf6c; font-size: 34px;
                       font-weight: 900; display: flex; align-items: center;
                       justify-content: center; margin: 0 auto 12px;
                       border: 3px solid #2eaf6c; }
        .tt-gw-thanh-cong h3 { margin: 0; font-size: 19px; color: #147a46; }
        .tt-gw-so-tien { font-size: 26px; font-weight: 900; color: #d63e5b; margin: 8px 0; }
        .tt-gw-thanh-cong p { font-size: 13.5px; color: #5a627a; margin: 8px 0 0; }
        .tt-gw-quay-ve { display: inline-block; margin-top: 10px; color: #4b5fd0;
                         font-weight: 700; text-decoration: none; }
        .tt-gw-quay-ve:hover { text-decoration: underline; }
        .tt-gw-chua-cau-hinh { background: #fff; border-radius: 14px; padding: 22px 16px;
                               color: #394158; font-size: 14px; }
        .tt-gw-live { margin-top: 12px; font-size: 12.5px; opacity: .9;
                      background: rgba(255,255,255,.12); border-radius: 9px;
                      padding: 8px 12px; }
        .tt-nut-hang { display: flex; gap: 10px; flex-wrap: wrap; justify-content: center; margin-top: 14px; }
        .tt-btn-xac-nhan { border: 0; border-radius: 11px; padding: 13px 22px;
                           background: linear-gradient(135deg, #1f8a70, #2e7d5b);
                           color: #fff; font-size: 15px; font-weight: 700;
                           cursor: pointer; transition: .2s; }
        .tt-btn-xac-nhan:hover { opacity: .92; transform: translateY(-1px); }
        .tt-btn-moi { border: 1px solid #d9deea; border-radius: 11px; padding: 12px 20px;
                      background: #fff; color: #394158; font-weight: 700;
                      cursor: pointer; transition: .2s; display: none; }
        .tt-btn-moi:hover { background: #f4f6fb; }
        .tt-thanh-cong { display: none; margin-top: 14px; padding: 14px;
                         background: #e3f7ec; border: 1px solid #b7e5cb;
                         border-radius: 12px; color: #147a46; font-weight: 700; }
        .tt-back { display: inline-block; margin-top: 14px; color: #4b5fd0;
                   text-decoration: none; font-weight: 600; }
        .tt-back:hover { text-decoration: underline; }
        .tt-che-khac { margin-top: 10px; font-size: 13px; color: #737b91; }
        @media (max-width: 640px) { .tt-card { padding: 16px; } .tt-hero { padding: 18px; } }
    </style>

    <div class="tt-page">
        <div class="tt-hero">
            <h1>🧾 Đơn hàng #<?= (int) $don['id'] ?></h1>
            <p>✨ Cảm ơn bạn đã mua sắm tại FASHION SHOP!</p>
        </div>

        <section class="tt-card tt-gw">
        <?php
        /* ===== CẤU HÌNH HIỂN THỊ CỔNG THANH TOÁN THEO PHƯƠNG THỨC ===== */
        $pt_dh = (string) $don['phuong_thuc_thanh_toan'];
        $so_tien_dh = (int) round((float) $don['tong_tien']);
        $noi_dung_ck = 'FASHIONSHOP DH' . (int) $don['id'];
        $cho_thanh_toan = $don['trang_thai_thanh_toan'] === 'cho_thanh_toan';

        $gw_qr = '';
        $gw_hang = [];
        $gw_buoc = [];

        if ($pt_dh === 'QR') {
            // Chuyển khoản ngân hàng: QR chuẩn VietQR, quét tự điền số tiền + nội dung
            $gw_qr = 'https://img.vietqr.io/image/'
                . $cfg_vietqr_ma . '-' . $cfg_so_tai_khoan . '-compact2.png'
                . '?amount=' . $so_tien_dh
                . '&addInfo=' . rawurlencode($noi_dung_ck)
                . '&accountName=' . rawurlencode($cfg_chu_tai_khoan);
            $gw_lop = 'tt-gw-bank';
            $gw_tieu_de = '🏦 Quét mã QR để chuyển khoản';
            $gw_mo_ta = 'Thanh toán qua chuyển khoản ngân hàng';
            $gw_nut = '✅ Tôi đã chuyển khoản thành công';
            $gw_hang = [
                ['🏦', 'Ngân hàng', $cfg_ngan_hang],
                ['💳', 'Số tài khoản', $cfg_so_tai_khoan],
                ['👤', 'Chủ tài khoản', $cfg_chu_tai_khoan],
                ['💰', 'Số tiền', tien($so_tien_dh)],
                ['📝', 'Nội dung chuyển khoản', $noi_dung_ck],
            ];
            $gw_buoc = [
                'Mở app ngân hàng → chọn <b>Quét QR</b> (hoặc camera thường).',
                'Quét mã bên phải — số tiền và nội dung được điền sẵn.',
                'Chuyển khoản thành công thì bấm nút <b>"' . $gw_nut . '"</b>.',
            ];
        } elseif ($pt_dh === 'MOMO' && $cfg_momo_sdt !== '') {
            // QR MoMo nhận tiền qua số điện thoại: quét bằng app MoMo sẽ mở
            // giao dịch chuyển tới đúng số trên. Số tiền khách tự nhập (định dạng
            // công khai của MoMo không nhúng được số tiền vào mã).
            $momo_payload = '2|1|13|03|' . $cfg_momo_sdt . '|' . $cfg_momo_ten
                . '|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0|0';
            $gw_qr = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300'
                . '&margin=8&data=' . rawurlencode($momo_payload);
            $gw_lop = 'tt-gw-momo';
            $gw_tieu_de = '🩷 Quét mã QR để thanh toán MoMo';
            $gw_mo_ta = 'Thanh toán qua Ví MoMo';
            $gw_nut = '✅ Tôi đã thanh toán qua MoMo';
            $gw_hang = [
                ['📱', 'Số MoMo nhận tiền', $cfg_momo_sdt],
                ['👤', 'Chủ ví', $cfg_momo_ten],
                ['💰', 'Số tiền cần chuyển', tien($so_tien_dh)],
                ['📝', 'Nội dung (ghi chú)', $noi_dung_ck],
            ];
            $gw_buoc = [
                'Mở app <b>MoMo</b> → chọn <b>Quét mã QR</b>, quét mã bên phải.',
                'Hoặc chọn <b>Chuyển tiền</b> tới số <b>' . e($cfg_momo_sdt) . '</b>.',
                'Nhập <b>đúng</b> số tiền ' . tien($so_tien_dh)
                    . ' và nội dung <b>' . $noi_dung_ck . '</b>.',
                'Xong thì bấm nút <b>"' . $gw_nut . '"</b> để shop đối chiếu.',
            ];
        } elseif ($pt_dh === 'ZALOPAY' && $cfg_zalopay_sdt !== '') {
            // ZaloPay cá nhân chưa có định dạng QR công khai: mã QR chứa thông tin
            // đối chiếu, khách chuyển tiền theo hướng dẫn từng bước.
            $zlp_payload = 'ZALOPAY|' . $cfg_zalopay_sdt . '|DH' . (int) $don['id']
                . '|' . $so_tien_dh . 'VND';
            $gw_qr = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300'
                . '&margin=8&data=' . rawurlencode($zlp_payload);
            $gw_lop = 'tt-gw-zlp';
            $gw_tieu_de = '💙 Chuyển tiền tới Ví ZaloPay';
            $gw_mo_ta = 'Thanh toán qua Ví ZaloPay';
            $gw_nut = '✅ Tôi đã thanh toán qua ZaloPay';
            $gw_hang = [
                ['📱', 'Số ZaloPay nhận tiền', $cfg_zalopay_sdt],
                ['👤', 'Chủ ví', $cfg_zalopay_ten],
                ['💰', 'Số tiền cần chuyển', tien($so_tien_dh)],
                ['📝', 'Nội dung (ghi chú)', $noi_dung_ck],
            ];
            $gw_buoc = [
                'Mở app <b>ZaloPay</b> → chọn <b>Chuyển tiền</b>.',
                'Chọn <b>đến số điện thoại</b> và nhập số <b>' . e($cfg_zalopay_sdt) . '</b>.',
                'Nhập <b>đúng</b> số tiền ' . tien($so_tien_dh)
                    . ' và nội dung <b>' . $noi_dung_ck . '</b>.',
                'Xong thì bấm nút <b>"' . $gw_nut . '"</b> để shop đối chiếu.',
            ];
        } elseif ($pt_dh === 'MOMO' || $pt_dh === 'ZALOPAY') {
            $gw_lop = 'tt-gw-cod';
            $gw_tieu_de = '🩷 ' . ($pt_dh === 'MOMO' ? 'MoMo' : 'ZaloPay');
            $gw_mo_ta = 'Thanh toán qua ví điện tử';
            $gw_nut = '';
            $gw_qr = '';
        } else { /* COD */
            $gw_lop = 'tt-gw-cod';
            $gw_tieu_de = '🚚 Thanh toán khi nhận hàng';
            $gw_mo_ta = 'Thanh toán khi nhận hàng (COD)';
            $gw_nut = '';
            $gw_qr = '';
        }

        [$tt_lbl, $tt_cls] = $tt_tt_khach[$don['trang_thai_thanh_toan']]
            ?? [(string) $don['trang_thai_thanh_toan'], 'ttt-cho'];
        ?>

        <div class="tt-gw-luoi">
            <!-- CỘT TRÁI: thông tin đơn hàng (như trang gateway MoMo) -->
            <aside class="tt-gw-trai">
                <h3>🧾 Thông tin đơn hàng</h3>
                <dl class="tt-gw-ds">
                    <div>
                        <dt>Nhà cung cấp</dt>
                        <dd>🛍️ FASHION SHOP</dd>
                    </div>
                    <div>
                        <dt>Mã đơn hàng</dt>
                        <dd>#<?= (int) $don['id'] ?></dd>
                    </div>
                    <div>
                        <dt>Phương thức</dt>
                        <dd><?= e($ten_phuong_thuc[$pt_dh] ?? $pt_dh) ?></dd>
                    </div>
                    <div>
                        <dt>Mô tả</dt>
                        <dd><?= e($gw_mo_ta) ?></dd>
                    </div>
                    <div class="tt-gw-tien">
                        <dt>Số tiền</dt>
                        <dd><?= tien((float) $don['tong_tien']) ?></dd>
                    </div>
                    <div>
                        <dt>Trạng thái thanh toán</dt>
                        <dd><span class="tt-status <?= e($tt_cls) ?>"><?= e($tt_lbl) ?></span></dd>
                    </div>
                </dl>
            </aside>

            <!-- CỘT PHẢI: QR + hướng dẫn / thông báo -->
            <div class="tt-gw-phai <?= e($gw_lop) ?>" id="tt-khoi-qr">
                <?php if ($gw_qr !== '' && $cho_thanh_toan): ?>
                    <h3><?= e($gw_tieu_de) ?></h3>

                    <div class="tt-gw-dem" id="tt-dem-nguoc" aria-label="Thời gian còn lại của mã QR">
                        <span class="tt-gw-box"><b id="tt-dem-gio">--</b><small>Giờ</small></span>
                        <span class="tt-gw-box"><b id="tt-dem-phut">--</b><small>Phút</small></span>
                        <span class="tt-gw-box"><b id="tt-dem-giay">--</b><small>Giây</small></span>
                    </div>

                    <div class="tt-gw-qr">
                        <img src="<?= e($gw_qr) ?>" alt="Mã QR thanh toán đơn hàng <?= (int) $don['id'] ?>">
                    </div>

                    <div class="tt-qr-loi" id="tt-bang-het-han">
                        ⛔ Mã QR đã hết hạn — bấm "Tạo mã mới" để tiếp tục thanh toán.
                    </div>

                    <div class="tt-gw-hang-khung">
                        <?php foreach ($gw_hang as [$ic, $lb, $gt]): ?>
                            <div class="tt-gw-hang">
                                <span><?= $ic ?> <?= e($lb) ?>:</span>
                                <b><?= e((string) $gt) ?></b>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <ol class="tt-gw-buoc">
                        <?php foreach ($gw_buoc as $b): ?><li><?= $b ?></li><?php endforeach; ?>
                    </ol>

                    <form method="post" action="<?= e($duong_dan_goc) ?>/thanh_toan.php?don_hang_id=<?= (int) $don['id'] ?>">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="hanh_dong" value="xac_nhan_da_chuyen_khoan">
                        <div class="tt-nut-hang">
                            <button type="submit" class="tt-btn-xac-nhan" id="tt-btn-da-ck">
                                <?= e($gw_nut) ?>
                            </button>
                            <button type="submit" name="hanh_dong" value="tao_lai_qr"
                                    class="tt-btn-moi" id="tt-btn-tao-moi">
                                🔄 Tạo mã mới
                            </button>
                        </div>
                    </form>
                    <div class="tt-gw-live">
                        🔄 Trang tự động cập nhật khi shop xác nhận đã nhận tiền —
                        bạn không cần bấm hay tải lại trang.
                    </div>
                <?php elseif ($gw_qr !== ''): ?>
                    <!-- Đã gửi xác nhận: thẻ thành công như trang gateway -->
                    <div class="tt-gw-thanh-cong">
                        <div class="tt-gw-check">✓</div>
                        <h3>Thanh toán thành công</h3>
                        <div class="tt-gw-so-tien"><?= tien((float) $don['tong_tien']) ?></div>
                        <p>🔔 Đã gửi xác nhận thanh toán tới shop. Chúng tôi sẽ kiểm tra
                           sao kê và xác nhận đã nhận tiền trong thời gian sớm nhất.</p>
                        <a class="tt-gw-quay-ve" href="<?= e($duong_dan_goc) ?>/don_hang.php">Quay về đơn hàng của tôi →</a>
                    </div>
                <?php elseif ($pt_dh === 'COD'): ?>
                    <div class="tt-gw-chua-cau-hinh">
                        🚚 Bạn sẽ thanh toán cho nhân viên giao hàng khi nhận được sản phẩm.
                        Sau khi giao hàng thành công, shop sẽ xác nhận đã thu tiền.
                    </div>
                <?php else: ?>
                    <div class="tt-gw-chua-cau-hinh">
                        ℹ️ Chưa cấu hình số ví nhận tiền cho phương thức này
                        (biến $cfg_momo_sdt / $cfg_zalopay_sdt trong thanh_toan.php).
                        Vui lòng liên hệ shop để thanh toán.
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <p>
            <a class="tt-back" href="<?= e($duong_dan_goc) ?>/don_hang.php">
                📦 Xem đơn hàng của tôi
            </a>
        </p>
    </section>
    </div>

    <script>
    /* ===== ĐẾM NGƯỢC THỜI HẠN QUÉT QR (hộp Giờ/Phút/Giây như gateway) ===== */
    (function () {
        var khoi = document.getElementById('tt-khoi-qr');
        var el_gio = document.getElementById('tt-dem-gio');
        var el_phut = document.getElementById('tt-dem-phut');
        var el_giay = document.getElementById('tt-dem-giay');
        if (!khoi || !el_gio || !el_phut || !el_giay) return;

        // Số giây còn lại do PHP tính (qr_het_han - hiện tại)
        var con = <?= max(0, (int) ($qr_con_giay ?? (TT_QR_HAN_PHUT * 60))) ?>;
        var bang_het_han = document.getElementById('tt-bang-het-han');
        var btn_moi = document.getElementById('tt-btn-tao-moi');
        var btn_ck = document.getElementById('tt-btn-da-ck');

        function hai_so(n) { return (n < 10 ? '0' : '') + n; }

        function cap_nhat() {
            if (con <= 0) {
                el_gio.textContent = '00';
                el_phut.textContent = '00';
                el_giay.textContent = '00';
                khoi.classList.add('het-han');
                if (bang_het_han) bang_het_han.style.display = 'block';
                if (btn_moi) btn_moi.style.display = 'inline-block';
                if (btn_ck) btn_ck.style.display = 'none';
                return;
            }
            el_gio.textContent = hai_so(Math.floor(con / 3600));
            el_phut.textContent = hai_so(Math.floor((con % 3600) / 60));
            el_giay.textContent = hai_so(con % 60);
            con--;
            setTimeout(cap_nhat, 1000);
        }

        cap_nhat();

        /* ===== TỰ ĐỘNG CẬP NHẬT: hỏi lại trạng thái mỗi 5 giây =====
           Khi shop bấm "Xác nhận đã nhận tiền" ở trang quản trị (hoặc đơn được
           cập nhật từ nơi khác), trang tự chuyển sang thẻ thành công —
           khách quét xong không cần bấm "Tôi đã chuyển khoản" hay tải lại. */
        var trang_thai_hien = '<?= e((string) $don['trang_thai_thanh_toan']) ?>';
        if (trang_thai_hien === 'cho_thanh_toan') {
            setInterval(async function () {
                try {
                    var res = await fetch(
                        '<?= e($duong_dan_goc) ?>/thanh_toan.php?don_hang_id=<?= (int) $don['id'] ?>&kiem_tra_tt=1'
                    );
                    var d = await res.json();
                    if (d.ok && d.trang_thai && d.trang_thai !== 'cho_thanh_toan') {
                        location.reload(); // trạng thái đã đổi → nạp lại trang, hiện thẻ thành công
                    }
                } catch (err) { /* mất mạng tạm thời: lần quét sau sẽ thử lại */ }
            }, 5000);
        }
    })();
    </script>

    <?php
    require __DIR__ . '/giao_dien/chan_trang.php';
    exit;
}

/*
|--------------------------------------------------------------------------
| LẤY GIỎ HÀNG
|--------------------------------------------------------------------------
*/
$gio = $_SESSION['gio_hang'] ?? [];

if (!is_array($gio) || empty($gio)) {
    thong_bao('loi', 'Giỏ hàng đang trống. Vui lòng chọn sản phẩm trước.');
    header('Location: ' . $duong_dan_goc . '/gio_hang.php');
    exit;
}

$gio_hop_le = [];

foreach ($gio as $bt_id => $qty) {
    $bt_id = (int) $bt_id;
    $qty = (int) $qty;

    if ($bt_id > 0 && $qty > 0) {
        $gio_hop_le[$bt_id] = min(99, $qty);
    }
}

$_SESSION['gio_hang'] = $gio_hop_le;
$gio = $gio_hop_le;

if (empty($gio)) {
    thong_bao('loi', 'Giỏ hàng không có sản phẩm hợp lệ.');
    header('Location: ' . $duong_dan_goc . '/gio_hang.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| LẤY BIẾN THỂ SẢN PHẨM VÀ TÍNH TỔNG
|--------------------------------------------------------------------------
*/
$ids = array_keys($gio);
$marks = implode(',', array_fill(0, count($ids), '?'));

$stmt = $conn->prepare(
    "SELECT bt.id AS bien_the_id, bt.so_luong AS ton_kho,
            sp.id AS san_pham_id, sp.ten_san_pham, sp.gia, sp.anh,
            kt.ten AS ten_kich_thuoc, ms.ten AS ten_mau_sac, ms.ma_mau
     FROM san_pham_bien_the bt
     JOIN san_pham sp ON sp.id = bt.san_pham_id
     LEFT JOIN kich_thuoc kt ON kt.id = bt.kich_thuoc_id
     LEFT JOIN mau_sac    ms ON ms.id = bt.mau_sac_id
     WHERE bt.id IN ($marks)"
);
$stmt->execute($ids);

$bien_the_theo_id = [];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $sp) {
    $bien_the_theo_id[(int) $sp['bien_the_id']] = $sp;
}

$items = [];
$tong = 0;

foreach ($gio as $bt_id => $qty) {
    if (!isset($bien_the_theo_id[$bt_id])) {
        unset($_SESSION['gio_hang'][$bt_id]);
        continue;
    }

    $sp = $bien_the_theo_id[$bt_id];
    $ton_kho = (int) $sp['ton_kho'];

    if ($ton_kho <= 0) {
        unset($_SESSION['gio_hang'][$bt_id]);
        continue;
    }

    $qty = min((int) $qty, $ton_kho);
    $_SESSION['gio_hang'][$bt_id] = $qty;

    $sp['so_luong_gio'] = $qty;
    $sp['thanh_tien'] = (float) $sp['gia'] * $qty;

    $tong += $sp['thanh_tien'];
    $items[] = $sp;
}

$gio = $_SESSION['gio_hang'];

if (empty($items)) {
    thong_bao('loi', 'Các sản phẩm trong giỏ đã hết hàng hoặc không còn tồn tại.');
    header('Location: ' . $duong_dan_goc . '/gio_hang.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| VOUCHER: danh sách + đánh dấu mã nào PHÙ HỢP với số tiền giỏ hiện tại
|--------------------------------------------------------------------------
*/
voucher_ensure();

$voucher_ds_tt = voucher_danh_sach_hien_thi();

// Đánh giá từng voucher: dùng được cho đơn $tong không, giảm được bao nhiêu
foreach ($voucher_ds_tt as $i => $vc) {
    $loi_vc = voucher_kiem_tra($vc, $tong); // '' = phù hợp

    $voucher_ds_tt[$i]['phu_hop'] = ($loi_vc === '');
    $voucher_ds_tt[$i]['ly_do']   = $loi_vc;

    // Xem trước số tiền giảm nếu áp dụng (đi kèm phi ship cơ bản hiện tại)
    if ($vc['loai'] === 'giam_gia') {
        [, $giam_xem,] = voucher_tinh_tien($tong, $vc, null);
        $voucher_ds_tt[$i]['giam_xem'] = $giam_xem;
    } else {
        [$phi_xem, ,] = voucher_tinh_tien($tong, null, $vc);
        $phi_co_ban = voucher_phi_van_chuyen_co_ban($tong);
        $voucher_ds_tt[$i]['giam_xem'] = max(0, $phi_co_ban - $phi_xem);
    }
}

$voucher_gg_ds = array_values(array_filter($voucher_ds_tt, fn($v) => $v['loai'] === 'giam_gia'));
$voucher_vc_ds = array_values(array_filter($voucher_ds_tt, fn($v) => $v['loai'] === 'van_chuyen'));

$chon_gg = strtoupper(trim($_SESSION['voucher_gg'] ?? ''));
$chon_vc = strtoupper(trim($_SESSION['voucher_vc'] ?? ''));

$vc_gg_hien = null;
$vc_vc_hien = null;

if ($chon_gg !== '') {
    $tam = voucher_lay_theo_ma($chon_gg);
    if ($tam && $tam['loai'] === 'giam_gia' && voucher_kiem_tra($tam, $tong) === '') {
        $vc_gg_hien = $tam;
    }
}

if ($chon_vc !== '') {
    $tam = voucher_lay_theo_ma($chon_vc);
    if ($tam && $tam['loai'] === 'van_chuyen' && voucher_kiem_tra($tam, $tong) === '') {
        $vc_vc_hien = $tam;
    }
}

[$phi_vc_hien, $giam_hien, $tong_cuoi_hien] = voucher_tinh_tien($tong, $vc_gg_hien, $vc_vc_hien);

/*
|--------------------------------------------------------------------------
| POST — 3 luồng: JSON (voucher/địa chỉ qua fetch) + TẠO ĐƠN
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();

    $hanh_dong = $_POST['hanh_dong'] ?? 'tao_don';
    $tra_json  = ($_POST['tra_json'] ?? '') === '1';

    /*
     | ÁP DỤNG VOUCHER — gọi tự động khi khách chạm vào chip mã.
     | Đặt/tiện session rồi trả về số tiền mới (không cần bấm button,
     | trang không tải lại nên địa chỉ đã chọn không bị mất).
     */
    if ($hanh_dong === 'ap_voucher') {
        $ma_gg = strtoupper(trim($_POST['voucher_gg'] ?? ''));
        $ma_vc = strtoupper(trim($_POST['voucher_vc'] ?? ''));

        if ($ma_gg === '' && $ma_vc === '') {
            // Gửi cả hai rỗng = bỏ voucher đã chọn
            unset($_SESSION['voucher_gg'], $_SESSION['voucher_vc']);
            if ($tra_json) {
                tra_json([
                    'ok' => true, 'bo_chon' => true,
                    'phi_vc' => voucher_phi_van_chuyen_co_ban($tong),
                    'giam' => 0, 'tong_cuoi' => $tong,
                    'gg_ma' => '', 'vc_ma' => '',
                    'msg' => 'Đã bỏ mã giảm giá / mã vận chuyển.',
                ]);
            }
            thong_bao('ok', 'Đã bỏ voucher đã chọn.');
            header('Location: ' . $duong_dan_goc . '/thanh_toan.php');
            exit;
        }

        $loi_v = [];
        $_SESSION['voucher_gg'] = null;
        $_SESSION['voucher_vc'] = null;

        if ($ma_gg !== '') {
            $vc = voucher_lay_theo_ma($ma_gg);
            if (!$vc || $vc['loai'] !== 'giam_gia') {
                $loi_v[] = 'Không tìm thấy mã giảm giá "' . $ma_gg . '".';
            } elseif (($l = voucher_kiem_tra($vc, $tong)) !== '') {
                $loi_v[] = $l;
            } else {
                $_SESSION['voucher_gg'] = $vc['ma'];
            }
        }

        if ($ma_vc !== '') {
            $vc = voucher_lay_theo_ma($ma_vc);
            if (!$vc || $vc['loai'] !== 'van_chuyen') {
                $loi_v[] = 'Không tìm thấy mã vận chuyển "' . $ma_vc . '".';
            } elseif (($l = voucher_kiem_tra($vc, $tong)) !== '') {
                $loi_v[] = $l;
            } else {
                $_SESSION['voucher_vc'] = $vc['ma'];
            }
        }

        [$phi_vc_moi, $giam_moi, $tong_moi] = voucher_tinh_tien(
            $tong,
            $_SESSION['voucher_gg'] !== null ? voucher_lay_theo_ma((string) $_SESSION['voucher_gg']) : null,
            $_SESSION['voucher_vc'] !== null ? voucher_lay_theo_ma((string) $_SESSION['voucher_vc']) : null
        );

        if ($tra_json) {
            tra_json([
                'ok' => empty($loi_v),
                'loi' => $loi_v,
                'phi_vc' => $phi_vc_moi,
                'giam' => $giam_moi,
                'tong_cuoi' => $tong_moi,
                'gg_ma' => $_SESSION['voucher_gg'] ?? '',
                'vc_ma' => $_SESSION['voucher_vc'] ?? '',
                'msg' => empty($loi_v)
                    ? 'Đã áp dụng mã: tổng tiền đã cập nhật.'
                    : implode(' ', $loi_v),
            ]);
        }

        thong_bao(empty($loi_v) ? 'ok' : 'loi', implode(' ', $loi_v) ?: 'Đã áp dụng voucher.');
        header('Location: ' . $duong_dan_goc . '/thanh_toan.php');
        exit;
    }

    /*
     | LƯU ĐỊA CHỈ — fetch tự động khi khách chọn tỉnh/xã, nhập số nhà.
     | Lưu session để quay lại/refresh trang lựa chọn không bị mất.
     */
    if ($hanh_dong === 'luu_dia_chi') {
        $_SESSION['tt_dia_chi'] = [
            'tinh_id' => trim((string) ($_POST['tinh_id'] ?? '')),
            'xa'      => trim((string) ($_POST['xa'] ?? '')),
            'thon'    => mb_substr(trim((string) ($_POST['thon'] ?? '')), 0, 120),
            'mota'    => mb_substr(trim((string) ($_POST['mota'] ?? '')), 0, 200),
        ];

        if ($tra_json) {
            tra_json(['ok' => true, 'msg' => 'Đã lưu nháp địa chỉ.']);
        }
        header('Location: ' . $duong_dan_goc . '/thanh_toan.php');
        exit;
    }

    /*
     | TẠO ĐƠN HÀNG
     */
    $ten = trim($_POST['ho_ten'] ?? '');
    $sdt = trim($_POST['so_dien_thoai'] ?? '');
    $diachi = trim($_POST['dia_chi'] ?? '');
    $phuong_thuc = strtoupper(trim($_POST['phuong_thuc_thanh_toan'] ?? ''));

    // Link Google Maps của địa chỉ giao hàng (do JS tạo, chỉ nhận link hợp lệ)
    $link_google_map = trim($_POST['link_google_map'] ?? '');
    if (
        $link_google_map !== '' &&
        (
            !str_starts_with($link_google_map, 'https://www.google.com/maps') ||
            mb_strlen($link_google_map) > 600
        )
    ) {
        $link_google_map = ''; // link lạ → bỏ qua, không lưu
    }

    if ($ten === '' || $sdt === '' || $diachi === '') {
        thong_bao('loi', 'Vui lòng nhập đầy đủ thông tin nhận hàng.');
    } elseif (
        mb_strlen($ten) > 150 ||
        mb_strlen($sdt) > 20 ||
        mb_strlen($diachi) > 500
    ) {
        thong_bao('loi', 'Thông tin nhập quá dài. Vui lòng kiểm tra lại.');
    } elseif (!preg_match('/^[0-9+\s().-]{8,20}$/', $sdt)) {
        thong_bao('loi', 'Số điện thoại không hợp lệ.');
    } elseif (!in_array($phuong_thuc, $phuong_thuc_hop_le, true)) {
        thong_bao('loi', 'Vui lòng chọn phương thức thanh toán hợp lệ.');
    } else {
        try {
            $conn->beginTransaction();

            $tong_don_hang = 0;
            $checked = [];

            // Kiểm tra lại giá và tồn kho biến thể trong transaction (FOR UPDATE).
            $stmt = $conn->prepare(
                'SELECT bt.id AS bien_the_id, bt.so_luong, bt.san_pham_id,
                        sp.ten_san_pham, sp.gia,
                        kt.ten AS ten_kich_thuoc, ms.ten AS ten_mau_sac
                 FROM san_pham_bien_the bt
                 JOIN san_pham sp ON sp.id = bt.san_pham_id
                 LEFT JOIN kich_thuoc kt ON kt.id = bt.kich_thuoc_id
                 LEFT JOIN mau_sac    ms ON ms.id = bt.mau_sac_id
                 WHERE bt.id = ?
                 FOR UPDATE'
            );

            foreach ($gio as $bt_id => $qty) {
                $stmt->execute([(int) $bt_id]);
                $sp = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$sp) {
                    throw new RuntimeException(
                        'Một sản phẩm trong giỏ không còn tồn tại.'
                    );
                }

                if ((int) $sp['so_luong'] <= 0) {
                    throw new RuntimeException(
                        'Sản phẩm "' . $sp['ten_san_pham'] . '" đã hết hàng.'
                    );
                }

                if ((int) $sp['so_luong'] < (int) $qty) {
                    throw new RuntimeException(
                        'Sản phẩm "' . $sp['ten_san_pham']
                        . '" không đủ số lượng. Vui lòng quay lại giỏ hàng.'
                    );
                }

                $checked[] = [
                    'sp' => $sp,
                    'qty' => (int) $qty
                ];

                $tong_don_hang += (float) $sp['gia'] * (int) $qty;
            }

            if (empty($checked)) {
                throw new RuntimeException('Giỏ hàng không có sản phẩm hợp lệ.');
            }

            /*
             | VOUCHER ĐÃ CHỌN: xác thực lại theo tổng tiền thực tế
             | vừa tính xong, rồi tính phí ship + giảm giá.
             */
            $vc_gg = null;
            $vc_vc = null;

            $ma_gg_ss = strtoupper(trim($_SESSION['voucher_gg'] ?? ''));
            $ma_vc_ss = strtoupper(trim($_SESSION['voucher_vc'] ?? ''));

            if ($ma_gg_ss !== '') {
                $tam = voucher_lay_theo_ma($ma_gg_ss);
                if ($tam && $tam['loai'] === 'giam_gia'
                    && voucher_kiem_tra($tam, $tong_don_hang) === '') {
                    $vc_gg = $tam;
                }
            }

            if ($ma_vc_ss !== '') {
                $tam = voucher_lay_theo_ma($ma_vc_ss);
                if ($tam && $tam['loai'] === 'van_chuyen'
                    && voucher_kiem_tra($tam, $tong_don_hang) === '') {
                    $vc_vc = $tam;
                }
            }

            [$phi_van_chuyen, $tien_giam_gia, $tong_thanh_toan] =
                voucher_tinh_tien($tong_don_hang, $vc_gg, $vc_vc);

            /*
             * COD: chờ xử lý, thanh toán khi nhận hàng.
             * QR/MOMO/ZALOPAY: chờ thanh toán + mã QR có hạn quét.
             */
            $trang_thai_thanh_toan = 'cho_thanh_toan';

            $stmt = $conn->prepare(
                'INSERT INTO don_hang
                 (nguoi_dung_id, ho_ten_nhan, so_dien_thoai,
                  dia_chi, link_google_map, tong_tien, phi_van_chuyen, tien_giam_gia,
                  voucher_giam_gia, voucher_van_chuyen,
                  phuong_thuc_thanh_toan,
                  trang_thai_thanh_toan, trang_thai)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                (int) $_SESSION['nguoi_dung']['id'],
                $ten,
                $sdt,
                $diachi,
                $link_google_map !== '' ? $link_google_map : null,
                $tong_thanh_toan,
                $phi_van_chuyen,
                $tien_giam_gia,
                $vc_gg['ma'] ?? null,
                $vc_vc['ma'] ?? null,
                $phuong_thuc,
                $trang_thai_thanh_toan,
                'cho_xac_nhan'
            ]);

            $orderId = (int) $conn->lastInsertId();

            /*
             | Đơn thanh toán online (QR/MOMO/ZALOPAY): đặt hạn quét QR
             | = NOW() + 15 phút. Lỗi cột qr_het_han thì bỏ qua (đơn vẫn tạo).
             */
            if (in_array($phuong_thuc, ['QR', 'MOMO', 'ZALOPAY'], true)) {
                try {
                    $conn->prepare(
                        'UPDATE don_hang
                         SET qr_het_han = DATE_ADD(NOW(), INTERVAL ' . TT_QR_HAN_PHUT . ' MINUTE)
                         WHERE id = ?'
                    )->execute([$orderId]);
                } catch (Throwable $e) { /* bỏ qua */ }
            }

            // Lưu cả ten_san_pham + bien_the_id + snapshot tên size/màu vào chi tiết đơn hàng
            // (ten_san_pham giúp đơn hàng cũ vẫn hiển thị đúng tên nếu sản phẩm bị xóa sau này)
            $ins = $conn->prepare(
                'INSERT INTO chi_tiet_don_hang
                 (don_hang_id, san_pham_id, bien_the_id, ten_san_pham, ten_kich_thuoc, ten_mau_sac, so_luong, don_gia)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );

            // Trừ tồn kho theo biến thể
            $upd = $conn->prepare(
                'UPDATE san_pham_bien_the
                 SET so_luong = so_luong - ?
                 WHERE id = ? AND so_luong >= ?'
            );

            // Đồng bộ san_pham.so_luong = SUM(variants) sau khi trừ
            $recompute = $conn->prepare(
                'UPDATE san_pham s
                 SET s.so_luong = (
                     SELECT COALESCE(SUM(bt.so_luong), 0)
                     FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id
                 )
                 WHERE s.id = ?'
            );

            foreach ($checked as $it) {
                $san_pham_id = (int) $it['sp']['san_pham_id'];
                $bien_the_id = (int) $it['sp']['bien_the_id'];
                $so_luong = (int) $it['qty'];
                $don_gia = (float) $it['sp']['gia'];

                $ins->execute([
                    $orderId,
                    $san_pham_id,
                    $bien_the_id,
                    $it['sp']['ten_san_pham'] ?? '',
                    $it['sp']['ten_kich_thuoc'],
                    $it['sp']['ten_mau_sac'],
                    $so_luong,
                    $don_gia
                ]);

                $upd->execute([
                    $so_luong,
                    $bien_the_id,
                    $so_luong
                ]);

                if ($upd->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Tồn kho vừa thay đổi. Vui lòng thử đặt hàng lại.'
                    );
                }

                // Cập nhật lại tổng tồn kho của sản phẩm
                $recompute->execute([$san_pham_id]);
            }

            // Tăng lượt sử dụng của voucher đã áp dụng (trong transaction)
            voucher_tang_da_dung($vc_gg, $vc_vc);

            $conn->commit();

            // Chỉ xóa giỏ hàng + voucher + nháp địa chỉ khi đặt thành công
            unset($_SESSION['gio_hang'], $_SESSION['voucher_gg'], $_SESSION['voucher_vc'], $_SESSION['tt_dia_chi']);

            thong_bao(
                'ok',
                'Đã tạo đơn hàng #' . $orderId
                . ($vc_gg !== null || $vc_vc !== null
                    ? ' (đã áp dụng voucher' . ($vc_gg !== null ? ' ' . $vc_gg['ma'] : '')
                    . ($vc_vc !== null ? ($vc_gg !== null ? ' + ' : ' ') . $vc_vc['ma'] : '') . ')'
                    : '')
                . ($phuong_thuc === 'COD'
                    ? '. Vui lòng chuẩn bị tiền khi nhận hàng.'
                    : '. Bạn có ' . TT_QR_HAN_PHUT . ' phút để quét mã QR thanh toán.')
            );

            // Chuyển đến trang hướng dẫn thanh toán của đơn vừa tạo.
            header(
                'Location: ' . $duong_dan_goc
                . '/thanh_toan.php?don_hang_id=' . $orderId
            );
            exit;

        } catch (Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            if ($e instanceof RuntimeException) {
                thong_bao('loi', $e->getMessage());
            } else {
                error_log('Lỗi đặt hàng: ' . $e->getMessage());
                thong_bao(
                    'loi',
                    'Không thể tạo đơn hàng. Vui lòng kiểm tra cấu trúc cơ sở dữ liệu.'
                );
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| GIAO DIỆN THANH TOÁN
|--------------------------------------------------------------------------
*/
require __DIR__ . '/giao_dien/dau_trang.php';

// Giá trị địa chỉ đã lưu: POST (lỗi form) > session nháp > rỗng
$dc_luu = $_SESSION['tt_dia_chi'] ?? [];
$tinh_dachon_php = trim((string) ($_POST['tinh_chon'] ?? ($dc_luu['tinh_id'] ?? '')));
$xa_dachon_php   = trim((string) ($_POST['xa_chon_ten'] ?? ($dc_luu['xa'] ?? '')));
$thon_luu_php    = trim((string) ($_POST['thon_xom'] ?? ($dc_luu['thon'] ?? '')));
$mota_luu_php    = trim((string) ($_POST['mo_ta_chi_tiet'] ?? ($dc_luu['mota'] ?? '')));

// Tên tỉnh để hiển thị trong ô nhập có gợi ý (map ngược từ id đã lưu)
$tinh_ten_luu_php = '';
if ($tinh_dachon_php !== '') {
    foreach ($ds_tinh_2025 as $t_luu_ten) {
        if ((string) $t_luu_ten['id'] === $tinh_dachon_php) {
            $tinh_ten_luu_php = $t_luu_ten['ten'];
            break;
        }
    }
}
?>
<style>
    /* ===== BỐ CỤC MỚI =====
       Hero gọn + thanh tiến trình 3 bước (Giỏ hàng → Thanh toán → Hoàn tất)
       Trái: card ① Địa chỉ nhận hàng, card ② Phương thức thanh toán
       Phải (sticky): Đơn hàng của bạn → Voucher → card ③ Xem lại & hoàn tất */
    .tt-page { max-width: 1150px; margin: 28px auto; padding: 0 16px; color: #202638; }
    .tt-hero { display: flex; align-items: center; justify-content: space-between;
               flex-wrap: wrap; gap: 14px;
               background: linear-gradient(135deg, #171b35, #3547a5); color: #fff;
               padding: 20px 24px; border-radius: 16px; margin-bottom: 20px; }
    .tt-hero h1 { margin: 0 0 4px; font-size: 22px; }
    .tt-hero p { margin: 0; opacity: .85; font-size: 14px; }

    /* Thanh tiến trình các bước đặt hàng */
    .tt-buoc { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .tt-buoc span { display: inline-flex; align-items: center; gap: 8px;
                    padding: 7px 13px; border-radius: 999px; font-size: 12.5px;
                    font-weight: 700; background: rgba(255, 255, 255, .12); color: #cdd4f5; }
    .tt-buoc span i { font-style: normal; width: 20px; height: 20px; border-radius: 50%;
                      display: inline-flex; align-items: center; justify-content: center;
                      background: rgba(255, 255, 255, .18); font-size: 11px; }
    .tt-buoc .dang-lam { background: #fff; color: #2c3c8f; }
    .tt-buoc .dang-lam i { background: #4b5fd0; color: #fff; }
    .tt-buoc .mui-ten { padding: 0; background: none;
                        color: rgba(255, 255, 255, .55); font-weight: 400; }

    .tt-grid { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(340px, 1fr);
               gap: 20px; align-items: start; }
    .tt-card { background: #fff; border: 1px solid #e7eaf2; border-radius: 16px;
               padding: 22px; margin-bottom: 20px; box-shadow: 0 8px 24px #1720440b; }
    .tt-cot-phai { position: sticky; top: 16px; }

    /* Tiêu đề card: icon + chữ, có huy hiệu số bước */
    .tt-title { display: flex; gap: 10px; align-items: center; margin: 0 0 16px;
                font-size: 17px; color: #222b4a; }
    .tt-so { display: inline-flex; align-items: center; justify-content: center;
             width: 26px; height: 26px; flex: 0 0 26px; border-radius: 50%;
             background: #4b5fd0; color: #fff; font-size: 13px; font-weight: 800; }
    .tt-icon { display: inline-flex; align-items: center; justify-content: center;
               width: 38px; height: 38px; border-radius: 12px; background: #eef1ff;
               font-size: 18px; flex-shrink: 0; }
    .tt-so-luong { margin-left: auto; padding: 4px 11px; border-radius: 999px;
                   background: #eef1ff; color: #394158; font-size: 12px;
                   font-weight: 700; white-space: nowrap; }
    .tt-field { display: block; margin: 0 0 15px; font-weight: 600; color: #394158; }
    .tt-field input, .tt-field textarea, .tt-field select {
        display: block; box-sizing: border-box; width: 100%; margin-top: 7px;
        padding: 12px; border: 1px solid #d9deea; border-radius: 10px;
        font: inherit; background: #fbfcff; }
    .tt-field input:focus, .tt-field textarea:focus, .tt-field select:focus {
        outline: none; border-color: #5368d8; box-shadow: 0 0 0 3px #5368d820; }
    .tt-dc-luoi { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 7px; }
    .tt-dc-luoi .tt-field { margin: 0; }
    .tt-dc-luoi .tt-rong { grid-column: 1 / -1; }
    .tt-field select:disabled { background: #eef0f6; color: #9aa1b5; cursor: not-allowed; }

    /* ===== Ô NHẬP CÓ GỢI Ý (combobox): gõ tên tỉnh/xã -> hiện danh sách chọn nhanh ===== */
    /* Select cũ bị ẩn đi nhưng vẫn giữ giá trị thật cho form + logic tự lưu */
    .tt-select-an { display: none !important; }
    .tt-goi-y { position: relative; }
    .tt-goi-y-ds {
        position: absolute; top: calc(100% + 5px); left: 0; right: 0;
        max-height: 240px; overflow-y: auto; overscroll-behavior: contain;
        background: #fff; border: 1px solid #d9deea; border-radius: 11px;
        box-shadow: 0 14px 32px rgba(23, 27, 53, 0.18);
        padding: 5px; z-index: 40;
    }
    .tt-goi-y-muc {
        display: flex; align-items: baseline; gap: 8px;
        padding: 8px 11px; border-radius: 8px;
        font-size: 13.5px; font-weight: 500; color: #202638;
        cursor: pointer; user-select: none;
    }
    .tt-goi-y-muc .tt-gy-mo-ta {
        margin-left: auto; flex: 0 0 auto;
        font-size: 11px; font-weight: 400; color: #9aa1b5;
    }
    .tt-goi-y-muc:hover, .tt-goi-y-muc.dang-nhay {
        background: #f3e7e2; color: #7a4639;
    }
    .tt-goi-y-trong {
        padding: 10px 12px; font-size: 13px; color: #9aa1b5;
    }
    .tt-dc-goi-y { grid-column: 1 / -1; margin: 2px 0 0; font-size: 12.5px;
                   font-weight: 400; color: #8a90a6; }
    .tt-ban-do { margin-top: 13px; border: 1px solid #d9deea; border-radius: 12px;
                 overflow: hidden; background: #f4f6fb; }
    .tt-ban-do-dau { display: flex; justify-content: space-between; align-items: center;
                     gap: 10px; padding: 10px 13px; }
    .tt-ban-do-trang-thai { font-size: 12.5px; font-weight: 600; color: #6a7390; }
    .tt-ban-do-xem { font-size: 13px; font-weight: 700; color: #5368d8;
                     text-decoration: none; white-space: nowrap; }
    .tt-ban-do-xem:hover { text-decoration: underline; }
    .tt-ban-do iframe { display: block; width: 100%; height: 210px; border: 0;
                        background: #e8ebf4; }

    /* Phương thức thanh toán: lưới ô vuông 2 cột gọn gàng */
    .tt-pay-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));
                   gap: 10px; }
    .tt-pay { display: flex; align-items: flex-start; gap: 10px; padding: 12px 13px;
              border: 1.5px solid #e1e5ef; border-radius: 12px; margin: 0;
              cursor: pointer; transition: .2s; }
    .tt-pay:hover { border-color: #8794e8; background: #f8f9ff; }
    .tt-pay:has(input:checked) { border-color: #5368d8; background: #f3f5ff;
                                 box-shadow: inset 0 0 0 1px #5368d8; }
    .tt-pay input { accent-color: #4b5fd0; width: 18px; height: 18px;
                    flex-shrink: 0; margin-top: 2px; }
    .tt-pay span { flex: 1; min-width: 0; }
    .tt-pay strong { font-size: 13.5px; }
    .tt-pay small { display: block; color: #737b91; font-weight: 400;
                    margin-top: 4px; font-size: 12px; line-height: 1.45; }

    /* ===== CHIP VOUCHER: chạm là áp dụng, không cần nút ===== */
    .tt-chips { display: flex; flex-direction: column; gap: 9px; margin: 8px 0 4px; }
    .tt-chip { display: flex; align-items: center; gap: 11px; width: 100%;
               box-sizing: border-box; text-align: left; padding: 11px 13px;
               border: 1.5px dashed #b9c1e8; border-radius: 12px; background: #f8f9ff;
               cursor: pointer; transition: .15s; font: inherit; }
    .tt-chip:hover { border-color: #5368d8; background: #f0f3ff; }
    .tt-chip .tt-chip-ma { font-weight: 800; color: #3446a5; letter-spacing: .5px;
                           white-space: nowrap; }
    .tt-chip .tt-chip-mo-ta { font-size: 12.5px; color: #5a627a; flex: 1; min-width: 0; }
    .tt-chip .tt-chip-diem { width: 22px; height: 22px; flex: 0 0 22px;
                             border: 2px solid #b9c1e8; border-radius: 50%;
                             display: inline-flex; align-items: center;
                             justify-content: center; color: transparent;
                             font-size: 12px; transition: .15s; }
    .tt-chip.duoc-chon { border-style: solid; border-color: #1f8a70;
                         background: #e9f8f1; }
    .tt-chip.duoc-chon .tt-chip-diem { border-color: #1f8a70; background: #1f8a70;
                                       color: #fff; }
    .tt-chip.khong-phu-hop { opacity: .55; cursor: not-allowed; border-color: #d5d9e6;
                             background: #f4f5f8; border-style: solid; }
    .tt-chip.khong-phu-hop:hover { border-color: #d5d9e6; background: #f4f5f8; }
    .tt-chip.khong-phu-hop .tt-chip-ma { color: #8a90a6; }
    .tt-chip-trong { font-size: 13px; color: #8a90a6; padding: 6px 2px; }
    .tt-voucher-ket-qua { font-size: 13px; font-weight: 700; margin: 6px 0 0;
                          min-height: 18px; color: #147a46; }
    .tt-voucher-ket-qua.loi { color: #a33333; }

    .tt-table-wrap { overflow-x: auto; }
    .tt-table { width: 100%; border-collapse: collapse; }
    .tt-table th, .tt-table td { text-align: left; padding: 9px 8px;
                                 border-bottom: 1px solid #edf0f5; font-size: 13.5px; }
    .tt-table th { background: #f7f8fc; color: #394158; }
    .tt-tam-tinh { border-top: 1px dashed #d9deea; margin-top: 6px; padding-top: 10px; }
    .tt-tam-tinh > div { display: flex; justify-content: space-between; gap: 10px;
                         padding: 6px 2px; color: #4c5677; font-size: 14.5px; }
    .tt-tam-tinh .tt-giam { color: #2e7d5b; font-weight: 600; }
    .tt-total { font-size: 19px; font-weight: 800; color: #d63e5b; padding: 12px 0; }
    .tt-button { display: block; width: 100%; box-sizing: border-box; text-align: center;
                 border: 0; border-radius: 11px; padding: 14px;
                 background: linear-gradient(135deg, #4b5fd0, #3446a5); color: #fff;
                 font-size: 16px; font-weight: 700; text-decoration: none;
                 cursor: pointer; transition: .2s; }
    .tt-button:hover { opacity: .92; transform: translateY(-1px); }
    .tt-button[disabled] { opacity: .6; cursor: wait; }
    .tt-back { display: inline-block; margin-top: 14px; color: #4b5fd0;
               text-decoration: none; font-weight: 600; }
    .tt-back:hover { text-decoration: underline; }
    .tt-info { display: flex; gap: 10px; padding: 13px; background: #f5f7ff;
               border-radius: 11px; color: #4c5677; margin: 14px 0; font-size: 13.5px; }
    .tt-luu-nhay { font-size: 12.5px; color: #8a90a6; margin: 4px 0 0; min-height: 16px; }
    @media (max-width: 980px) {
        .tt-grid { grid-template-columns: 1fr; }
        .tt-cot-phai { position: static; }
        .tt-dc-luoi { grid-template-columns: 1fr; }
        .tt-ban-do iframe { height: 190px; }
        .tt-pay-grid { grid-template-columns: 1fr; }
        .tt-hero { flex-direction: column; align-items: flex-start; }
    }
    @media (max-width: 640px) { .tt-card { padding: 16px; } .tt-hero { padding: 16px; } }
</style>

<div class="tt-page">
    <div class="tt-hero">
        <div>
            <h1>🛍️ Thanh toán đơn hàng</h1>
            <p>✨ Hoàn tất thông tin để FASHION SHOP giao hàng cho bạn</p>
        </div>
        <div class="tt-buoc">
            <span><i>1</i> Giỏ hàng</span>
            <span class="mui-ten">→</span>
            <span class="dang-lam"><i>2</i> Thanh toán</span>
            <span class="mui-ten">→</span>
            <span><i>3</i> Hoàn tất</span>
        </div>
    </div>

    <form method="post" action="<?= e($duong_dan_goc) ?>/thanh_toan.php"
          id="tt-form-don">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="hanh_dong" value="tao_don">

    <div class="tt-grid">
        <!-- ===== CỘT TRÁI: NHẬP LIỆU ===== -->
        <div>
        <section class="tt-card">
            <h2 class="tt-title">
                <span class="tt-so">1</span>
                <span class="tt-icon">📦</span>
                Địa chỉ nhận hàng
            </h2>

                <label class="tt-field" for="ho_ten">
                    👤 Họ tên người nhận
                    <input
                        id="ho_ten"
                        name="ho_ten"
                        type="text"
                        maxlength="150"
                        required
                        value="<?= e(
                            $_POST['ho_ten']
                            ?? ($_SESSION['nguoi_dung']['ho_ten'] ?? '')
                        ) ?>"
                    >
                </label>

                <label class="tt-field" for="so_dien_thoai">
                    📱 Số điện thoại
                    <input
                        id="so_dien_thoai"
                        name="so_dien_thoai"
                        type="tel"
                        maxlength="20"
                        required
                        value="<?= e(
                            $_POST['so_dien_thoai']
                            ?? ($_SESSION['nguoi_dung']['so_dien_thoai'] ?? '')
                        ) ?>"
                    >
                </label>

                <div class="tt-field">
                    📍 Địa chỉ giao hàng
                    <div class="tt-dc-luoi">
                        <label class="tt-field" for="tinh_tim">
                            🏙️ Tỉnh / Thành phố
                            <div class="tt-goi-y">
                                <input id="tinh_tim" type="text" autocomplete="off"
                                       placeholder="Gõ tên tỉnh... VD: Cần Thơ, Hà Nội"
                                       value="<?= e($tinh_ten_luu_php) ?>">
                                <div class="tt-goi-y-ds" id="tt-gy-ds-tinh"
                                     role="listbox" aria-label="Gợi ý tỉnh / thành phố" hidden></div>
                            </div>
                            <!-- Select ẩn: nơi giữ giá trị thật, mọi logic cũ (tự lưu,
                                 khôi phục, bản đồ) chạy trên select này như trước -->
                            <select id="tinh_chon" name="tinh_chon" class="tt-select-an" tabindex="-1" aria-hidden="true">
                                <option value="">— Chọn tỉnh / thành phố —</option>
                                <?php foreach ($ds_tinh_2025 as $t_2025):
                                    $chon_ = $tinh_dachon_php === (string) $t_2025['id'] ? ' selected' : '';
                                    echo '<option value="' . e($t_2025['id']) . '"' . $chon_ . '>'
                                        . e($t_2025['ten']) . '</option>';
                                endforeach; ?>
                            </select>
                        </label>

                        <label class="tt-field" for="xa_tim">
                            🏘️ Xã / Phường
                            <div class="tt-goi-y">
                                <input id="xa_tim" type="text" autocomplete="off"
                                       placeholder="Gõ tên xã / phường... VD: Tân An"
                                       value="<?= e($xa_dachon_php) ?>">
                                <div class="tt-goi-y-ds" id="tt-gy-ds-xa"
                                     role="listbox" aria-label="Gợi ý xã / phường" hidden></div>
                            </div>
                            <select id="xa_chon" name="xa_chon" class="tt-select-an" tabindex="-1" aria-hidden="true" disabled>
                                <option value="">— Chọn tỉnh trước —</option>
                            </select>
                        </label>

                        <label class="tt-field" for="thon_xom">
                            🌾 Thôn / Xóm / Tổ dân phố
                            <input
                                id="thon_xom"
                                name="thon_xom"
                                type="text"
                                maxlength="120"
                                placeholder="VD: Thôn An Bình (không bắt buộc)"
                                value="<?= e($thon_luu_php) ?>"
                            >
                        </label>

                        <label class="tt-field" for="mo_ta_chi_tiet">
                            🏠 Số nhà, tên đường (mô tả chi tiết)
                            <input
                                id="mo_ta_chi_tiet"
                                name="mo_ta_chi_tiet"
                                type="text"
                                maxlength="200"
                                placeholder="VD: 25 Nguyễn Trãi, ngõ 3, nhà số 5"
                                required
                                value="<?= e($mota_luu_php) ?>"
                            >
                        </label>

                        <p class="tt-dc-goi-y">
                            💡 Lựa chọn địa chỉ được <b>tự lưu</b> — quay lại hoặc
                            refresh trang vẫn giữ nguyên. Địa chỉ đầy đủ sẽ ghép tự động.
                        </p>
                        <p class="tt-luu-nhay" id="tt-luu-nhay-dc"></p>
                    </div>

                    <?php
                    // Ghép địa chỉ đầy đủ (ưu tiên giá trị vừa nhập nếu form lỗi)
                    $dc_ghep = trim($_POST['dia_chi'] ?? '');
                    if ($dc_ghep === '') {
                        $phan = [
                            $mota_luu_php,
                            $thon_luu_php,
                            $xa_dachon_php,
                            '',
                        ];
                        $dc_ghep = implode(', ', array_filter($phan, fn($p) => $p !== ''));
                    }
                    ?>
                    <input type="hidden" name="dia_chi" id="dia_chi_gop"
                           value="<?= e($dc_ghep) ?>">
                    <input type="hidden" name="xa_chon_ten"
                           id="xa_chon_ten_hidden" value="<?= e($xa_dachon_php) ?>">
                    <input type="hidden" name="tinh_chon_ten" id="tinh_chon_ten_hidden"
                           value="<?= e($_POST['tinh_chon_ten'] ?? '') ?>">
                    <input type="hidden" name="link_google_map"
                           value="<?= e($_POST['link_google_map'] ?? '') ?>">

                    <div class="tt-ban-do" id="tt-ban-do">
                        <div class="tt-ban-do-dau">
                            <span class="tt-ban-do-trang-thai" id="tt-ban-do-trang-thai">
                                🗺️ Chọn tỉnh và xã/phường để xem bản đồ
                            </span>
                            <a class="tt-ban-do-xem" id="tt-ban-do-xem"
                               href="#" target="_blank" rel="noopener"
                               style="display:none">Mở Google Maps ↗</a>
                        </div>
                        <iframe id="tt-ban-do-frame" title="Bản đồ địa chỉ giao hàng"
                                loading="lazy" referrerpolicy="no-referrer-when-downgrade">
                        </iframe>
                    </div>
                    </div>
        </section>

        <section class="tt-card">
            <h2 class="tt-title">
                <span class="tt-so">2</span>
                <span class="tt-icon">💳</span>
                Phương thức thanh toán
            </h2>

                <?php $chon = $_POST['phuong_thuc_thanh_toan'] ?? 'COD'; ?>

                <div class="tt-pay-grid">
                <label class="tt-pay">
                    <input type="radio" name="phuong_thuc_thanh_toan" value="COD"
                        <?= $chon === 'COD' ? 'checked' : '' ?>>
                    <span>
                        <strong>🚚 Thanh toán khi nhận hàng (COD)</strong>
                        <small>Trả tiền khi nhận được hàng — giao xong shop xác nhận đã thu tiền</small>
                    </span>
                </label>

                <label class="tt-pay">
                    <input type="radio" name="phuong_thuc_thanh_toan" value="QR"
                        <?= $chon === 'QR' ? 'checked' : '' ?>>
                    <span>
                        <strong>🏦 Chuyển khoản ngân hàng bằng mã QR</strong>
                        <small>Mã QR có hiệu lực <?= TT_QR_HAN_PHUT ?> phút — thanh toán xong trang tự cập nhật</small>
                    </span>
                </label>

                <label class="tt-pay">
                    <input type="radio" name="phuong_thuc_thanh_toan" value="MOMO"
                        <?= $chon === 'MOMO' ? 'checked' : '' ?>>
                    <span>
                        <strong>🩷 Ví MoMo (thanh toán bằng mã QR)</strong>
                        <small><?= $cfg_momo_sdt !== ''
                            ? 'Chuyển tiền tới số ' . e($cfg_momo_sdt) . ' — mã QR có hiệu lực ' . TT_QR_HAN_PHUT . ' phút'
                            : '(chưa cấu hình số ví MoMo)' ?></small>
                    </span>
                </label>

                <label class="tt-pay">
                    <input type="radio" name="phuong_thuc_thanh_toan" value="ZALOPAY"
                        <?= $chon === 'ZALOPAY' ? 'checked' : '' ?>>
                    <span>
                        <strong>💙 Ví ZaloPay (thanh toán bằng mã QR)</strong>
                        <small><?= $cfg_zalopay_sdt !== ''
                            ? 'Chuyển tiền tới số ' . e($cfg_zalopay_sdt) . ' — mã QR có hiệu lực ' . TT_QR_HAN_PHUT . ' phút'
                            : '(chưa cấu hình số ví ZaloPay)' ?></small>
                    </span>
                </label>
                </div><!-- /.tt-pay-grid -->
        </section>
        </div>

        <!-- ===== CỘT PHẢI: TÓM TẮT + VOUCHER + TẠO ĐƠN (sticky) ===== -->
        <div class="tt-cot-phai">
        <section class="tt-card">
            <h2 class="tt-title">
                <span class="tt-icon">🧺</span>
                Đơn hàng của bạn
                <span class="tt-so-luong"><?= count($items) ?> sản phẩm</span>
            </h2>

            <div class="tt-table-wrap">
                <table class="tt-table">
                    <thead>
                        <tr>
                            <th>Sản phẩm</th>
                            <th>SL</th>
                            <th>Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $sp): ?>
                            <tr>
                                <td>
                                    <?= e($sp['ten_san_pham']) ?>
                                    <?php if (!empty($sp['ten_kich_thuoc']) || !empty($sp['ten_mau_sac'])): ?>
                                        <div style="margin-top:5px;font-size:12px;color:#737b91;display:flex;gap:6px;flex-wrap:wrap;">
                                            <?php if (!empty($sp['ten_kich_thuoc'])): ?>
                                                <span style="padding:2px 8px;background:#eef1ff;border-radius:10px;">Size: <?= e($sp['ten_kich_thuoc']) ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($sp['ten_mau_sac'])): ?>
                                                <span style="padding:2px 8px;background:#eef1ff;border-radius:10px;display:inline-flex;align-items:center;gap:5px;">
                                                    <span style="display:inline-block;width:11px;height:11px;border-radius:50%;border:1px solid #ccc;background:<?= e($sp['ma_mau'] ?? '#ccc') ?>"></span>
                                                    <?= e($sp['ten_mau_sac']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>×<?= (int) $sp['so_luong_gio'] ?></td>
                                <td><?= tien($sp['thanh_tien']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="tt-card">
            <h2 class="tt-title">
                <span class="tt-icon">🎟️</span>
                Voucher — chạm là áp dụng
            </h2>
            <p style="margin:4px 0 0;font-size:13px;color:#737b91">
                Chỉ hiện mã <b>phù hợp với số tiền đơn hàng của bạn</b>
                (<?= tien($tong) ?>). Mã không đủ điều kiện vẫn hiển thị mờ kèm lý do.
            </p>

            <div class="tt-info" style="margin:10px 0;padding:10px 13px;font-size:13px">
                🚚 Miễn phí vận chuyển cho đơn từ <b>500.000đ</b> — hiện tại phí ship
                của bạn là <b id="tt-phi-co-ban-goi-y"><?= $phi_vc_hien > 0 ? tien($phi_vc_hien) : '0đ (đã miễn phí)' ?></b>.
            </div>

            <div class="tt-field">
                🎫 Mã giảm giá (trừ tiền hàng)
                <div class="tt-chips" id="tt-chips-gg">
                    <?php if (empty($voucher_gg_ds)): ?>
                        <p class="tt-chip-trong">Hiện chưa có mã giảm giá nào.</p>
                    <?php endif; ?>
                    <?php foreach ($voucher_gg_ds as $vc): ?>
                        <button type="button"
                                class="tt-chip <?= $vc['phu_hop'] ? '' : 'khong-phu-hop' ?>
                                    <?= $chon_gg === strtoupper($vc['ma']) ? 'duoc-chon' : '' ?>"
                                data-loai="gg" data-ma="<?= e($vc['ma']) ?>"
                                <?= $vc['phu_hop'] ? '' : 'disabled' ?>>
                            <span class="tt-chip-diem">✓</span>
                            <span class="tt-chip-ma"><?= e($vc['ma']) ?></span>
                            <span class="tt-chip-mo-ta">
                                <?= e(voucher_mo_ta_gia_tri($vc)) ?>
                                <?php if ($vc['phu_hop']): ?>
                                    — giảm ≈ <b><?= tien($vc['giam_xem']) ?></b>
                                <?php else: ?>
                                    — <?= e($vc['ly_do']) ?>
                                <?php endif; ?>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="tt-field">
                🚚 Mã vận chuyển (giảm / miễn phí ship)
                <div class="tt-chips" id="tt-chips-vc">
                    <?php if (empty($voucher_vc_ds)): ?>
                        <p class="tt-chip-trong">Hiện chưa có mã vận chuyển nào.</p>
                    <?php endif; ?>
                    <?php foreach ($voucher_vc_ds as $vc): ?>
                        <button type="button"
                                class="tt-chip <?= $vc['phu_hop'] ? '' : 'khong-phu-hop' ?>
                                    <?= $chon_vc === strtoupper($vc['ma']) ? 'duoc-chon' : '' ?>"
                                data-loai="vc" data-ma="<?= e($vc['ma']) ?>"
                                <?= $vc['phu_hop'] ? '' : 'disabled' ?>>
                            <span class="tt-chip-diem">✓</span>
                            <span class="tt-chip-ma"><?= e($vc['ma']) ?></span>
                            <span class="tt-chip-mo-ta">
                                <?= e(voucher_mo_ta_gia_tri($vc)) ?>
                                <?php if ($vc['phu_hop']): ?>
                                    — giảm ≈ <b><?= tien($vc['giam_xem']) ?></b>
                                <?php else: ?>
                                    — <?= e($vc['ly_do']) ?>
                                <?php endif; ?>
                            </span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <p class="tt-voucher-ket-qua" id="tt-voucher-ket-qua"></p>
        </section>

        <section class="tt-card">
            <h2 class="tt-title">
                <span class="tt-so">3</span>
                <span class="tt-icon">🧾</span>
                Xem lại &amp; hoàn tất
            </h2>

            <div class="tt-tam-tinh">
                <div>
                    <span>Tạm tính sản phẩm:</span>
                    <b><?= tien($tong) ?></b>
                </div>
                <div>
                    <span>Phí vận chuyển:</span>
                    <b id="tt-phi-vc"><?= $phi_vc_hien > 0 ? tien($phi_vc_hien) : 'Miễn phí 🎉' ?></b>
                </div>
                <div class="tt-giam" id="tt-dong-giam" style="<?= $giam_hien > 0 ? '' : 'display:none' ?>">
                    <span>Voucher giảm giá (<span id="tt-gg-ma"><?= e($vc_gg_hien['ma'] ?? '') ?></span>):</span>
                    <b>- <span id="tt-giam"><?= tien($giam_hien) ?></span></b>
                </div>
                <div id="tt-dong-fs" style="<?= $phi_vc_hien <= 0 ? '' : 'display:none' ?>">
                    <span>Mã vận chuyển (<span id="tt-vc-ma"><?= e($vc_vc_hien['ma'] ?? '') ?></span>):</span>
                    <b style="color:#2e7d5b">Miễn phí ship 🎉</b>
                </div>
            </div>

            <div class="tt-total">
                💰 Tổng thanh toán: <span id="tt-tong-cuoi"><?= tien($tong_cuoi_hien) ?></span>
            </div>

            <button class="tt-button" type="submit" id="tt-btn-tao-don">
                🔒 Tạo đơn hàng và tiếp tục
            </button>

            <p style="text-align:center">
                <a class="tt-back" href="<?= e($duong_dan_goc) ?>/gio_hang.php">
                    ← Quay lại giỏ hàng
                </a>
            </p>
        </section>
        </div>


    </div>
    </form>
</div>


<script src="<?= e($duong_dan_goc) ?>/js/dia_chi_2025.js"></script>
<script>
/* ================================================================
   A. VOUCHER TỰ ÁP DỤNG: chạm chip → fetch JSON → cập nhật tổng tiền
   ================================================================ */
(function () {
    const csrf = document.querySelector('#tt-form-don input[name="csrf"]').value;
    const el_phi = document.getElementById('tt-phi-vc');
    const el_giam = document.getElementById('tt-giam');
    const el_gg_ma = document.getElementById('tt-gg-ma');
    const el_vc_ma = document.getElementById('tt-vc-ma');
    const el_tong = document.getElementById('tt-tong-cuoi');
    const el_dong_giam = document.getElementById('tt-dong-giam');
    const el_dong_fs = document.getElementById('tt-dong-fs');
    const el_ket_qua = document.getElementById('tt-voucher-ket-qua');
    const btn_tao_don = document.getElementById('tt-btn-tao-don');

    function dong_vnd(n) {
        return Number(n).toLocaleString('vi-VN') + ' đ';
    }

    function cap_nhat_tong(d) {
        el_phi.textContent = Number(d.phi_vc) > 0 ? dong_vnd(d.phi_vc) : 'Miễn phí 🎉';
        el_giam.textContent = dong_vnd(d.giam);
        el_gg_ma.textContent = d.gg_ma || '';
        el_vc_ma.textContent = d.vc_ma || '';
        el_tong.textContent = dong_vnd(d.tong_cuoi);
        el_dong_giam.style.display = Number(d.giam) > 0 ? '' : 'none';
        el_dong_fs.style.display = (d.vc_ma && Number(d.phi_vc) <= 0) ? '' : 'none';
    }

    function danh_dau_chon(loai, ma) {
        document.querySelectorAll('.tt-chip[data-loai="' + loai + '"]')
            .forEach(c => c.classList.toggle('duoc-chon', c.dataset.ma === ma));
    }

    function chon_hien_tai(loai) {
        const c = document.querySelector('.tt-chip[data-loai="' + loai + '"].duoc-chon');
        return c ? c.dataset.ma : '';
    }

    async function ap_voucher(loai, ma) {
        el_ket_qua.classList.remove('loi');
        el_ket_qua.textContent = 'Đang áp dụng mã ' + (ma || '— bỏ chọn') + '...';

        const fd = new FormData();
        fd.append('csrf', csrf);
        fd.append('hanh_dong', 'ap_voucher');
        fd.append('tra_json', '1');
        fd.append('voucher_gg', loai === 'gg' ? ma : (chon_hien_tai('gg') || ''));
        fd.append('voucher_vc', loai === 'vc' ? ma : (chon_hien_tai('vc') || ''));

        try {
            btn_tao_don.disabled = true;
            const res = await fetch('<?= e($duong_dan_goc) ?>/thanh_toan.php', {
                method: 'POST', body: fd
            });
            const d = await res.json();

            if (d.ok) {
                danh_dau_chon('gg', d.gg_ma || '');
                danh_dau_chon('vc', d.vc_ma || '');
                cap_nhat_tong(d);
                el_ket_qua.textContent = d.bo_chon
                    ? 'Đã bỏ mã đã chọn.'
                    : '✓ ' + (d.gg_ma ? 'Mã ' + d.gg_ma : '') +
                      (d.gg_ma && d.vc_ma ? ' + ' : '') + (d.vc_ma ? 'Mã ' + d.vc_ma : '') +
                      ' đã áp dụng — tổng tiền đã cập nhật.';
            } else {
                el_ket_qua.textContent = '✕ ' + (d.loi || []).join(' ');
                el_ket_qua.classList.add('loi');
                danh_dau_chon(loai, '');
            }
        } catch (err) {
            el_ket_qua.textContent = '✕ Lỗi kết nối — vui lòng thử lại.';
            el_ket_qua.classList.add('loi');
        } finally {
            btn_tao_don.disabled = false;
        }
    }

    // Chạm chip: đã chọn → chạm lần nữa để bỏ; chưa chọn → áp dụng ngay
    document.querySelectorAll('.tt-chip').forEach(chip => {
        chip.addEventListener('click', () => {
            if (chip.disabled) return;
            const loai = chip.dataset.loai, ma = chip.dataset.ma;
            ap_voucher(loai, chip.classList.contains('duoc-chon') ? '' : ma);
        });
    });
})();

/* ================================================================
   B. ĐỊA CHỈ GIAO HÀNG: tỉnh → xã + thôn + mô tả + bản đồ
      + TỰ LƯU vào session (fetch) — lựa chọn không bị mất khi refresh
   ================================================================ */
(function () {
    const ds_tinh = window.DIA_CHI_VN || [];
    const sel_tinh  = document.getElementById('tinh_chon');
    const sel_xa    = document.getElementById('xa_chon');
    const inp_thon  = document.getElementById('thon_xom');
    const inp_mota  = document.getElementById('mo_ta_chi_tiet');
    const hidden_dc = document.getElementById('dia_chi_gop');
    const hidden_xa_ten   = document.getElementById('xa_chon_ten_hidden');
    const hidden_tinh_ten = document.getElementById('tinh_chon_ten_hidden');
    const hidden_map = document.querySelector('input[name="link_google_map"]');
    const trang_thai = document.getElementById('tt-ban-do-trang-thai');
    const link_xem   = document.getElementById('tt-ban-do-xem');
    const frame      = document.getElementById('tt-ban-do-frame');
    const luu_nhay = document.getElementById('tt-luu-nhay-dc');

    if (!sel_tinh || !ds_tinh.length) return;

    const csrf = document.querySelector('#tt-form-don input[name="csrf"]').value;

    // Dự phòng: nếu PHP render thiếu danh sách tỉnh thì điền lại từ JS
    if (sel_tinh.options.length <= 1) {
        ds_tinh.forEach(t => {
            const o = document.createElement('option');
            o.value = t.id;
            o.textContent = t.ten;
            sel_tinh.appendChild(o);
        });
    }

    function xa_cua_tinh() {
        const t = ds_tinh.find(x => x.id === sel_tinh.value);
        return t ? t.xa : [];
    }

    function dien_xa(gia_tri_chon) {
        sel_xa.innerHTML = '';
        const ds = xa_cua_tinh();
        const o0 = document.createElement('option');
        o0.value = '';
        o0.textContent = ds.length ? '— Chọn xã / phường —' : '— Chọn tỉnh trước —';
        sel_xa.appendChild(o0);
        ds.forEach(ten => {
            const o = document.createElement('option');
            o.value = ten;
            o.textContent = ten;
            sel_xa.appendChild(o);
        });
        sel_xa.disabled = !ds.length;
        if (gia_tri_chon && ds.includes(gia_tri_chon)) {
            sel_xa.value = gia_tri_chon;
        }
    }

    function cap_nhat() {
        const tinh_ten = sel_tinh.selectedOptions[0]
            ? sel_tinh.selectedOptions[0].textContent
            : '';
        const xa_ten = sel_xa.value;

        hidden_dc.value = [
            inp_mota.value.trim(),
            inp_thon.value.trim(),
            xa_ten,
            tinh_ten
        ].filter(Boolean).join(', ');
        hidden_xa_ten.value = xa_ten;
        hidden_tinh_ten.value = tinh_ten;

        hien_thi_ban_do();
        luu_dia_chi();
    }

    /* --- Tự lưu địa chỉ vào session (fetch, debounce 700ms) --- */
    let hen_luu = null;
    function luu_dia_chi() {
        clearTimeout(hen_luu);
        hen_luu = setTimeout(async () => {
            const fd = new FormData();
            fd.append('csrf', csrf);
            fd.append('hanh_dong', 'luu_dia_chi');
            fd.append('tra_json', '1');
            fd.append('tinh_id', sel_tinh.value);
            fd.append('xa', sel_xa.value);
            fd.append('thon', inp_thon.value.trim());
            fd.append('mota', inp_mota.value.trim());

            try {
                const res = await fetch('<?= e($duong_dan_goc) ?>/thanh_toan.php', {
                    method: 'POST', body: fd
                });
                const d = await res.json();
                if (d.ok && (sel_tinh.value || inp_mota.value.trim()) && luu_nhay) {
                    luu_nhay.textContent =
                        '💾 Đã tự lưu địa chỉ — refresh/quay lại trang vẫn giữ lựa chọn.';
                }
            } catch (err) { /* im lặng: lưu nháp thất bại không cản trở đặt hàng */ }
        }, 700);
    }

    function hien_thi_ban_do() {
        const dc = hidden_dc.value;

        if (!sel_tinh.value || !sel_xa.value || !inp_mota.value.trim()) {
            trang_thai.textContent =
                '🗺️ Chọn tỉnh, xã/phường và nhập số nhà để xem bản đồ chính xác';
            link_xem.style.display = 'none';
            frame.src = 'https://www.google.com/maps?q=Vi%E1%BB%87t%20Nam&z=4&output=embed&hl=vi';
            return;
        }

        const query = encodeURIComponent(dc + ', Việt Nam');
        const src_map = 'https://www.google.com/maps?q=' + query + '&z=15&output=embed&hl=vi';
        if (frame.src !== src_map) frame.src = src_map;

        trang_thai.textContent = '📍 ' + (dc.length > 75 ? dc.slice(0, 75) + '…' : dc);
        hidden_map.value = 'https://www.google.com/maps/search/?api=1&query=' + query;
        link_xem.href = hidden_map.value;
        link_xem.style.display = 'inline-block';
    }

    sel_tinh.addEventListener('change', () => {
        dien_xa('');
        cap_nhat();
    });
    sel_xa.addEventListener('change', cap_nhat);

    let bo_hen = null;
    function nhap_truot() {
        clearTimeout(bo_hen);
        bo_hen = setTimeout(cap_nhat, 600);
    }
    inp_thon.addEventListener('input', nhap_truot);
    inp_mota.addEventListener('input', nhap_truot);

    /* Khôi phục: tỉnh do PHP chọn sẵn (selected), xã khôi phục qua hidden field */
    if (sel_tinh.value) {
        dien_xa(hidden_xa_ten.value);
        cap_nhat();
    } else {
        hien_thi_ban_do();
    }

    // Chặn đặt hàng nếu địa chỉ chưa đủ
    const form = sel_tinh.closest('form');
    if (form) {
        form.addEventListener('submit', (e) => {
            cap_nhat();
            if (!sel_tinh.value || !sel_xa.value) {
                e.preventDefault();
                alert('Vui lòng nhập tên Tỉnh/Thành phố và Xã/Phường (chọn từ gợi ý) trước khi đặt hàng.');
                const o_chua_chon = !sel_tinh.value
                    ? document.getElementById('tinh_tim')
                    : document.getElementById('xa_tim');
                if (o_chua_chon) o_chua_chon.focus();
                return;
            }
            if (!inp_mota.value.trim()) {
                e.preventDefault();
                alert('Vui lòng nhập số nhà / tên đường (mô tả chi tiết).');
                inp_mota.focus();
            }
        });
    }
})();

/* ================================================================
   C. GỢI Ý ĐỊA CHỈ: gõ tên tỉnh/xã -> hiện gợi ý chọn nhanh
   Select cũ vẫn ẩn giữ giá trị thật, nên logic tự lưu / khôi phục /
   bản đồ của phần B phía trên chạy nguyên vẹn không phải đổi.
   ================================================================ */
(function () {
    const ds_tinh = window.DIA_CHI_VN || [];
    const sel_tinh = document.getElementById('tinh_chon');
    const sel_xa   = document.getElementById('xa_chon');
    const inp_tinh = document.getElementById('tinh_tim');
    const inp_xa   = document.getElementById('xa_tim');
    const box_tinh = document.getElementById('tt-gy-ds-tinh');
    const box_xa   = document.getElementById('tt-gy-ds-xa');
    if (!sel_tinh || !sel_xa || !inp_tinh || !inp_xa || !box_tinh || !box_xa) return;
    if (!ds_tinh.length) return;

    /* Bỏ dấu + chữ thường: gõ "can tho" vẫn khớp "Cần Thơ", "tan an" khớp "Tân An" */
    function boDau(s) {
        return (s || '').toLowerCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/g, 'd')
            .replace(/\s+/g, ' ').trim();
    }

    /* Bộ gợi ý dùng chung cho 1 ô nhập */
    function taoGoiY({ inp, panel, layDanhSach, chon }) {
        let ds_hien = [];   // các mục đang hiển thị trong panel
        let vi_tri = -1;    // mục đang nháy bằng phím mũi tên

        function dong() {
            panel.hidden = true;
            vi_tri = -1;
        }

        function nhay(i) {
            if (!ds_hien.length) return;
            vi_tri = (i + ds_hien.length) % ds_hien.length;
            panel.querySelectorAll('.tt-goi-y-muc').forEach((m, k) => {
                m.classList.toggle('dang-nhay', k === vi_tri);
            });
            const muc = panel.querySelectorAll('.tt-goi-y-muc')[vi_tri];
            if (muc) muc.scrollIntoView({ block: 'nearest' });
        }

        function ve(danh_sach) {
            ds_hien = danh_sach;
            panel.innerHTML = '';
            const GIOI_HAN = 60;

            if (!danh_sach.length) {
                const rong = document.createElement('div');
                rong.className = 'tt-goi-y-trong';
                rong.textContent = 'Không tìm thấy — thử gõ từ khoá khác.';
                panel.appendChild(rong);
            } else {
                danh_sach.slice(0, GIOI_HAN).forEach((muc, i) => {
                    const dong_ = document.createElement('div');
                    dong_.className = 'tt-goi-y-muc' + (i === 0 ? ' dang-nhay' : '');
                    dong_.setAttribute('role', 'option');
                    const chu = document.createElement('span');
                    chu.textContent = muc.chu;
                    dong_.appendChild(chu);
                    if (muc.mo_ta) {
                        const mo_ta = document.createElement('span');
                        mo_ta.className = 'tt-gy-mo-ta';
                        mo_ta.textContent = muc.mo_ta;
                        dong_.appendChild(mo_ta);
                    }
                    /* mousedown (không phải click) để input không mất focus */
                    dong_.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        chon(muc);
                        dong();
                    });
                    panel.appendChild(dong_);
                });
                if (danh_sach.length > GIOI_HAN) {
                    const con = document.createElement('div');
                    con.className = 'tt-goi-y-trong';
                    con.textContent = 'Còn ' + (danh_sach.length - GIOI_HAN) +
                        ' mục nữa — gõ thêm để lọc bớt.';
                    panel.appendChild(con);
                }
            }
            panel.hidden = false;
            vi_tri = danh_sach.length ? 0 : -1;
        }

        function loc(tu_khoa) {
            const k = boDau(tu_khoa);
            const ds = layDanhSach();
            if (!k) return ds;   // ô trống: hiện hết để vẫn bấm chuột chọn
            const khop = ds.filter(m => m.tim.includes(k));
            /* Ưu tiên mục bắt đầu bằng từ khoá, sau đó mới tới mục chứa nó */
            khop.sort((a, b) =>
                (a.tim.startsWith(k) ? 0 : 1) - (b.tim.startsWith(k) ? 0 : 1));
            return khop;
        }

        inp.addEventListener('input', () => ve(loc(inp.value)));
        inp.addEventListener('focus', () => ve(loc(inp.value)));
        inp.addEventListener('keydown', (e) => {
            if (panel.hidden) {
                if (e.key === 'ArrowDown' || e.key === 'Enter') {
                    ve(loc(inp.value));
                    e.preventDefault();
                }
                return;
            }
            if (e.key === 'ArrowDown')      { nhay(vi_tri + 1); e.preventDefault(); }
            else if (e.key === 'ArrowUp')   { nhay(vi_tri - 1); e.preventDefault(); }
            else if (e.key === 'Enter') {
                e.preventDefault();
                if (vi_tri >= 0 && ds_hien[vi_tri]) { chon(ds_hien[vi_tri]); dong(); }
            }
            else if (e.key === 'Escape')    { dong(); }
        });
        inp.addEventListener('blur', () => setTimeout(dong, 150));
    }

    /* --- Ô TỈNH / THÀNH PHỐ: chọn xong nạp xã, tự chuyển sang ô xã --- */
    taoGoiY({
        inp: inp_tinh,
        panel: box_tinh,
        layDanhSach: () => ds_tinh.map(t => ({
            gia_tri: t.id,
            chu: t.ten,
            mo_ta: (t.ten_day_du || '').indexOf('Tỉnh') === 0 ? 'Tỉnh' : 'Thành phố',
            tim: boDau(t.ten + ' ' + (t.ten_day_du || ''))
        })),
        chon: (muc) => {
            if (sel_tinh.value !== muc.gia_tri) {
                sel_tinh.value = muc.gia_tri;
                sel_tinh.dispatchEvent(new Event('change')); // phần B nạp xã + cập nhật + tự lưu
            }
            inp_tinh.value = muc.chu;
            inp_xa.value = '';
            inp_xa.disabled = sel_xa.disabled; // section B đã bật/xoá disable theo tỉnh mới
            inp_xa.placeholder = 'Gõ tên xã / phường... VD: Tân An';
            setTimeout(() => inp_xa.focus(), 60);
        }
    });

    /* --- Ô XÃ / PHƯỜNG: gợi ý các xã của tỉnh đang chọn --- */
    taoGoiY({
        inp: inp_xa,
        panel: box_xa,
        layDanhSach: () => {
            const t = ds_tinh.find(x => x.id === sel_tinh.value);
            return (t ? (t.xa || []) : []).map(ten => ({
                gia_tri: ten,
                chu: ten,
                mo_ta: '',
                tim: boDau(ten)
            }));
        },
        chon: (muc) => {
            sel_xa.value = muc.gia_tri;
            sel_xa.dispatchEvent(new Event('change')); // phần B cập nhật địa chỉ + bản đồ + tự lưu
            inp_xa.value = muc.gia_tri;
        }
    });

    /* --- Khôi phục hiển thị khi tải lại trang: select đã có giá trị từ PHP/JS cũ --- */
    if (sel_tinh.value) {
        const opt_tinh = sel_tinh.selectedOptions[0];
        if (opt_tinh) inp_tinh.value = opt_tinh.textContent;
        if (sel_xa.value) inp_xa.value = sel_xa.value;
    }
    inp_xa.disabled = sel_xa.disabled;
})();
</script>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>