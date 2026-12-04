<?php
/*
|--------------------------------------------------------------------------
| XỬ LÝ ẢNH SẢN PHẨM (admin) — 1 sản phẩm nhiều ảnh
| POST: csrf, hanh_dong (dat_chinh | xoa), anh_id, san_pham_id
| - dat_chinh: đặt ảnh trong thư viện làm ảnh đại diện
|              (đồng bộ cột san_pham.anh để mọi trang hiển thị dùng chung)
| - xoa      : gỡ ảnh khỏi thư viện + xóa file; nếu ảnh vừa xóa là ảnh chính
|              thì ảnh chính mới = ảnh đầu tiên còn lại (hoặc NULL)
| Sau đó chuyển về sua_san_pham.php?id=...
|--------------------------------------------------------------------------
*/
ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
yeu_cau_admin();

$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_quan_tri = $duong_dan_goc . '/quan_tri';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $duong_dan_quan_tri . '/san_pham.php');
    exit;
}
csrf_kiem_tra();

$hanh_dong  = $_POST['hanh_dong'] ?? '';
$anh_id     = filter_var($_POST['anh_id'] ?? null, FILTER_VALIDATE_INT);
$sp_id      = filter_var($_POST['san_pham_id'] ?? null, FILTER_VALIDATE_INT);

if (!$anh_id || $anh_id < 1 || !$sp_id || $sp_id < 1
    || !in_array($hanh_dong, ['dat_chinh', 'xoa'], true)) {
    thong_bao('loi', 'Yêu cầu không hợp lệ.');
    header('Location: ' . $duong_dan_quan_tri . '/sua_san_pham.php?id=' . ($sp_id ?: 0));
    exit;
}

try {
    // Lấy ảnh trong thư viện + xác nhận thuộc đúng sản phẩm
    $stmt = $conn->prepare(
        'SELECT id, san_pham_id, ten_anh, la_anh_chinh
         FROM san_pham_anh
         WHERE id = ? AND san_pham_id = ?
         LIMIT 1'
    );
    $stmt->execute([$anh_id, $sp_id]);
    $anh = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$anh) {
        throw new RuntimeException('Không tìm thấy ảnh cần xử lý.');
    }

    $ten_anh = basename((string) $anh['ten_anh']);
    $la_chinh = (int) $anh['la_anh_chinh'] === 1;

    if ($hanh_dong === 'dat_chinh') {
        if ($la_chinh) {
            thong_bao('ok', 'Ảnh này đã là ảnh chính của sản phẩm.');
            header('Location: ' . $duong_dan_quan_tri . '/sua_san_pham.php?id=' . $sp_id);
            exit;
        }

        $conn->beginTransaction();

        // Bỏ cờ chính của mọi ảnh hiện tại
        $conn->prepare('UPDATE san_pham_anh SET la_anh_chinh = 0 WHERE san_pham_id = ?')
             ->execute([$sp_id]);
        // Đặt cờ chính cho ảnh được chọn (đưa lên đầu thư viện)
        $conn->prepare('UPDATE san_pham_anh SET la_anh_chinh = 1, thu_tu = 0 WHERE id = ?')
             ->execute([$anh_id]);
        // Đồng bộ cột anh cũ của san_pham
        $conn->prepare('UPDATE san_pham SET anh = ? WHERE id = ?')
             ->execute([$ten_anh, $sp_id]);

        $conn->commit();

        thong_bao('ok', 'Đã đặt ảnh làm ảnh chính của sản phẩm #' . $sp_id . '.');
    } else {
        // ---- XÓA ẢNH ----
        $conn->beginTransaction();

        $conn->prepare('DELETE FROM san_pham_anh WHERE id = ?')
             ->execute([$anh_id]);

        // Nếu vừa xóa ảnh chính -> chọn ảnh chính mới (ảnh đầu tiên còn lại)
        if ($la_chinh) {
            $stmt_next = $conn->prepare(
                'SELECT ten_anh FROM san_pham_anh
                 WHERE san_pham_id = ?
                 ORDER BY la_anh_chinh DESC, thu_tu ASC, id ASC
                 LIMIT 1'
            );
            $stmt_next->execute([$sp_id]);
            $anh_moi = $stmt_next->fetchColumn();

            $conn->prepare('UPDATE san_pham SET anh = ? WHERE id = ?')
                 ->execute([$anh_moi !== false ? basename((string) $anh_moi) : null, $sp_id]);

            if ($anh_moi !== false) {
                // Đảm bảo ảnh kế nhiệm có cờ chính
                $conn->prepare(
                    'UPDATE san_pham_anh SET la_anh_chinh = 1
                     WHERE san_pham_id = ? AND ten_anh = ?'
                )->execute([$sp_id, basename((string) $anh_moi)]);
            }
        }

        $conn->commit();

        // Xóa file sau khi giao dịch thành công (giữ mã khóa dọn dẹp khi lỗi)
        admin_xoa_file_anh($ten_anh);

        thong_bao('ok', 'Đã xóa ảnh khỏi sản phẩm #' . $sp_id . '.');
    }
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log('Lỗi xử lý ảnh sản phẩm: ' . $e->getMessage());
    thong_bao('loi', 'Không thể xử lý ảnh. Vui lòng thử lại.');
}

header('Location: ' . $duong_dan_quan_tri . '/sua_san_pham.php?id=' . $sp_id);
exit;