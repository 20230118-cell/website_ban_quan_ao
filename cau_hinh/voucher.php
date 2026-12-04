<?php
/*
|--------------------------------------------------------------------------
| VOUCHER — MÃ GIẢM GIÁ & MÃ VẬN CHUYỂN (cau_hinh/voucher.php)
|--------------------------------------------------------------------------
| Gồm các hàm dùng chung cho:
|   - index.php        : hiển thị bảng voucher trên trang chủ
|   - thanh_toan.php   : áp voucher khi đặt hàng (validate + tính tiền)
|   - quan_tri/voucher.php : quản trị thêm / sửa / xóa voucher
|
| Bảng `voucher` và các cột đơn hàng (phi_van_chuyen, tien_giam_gia,
| voucher_giam_gia, voucher_van_chuyen) được TỰ TẠO nếu chưa có, nên
| không cần chạy SQL thủ công. File co_so_du_lieu/nang_cap_voucher.sql
| chỉ là bản dự phòng nếu muốn tạo bằng phpMyAdmin.
|--------------------------------------------------------------------------
*/

/**
 * Tự tạo bảng voucher, dữ liệu mẫu và các cột voucher trên don_hang
 * nếu chưa tồn tại. Chỉ chạy đúng một lần trong mỗi request, lỗi bị
 * nuốt lại để trang không bao giờ chết vì thiếu bảng.
 */
function voucher_ensure(): void
{
    static $da_chay = false;
    if ($da_chay) {
        return;
    }
    $da_chay = true;

    global $conn;

    // 1) Tạo bảng voucher
    try {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS voucher (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ma VARCHAR(30) NOT NULL UNIQUE,
                loai ENUM('giam_gia','van_chuyen') NOT NULL,
                kieu_giam ENUM('phan_tram','tien_mat','freeship','giam_phi') NOT NULL,
                gia_tri DECIMAL(12,2) NOT NULL DEFAULT 0,
                giam_toi_da DECIMAL(12,2) NULL,
                don_toi_thieu DECIMAL(12,2) NOT NULL DEFAULT 0,
                so_luong INT NOT NULL DEFAULT 0,
                da_dung INT NOT NULL DEFAULT 0,
                ngay_het_han DATE NULL,
                ghi_chu VARCHAR(255) NULL,
                kich_hoat TINYINT(1) NOT NULL DEFAULT 1,
                ngay_tao TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        return; // không tạo được bảng → các hàm khác sẽ trả về rỗng
    }

    // 2) Chèn dữ liệu mẫu nếu bảng rỗng (mã đã có sẽ được giữ nguyên)
    try {
        if ((int) $conn->query('SELECT COUNT(*) FROM voucher')->fetchColumn() === 0) {
            $conn->exec(
                "INSERT INTO voucher
                 (ma, loai, kieu_giam, gia_tri, giam_toi_da, don_toi_thieu,
                  so_luong, ngay_het_han, ghi_chu)
                 VALUES
                 ('GIAM10',  'giam_gia',   'phan_tram', 10,     50000,  200000, 0, DATE_ADD(CURDATE(), INTERVAL 60 DAY), 'Giảm 10% tối đa 50.000đ cho đơn từ 200.000đ'),
                 ('GIAM30K', 'giam_gia',   'tien_mat',  30000,  NULL,   300000, 0, DATE_ADD(CURDATE(), INTERVAL 45 DAY), 'Giảm 30.000đ cho đơn từ 300.000đ'),
                 ('SALE50',  'giam_gia',   'phan_tram', 50,     100000, 500000, 50, DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'Sale sốc: giảm 50% tối đa 100.000đ cho đơn từ 500.000đ'),
                 ('FREESHIP','van_chuyen', 'freeship',  0,      NULL,   150000, 0, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Miễn phí vận chuyển cho đơn từ 150.000đ'),
                 ('SHIP15K', 'van_chuyen', 'giam_phi',  15000,  NULL,   100000, 100, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Giảm 15.000đ phí vận chuyển cho đơn từ 100.000đ')"
            );
        }
    } catch (Throwable $e) {
        // bỏ qua, dữ liệu mẫu không bắt buộc
    }

    // 3) Bổ sung cột voucher cho don_hang nếu thiếu (DB cũ)
    try {
        $cot_co = $conn->query(
            "SELECT COLUMN_NAME
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'don_hang'
               AND COLUMN_NAME IN
                   ('phi_van_chuyen','tien_giam_gia','voucher_giam_gia','voucher_van_chuyen',
                    'link_google_map')"
        )->fetchAll(PDO::FETCH_COLUMN);

        $cot_co = array_flip($cot_co);

        $cot_can_them = [
            'phi_van_chuyen'    => 'phi_van_chuyen DECIMAL(12,2) NULL AFTER tong_tien',
            'tien_giam_gia'     => 'tien_giam_gia DECIMAL(12,2) NULL AFTER phi_van_chuyen',
            'voucher_giam_gia'  => 'voucher_giam_gia VARCHAR(30) NULL AFTER tien_giam_gia',
            'voucher_van_chuyen'=> 'voucher_van_chuyen VARCHAR(30) NULL AFTER voucher_giam_gia',
            'link_google_map'   => 'link_google_map VARCHAR(600) NULL AFTER dia_chi',
        ];

        foreach ($cot_can_them as $ten_cot => $ddl) {
            if (!isset($cot_co[$ten_cot])) {
                $conn->exec("ALTER TABLE don_hang ADD COLUMN $ddl");
            }
        }
    } catch (Throwable $e) {
        // bỏ qua: nếu không thêm được cột, đơn vẫn đặt được theo cách cũ
    }
}

/**
 * Danh sách voucher đang hoạt động (hiển thị trang chủ + trang thanh toán).
 * Ưu đãi còn hạn: kich_hoat = 1, chưa hết hạn, còn số lượng (0 = vô hạn).
 * Trả về [] nếu DB có vấn đề để trang vẫn chạy bình thường.
 */
function voucher_danh_sach_hien_thi(): array
{
    global $conn;

    try {
        voucher_ensure();

        return $conn->query(
            "SELECT id, ma, loai, kieu_giam, gia_tri, giam_toi_da,
                    don_toi_thieu, so_luong, da_dung, ngay_het_han, ghi_chu, kich_hoat
             FROM voucher
             WHERE kich_hoat = 1
               AND (ngay_het_han IS NULL OR ngay_het_han >= CURDATE())
               AND (so_luong = 0 OR da_dung < so_luong)
             ORDER BY loai ASC, don_toi_thieu ASC, id ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Lấy một voucher theo mã (chấp nhận cả chữ thường).
 */
function voucher_lay_theo_ma(string $ma): ?array
{
    global $conn;

    $ma = strtoupper(trim($ma));
    if ($ma === '' || mb_strlen($ma) > 30) {
        return null;
    }

    try {
        voucher_ensure();

        $stmt = $conn->prepare(
            'SELECT id, ma, loai, kieu_giam, gia_tri, giam_toi_da,
                    don_toi_thieu, so_luong, da_dung, ngay_het_han, ghi_chu, kich_hoat
             FROM voucher
             WHERE UPPER(ma) = ?
             LIMIT 1'
        );
        $stmt->execute([$ma]);
        $vc = $stmt->fetch(PDO::FETCH_ASSOC);

        return $vc !== false ? $vc : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Kiểm tra voucher có dùng được cho đơn hàng giá trị $tong_hang không.
 * Trả về chuỗi rỗng nếu hợp lệ, ngược lại là thông báo lỗi tiếng Việt.
 */
function voucher_kiem_tra(array $vc, float $tong_hang): string
{
    // "kich_hoat" có thể thiếu ở mảng lấy từ voucher_danh_sach_hien_thi()
    // (đã lọc WHERE kich_hoat = 1 từ SQL) → coi như đang hoạt động
    if ((int) ($vc['kich_hoat'] ?? 1) !== 1) {
        return 'Mã "' . $vc['ma'] . '" đã bị tắt hoạt động.';
    }

    if ($vc['ngay_het_han'] !== null && (string) $vc['ngay_het_han'] < date('Y-m-d')) {
        return 'Mã "' . $vc['ma'] . '" đã hết hạn sử dụng.';
    }

    if ((int) $vc['so_luong'] > 0 && (int) $vc['da_dung'] >= (int) $vc['so_luong']) {
        return 'Mã "' . $vc['ma'] . '" đã hết lượt sử dụng.';
    }

    if ((float) $vc['don_toi_thieu'] > 0 && $tong_hang < (float) $vc['don_toi_thieu']) {
        return 'Mã "' . $vc['ma'] . '" chỉ áp dụng cho đơn từ '
            . tien($vc['don_toi_thieu']) . ' (giỏ hiện tại: ' . tien($tong_hang) . ').';
    }

    return '';
}

/**
 * Phí vận chuyển cơ bản: 30.000đ, miễn phí cho đơn từ 500.000đ
 * (khớp với thông báo "Miễn phí vận chuyển cho đơn hàng từ 500.000đ").
 */
function voucher_phi_van_chuyen_co_ban(float $tong_hang): float
{
    return $tong_hang >= 500000 ? 0 : 30000;
}

/**
 * Tính tiền với voucher đã chọn.
 * @param array|null $gg voucher giảm giá (loai = 'giam_gia') hoặc null
 * @param array|null $vc voucher vận chuyển (loai = 'van_chuyen') hoặc null
 * @return array [phi_van_chuyen, tien_giam_gia, tong_thanh_toan]
 */
function voucher_tinh_tien(float $tong_hang, ?array $gg, ?array $vc): array
{
    $phi_vc = voucher_phi_van_chuyen_co_ban($tong_hang);

    // 1) Voucher vận chuyển
    if ($vc !== null && $vc['loai'] === 'van_chuyen') {
        if ($vc['kieu_giam'] === 'freeship') {
            $phi_vc = 0;
        } elseif ($vc['kieu_giam'] === 'giam_phi') {
            $phi_vc = max(0, $phi_vc - (float) $vc['gia_tri']);
        }
    }

    // 2) Voucher giảm giá (tính trên tiền hàng, không gồm phí ship)
    $tien_giam = 0;
    if ($gg !== null && $gg['loai'] === 'giam_gia') {
        if ($gg['kieu_giam'] === 'phan_tram') {
            $tien_giam = $tong_hang * ((float) $gg['gia_tri'] / 100);
            if ($gg['giam_toi_da'] !== null) {
                $tien_giam = min($tien_giam, (float) $gg['giam_toi_da']);
            }
        } elseif ($gg['kieu_giam'] === 'tien_mat') {
            $tien_giam = (float) $gg['gia_tri'];
        }
        $tien_giam = min($tien_giam, $tong_hang); // không giảm âm
    }

    $tong_cuoi = max(0, $tong_hang + $phi_vc - $tien_giam);

    return [$phi_vc, $tien_giam, $tong_cuoi];
}

/**
 * Tăng lượt dùng của các voucher sau khi đơn được tạo thành công.
 * Gọi bên trong transaction, cập nhật có điều kiện để không vượt so_luong.
 */
function voucher_tang_da_dung(?array $gg, ?array $vc): void
{
    global $conn;

    foreach ([$gg, $vc] as $voucher) {
        if ($voucher === null) {
            continue;
        }

        $stmt = $conn->prepare(
            'UPDATE voucher
             SET da_dung = da_dung + 1
             WHERE id = ?
               AND (so_luong = 0 OR da_dung < so_luong)'
        );
        $stmt->execute([(int) $voucher['id']]);
    }
}

/**
 * Mô tả ngắn gọn giá trị ưu đãi để hiển thị trên thẻ voucher.
 */
function voucher_mo_ta_gia_tri(array $vc): string
{
    if ($vc['kieu_giam'] === 'phan_tram') {
        $mo_ta = 'Giảm ' . number_format((float) $vc['gia_tri'], 0, ',', '.') . '%';
        if ($vc['giam_toi_da'] !== null) {
            $mo_ta .= ' tối đa ' . tien($vc['giam_toi_da']);
        }
        return $mo_ta;
    }

    if ($vc['kieu_giam'] === 'tien_mat') {
        return 'Giảm ' . tien($vc['gia_tri']);
    }

    if ($vc['kieu_giam'] === 'freeship') {
        return 'Miễn phí vận chuyển';
    }

    return 'Giảm ' . tien($vc['gia_tri']) . ' phí ship';
}