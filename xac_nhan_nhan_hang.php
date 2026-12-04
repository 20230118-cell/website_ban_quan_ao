<?php
/*
|--------------------------------------------------------------------------
| XÁC NHẬN NHẬN HÀNG
| Xử lý 2 nút ở trang chi tiết đơn hàng (don_hang.php) khi trạng thái
| là "giao_hang_thanh_cong":
|   - hanh_dong = xac_nhan  → đơn hàng hoàn thành, đã thanh toán
|   - hanh_dong = chua_nhan  → chuyển sang "chờ xử lý khiếu nại", admin tiếp nhận
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/cau_hinh/ket_noi.php';

yeu_cau_dang_nhap();

$duong_dan_goc = '/website_ban_quan_ao';

// Chỉ chấp nhận POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $duong_dan_goc . '/don_hang.php');
    exit;
}

csrf_kiem_tra();

$don_hang_id = (int) ($_POST['don_hang_id'] ?? 0);
$hanh_dong   = $_POST['hanh_dong'] ?? '';

if ($don_hang_id <= 0 || !in_array($hanh_dong, ['xac_nhan', 'chua_nhan'], true)) {
    thong_bao('loi', 'Yêu cầu không hợp lệ.');
    header('Location: ' . $duong_dan_goc . '/don_hang.php');
    exit;
}

// Lấy đơn hàng thuộc về người dùng đang đăng nhập
$stmt = $conn->prepare(
    'SELECT id, trang_thai, phuong_thuc_thanh_toan
     FROM don_hang
     WHERE id = ? AND nguoi_dung_id = ?
     LIMIT 1'
);
$stmt->execute([$don_hang_id, (int) $_SESSION['nguoi_dung']['id']]);
$don = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$don) {
    thong_bao('loi', 'Không tìm thấy đơn hàng của bạn.');
    header('Location: ' . $duong_dan_goc . '/don_hang.php');
    exit;
}

// Chỉ xử lý khi đơn đang ở trạng thái "giao hàng thành công"
if ($don['trang_thai'] !== 'giao_hang_thanh_cong') {
    thong_bao('loi', 'Đơn hàng hiện không ở trạng thái cho phép xác nhận.');
    header('Location: ' . $duong_dan_goc . '/don_hang.php?id=' . $don_hang_id);
    exit;
}

if ($hanh_dong === 'xac_nhan') {
    // Đơn hoàn thành
    $conn->prepare("UPDATE don_hang SET trang_thai = 'hoan_thanh' WHERE id = ?")
         ->execute([$don_hang_id]);

    // Đánh dấu đã thanh toán (COD: thu tiền khi giao; QR/MOMO: đã xác nhận chuyển khoản)
    // Bọc try/catch để nếu ENUM cột thanh toán không có giá trị 'da_thanh_toan'
    // thì trạng thái đơn hàng vẫn được cập nhật thành công.
    try {
        $conn->prepare("UPDATE don_hang SET trang_thai_thanh_toan = 'da_thanh_toan' WHERE id = ?")
             ->execute([$don_hang_id]);
    } catch (Throwable $e) {
        // Bỏ qua — trạng thái thanh toán giữ nguyên, đơn hàng vẫn hoàn thành.
    }

    thong_bao('ok', 'Cảm ơn bạn! Đơn hàng #' . $don_hang_id . ' đã được xác nhận hoàn thành.');
} else {
    // Chưa nhận được hàng → mở khiếu nại, chờ admin xử lý
    $conn->prepare("UPDATE don_hang SET trang_thai = 'cho_xu_ly_khieu_nai' WHERE id = ?")
         ->execute([$don_hang_id]);

    thong_bao(
        'ok',
        'Đã ghi nhận yêu cầu cho đơn hàng #' . $don_hang_id
        . '. Quản trị viên sẽ liên hệ với bạn trong thời gian sớm nhất.'
    );
}

header('Location: ' . $duong_dan_goc . '/don_hang.php?id=' . $don_hang_id);
exit;