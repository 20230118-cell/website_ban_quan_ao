
<?php
require_once __DIR__ . '/../cau_hinh/ket_noi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: don_hang.php');
    exit;
}

if (empty($_SESSION['nguoi_dung']['id'])) {
    header('Location: ../dang_nhap.php');
    exit;
}

$nguoi_dung_id = (int) $_SESSION['nguoi_dung']['id'];
$don_hang_id = filter_input(INPUT_POST, 'don_hang_id', FILTER_VALIDATE_INT);
$hanh_dong = $_POST['hanh_dong'] ?? '';

try {
    // Kiểm tra CSRF bằng hàm dùng chung của dự án.
    csrf_kiem_tra($_POST['csrf_token'] ?? '');

    if (!$don_hang_id || !in_array(
        $hanh_dong,
        ['xac_nhan', 'chua_nhan'],
        true
    )) {
        throw new RuntimeException('Thông tin xác nhận không hợp lệ.');
    }

    $pdo->beginTransaction();

    // Chỉ truy vấn đơn hàng thuộc tài khoản đang đăng nhập.
    $sql = "SELECT id, trang_thai
            FROM don_hang
            WHERE id = :id
              AND nguoi_dung_id = :nguoi_dung_id
            FOR UPDATE";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id' => $don_hang_id,
        ':nguoi_dung_id' => $nguoi_dung_id
    ]);

    $don_hang = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$don_hang) {
        throw new RuntimeException(
            'Không tìm thấy đơn hàng hoặc bạn không có quyền thao tác.'
        );
    }

    if ($don_hang['trang_thai'] !== 'giao_hang_thanh_cong') {
        throw new RuntimeException(
            'Đơn hàng chưa ở trạng thái giao hàng thành công.'
        );
    }

    if ($hanh_dong === 'xac_nhan') {
        $stmt = $pdo->prepare(
            "UPDATE don_hang
             SET trang_thai = 'hoan_thanh'
             WHERE id = :id
               AND nguoi_dung_id = :nguoi_dung_id
               AND trang_thai = 'giao_hang_thanh_cong'"
        );

        $stmt->execute([
            ':id' => $don_hang_id,
            ':nguoi_dung_id' => $nguoi_dung_id
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(
                'Không thể xác nhận hoàn thành đơn hàng.'
            );
        }

        $thong_bao = 'Bạn đã xác nhận nhận hàng. Đơn hàng đã hoàn thành.';
        $loai_thong_bao = 'thanh_cong';
    } else {
        // Đơn hàng vẫn ở trạng thái giao hàng thành công,
        // không tự chuyển sang hoàn thành.
        $stmt = $pdo->prepare(
            "UPDATE don_hang
             SET trang_thai = 'cho_xu_ly_khieu_nai'
             WHERE id = :id
               AND nguoi_dung_id = :nguoi_dung_id
               AND trang_thai = 'giao_hang_thanh_cong'"
        );

        $stmt->execute([
            ':id' => $don_hang_id,
            ':nguoi_dung_id' => $nguoi_dung_id
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(
                'Không thể ghi nhận yêu cầu kiểm tra đơn hàng.'
            );
        }

        $thong_bao = 'Đã ghi nhận thông báo chưa nhận được hàng. Bộ phận hỗ trợ cần kiểm tra đơn hàng của bạn.';
        $loai_thong_bao = 'canh_bao';
    }

    $pdo->commit();

    if (function_exists('thong_bao')) {
        thong_bao($loai_thong_bao, $thong_bao);
    }

    header('Location: don_hang.php');
    exit;

} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if (function_exists('thong_bao')) {
        thong_bao('loi', $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Có lỗi xảy ra khi xử lý đơn hàng.');
    } else {
        $_SESSION['thong_bao_loi'] = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Có lỗi xảy ra khi xử lý đơn hàng.';
    }

    header('Location: don_hang.php');
    exit;
}
