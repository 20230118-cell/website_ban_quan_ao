<?php
/*
|--------------------------------------------------------------------------
| NÂNG CẤP CSDL SẢN PHẨM (cau_hinh/nang_cap_san_pham.php)
|--------------------------------------------------------------------------
| Tự tạo các bảng phục vụ biến thể (size/màu) và thư viện nhiều ảnh nếu
| CSDL chưa có — theo đúng pattern của cau_hinh/voucher.php (voucher_ensure):
|   1. kich_thuoc, mau_sac  (+ dữ liệu mẫu khi bảng rỗng)
|   2. san_pham_bien_the    (tồn kho theo tổ hợp size × màu)
|   3. san_pham_anh         (1 sản phẩm – nhiều ảnh, có ảnh chính)
|
| Bổ sung bảng này vào file co_so_du_lieu/tao_co_so_du_lieu.sql là tùy chọn:
| trang quản trị sản phẩm sẽ tự tạo khi chạy, nên không cần chạy SQL thủ công.
|
| Cách dùng: ở đầu them_san_pham.php / sua_san_pham.php, sau khi require
| ket_noi.php, gọi:
|   require_once __DIR__ . '/../cau_hinh/nang_cap_san_pham.php';
|   nang_cap_bien_the_anh();
|
| Mọi lỗi CSDL đều được nuốt lại (try/catch) để trang không bao giờ chết
| vì thiếu bảng — giống hành vi voucher_ensure().
|--------------------------------------------------------------------------
*/

function nang_cap_bien_the_anh(): void
{
    static $da_chay = false;
    if ($da_chay) {
        return; // chỉ chạy đúng một lần trong mỗi request
    }
    $da_chay = true;

    global $conn;

    // 1) Bảng kích thước + dữ liệu mẫu
    try {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS kich_thuoc (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ma VARCHAR(20) NULL,
                ten VARCHAR(50) NOT NULL,
                thu_tu INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        if ((int) $conn->query('SELECT COUNT(*) FROM kich_thuoc')->fetchColumn() === 0) {
            $conn->exec(
                "INSERT INTO kich_thuoc (ma, ten, thu_tu) VALUES
                 ('S',   'S',          1),
                 ('M',   'M',          2),
                 ('L',   'L',          3),
                 ('XL',  'XL',         4),
                 ('XXL', 'XXL',        5),
                 ('FS',  'Free Size',  6)"
            );
        }
    } catch (Throwable $e) {
        // Không tạo được bảng → các trang sẽ dùng mảng rỗng, không chết trang
    }

    // 2) Bảng màu sắc + dữ liệu mẫu
    try {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS mau_sac (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ma VARCHAR(20) NULL,
                ten VARCHAR(50) NOT NULL,
                ma_mau VARCHAR(9) NOT NULL DEFAULT '#cccccc',
                thu_tu INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        if ((int) $conn->query('SELECT COUNT(*) FROM mau_sac')->fetchColumn() === 0) {
            $conn->exec(
                "INSERT INTO mau_sac (ma, ten, ma_mau, thu_tu) VALUES
                 ('DEN',   'Đen',       '#222222', 1),
                 ('TRANG', 'Trắng',     '#f5f5f5', 2),
                 ('NAVY',  'Xanh navy', '#1f3a5f', 3),
                 ('DO',    'Đỏ',        '#b03a2e', 4),
                 ('BE',    'Be',        '#d9c8a9', 5),
                 ('HONG',  'Hồng',      '#e8a0b4', 6)"
            );
        }
    } catch (Throwable $e) {
        // bỏ qua
    }

    // 3) Bảng biến thể: tồn kho theo từng tổ hợp size × màu của một sản phẩm
    try {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS san_pham_bien_the (
                id INT AUTO_INCREMENT PRIMARY KEY,
                san_pham_id INT NOT NULL,
                kich_thuoc_id INT NULL,
                mau_sac_id INT NULL,
                so_luong INT NOT NULL DEFAULT 0,
                UNIQUE KEY uk_bien_the (san_pham_id, kich_thuoc_id, mau_sac_id),
                CONSTRAINT fk_bt_san_pham FOREIGN KEY (san_pham_id)
                    REFERENCES san_pham(id) ON DELETE CASCADE,
                CONSTRAINT fk_bt_kich_thuoc FOREIGN KEY (kich_thuoc_id)
                    REFERENCES kich_thuoc(id) ON DELETE SET NULL,
                CONSTRAINT fk_bt_mau_sac FOREIGN KEY (mau_sac_id)
                    REFERENCES mau_sac(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        // bỏ qua
    }

    // 4) Bảng thư viện ảnh: 1 sản phẩm – nhiều ảnh, có ảnh chính + thứ tự
    try {
        $conn->exec(
            "CREATE TABLE IF NOT EXISTS san_pham_anh (
                id INT AUTO_INCREMENT PRIMARY KEY,
                san_pham_id INT NOT NULL,
                ten_anh VARCHAR(255) NOT NULL,
                la_anh_chinh TINYINT(1) NOT NULL DEFAULT 0,
                thu_tu INT NOT NULL DEFAULT 0,
                KEY idx_anh_san_pham (san_pham_id),
                CONSTRAINT fk_anh_san_pham FOREIGN KEY (san_pham_id)
                    REFERENCES san_pham(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        // bỏ qua
    }
}