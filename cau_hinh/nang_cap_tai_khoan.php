<?php
/*
|--------------------------------------------------------------------------
| NÂNG CẤP CSDL TÀI KHOẢN (cau_hinh/nang_cap_tai_khoan.php)
|--------------------------------------------------------------------------
| Bảng nguoi_dung gốc chỉ có: id, ho_ten, email, mat_khau, vai_tro, ngay_tao.
| Trang tài khoản cần thêm 3 cột hồ sơ cá nhân:
|   - so_dien_thoai VARCHAR(20) NULL
|   - dia_chi       VARCHAR(255) NULL
|   - ngay_sinh     DATE NULL
|
| Gọi nang_cap_truong_nguoi_dung() một lần ở đầu tai_khoan.php / dang_nhap.php
| (sau khi require ket_noi.php). Cột được kiểm tra qua information_schema trước
| khi ALTER để chạy an toàn nhiều lần; mọi lỗi CSDL (thiếu quyền ALTER, DB cũ)
| đều được nuốt lại — trang vẫn chạy theo bộ cột cũ, không bao giờ chết.
|
| File co_so_du_lieu/tao_co_so_du_lieu.sql cũng đã thêm các cột này vào phần
| CREATE TABLE nguoi_dung cho các lần cài đặt mới.
|--------------------------------------------------------------------------
*/

function nang_cap_truong_nguoi_dung(): void
{
    static $da_chay = false;
    if ($da_chay) {
        return; // chỉ chạy đúng một lần trong mỗi request
    }
    $da_chay = true;

    global $conn;

    // Tên cột => lệnh ALTER tương ứng (thứ tự cột: email -> sdt -> địa chỉ -> ngày sinh)
    $cot_can_them = [
        'so_dien_thoai' => 'ALTER TABLE nguoi_dung
                            ADD COLUMN so_dien_thoai VARCHAR(20) NULL AFTER email',
        'dia_chi'       => 'ALTER TABLE nguoi_dung
                            ADD COLUMN dia_chi VARCHAR(255) NULL AFTER so_dien_thoai',
        'ngay_sinh'     => 'ALTER TABLE nguoi_dung
                            ADD COLUMN ngay_sinh DATE NULL AFTER dia_chi',
    ];

    foreach ($cot_can_them as $ten_cot => $lenh_alter) {
        try {
            // Kiểm tra cột đã tồn tại chưa (tránh lỗi 1060 Duplicate column)
            $kiem_tra = $conn->prepare(
                "SELECT COUNT(*)
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'nguoi_dung'
                   AND COLUMN_NAME = ?"
            );
            $kiem_tra->execute([$ten_cot]);

            if ((int) $kiem_tra->fetchColumn() === 0) {
                $conn->exec($lenh_alter);
            }
        } catch (Throwable $e) {
            // Không kiểm tra/ALTER được (thiếu quyền, DB lạ) → bỏ qua.
            // Các trang sẽ rơi về bộ cột cũ qua try/catch của từng truy vấn.
        }
    }
}