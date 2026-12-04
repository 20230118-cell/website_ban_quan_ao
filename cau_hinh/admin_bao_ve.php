<?php
/*
|--------------------------------------------------------------------------
| BẢO VỆ ADMIN (insurance)
| Nếu cau_hinh/ket_noi.php của bạn ĐÃ định nghĩa yeu_cau_admin() / la_admin()
| thì file này không làm gì cả (function_exists guard).
| Nếu CHƯA có, file này cung cấp 2 hàm đó dựa trên cột `vai_tro` của nguoi_dung.
|
| Cách dùng: ở mỗi trang admin, sau require ket_noi.php, thêm:
|   require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
|--------------------------------------------------------------------------
*/

if (!function_exists('la_admin')) {
    /**
     * Trả về true nếu người dùng đang đăng nhập có vai trò admin.
     * Sửa 'admin' thành giá trị thật trong DB của bạn nếu khác
     * (ví dụ 'quan_tri', hoặc so sánh (int)vai_tro === 1).
     */
    function la_admin(): bool
    {
        return isset($_SESSION['nguoi_dung']['vai_tro'])
            && $_SESSION['nguoi_dung']['vai_tro'] === 'admin';
    }
}

if (!function_exists('yeu_cau_admin')) {
    /**
     * Bắt buộc đăng nhập + phải là admin. Không thoả → chuyển về đăng nhập.
     */
    function yeu_cau_admin(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['nguoi_dung']['id']) || !la_admin()) {
            // Tránh loop: chuyển thẳng về trang đăng nhập khách hàng.
            header('Location: /website_ban_quan_ao/dang_nhap.php');
            exit;
        }
    }
}

/* ========================================================================
| HELPERS HIỂN THỊ TRẠNG THÁI (dùng chung cho dashboard / đơn hàng / chi tiết)
| Trả về [label, class-badge, icon Font Awesome].
| ====================================================================== */
if (!function_exists('qt_don_trang_thai_hien_thi')) {
    function qt_don_trang_thai_hien_thi($ma): array
    {
        $m = [
            'cho_xac_nhan'         => ['Chờ xác nhận',         'canhcao', 'fa-clock'],
            'da_xac_nhan'          => ['Đã xác nhận',          'info',    'fa-circle-check'],
            'dang_lay_hang'        => ['Đang lấy hàng',        'info',    'fa-box'],
            'lay_hang_thanh_cong'  => ['Lấy hàng xong',        'info',    'fa-box-open'],
            'dang_giao'            => ['Đang giao',            'info',    'fa-truck-fast'],
            'giao_hang_thanh_cong' => ['Giao thành công',      'ok',      'fa-house-circle-check'],
            'cho_xu_ly_khieu_nai'  => ['Khiếu nại',            'loi',     'fa-triangle-exclamation'],
            'hoan_thanh'           => ['Hoàn thành',           'ok',      'fa-circle-check'],
            'da_huy'               => ['Đã hủy',               'muted',   'fa-circle-xmark'],
            /* ===== HOÀN TRẢ ĐƠN HÀNG ===== */
            'yeu_cau_hoan_tra'     => ['Yêu cầu hoàn trả',     'canhcao', 'fa-rotate-left'],
            'da_duyet_hoan_tra'    => ['Đã duyệt hoàn trả',    'info',    'fa-clipboard-check'],
            'da_hoan_tra'          => ['Đã hoàn trả',          'ok',      'fa-rotate-right'],
            'tu_choi_hoan_tra'     => ['Từ chối hoàn trả',     'loi',     'fa-ban'],
        ];
        return $m[$ma] ?? [$ma ?: '—', 'muted', 'fa-circle'];
    }
}

if (!function_exists('qt_thanhtoan_hien_thi')) {
    function qt_thanhtoan_hien_thi($ma): array
    {
        $m = [
            'cho_thanh_toan'  => ['Chờ thanh toán',  'canhcao', 'fa-hourglass-half'],
            'da_thanh_toan'   => ['Đã thanh toán',   'ok',      'fa-circle-check'],
            'chua_thanh_toan' => ['Chưa thanh toán', 'loi',     'fa-circle-xmark'],
            'da_hoan_tien'    => ['Đã hoàn tiền',    'info',    'fa-money-bill-transfer'],
        ];
        return $m[$ma] ?? [$ma ?: '—', 'muted', 'fa-circle'];
    }
}

if (!function_exists('qt_badge')) {
    function qt_badge($text, $loai, $icon): string
    {
        return '<span class="qt-badge ' . e($loai) . '"><i class="fa-solid ' . e($icon) . '"></i>'
             . e($text) . '</span>';
    }
}

/* ========================================================================
| ===== NHIỀU ẢNH SẢN PHẨM — helpers dùng chung cho thêm/sửa sản phẩm =====
| ====================================================================== */
if (!function_exists('admin_luu_nhieu_anh')) {
    /**
     * Lưu nhiều ảnh tải lên từ input file dạng mảng ($field = "anh_dinh_kem[]")
     * vào thư mục uploads/san_pham. Trả về mảng tên file đã lưu
     * (mảng rỗng nếu không tải ảnh nào). Tối đa $toi_da ảnh / lần.
     * Có lỗi -> ném RuntimeException và tự xóa các file đã lưu trong lần gọi này.
     */
    function admin_luu_nhieu_anh(string $field, int $toi_da = 8): array
    {
        $ds_luu = [];
        $folder = __DIR__ . '/../uploads/san_pham/';

        if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
            throw new RuntimeException('Không thể tạo thư mục lưu ảnh sản phẩm.');
        }

        $files = $_FILES[$field] ?? null;
        if (!$files || !is_array($files['name'] ?? null)) {
            return $ds_luu; // không có ảnh nào được chọn
        }

        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        try {
            $tong = count($files['name']);

            for ($i = 0; $i < $tong; $i++) {
                $loi = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                if ($loi === UPLOAD_ERR_NO_FILE) {
                    continue; // ô rỗng -> bỏ qua
                }
                if (count($ds_luu) >= $toi_da) {
                    throw new RuntimeException(
                        'Chỉ được tải lên tối đa ' . $toi_da . ' ảnh mỗi lần.'
                    );
                }
                if ($loi !== UPLOAD_ERR_OK) {
                    throw new RuntimeException(
                        'Tải ảnh thứ ' . ($i + 1) . ' thất bại. Vui lòng thử lại.'
                    );
                }
                if ((int) $files['size'][$i] > 3 * 1024 * 1024) {
                    throw new RuntimeException(
                        'Ảnh thứ ' . ($i + 1) . ' vượt quá dung lượng 3 MB.'
                    );
                }
                $tep_tam = $files['tmp_name'][$i];
                if (!is_uploaded_file($tep_tam)) {
                    throw new RuntimeException('Tệp tải lên không hợp lệ.');
                }
                $info = getimagesize($tep_tam);
                $mime = $info['mime'] ?? '';
                if ($info === false || !isset($extensions[$mime])) {
                    throw new RuntimeException(
                        'Ảnh thứ ' . ($i + 1) . ' không hợp lệ. Chỉ chấp nhận JPG, PNG hoặc WEBP.'
                    );
                }
                $ten = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                if (!move_uploaded_file($tep_tam, $folder . $ten)) {
                    throw new RuntimeException(
                        'Không lưu được ảnh thứ ' . ($i + 1) . '.'
                    );
                }
                $ds_luu[] = $ten;
            }
        } catch (Throwable $e) {
            // Dọn dẹp các file đã lưu trong lần gọi này trước khi báo lỗi
            foreach ($ds_luu as $ten) {
                if (is_file($folder . $ten)) {
                    @unlink($folder . $ten);
                }
            }
            throw $e;
        }

        return $ds_luu;
    }
}

if (!function_exists('admin_xoa_file_anh')) {
    /** Xóa file ảnh trong uploads/san_pham (chỉ nhận tên file, chống path traversal). */
    function admin_xoa_file_anh(?string $ten_anh): void
    {
        if ($ten_anh === null || trim($ten_anh) === '') {
            return;
        }
        $ten = basename(trim($ten_anh));
        if ($ten === '' || $ten === '.' || $ten === '..') {
            return;
        }
        $duong_dan = __DIR__ . '/../uploads/san_pham/' . $ten;
        if (is_file($duong_dan)) {
            @unlink($duong_dan);
        }
    }
}