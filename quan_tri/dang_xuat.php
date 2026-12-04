<?php
/*
|--------------------------------------------------------------------------
| ĐĂNG XUẤT (admin + khách hàng dùng chung)
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../cau_hinh/ket_noi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}

session_destroy();

header('Location: /website_ban_quan_ao/dang_nhap.php');
exit;