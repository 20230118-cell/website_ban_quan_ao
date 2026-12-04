
<?php
require_once __DIR__ . '/../cau_hinh/ket_noi.php';

// Đường dẫn gốc của website
$duong_dan_goc = '/website_ban_quan_ao';

// Tiêu đề trang
$tieu_de = $tieu_de ?? 'FASHION SHOP';

// Đường dẫn CSS
$duong_dan_css = '/website_ban_quan_ao/css/style.css';

// Đếm số lượng sản phẩm trong giỏ hàng
$so_luong_gio = array_sum($_SESSION['gio_hang'] ?? []);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($tieu_de) ?> - FASHION SHOP</title>

    <!-- CSS chính của website -->
    <link rel="stylesheet" href="<?= e($duong_dan_css) ?>">

    <!-- Font Awesome: bộ icon dùng cho menu, logo và thanh tìm kiếm -->
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <!-- CSS riêng cho header mới (icon + thanh tìm kiếm 1 hàng).
         Nhúng trực tiếp tại đây để header luôn hiển thị đúng
         kể cả khi style.css bị cũ hoặc trình duyệt giữ cache. -->
    <style id="header-moi-css">
/* ==================================
   HEADER MỚI: ICON MENU + THANH TÌM KIẾM — 1 HÀNG DUY NHẤT
   (logo trái · tìm kiếm ở giữa · menu phải)
   ================================== */

.header {
    align-items: center;
    padding: 14px 4%;
    /* Dính đầu trang: cuộn xuống vẫn hiển thị */
    position: sticky;
    top: 0;
    z-index: 900; /* dưới modal chọn biến thể (z-index: 1000) */
    box-shadow: 0 2px 12px rgba(41, 41, 41, 0.08);
}

/* Hàng header duy nhất: KHÔNG cho xuống dòng trên desktop */
.header-tren {
    display: flex;
    align-items: center;
    flex-wrap: nowrap;
    gap: 14px;
    width: 100%;
    min-width: 0;
}

/* Menu đè sang phải, LUÔN giữ 1 hàng (min-width: max-content
   khắc phục Chrome tính sai intrinsic width của nav có flex-wrap) */
.header-tren nav {
    margin-left: auto;
    flex-wrap: nowrap;
    flex-shrink: 0;
    min-width: max-content;
    row-gap: 6px;
    column-gap: 14px;
    justify-content: flex-end;
}

/* Logo kèm icon túi xách */
.logo {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.logo i {
    font-size: 22px;
    color: var(--mau-chinh);
}

/* Icon trước mỗi mục menu và nút đăng xuất */
.header nav a i,
.header nav form button i {
    margin-right: 6px;
    font-size: 14px;
    color: var(--mau-chinh);
}

.header nav a,
.header nav form button {
    display: inline-flex;
    align-items: center;
    white-space: nowrap;
}

/* Tên tài khoản dài: cắt bằng "..." thay vì làm tràn header */
.header nav a.link-tai-khoan .ten-tai-khoan {
    display: inline-block;
    max-width: 170px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* ===== THANH TÌM KIẾM Ở GIỮA =====
   Tự co giãn chiếm khoảng giữa; khi thiếu chỗ sẽ CO TRƯỚC
   (shrink 999) để menu không bị gập xuống dòng. */
.tim-kiem {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 999 1 auto;
    min-width: 210px; /* đủ chứa icon + ô nhập + nút chữ "Tìm kiếm", không bao giờ tràn đè */
    max-width: 560px;
    margin: 0 auto;
    padding: 4px 4px 4px 16px;
    border: 1.5px solid var(--mau-vien);
    border-radius: 999px;
    background: var(--mau-trang, #fff);
    box-shadow: 0 2px 10px rgba(41, 41, 41, 0.05);
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.tim-kiem:focus-within {
    border-color: var(--mau-chinh);
    box-shadow: 0 3px 14px rgba(163, 93, 78, 0.15);
}

.tim-kiem-ico {
    display: inline-flex;
    align-items: center;
    font-size: 15px;
    color: #b6b0a9;
}

.tim-kiem input {
    flex: 1;
    min-width: 40px;
    margin: 0;
    padding: 9px 0;
    border: none;
    background: transparent;
    font: inherit;
    color: inherit;
    outline: none;
    box-shadow: none;
}

.tim-kiem input::placeholder {
    color: #b6b0a9;
}

.tim-kiem button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    padding: 10px 20px;
    border: none;
    border-radius: 999px;
    background: var(--mau-chinh, #a35d4e);
    color: #fff;
    font-weight: 600;
    white-space: nowrap;
}

.tim-kiem button:hover {
    background: var(--mau-chinh, #a35d4e);
    filter: brightness(0.92);
}

.tim-kiem button i {
    font-size: 13px;
}

/* ===== MÀN HÌNH VỪA (≤1200px): thu gọn cho chắc chắn còn 1 hàng ===== */
@media (max-width: 1200px) {
    .header {
        padding: 12px 3%;
    }

    .header-tren {
        gap: 10px;
    }

    .header nav {
        gap: 8px 10px;
    }

    .header nav a i,
    .header nav form button i {
        margin-right: 4px;
        font-size: 13px;
    }

    /* Nút tìm kiếm còn icon để nhường chỗ */
    .tim-kiem button span {
        display: none;
    }

    .tim-kiem button {
        padding: 10px 14px;
    }

    /* Nút đã icon-only nên pill có thể hẹp hơn */
    .tim-kiem {
        min-width: 140px;
    }
}

/* ===== MÁY TÍNH BÀN HẸP (≤1100px): chữ menu + logo nhỏ hơn ===== */
@media (max-width: 1100px) {
    .logo {
        font-size: 20px;
        letter-spacing: 1px;
    }

    .header nav {
        gap: 6px 10px;
        font-size: 13px;
    }

    .header nav a i,
    .header nav form button i {
        margin-right: 3px;
        font-size: 12.5px;
    }
}

/* ===== BẾP HẸP CỰC ĐOAN (≤940px): cho phép menu gập trong box
   bên phải thay vì tràn ngang; thanh tìm kiếm vẫn cùng hàng logo ===== */
@media (max-width: 940px) {
    .header-tren nav {
        flex-wrap: wrap;
        flex-shrink: 1;
        min-width: 0;
    }
}

/* ===== ĐIỆN THOẠI (≤900px): xếp dọc logo · menu · tìm kiếm ===== */
@media (max-width: 900px) {
    .header-tren {
        flex-wrap: wrap;
    }

    .header-tren nav {
        order: 2;
        flex-wrap: wrap;
        margin-left: 0;
        justify-content: flex-start;
        width: 100%;
    }

    .tim-kiem {
        order: 3;
        flex: 1 1 100%;
        max-width: 100%;
    }
}

@media (max-width: 600px) {
    .header {
        padding: 12px 5%;
    }

    .header-tren {
        gap: 12px;
    }

    .tim-kiem {
        gap: 8px;
        padding-left: 13px;
    }

    .tim-kiem button {
        padding: 10px 14px;
    }

    .tim-kiem button span {
        display: none;
    }
}
    </style>
</head>

<body>

<!-- HEADER -->
<header class="header">

    <!-- Hàng trên: logo + menu điều hướng -->
    <div class="header-tren">

        <!-- Logo (kèm icon túi xách) -->
        <a class="logo" href="<?= e($duong_dan_goc) ?>/index.php">
            <i class="fa-solid fa-bag-shopping"></i>
            FASHION SHOP
        </a>

        <!-- Thanh tìm kiếm: nằm GIỮA logo và menu (gửi từ khóa tới trang sản phẩm) -->
        <form
            class="tim-kiem"
            method="get"
            action="<?= e($duong_dan_goc) ?>/san_pham.php"
            role="search"
        >
            <span class="tim-kiem-ico">
                <i class="fa-solid fa-magnifying-glass"></i>
            </span>

            <input
                type="search"
                name="tu_khoa"
                value="<?= e(trim($_GET['tu_khoa'] ?? '')) ?>"
                placeholder="Tìm áo thun, sơ mi, quần jeans, váy..."
                aria-label="Tìm kiếm sản phẩm"
            >

            <button type="submit">
                <i class="fa-solid fa-magnifying-glass"></i>
                <span>Tìm kiếm</span>
            </button>
        </form>

        <!-- Menu điều hướng (mỗi mục có icon riêng) -->
        <nav>
            <a href="<?= e($duong_dan_goc) ?>/index.php">
                <i class="fa-solid fa-house"></i>
                Trang chủ
            </a>

            <a href="<?= e($duong_dan_goc) ?>/san_pham.php">
                <i class="fa-solid fa-shirt"></i>
                Sản phẩm
            </a>

            <a
                href="<?= e($duong_dan_goc) ?>/gio_hang.php"
                class="link-gio-hang"
            >
                <i class="fa-solid fa-cart-shopping"></i>
                Giỏ hàng (<span id="so-luong-gio"><?= (int) $so_luong_gio ?></span>)
            </a>

            <?php if (da_dang_nhap()): ?>

                <!-- Đơn hàng -->
                <a href="<?= e($duong_dan_goc) ?>/don_hang.php">
                    <i class="fa-solid fa-truck-fast"></i>
                    Đơn hàng
                </a>

                <?php if (la_admin()): ?>

                    <!-- Quản trị viên vào trang quản trị -->
                    <a href="<?= e($duong_dan_goc) ?>/quan_tri/index.php">
                        <i class="fa-solid fa-gauge-high"></i>
                        Quản trị viên
                    </a>

                <?php else: ?>

                    <!-- Khách hàng vào trang tài khoản -->
                    <a
                        href="<?= e($duong_dan_goc) ?>/tai_khoan.php"
                        class="link-tai-khoan"
                    >
                        <i class="fa-solid fa-user"></i>
                        <span class="ten-tai-khoan"><?= e($_SESSION['nguoi_dung']['ho_ten'] ?? '') ?></span>
                    </a>

                <?php endif; ?>

                <!-- Đăng xuất bằng POST và CSRF -->
                <form
                    method="post"
                    action="<?= e($duong_dan_goc) ?>/dang_xuat.php"
                >
                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= e(csrf_token()) ?>"
                    >

                    <button type="submit">
                        <i class="fa-solid fa-right-from-bracket"></i>
                        Đăng xuất
                    </button>
                </form>

            <?php else: ?>

                <!-- Khi chưa đăng nhập -->
                <a href="<?= e($duong_dan_goc) ?>/dang_nhap.php">
                    <i class="fa-solid fa-right-to-bracket"></i>
                    Đăng nhập
                </a>

                <a href="<?= e($duong_dan_goc) ?>/dang_ky.php">
                    <i class="fa-solid fa-user-plus"></i>
                    Đăng ký
                </a>

            <?php endif; ?>
        </nav>

    </div>

</header>

<!-- NỘI DUNG CHÍNH -->
<main class="container">

    <!-- Thông báo thành công -->
    <?php if ($m = thong_bao('ok')): ?>
        <div class="alert success">
            <?= e($m) ?>
        </div>
    <?php endif; ?>

    <!-- Thông báo lỗi -->
    <?php if ($m = thong_bao('loi')): ?>
        <div class="alert error">
            <?= e($m) ?>
        </div>
    <?php endif; ?>