<?php
/*
|--------------------------------------------------------------------------
| XÓA SẢN PHẨM (đã sửa — hỗ trợ NHIỀU ẢNH / 1 sản phẩm nhiều ảnh)
| POST: csrf, id
| Thứ tự xử lý trong 1 transaction:
|   1. Snapshot tên sản phẩm vào chi_tiet_don_hang (đơn cũ vẫn hiển thị
|      đúng tên sau khi sản phẩm bị xóa — hiển thị ưu tiên cột snapshot).
|   2. Xóa đánh giá của sản phẩm (bảng danh_gia).
|   3. Xóa thư viện ảnh (bảng san_pham_anh — 1 sản phẩm nhiều ảnh).
|      Bỏ qua nếu DB chưa chạy nang_cap.sql (chưa có bảng này).
|   4. Xóa biến thể (không phụ thuộc FK CASCADE của DB).
|   5. Xóa sản phẩm.
| Sau khi commit mới xóa TOÀN BỘ file ảnh trên đĩa (các ảnh trong thư
| viện san_pham_anh + ảnh đại diện cột `anh` cũ, đã loại trùng lặp).
| Lỗi giữa chừng → rollback, dữ liệu đơn hàng không bao giờ bị hỏng
| nửa chừng, file ảnh chỉ bị xóa khi xóa sản phẩm thành công.
|--------------------------------------------------------------------------
*/
ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
yeu_cau_admin();

$duong_dan_goc = '/website_ban_quan_ao';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $duong_dan_goc . '/quan_tri/san_pham.php');
    exit;
}
csrf_kiem_tra();

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    thong_bao('loi', 'Sản phẩm không hợp lệ.');
    header('Location: ' . $duong_dan_goc . '/quan_tri/san_pham.php');
    exit;
}

// Lấy thông tin sản phẩm trước khi xóa
$st = $conn->prepare('SELECT ten_san_pham, anh FROM san_pham WHERE id = ? LIMIT 1');
$st->execute([$id]);
$sp = $st->fetch(PDO::FETCH_ASSOC);

if (!$sp) {
    thong_bao('loi', 'Không tìm thấy sản phẩm để xóa.');
    header('Location: ' . $duong_dan_goc . '/quan_tri/san_pham.php');
    exit;
}

$anh = $sp['anh'] ?? '';
$ten_san_pham = $sp['ten_san_pham'] ?? ('Sản phẩm #' . $id);

// Lấy danh sách ảnh trong thư viện san_pham_anh (1 sản phẩm nhiều ảnh)
// TRƯỚC khi xóa — sau khi commit vẫn còn biết file nào cần dọn trên đĩa.
$ds_anh_thu_vien = [];
$co_bang_anh = false;
try {
    $st_anh = $conn->prepare(
        'SELECT ten_anh FROM san_pham_anh WHERE san_pham_id = ?'
    );
    $st_anh->execute([$id]);
    $ds_anh_thu_vien = $st_anh->fetchAll(PDO::FETCH_COLUMN);
    $co_bang_anh = true;
} catch (Throwable $e) {
    // Bảng san_pham_anh chưa tồn tại (DB chưa chạy nang_cap.sql)
    // -> chỉ còn cột `anh` cũ để dọn file.
    $ds_anh_thu_vien = [];
    $co_bang_anh = false;
}

// Danh sách file ảnh cần xóa trên đĩa (loại trùng lặp giữa cột `anh` cũ
// và thư viện — ảnh đại diện thường chính là 1 ảnh trong thư viện).
$ds_file_can_xoa = [];
if (!empty($anh)) {
    $ds_file_can_xoa[] = basename((string) $anh);
}
foreach ($ds_anh_thu_vien as $ten_anh) {
    $ten = basename((string) $ten_anh);
    if ($ten !== '' && !in_array($ten, $ds_file_can_xoa, true)) {
        $ds_file_can_xoa[] = $ten;
    }
}

try {
    $conn->beginTransaction();

    // 1. Snapshot tên sản phẩm vào các dòng chi tiết đơn hàng chưa có tên
    //    → đơn hàng cũ vẫn hiện đúng tên dù sản phẩm đã bị xóa.
    $snap = $conn->prepare(
        "UPDATE chi_tiet_don_hang
         SET ten_san_pham = ?
         WHERE san_pham_id = ?
           AND (ten_san_pham IS NULL OR ten_san_pham = '')"
    );
    $snap->execute([$ten_san_pham, $id]);

    // 2. Xóa đánh giá thuộc sản phẩm (bảng danh_gia — phần đánh giá sản phẩm)
    $del_dg = $conn->prepare('DELETE FROM danh_gia WHERE san_pham_id = ?');
    $del_dg->execute([$id]);

    // 3. Xóa thư viện ảnh thuộc sản phẩm (bảng san_pham_anh — nhiều ảnh).
    //    Chỉ chạy khi bảng tồn tại, không phụ thuộc FK CASCADE của DB.
    if ($co_bang_anh) {
        $del_anh = $conn->prepare('DELETE FROM san_pham_anh WHERE san_pham_id = ?');
        $del_anh->execute([$id]);
    }

    // 4. Xóa biến thể trước (không phụ thuộc FK ON DELETE CASCADE của DB)
    $del_bt = $conn->prepare('DELETE FROM san_pham_bien_the WHERE san_pham_id = ?');
    $del_bt->execute([$id]);

    // 5. Xóa sản phẩm
    $del = $conn->prepare('DELETE FROM san_pham WHERE id = ?');
    $del->execute([$id]);

    if ($del->rowCount() === 0) {
        throw new RuntimeException('Sản phẩm không còn tồn tại hoặc đã bị xóa trước đó.');
    }

    $conn->commit();

    // Xóa TOÀN BỘ file ảnh SAU khi commit (thư viện nhiều ảnh + ảnh cũ).
    // Dùng helper dùng chung admin_xoa_file_anh(): chỉ nhận tên file
    // (chống path traversal) và tự bỏ qua file không tồn tại.
    foreach ($ds_file_can_xoa as $ten_file_anh) {
        admin_xoa_file_anh($ten_file_anh);
    }

    thong_bao('ok', 'Đã xóa sản phẩm "' . $ten_san_pham . '" (kèm '
        . count($ds_file_can_xoa) . ' file ảnh). Lịch sử đơn hàng cũ vẫn giữ nguyên.');
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    thong_bao('loi', 'Không thể xóa sản phẩm: ' . $e->getMessage());
}

header('Location: ' . $duong_dan_goc . '/quan_tri/san_pham.php');
exit;