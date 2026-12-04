
<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

// Chỉ xử lý đăng xuất bằng phương thức POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Kiểm tra mã CSRF
csrf_kiem_tra();

// Xóa toàn bộ dữ liệu phiên đăng nhập
$_SESSION = [];

// Xóa cookie session trên trình duyệt
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $p['path'],
            'domain' => $p['domain'],
            'secure' => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]
    );
}

// Hủy phiên đăng nhập
session_destroy();

// Chuyển về trang chủ
header('Location: index.php');
exit;
?>
