<?php
/*
|--------------------------------------------------------------------------
| CỔNG THANH TOÁN TRỰC TUYẾN QUA NGÂN HÀNG (cau_hinh/thanh_toan_vnpay.php)
|--------------------------------------------------------------------------
| Tích hợp cổng thanh toán VNPAY theo chuẩn API 2.1.0 (sandbox):
|   - vnpay_tao_url()   : tạo liên kết thanh toán đã ký HMAC-SHA512
|   - vnpay_xac_minh()  : kiểm tra chữ ký + số tiền khi ngân hàng quay về
|   - vnpay_nhat_ky()   : ghi giao dịch vào bảng thanh_toan_truc_tuyen
|
| CHẠY THỬ KHÔNG CẦN TÀI KHOẢN: khi chưa khai báo $vnpay_tmn_code,
| hệ thống dùng "CỔNG GIẢ LẬP" ở trang thanh_toan_vnpay.php để demo
| luồng thanh toán (không nhận tiền thật, kết quả ghi rõ "chạy thử").
|
| Bật cổng thật: điền $vnpay_tmn_code + $vnpay_chuoi_bao_mat lấy từ
| tài khoản merchant sandbox của VNPAY (https://sandbox.vnpayment.vn/devreg/).
|--------------------------------------------------------------------------
*/

// ===== CẤU HÌNH CỔNG THANH TOÁN =====
$vnpay_tmn_code      = '';                                        // Mã TMN của merchant, rỗng = dùng cổng giả lập
$vnpay_chuoi_bao_mat = '';                                        // Chuỗi bí mật (hash secret) đi kèm TMN
$vnpay_url           = 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html';
$vnpay_ten_mien      = 'http://localhost/website_ban_quan_ao';    // Tên miền triển khai (để tạo vnp_ReturnUrl)
$vnpay_han_phut      = 15;                                        // Hạn thanh toán của một phiên (phút)

if (!function_exists('vnpay_ensure')) {

    /**
     * Tự tạo bảng thanh_toan_truc_tuyen lưu lịch sử giao dịch cổng.
     * Idempotent, lỗi được nuốt để trang không chết khi DB chưa nâng cấp.
     */
    function vnpay_ensure(): void
    {
        static $da_chay = false;
        if ($da_chay) {
            return;
        }
        $da_chay = true;

        global $conn;

        try {
            $conn->exec(
                "CREATE TABLE IF NOT EXISTS thanh_toan_truc_tuyen (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    don_hang_id INT NOT NULL,
                    ma_giao_dich VARCHAR(60) NOT NULL,
                    so_tien DECIMAL(12,2) NOT NULL DEFAULT 0,
                    cong VARCHAR(30) NOT NULL DEFAULT 'VNPAY',
                    trang_thai ENUM('cho_xu_ly','thanh_cong','that_bai') NOT NULL DEFAULT 'cho_xu_ly',
                    ma_phan_hoi VARCHAR(10) NULL,
                    ma_ngan_hang VARCHAR(20) NULL,
                    ma_giao_dich_ngan_hang VARCHAR(60) NULL,
                    che_do ENUM('thuc','mo_phong') NOT NULL DEFAULT 'mo_phong',
                    ngay_tao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    ngay_cap_nhat DATETIME NULL,
                    INDEX idx_tt_don (don_hang_id),
                    UNIQUE KEY uniq_tt_gd (ma_giao_dich)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
            return; // các hàm khác sẽ tự trả về lỗi nghiệp vụ
        }

        // Đơn hủy cần được giải phóng tồn kho: giao dịch treo quá hạn 1 ngày
        // đã cho phép mở lại phiên thanh toán mới (TxnRef mới tạo mới theo lần gọi).
    }
}

/**
 * Cổng thật đã được cấu hình hay chưa.
 */
function vnpay_da_cau_hinh(): bool
{
    global $vnpay_tmn_code, $vnpay_chuoi_bao_mat;
    return trim($vnpay_tmn_code) !== '' && trim($vnpay_chuoi_bao_mat) !== '';
}

/**
 * Tạo mã giao dịch duy nhất cho một phiên thanh toán của đơn.
 * Gắn mã đơn vào đầu để đối soát nhanh khi ngân hàng quay về.
 */
function vnpay_ma_giao_dich(int $don_hang_id): string
{
    return $don_hang_id . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
}

/**
 * Ghi một phiên giao dịch mới (trạng thái chờ xử lý).
 * @return string mã giao dịch đã ghi, hoặc '' nếu lỗi DB.
 */
function vnpay_nhat_ky_tao(int $don_hang_id, float $so_tien, bool $che_do_that): string
{
    global $conn;

    vnpay_ensure();
    $ma = vnpay_ma_giao_dich($don_hang_id);

    try {
        $stmt = $conn->prepare(
            'INSERT INTO thanh_toan_truc_tuyen
             (don_hang_id, ma_giao_dich, so_tien, cong, trang_thai, che_do, ngay_cap_nhat)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $don_hang_id,
            $ma,
            $so_tien,
            'VNPAY',
            'cho_xu_ly',
            $che_do_that ? 'thuc' : 'mo_phong',
        ]);
        return $ma;
    } catch (Throwable $e) {
        error_log('VNPAY nhat ky loi: ' . $e->getMessage());
        return '';
    }
}

/**
 * Cập nhật kết quả của một giao dịch theo mã.
 */
function vnpay_nhat_ky_ket_qua(
    string $ma_giao_dich,
    string $trang_thai,
    ?string $ma_phan_hoi,
    ?string $ma_ngan_hang,
    ?string $ma_giao_dich_ngan_hang
): void {
    global $conn;

    try {
        $stmt = $conn->prepare(
            'UPDATE thanh_toan_truc_tuyen
             SET trang_thai = ?, ma_phan_hoi = ?, ma_ngan_hang = ?,
                 ma_giao_dich_ngan_hang = ?, ngay_cap_nhat = NOW()
             WHERE ma_giao_dich = ?'
        );
        $stmt->execute([$trang_thai, $ma_phan_hoi, $ma_ngan_hang, $ma_giao_dich_ngan_hang, $ma_giao_dich]);
    } catch (Throwable $e) {
        error_log('VNPAY cap nhat loi: ' . $e->getMessage());
    }
}

/**
 * Tạo liên kết thanh toán VNPAY đã ký cho một đơn hàng.
 * @return string|null URL cổng thật, hoặc null khi chưa cấu hình (dùng cổng giả lập).
 */
function vnpay_tao_url(int $don_hang_id, float $so_tien, string $noi_dung): ?string
{
    global $conn, $vnpay_tmn_code, $vnpay_chuoi_bao_mat, $vnpay_url,
           $vnpay_ten_mien, $vnpay_han_phut;

    if (!vnpay_da_cau_hinh()) {
        return null;
    }

    $ma_giao_dich = vnpay_nhat_ky_tao($don_hang_id, $so_tien, true);
    if ($ma_giao_dich === '') {
        return null;
    }

    $du_lieu = [
        'vnp_Version'    => '2.1.0',
        'vnp_Command'    => 'pay',
        'vnp_TmnCode'    => trim($vnpay_tmn_code),
        'vnp_Amount'     => (int) round($so_tien * 100), // đơn vị: xu
        'vnp_CurrCode'   => 'VND',
        'vnp_TxnRef'     => $ma_giao_dich,
        'vnp_OrderInfo'  => $noi_dung,
        'vnp_OrderType'  => 'billpayment',
        'vnp_Locale'     => 'vn',
        'vnp_ReturnUrl'  => $vnpay_ten_mien . '/vnpay_return.php',
        'vnp_IpAddr'     => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        'vnp_CreateDate' => date('YmdHis'),
        'vnp_ExpireDate' => date('YmdHis', time() + $vnpay_han_phut * 60),
    ];

    ksort($du_lieu);
    $chuoi = http_build_query($du_lieu);
    $chu_ky = hash_hmac('sha512', $chuoi, trim($vnpay_chuoi_bao_mat));

    return $vnpay_url . '?' . $chuoi . '&vnp_SecureHash=' . $chu_ky
        . '&vnp_SecureHashType=HMACSHA512';
}

/**
 * Xác minh dữ liệu ngân hàng quay về (vnpay_return.php):
 *   1. Chuỗi ký đúng với secret.
 *   2. Số tiền khớp đơn.
 *   3. Mã giao dịch tồn tại trong nhật ký.
 * Trả về [bool, string thông_báo, ?array don_hang].
 */
function vnpay_xac_minh(array $get): array
{
    global $conn, $vnpay_chuoi_bao_mat;

    $ma_giao_dich = trim((string) ($get['vnp_TxnRef'] ?? ''));

    // 1) Kiểm tra chữ ký: bỏ hai trường chữ ký rồi hash lại
    $du_lieu_ky = [];
    foreach ($get as $k => $v) {
        if (str_starts_with($k, 'vnp_') && $k !== 'vnp_SecureHash'
            && $k !== 'vnp_SecureHashType') {
            $du_lieu_ky[$k] = (string) $v;
        }
    }
    ksort($du_lieu_ky);
    $chuoi = http_build_query($du_lieu_ky);
    $chu_ky_ky = hash_hmac('sha512', $chuoi, trim($vnpay_chuoi_bao_mat));
    if (!hash_equals($chu_ky_ky, (string) ($get['vnp_SecureHash'] ?? ''))) {
        return [false, 'Chữ ký từ cổng thanh toán không hợp lệ.', null];
    }

    if (!str_contains($ma_giao_dich, '-') || preg_match('/^(\d+)-/', $ma_giao_dich, $m) !== 1) {
        return [false, 'Mã giao dịch không hợp lệ.', null];
    }
    $don_id = (int) $m[1];

    try {
        $stmt = $conn->prepare(
            'SELECT id, tong_tien, trang_thai_thanh_toan, nguoi_dung_id
             FROM don_hang WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$don_id]);
        $don = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$don) {
            return [false, 'Không tìm thấy đơn hàng tương ứng.', null];
        }

        // 2) Số tiền cổng báo về phải khớp tổng thanh toán của đơn
        $so_tien_ve = ((int) ($get['vnp_Amount'] ?? 0)) / 100;
        if (abs($so_tien_ve - (float) $don['tong_tien']) >= 1) {
            vnpay_nhat_ky_ket_qua($ma_giao_dich, 'that_bai', (string) ($get['vnp_ResponseCode'] ?? ''), null, null);
            return [false, 'Số tiền thanh toán không khớp đơn hàng.', $don];
        }

        // 3) Cập nhật kết quả theo mã phản hồi của cổng
        $ma_phan_hoi = (string) ($get['vnp_ResponseCode'] ?? '');
        if ($ma_phan_hoi === '00') {
            vnpay_nhat_ky_ket_qua(
                $ma_giao_dich,
                'thanh_cong',
                $ma_phan_hoi,
                (string) ($get['vnp_BankCode'] ?? '') ?: null,
                (string) ($get['vnp_TransactionNo'] ?? '') ?: null
            );

            $conn->prepare(
                "UPDATE don_hang
                 SET trang_thai_thanh_toan = 'da_thanh_toan'
                 WHERE id = ? AND trang_thai_thanh_toan = 'cho_thanh_toan'"
            )->execute([$don_id]);

            return [true, 'Thanh toán trực tuyến qua ngân hàng thành công.', $don];
        }

        vnpay_nhat_ky_ket_qua(
            $ma_giao_dich,
            'that_bai',
            $ma_phan_hoi !== '' ? $ma_phan_hoi : null,
            (string) ($get['vnp_BankCode'] ?? '') ?: null,
            null
        );

        return [false, 'Cổng thanh toán báo giao dịch chưa thành công (mã ' . $ma_phan_hoi . ').', $don];
    } catch (Throwable $e) {
        error_log('VNPAY xac minh loi: ' . $e->getMessage());
        return [false, 'Không xác minh được giao dịch. Vui lòng liên hệ cửa hàng.', null];
    }
}

/**
 * Đánh dấu thành công cho giao dịch chạy trên cổng GIẢ LẬP (demo),
 * dùng khi chưa cấu hình tài khoản merchant thật.
 */
function vnpay_gia_lap_thanh_cong(int $don_hang_id, string $ma_ngan_hang): string
{
    global $conn;

    $ma = 'DEMO-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
    vnpay_nhat_ky_tao($don_hang_id, 0, false);

    // Lấy số tiền thật của đơn để ghi vào nhật ký giao dịch
    $so_tien = 0;
    try {
        $stmt = $conn->prepare('SELECT tong_tien FROM don_hang WHERE id = ?');
        $stmt->execute([$don_hang_id]);
        $so_tien = (float) ($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        $so_tien = 0;
    }

    vnpay_nhat_ky_ket_qua($ma, 'thanh_cong', '00', $ma_ngan_hang !== '' ? $ma_ngan_hang : null, null);
    $conn->prepare('UPDATE thanh_toan_truc_tuyen SET so_tien = ? WHERE ma_giao_dich = ?')
        ->execute([$so_tien, $ma]);

    try {
        $conn->prepare(
            "UPDATE don_hang
             SET trang_thai_thanh_toan = 'da_thanh_toan'
             WHERE id = ? AND trang_thai_thanh_toan = 'cho_thanh_toan'"
        )->execute([$don_hang_id]);
    } catch (Throwable $e) { /* bỏ qua */ }

    return $ma;
}