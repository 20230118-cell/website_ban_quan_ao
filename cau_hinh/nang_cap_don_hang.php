<?php
/*
|--------------------------------------------------------------------------
| NÂNG CẤP CSDL ĐƠN HÀNG (cau_hinh/nang_cap_don_hang.php)
|--------------------------------------------------------------------------
| Bộ code dùng các cột/trạng thái sau trên don_hang nhưng file SQL cũ
| (co_so_du_lieu/tao_co_so_du_lieu.sql) chưa có:
|   - trang_thai ENUM mở rộng: dang_lay_hang, lay_hang_thanh_cong,
|     giao_hang_thanh_cong, cho_xu_ly_khieu_nai + nhóm hoàn trả...
|   - phuong_thuc_thanh_toan  (COD / QR / MOMO / ZALOPAY)
|   - trang_thai_thanh_toan   (cho_thanh_toan / da_chuyen_khoan /
|     da_thanh_toan / da_nhan_tien / chua_thanh_toan / da_hoan_tien)
|   - qr_het_han DATETIME     (mốc hết hạn của mã QR thanh toán)
| Và trên chi_tiet_don_hang:
|   - bien_the_id, ten_san_pham, ten_kich_thuoc, ten_mau_sac
|
| Gọi don_hang_ensure() ở đầu thanh_toan.php và các trang quan trị đơn
| hàng. Mọi lệnh đều idempotent (chạy lại an toàn), lỗi CSDL được nuốt
| lại để trang không bao giờ chết.
|--------------------------------------------------------------------------
*/

if (!function_exists('don_hang_ensure')) {

function don_hang_ensure(): void
{
    static $da_chay = false;
    if ($da_chay) {
        return;
    }
    $da_chay = true;

    global $conn;

    // 1) ENUM trạng thái đơn hàng đầy đủ (MODIFY an toàn khi chạy lại)
    try {
        $conn->exec(
            "ALTER TABLE don_hang
             MODIFY trang_thai ENUM(
                 'cho_xac_nhan','da_xac_nhan','dang_lay_hang',
                 'lay_hang_thanh_cong','dang_giao','giao_hang_thanh_cong',
                 'cho_xu_ly_khieu_nai','hoan_thanh','da_huy',
                 'yeu_cau_hoan_tra','da_duyet_hoan_tra','da_hoan_tra',
                 'tu_choi_hoan_tra'
             ) NOT NULL DEFAULT 'cho_xac_nhan'"
        );
    } catch (Throwable $e) { /* bỏ qua */ }

    // 2) Các cột thanh toán của don_hang (thêm nếu chưa có)
    $cot_don = [
        'phuong_thuc_thanh_toan' =>
            "ADD COLUMN phuong_thuc_thanh_toan VARCHAR(20) NULL AFTER trang_thai",
        'trang_thai_thanh_toan' =>
            "ADD COLUMN trang_thai_thanh_toan
             ENUM('cho_thanh_toan','da_chuyen_khoan','da_thanh_toan',
                  'da_nhan_tien','chua_thanh_toan','da_hoan_tien')
             NULL DEFAULT 'cho_thanh_toan' AFTER phuong_thuc_thanh_toan",
        'qr_het_han' =>
            "ADD COLUMN qr_het_han DATETIME NULL AFTER trang_thai_thanh_toan",
    ];

    foreach ($cot_don as $ten_cot => $ddl) {
        try {
            $kt = $conn->prepare(
                "SELECT COUNT(*)
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'don_hang'
                   AND COLUMN_NAME = ?"
            );
            $kt->execute([$ten_cot]);
            if ((int) $kt->fetchColumn() === 0) {
                $conn->exec("ALTER TABLE don_hang $ddl");
            }
        } catch (Throwable $e) { /* bỏ qua */ }
    }

    // 3) Các cột snapshot của chi_tiet_don_hang (đơn cũ có thể thiếu)
    $cot_ct = [
        'bien_the_id'     => 'ADD COLUMN bien_the_id INT NULL AFTER san_pham_id',
        'ten_san_pham'    => "ADD COLUMN ten_san_pham VARCHAR(200) NULL AFTER bien_the_id",
        'ten_kich_thuoc'  => "ADD COLUMN ten_kich_thuoc VARCHAR(50) NULL AFTER ten_san_pham",
        'ten_mau_sac'     => "ADD COLUMN ten_mau_sac VARCHAR(50) NULL AFTER ten_kich_thuoc",
    ];

    foreach ($cot_ct as $ten_cot => $ddl) {
        try {
            $kt = $conn->prepare(
                "SELECT COUNT(*)
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'chi_tiet_don_hang'
                   AND COLUMN_NAME = ?"
            );
            $kt->execute([$ten_cot]);
            if ((int) $kt->fetchColumn() === 0) {
                $conn->exec("ALTER TABLE chi_tiet_don_hang $ddl");
            }
        } catch (Throwable $e) { /* bỏ qua */ }
    }
}

}