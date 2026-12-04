<?php
/*
|--------------------------------------------------------------------------
| GỬI EMAIL & SMS XÁC NHẬN ĐƠN TỰ ĐỘNG (cau_hinh/thong_bao_khach.php)
|--------------------------------------------------------------------------
| Thông báo cho khách qua hai kênh sau khi hệ thống có biến động đơn hàng:
|   - Email : hàm mail() của PHP với nội dung HTML (bảng đơn hàng chi tiết).
|   - SMS   : gọi API nhà cung cấp SMS (chuẩn eSMS.vn) qua curl.
|
| Mọi gửi đều ghi vào tệp nhật ký uploads/logs/thong_bao.log để đối soát
| (kể cả khi chưa cấu hình — khi đó chỉ ghi log, coi như "mô phỏng gửi").
|
| Cấu hình thật:
|   - Email: XAMPP thường không gửi mail() được — điền SMTP trong php.ini
|     (sendmail) hoặc để log đối soát; máy chủ Linux dùng postfix thì chạy được.
|   - SMS : điền $tb_sms_api_key + $tb_sms_secret + $tb_sms_brandname lấy
|     từ nhà cung cấp (eSMS.vn hoặc hãng tương thích cùng API).
|--------------------------------------------------------------------------
*/

// ===== CẤU HÌNH THÔNG BÁO =====
$tb_email_bat       = true;                            // Bật/tắt gửi email
$tb_email_tu        = 'no-reply@fashionshop.local';    // Địa chỉ người gửi
$tb_email_ten       = 'Fashion Shop';                  // Tên hiển thị người gửi
$tb_email_bcc       = '';                              // (tuỳ chọn) BCC cho cửa hàng

$tb_sms_bat         = true;                            // Bật/tắt gửi SMS
$tb_sms_api_key     = '';                              // API key nhà cung cấp (rỗng = chỉ ghi log)
$tb_sms_secret      = '';                              // Secret key
$tb_sms_brandname   = 'FashionShop';                   // Brandname đã đăng ký
$tb_sms_url         = 'https://rest.esms.vn/MainService.svc/json/SendMultipleMessage_V4_post/';

if (!function_exists('tb_thu_muc_log')) {

    /**
     * Đảm bảo thư mục nhật ký tồn tại, trả về đường dẫn tệp log.
     */
    function tb_thu_muc_log(): string
    {
        global $duong_dan_log_thong_bao;

        $thu_muc = __DIR__ . '/../uploads/logs';
        if (!is_dir($thu_muc)) {
            @mkdir($thu_muc, 0775, true);
        }
        return $thu_muc . '/thong_bao.log';
    }
}

/**
 * Ghi một dòng nhật ký gửi thông báo.
 */
function tb_log(string $kenh, string $soan_toi, string $noi_dung, bool $ok): void
{
    $dong = sprintf(
        "[%s] %s | %s | %s | %s\n",
        date('Y-m-d H:i:s'),
        $ok ? 'OK ' : 'LỖI',
        $kenh,
        $soan_toi,
        str_replace(["\r", "\n"], ' ', $noi_dung)
    );

    @file_put_contents(tb_thu_muc_log(), $dong, FILE_APPEND | LOCK_EX);
}

/**
 * Gửi email HTML qua mail(). Luôn ghi log (cả khi thành công lẫn thất bại)
 * để môi trường XAMPP không có sendmail vẫn đối soát được.
 */
function tb_gui_email(string $email_toi, string $ho_ten, string $tieu_de, string $html): bool
{
    global $tb_email_bat, $tb_email_tu, $tb_email_ten, $tb_email_bcc;

    if (!$tb_email_bat || !filter_var($email_toi, FILTER_VALIDATE_EMAIL)) {
        tb_log('EMAIL', $email_toi, 'Bỏ qua (tắt hoặc email không hợp lệ): ' . $tieu_de, false);
        return false;
    }

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . $tb_email_ten . ' <' . $tb_email_tu . '>',
        'X-Mailer: FashionShop/PHP',
    ];
    if (trim($tb_email_bcc) !== '' && filter_var($tb_email_bcc, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Bcc: ' . $tb_email_bcc;
    }

    $html_day_du = '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"></head>'
        . '<body style="font-family:Times New Roman,serif;color:#292929;">' . $html . '</body></html>';

    $ok = @mail($email_toi, '=?UTF-8?B?' . base64_encode($tieu_de) . '?=', $html_day_du, implode("\r\n", $headers));

    tb_log('EMAIL', $email_toi, $tieu_de . ' (gửi tới ' . ($ho_ten !== '' ? $ho_ten : 'khách hàng') . ')', $ok);

    return $ok;
}

/**
 * Gửi SMS qua API nhà cung cấp (chuẩn eSMS.vn). Chưa cấu hình key → chỉ ghi log.
 */
function tb_gui_sms(string $sdt_toi, string $noi_dung): bool
{
    global $tb_sms_bat, $tb_sms_api_key, $tb_sms_secret, $tb_sms_brandname, $tb_sms_url;

    $sdt_toi = preg_replace('/[^0-9+]/', '', $sdt_toi);

    if (!$tb_sms_bat || $sdt_toi === '') {
        tb_log('SMS', $sdt_toi, 'Bỏ qua (tắt hoặc số điện thoại không hợp lệ)', false);
        return false;
    }

    // Ghi nội dung SMS vào log ở mọi trường hợp để đối soát
    tb_log('SMS', $sdt_toi, 'Chuẩn bị gửi: ' . $noi_dung, true);

    if (trim($tb_sms_api_key) === '' || trim($tb_sms_secret) === '') {
        tb_log('SMS', $sdt_toi, 'Chưa cấu hình API key — chỉ ghi log (mô phỏng gửi)', false);
        return false;
    }

    $payload = [
        'ApiKey'    => trim($tb_sms_api_key),
        'SecretKey' => trim($tb_sms_secret),
        'Content'   => $noi_dung,
        'Brandname' => $tb_sms_brandname,
        'Phone'     => $sdt_toi,
        'IsUnicode' => '1', // nội dung tiếng Việt có dấu
        'SmsType'   => '8', // SMS thương hiệu có dấu
    ];

    $ch = curl_init($tb_sms_url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);

    $phan_hoi = curl_exec($ch);
    $loi = curl_error($ch);
    curl_close($ch);

    // eSMS trả về trường CodeResult (100 = thành công); có CodeResult và không lỗi curl coi như gửi được
    $ok = $phan_hoi !== false && str_contains((string) $phan_hoi, 'CodeResult');

    tb_log('SMS', $sdt_toi, 'Phản hồi API: ' . ($phan_hoi !== false ? mb_substr((string) $phan_hoi, 0, 200) : ('Lỗi curl: ' . $loi)), $ok);

    return $ok;
}

/**
 * Dòng bảng chi tiết đơn dùng cho email.
 */
function tb_dong_chi_tiet(array $c): string
{
    $ten = $c['ten_san_pham'] !== null && $c['ten_san_pham'] !== ''
        ? $c['ten_san_pham']
        : 'Sản phẩm #' . $c['san_pham_id'];
    $bien_the = trim(($c['ten_kich_thuoc'] ?? '') . ' / ' . ($c['ten_mau_sac'] ?? ''));

    return '<tr>'
        . '<td style="padding:6px 8px;border:1px solid #e8e2dc;">' . htmlspecialchars($ten, ENT_QUOTES, 'UTF-8')
        . ($bien_the !== '/ ' ? '<br><small style="color:#6b7494">' . htmlspecialchars($bien_the, ENT_QUOTES, 'UTF-8') . '</small>' : '')
        . '</td>'
        . '<td style="padding:6px 8px;border:1px solid #e8e2dc;text-align:center;">' . (int) $c['so_luong'] . '</td>'
        . '<td style="padding:6px 8px;border:1px solid #e8e2dc;text-align:right;">'
        . number_format((float) $c['don_gia'], 0, ',', '.') . ' đ</td>'
        . '</tr>';
}

/**
 * Email xác nhận đơn hàng mới (gửi ngay sau khi khách đặt hàng thành công).
 * @return array [bool email_ok, bool sms_ok]
 */
function tb_xac_nhan_don(int $don_hang_id): array
{
    global $conn, $tb_email_ten;

    try {
        $stmt = $conn->prepare(
            'SELECT d.*, nd.ho_ten, nd.email, nd.so_dien_thoai AS sdt_tai_khoan
             FROM don_hang d
             LEFT JOIN nguoi_dung nd ON nd.id = d.nguoi_dung_id
             WHERE d.id = ? LIMIT 1'
        );
        $stmt->execute([$don_hang_id]);
        $don = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$don) {
            return [false, false];
        }

        $stmt = $conn->prepare(
            'SELECT * FROM chi_tiet_don_hang WHERE don_hang_id = ? ORDER BY id ASC'
        );
        $stmt->execute([$don_hang_id]);
        $ds_chi_tiet = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('TB xac nhan don loi: ' . $e->getMessage());
        return [false, false];
    }

    $dong_chi_tiet = implode('', array_map('tb_dong_chi_tiet', $ds_chi_tiet));
    $ten_phuong_thuc = [
        'COD'      => 'Thanh toán khi nhận hàng (COD)',
        'QR'       => 'Chuyển khoản ngân hàng (mã QR)',
        'MOMO'     => 'Ví MoMo',
        'ZALOPAY'  => 'Ví ZaloPay',
        'VNPAY'    => 'Cổng thanh toán trực tuyến ngân hàng',
    ][$don['phuong_thuc_thanh_toan']] ?? $don['phuong_thuc_thanh_toan'];

    $html = '<div style="max-width:620px;margin:0 auto;border:1px solid #e8e2dc;border-radius:12px;">'
        . '<div style="background:linear-gradient(135deg,#171b35,#3547a5);color:#fff;padding:18px 22px;border-radius:12px 12px 0 0;">'
        . '<h2 style="margin:0;font-size:20px;">' . htmlspecialchars($tb_email_ten, ENT_QUOTES, 'UTF-8') . '</h2>'
        . '<p style="margin:4px 0 0;font-size:14px;opacity:.9;">Xác nhận đơn hàng #' . (int) $don['id'] . '</p></div>'
        . '<div style="padding:18px 22px;font-size:14px;line-height:1.7;">'
        . '<p>Xin chào <b>' . htmlspecialchars($don['ho_ten_nhan'], ENT_QUOTES, 'UTF-8') . '</b>,<br>'
        . 'Cảm ơn bạn đã đặt hàng tại ' . htmlspecialchars($tb_email_ten, ENT_QUOTES, 'UTF-8')
        . '. Đơn <b>#' . (int) $don['id'] . '</b> của bạn đã được ghi nhận:</p>'
        . '<table style="border-collapse:collapse;width:100%;font-size:13px;">'
        . '<thead><tr style="background:#f7f3ef;">'
        . '<th style="padding:6px 8px;border:1px solid #e8e2dc;text-align:left;">Sản phẩm</th>'
        . '<th style="padding:6px 8px;border:1px solid #e8e2dc;">SL</th>'
        . '<th style="padding:6px 8px;border:1px solid #e8e2dc;text-align:right;">Đơn giá</th>'
        . '</tr></thead><tbody>' . $dong_chi_tiet . '</tbody></table>'
        . '<p style="margin-top:12px;">'
        . 'Phí vận chuyển: <b>' . number_format((float) ($don['phi_van_chuyen'] ?? 0), 0, ',', '.') . ' đ</b><br>'
        . 'Tiền giảm giá: <b>' . number_format((float) ($don['tien_giam_gia'] ?? 0), 0, ',', '.') . ' đ</b><br>'
        . 'Tổng thanh toán: <b style="color:#a35d4e;font-size:16px;">'
        . number_format((float) $don['tong_tien'], 0, ',', '.') . ' đ</b><br>'
        . 'Phương thức: ' . htmlspecialchars((string) $ten_phuong_thuc, ENT_QUOTES, 'UTF-8') . '<br>'
        . 'Giao tới: ' . htmlspecialchars((string) $don['dia_chi'], ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p style="color:#6b7494;font-size:13px;">Theo dõi trạng thái đơn hàng trong phần "Đơn hàng"
        trên website ' . htmlspecialchars($tb_email_ten, ENT_QUOTES, 'UTF-8') . '.</p>'
        . '</div></div>';

    $email_toi = (string) ($don['email'] ?? '');
    $email_ok = tb_gui_email($email_toi, (string) ($don['ho_ten'] ?? ''), 
        'Xác nhận đơn hàng #' . (int) $don['id'] . ' — ' . number_format((float) $don['tong_tien'], 0, ',', '.') . 'đ', $html);

    $sdt = (string) ($don['so_dien_thoai'] ?: ($don['sdt_tai_khoan'] ?? ''));
    $sms = 'Fashion Shop: Da nhan don #' . (int) $don['id'] . ' - '
        . number_format((float) $don['tong_tien'], 0, ',', '.') . 'd. '
        . 'Theo doi tai muc Don hang tren website.';
    $sms_ok = tb_gui_sms($sdt, $sms);

    return [$email_ok, $sms_ok];
}

/**
 * Email xác nhận đã nhận thanh toán trực tuyến thành công.
 */
function tb_email_thanh_toan_thanh_cong(int $don_hang_id): bool
{
    global $conn, $tb_email_ten;

    try {
        $stmt = $conn->prepare(
            'SELECT d.id, d.tong_tien, d.ho_ten_nhan, nd.email
             FROM don_hang d
             LEFT JOIN nguoi_dung nd ON nd.id = d.nguoi_dung_id
             WHERE d.id = ? LIMIT 1'
        );
        $stmt->execute([$don_hang_id]);
        $don = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$don || empty($don['email'])) {
            return false;
        }

        $html = '<div style="max-width:620px;margin:0 auto;font-size:14px;line-height:1.7;">'
            . '<h2 style="color:#a35d4e;">Đã nhận thanh toán đơn #' . (int) $don['id'] . '</h2>'
            . '<p>Xin chào <b>' . htmlspecialchars($don['ho_ten_nhan'], ENT_QUOTES, 'UTF-8') . '</b>,<br>'
            . htmlspecialchars($tb_email_ten, ENT_QUOTES, 'UTF-8') . ' đã nhận được thanh toán trực tuyến
            <b>' . number_format((float) $don['tong_tien'], 0, ',', '.') . ' đ</b> cho đơn #' . (int) $don['id'] . '.
            Cửa hàng sẽ chuẩn bị và giao hàng sớm nhất.</p></div>';

        return tb_gui_email(
            (string) $don['email'],
            (string) $don['ho_ten_nhan'],
            'Đã nhận thanh toán đơn #' . (int) $don['id'] . ' — ' . $tb_email_ten,
            $html
        );
    } catch (Throwable $e) {
        error_log('TB email thanh toan loi: ' . $e->getMessage());
        return false;
    }
}

/**
 * Mô tả tiếng Việt của một trạng thái đơn (dùng cho SMS/email biến động).
 */
function tb_mo_ta_trang_thai(string $trang_thai, ?string $phan_hoi = null): string
{
    $mo_ta = [
        'cho_xac_nhan'         => 'đang chờ cửa hàng xác nhận',
        'da_xac_nhan'          => 'đã được xác nhận, cửa hàng chuẩn bị hàng',
        'dang_lay_hang'        => 'đang được hãng vận chuyển đến lấy hàng',
        'lay_hang_thanh_cong'  => 'đã được hãng vận chuyển nhận hàng',
        'dang_giao'            => 'đang được giao tới bạn',
        'giao_hang_thanh_cong' => 'đã giao tới bạn thành công',
        'hoan_thanh'           => 'đã hoàn tất',
        'da_huy'               => 'đã bị hủy',
        'yeu_cau_hoan_tra'     => 'chờ cửa hàng xử lý yêu cầu hoàn trả',
        'da_duyet_hoan_tra'    => 'yêu cầu hoàn trả đã được duyệt, vui lòng giữ nguyên kiện hàng để trả lại',
        'da_hoan_tra'          => 'đã hoàn trả và hoàn tiền',
        'tu_choi_hoan_tra'     => 'yêu cầu hoàn trả không được chấp nhận',
        'cho_xu_ly_khieu_nai'  => 'đang chờ xử lý khiếu nại',
    ][$trang_thai] ?? null;

    if ($mo_ta === null) {
        return '';
    }

    return $phan_hoi !== null && trim($phan_hoi) !== ''
        ? $mo_ta . '. Phản hồi của cửa hàng: ' . trim($phan_hoi)
        : $mo_ta;
}

/**
 * Gửi thông báo biến động trạng thái của một đơn cho khách (email + SMS).
 * @return array [bool email_ok, bool sms_ok]
 */
function tb_thong_bao_trang_thai(int $don_hang_id, string $trang_thai_moi, ?string $phan_hoi = null): array
{
    global $conn, $tb_email_ten;

    $mo_ta = tb_mo_ta_trang_thai($trang_thai_moi, $phan_hoi);
    if ($mo_ta === '') {
        return [false, false]; // trạng thái chưa có nội dung thông báo
    }

    try {
        $stmt = $conn->prepare(
            'SELECT d.id, d.tong_tien, d.ho_ten_nhan, nd.email,
                    d.so_dien_thoai, nd.so_dien_thoai AS sdt_tai_khoan
             FROM don_hang d
             LEFT JOIN nguoi_dung nd ON nd.id = d.nguoi_dung_id
             WHERE d.id = ? LIMIT 1'
        );
        $stmt->execute([$don_hang_id]);
        $don = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$don) {
            return [false, false];
        }
    } catch (Throwable $e) {
        error_log('TB trang thai loi: ' . $e->getMessage());
        return [false, false];
    }

    $html = '<div style="max-width:620px;margin:0 auto;font-size:14px;line-height:1.7;">'
        . '<h2 style="color:#a35d4e;">Cập nhật đơn hàng #' . (int) $don['id'] . '</h2>'
        . '<p>Xin chào <b>' . htmlspecialchars($don['ho_ten_nhan'], ENT_QUOTES, 'UTF-8') . '</b>,<br>'
        . 'Đơn hàng <b>#' . (int) $don['id'] . '</b> ('
        . number_format((float) $don['tong_tien'], 0, ',', '.') . ' đ) hiện '
        . htmlspecialchars($mo_ta, ENT_QUOTES, 'UTF-8') . '.</p>'
        . '<p style="color:#6b7494;font-size:13px;">Bạn xem chi tiết trong phần "Đơn hàng"
        trên website ' . htmlspecialchars($tb_email_ten, ENT_QUOTES, 'UTF-8') . '.</p></div>';

    $email_ok = tb_gui_email(
        (string) ($don['email'] ?? ''),
        (string) ($don['ho_ten_nhan'] ?? ''),
        'Cập nhật đơn hàng #' . (int) $don['id'] . ' — ' . $tb_email_ten,
        $html
    );

    $sdt = (string) ($don['so_dien_thoai'] ?: ($don['sdt_tai_khoan'] ?? ''));

    // SMS tin nhắn thường không dấu, rút gọn nội dung
    $sms = 'Fashion Shop: Don #' . (int) $don['id'] . ' ' . $trang_thai_moi
        . ' - tong tien ' . number_format((float) $don['tong_tien'], 0, ',', '.') . 'd.';

    $sms_ok = tb_gui_sms($sdt, $sms);

    return [$email_ok, $sms_ok];
}