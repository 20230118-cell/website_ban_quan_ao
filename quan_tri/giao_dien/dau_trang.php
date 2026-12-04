<?php
/*
|--------------------------------------------------------------------------
| HEADER ADMIN (quan_tri/giao_dien/dau_trang.php)
| Mở HTML, nạp Font Awesome 6 + CSS qt-* tự chứa (KHÔNG dùng css/style.css của khách hàng), vẽ sidebar có icon + topbar,
| mở <main>. Các trang admin chỉ việc render nội dung rồi require chan_trang.php.
| Biến kỳ vọng: $tieu_de (tiêu đề trang).
|--------------------------------------------------------------------------
*/
$tieu_de = $tieu_de ?? 'Quản trị';

// Trang hiện tại để đánh dấu nav active
$ten_file = basename($_SERVER['SCRIPT_NAME'] ?? '');

 $qt_nav = [
    ['index.php',              'fa-solid fa-gauge-high',       'Dashboard',     'index'],
    ['san_pham.php',           'fa-solid fa-box-open',         'Sản phẩm',      'sp'],
    ['don_hang.php',           'fa-solid fa-receipt',          'Đơn hàng',      'dh'],
    ['danh_muc.php',           'fa-solid fa-tags',             'Danh mục',      'dm'],
    ['voucher.php',            'fa-solid fa-ticket',           'Voucher',       'vc'],
    ['danh_gia.php',           'fa-solid fa-star',             'Đánh giá',      'dg'],
    ['khach_hang.php',         'fa-solid fa-users',            'Khách hàng',    'kh'],
    ['bao_cao.php',            'fa-solid fa-chart-line',       'Báo cáo thống kê','bc'],
];

// Nhóm file nào thuộc nav nào
 $qt_nhom = [
    'index' => ['index.php'],
    'sp'    => ['san_pham.php', 'them_san_pham.php', 'sua_san_pham.php', 'xoa_san_pham.php'],
    'dh'    => ['don_hang.php', 'chi_tiet_don_hang.php', 'cap_nhat_trang_thai.php'],
    'dm'    => ['danh_muc.php'],
    'vc'    => ['voucher.php'],
    'dg'    => ['danh_gia.php'],
    'kh'    => ['khach_hang.php'],
    'bc'    => ['bao_cao.php'],
];
$qt_active = '';
foreach ($qt_nhom as $k => $files) {
    if (in_array($ten_file, $files, true)) { $qt_active = $k; break; }
}

$ten_admin = e($_SESSION['nguoi_dung']['ho_ten'] ?? 'Quản trị viên');
$duong_dan_goc = $duong_dan_goc ?? '/website_ban_quan_ao';
$duong_dan_qt  = $duong_dan_goc . '/quan_tri';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($tieu_de) ?> — Quản trị Fashion Shop</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root{
            --qt-sidebar:#1e2436; --qt-sidebar-2:#272f48; --qt-sidebar-line:#323b58;
            --qt-accent:#a35d4e; --qt-accent-dark:#8a4a3e; --qt-accent-soft:#f6e9e5;
            --qt-bg:#f4f6fb; --qt-card:#fff; --qt-border:#e7eaf2; --qt-border-2:#eef1f7;
            --qt-text:#1f2433; --qt-muted:#737b91; --qt-muted-2:#9aa1b5;
            --qt-ok:#16a34a; --qt-loi:#dc2626; --qt-canhcao:#d97706; --qt-info:#2563eb;
            --qt-ok-soft:#e7f6ec; --qt-loi-soft:#fbe7e7; --qt-canhcao-soft:#fdf2e0; --qt-info-soft:#e6efff;
            --qt-shadow:0 8px 24px #171c3320;
            /* tương đương biến khách hàng (insurance: code cũ dùng var(--mau-*) vẫn giải được) */
            --mau-chu:#1f2433; --mau-chinh:#a35d4e; --mau-nen:#f4f6fb; --mau-vien:#e7eaf2; --mau-trang:#fff;
        }
        *{box-sizing:border-box}
        body{margin:0;background:var(--qt-bg);color:var(--qt-text);font:14px/1.55 "Segoe UI",Arial,sans-serif}
        a{color:var(--qt-accent);text-decoration:none}
        a:hover{text-decoration:underline}

        /* ===== LAYOUT ===== */
        .qt-app{display:flex;min-height:100vh}
        .qt-sidebar{
            position:fixed;top:0;left:0;bottom:0;width:248px;
            background:linear-gradient(180deg,var(--qt-sidebar),var(--qt-sidebar-2));
            color:#cfd5e8;display:flex;flex-direction:column;z-index:40;
        }
        .qt-brand{
            display:flex;align-items:center;gap:12px;padding:20px 18px;
            border-bottom:1px solid var(--qt-sidebar-line);color:#fff;
        }
        .qt-brand-logo{
            width:40px;height:40px;border-radius:11px;flex-shrink:0;
            background:linear-gradient(135deg,var(--qt-accent),var(--qt-accent-dark));
            display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px;
            box-shadow:0 4px 12px #a35d4e66;
        }
        .qt-brand b{display:block;font-size:15px;line-height:1.2}
        .qt-brand small{color:#9aa3bd;font-size:11px}

        .qt-nav{display:block;flex:1;padding:14px 12px;overflow-y:auto}
        .qt-nav-section{font-size:10px;letter-spacing:1.5px;text-transform:uppercase;color:#6b7494;padding:14px 12px 6px}
        .qt-nav-item{
            display:flex;align-items:center;gap:13px;padding:11px 14px;margin-bottom:3px;
            border-radius:10px;color:#cfd5e8;font-weight:500;font-size:14px;cursor:pointer;
            transition:.15s;
        }
        .qt-nav-item i{width:18px;text-align:center;font-size:15px;color:#8b93b0}
        .qt-nav-item:hover{background:var(--qt-sidebar-line);color:#fff;text-decoration:none}
        .qt-nav-item:hover i{color:#fff}
        .qt-nav-item.active{
            background:linear-gradient(90deg,var(--qt-accent),var(--qt-accent-dark));
            color:#fff;box-shadow:0 4px 12px #a35d4e55;
        }
        .qt-nav-item.active i{color:#fff}

        .qt-main{flex:1;margin-left:248px;display:flex;flex-direction:column;min-width:0}

        .qt-topbar{
            position:sticky;top:0;z-index:30;display:flex;align-items:center;justify-content:space-between;
            gap:16px;padding:14px 24px;background:#fff;border-bottom:1px solid var(--qt-border);
        }
        .qt-topbar h1{margin:0;font-size:18px;color:var(--qt-text);display:flex;align-items:center;gap:10px}
        .qt-topbar h1 i{color:var(--qt-accent)}
        .qt-admin-chip{
            display:flex;align-items:center;gap:9px;padding:6px 12px 6px 8px;border-radius:30px;
            background:var(--qt-accent-soft);color:var(--qt-accent-dark);font-weight:600;font-size:13px;
        }
        .qt-admin-chip i{width:26px;height:26px;border-radius:50%;background:var(--qt-accent);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px}

        .qt-content{padding:24px;max-width:1280px;width:100%;margin:0 auto}

        /* ===== FLASH ===== */
        .qt-flash{display:flex;align-items:center;gap:10px;padding:12px 16px;border-radius:10px;margin-bottom:18px;font-weight:500}
        .qt-flash i{font-size:16px}
        .qt-flash.ok{background:var(--qt-ok-soft);color:var(--qt-ok);border:1px solid #bfe3c9}
        .qt-flash.loi{background:var(--qt-loi-soft);color:var(--qt-loi);border:1px solid #f0c4c4}
        .qt-flash.canhcao{background:var(--qt-canhcao-soft);color:var(--qt-canhcao);border:1px solid #f1d9a8}
        .qt-flash.info{background:var(--qt-info-soft);color:var(--qt-info);border:1px solid #c2d8f5}

        /* ===== CARD ===== */
        .qt-card{background:var(--qt-card);border:1px solid var(--qt-border);border-radius:14px;padding:22px;margin-bottom:20px;box-shadow:var(--qt-shadow)}
        .qt-card>h2{margin:0 0 16px;font-size:16px;color:var(--qt-text);display:flex;align-items:center;gap:10px}
        .qt-card>h2 i{color:var(--qt-accent);font-size:18px}
        .qt-card-sub{color:var(--qt-muted);font-size:13px;margin:-10px 0 16px}

        .qt-grid{display:grid;gap:20px}
        .qt-grid.g2{grid-template-columns:repeat(auto-fit,minmax(260px,1fr))}
        .qt-grid.g3{grid-template-columns:repeat(auto-fit,minmax(200px,1fr))}
        .qt-grid.g4{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}

        /* ===== STAT CARDS ===== */
        .qt-stat{background:var(--qt-card);border:1px solid var(--qt-border);border-radius:14px;padding:18px;box-shadow:var(--qt-shadow);display:flex;align-items:center;gap:14px}
        .qt-stat-ico{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0}
        .qt-stat-ico.xanh{background:var(--qt-info-soft);color:var(--qt-info)}
        .qt-stat-ico.xanhla{background:var(--qt-ok-soft);color:var(--qt-ok)}
        .qt-stat-ico.cam{background:var(--qt-canhcao-soft);color:var(--qt-canhcao)}
        .qt-stat-ico.do{background:var(--qt-loi-soft);color:var(--qt-loi)}
        .qt-stat-ico.tim{background:#f0e8ff;color:#7c3aed}
        .qt-stat b{display:block;font-size:22px;line-height:1.2;color:var(--qt-text)}
        .qt-stat small{color:var(--qt-muted);font-size:12px}

        /* ===== TABLE ===== */
        .qt-table-wrap{overflow-x:auto;border:1px solid var(--qt-border);border-radius:12px}
        .qt-table{width:100%;border-collapse:collapse;font-size:14px;min-width:520px}
        .qt-table thead th{background:#f7f9fc;color:var(--qt-muted);font-weight:600;text-align:left;padding:12px 14px;border-bottom:1px solid var(--qt-border);white-space:nowrap;font-size:12px;text-transform:uppercase;letter-spacing:.4px}
        .qt-table tbody td{padding:12px 14px;border-bottom:1px solid var(--qt-border-2);vertical-align:middle}
        .qt-table tbody tr:last-child td{border-bottom:0}
        .qt-table tbody tr:hover{background:#fafbfe}
        .qt-table img.qt-thumb{width:46px;height:46px;border-radius:8px;object-fit:cover;border:1px solid var(--qt-border)}
        .qt-table .qt-id{font-family:ui-monospace,Menlo,monospace;color:var(--qt-muted)}

        /* ===== BUTTONS ===== */
        .qt-btn{display:inline-flex;align-items:center;gap:8px;padding:9px 16px;border-radius:9px;border:1px solid var(--qt-border);background:#fff;color:var(--qt-text);font:inherit;font-weight:600;font-size:13px;cursor:pointer;text-decoration:none;transition:.15s;white-space:nowrap}
        .qt-btn:hover{text-decoration:none;filter:brightness(.98);box-shadow:0 2px 8px #171c3318}
        .qt-btn i{font-size:13px}
        .qt-btn-primary{background:var(--qt-accent);border-color:var(--qt-accent);color:#fff}
        .qt-btn-primary:hover{background:var(--qt-accent-dark);color:#fff}
        .qt-btn-danger{background:var(--qt-loi);border-color:var(--qt-loi);color:#fff}
        .qt-btn-danger:hover{background:#b91c1c;color:#fff}
        .qt-btn-ghost{background:transparent;border-color:transparent;color:var(--qt-muted)}
        .qt-btn-ghost:hover{background:#f2f4f9;color:var(--qt-text)}
        .qt-btn-sm{padding:5px 10px;font-size:12px;border-radius:7px}
        .qt-btn-icon{padding:7px 9px}
        .qt-toolbar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:18px}
        .qt-toolbar .qt-spacer{flex:1}

        /* ===== INPUTS / FORM ===== */
        .qt-form-row{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}
        .qt-field{display:block;margin-bottom:16px}
        .qt-field>label{display:block;font-weight:600;color:var(--qt-text);margin-bottom:6px;font-size:13px}
        .qt-field>label .req{color:var(--qt-loi)}
        .qt-input,.qt-textarea,.qt-select{
            display:block;width:100%;padding:11px 13px;border:1px solid #d9deea;border-radius:9px;font:inherit;background:#fbfcff;color:var(--qt-text);
        }
        .qt-input:focus,.qt-textarea:focus,.qt-select:focus{outline:none;border-color:var(--qt-accent);background:#fff;box-shadow:0 0 0 3px var(--qt-accent-soft)}
        .qt-textarea{resize:vertical;min-height:84px}
        .qt-hint{color:var(--qt-muted);font-size:12px;margin-top:5px}
        .qt-checkbox-row{display:flex;flex-wrap:wrap;gap:10px}
        .qt-chip{display:inline-flex;align-items:center;gap:7px;padding:6px 12px;border:1px solid var(--qt-border);border-radius:30px;background:#fff;cursor:pointer;font-size:13px;font-weight:500}
        .qt-chip input{margin:0}
        .qt-chip.on{background:var(--qt-accent-soft);border-color:var(--qt-accent);color:var(--qt-accent-dark)}

        /* ===== BADGES ===== */
        .qt-badge{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:30px;font-size:12px;font-weight:600;white-space:nowrap}
        .qt-badge i{font-size:10px}
        .qt-badge.ok{background:var(--qt-ok-soft);color:var(--qt-ok)}
        .qt-badge.loi{background:var(--qt-loi-soft);color:var(--qt-loi)}
        .qt-badge.canhcao{background:var(--qt-canhcao-soft);color:var(--qt-canhcao)}
        .qt-badge.info{background:var(--qt-info-soft);color:var(--qt-info)}
        .qt-badge.muted{background:#eef0f5;color:var(--qt-muted)}
        .qt-badge.tim{background:#f0e8ff;color:#7c3aed}

        /* ===== EMPTY STATE ===== */
        .qt-empty{text-align:center;padding:48px 20px;color:var(--qt-muted)}
        .qt-empty i{font-size:42px;color:#c7cdd9;margin-bottom:12px;display:block}
        .qt-empty b{display:block;color:var(--qt-text);font-size:15px;margin-bottom:6px}
        .qt-empty a{margin-top:14px}

        /* ===== MISC ===== */
        .qt-muted{color:var(--qt-muted)}
        .qt-flex{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
        .qt-flex.between{justify-content:space-between}
        .qt-divider{height:1px;background:var(--qt-border);margin:18px 0}
        .qt-print-btn{display:none}

        /* ===== LEGACY (cho them/sua_san_pham còn dùng class cũ — scoped dưới .admin-form, không bleed ra qt-*) ===== */
        .muted{color:var(--qt-muted)}
        .admin-form .form-card{background:var(--qt-card);border:1px solid var(--qt-border);border-radius:14px;padding:24px;margin:0;width:100%;max-width:820px}
        .admin-form .form-card label{display:block;font-weight:600;color:var(--qt-text);margin:14px 0 6px;font-size:13px}
        .admin-form .form-card input,.admin-form .form-card select,.admin-form .form-card textarea{width:100%;padding:11px 13px;border:1px solid #d9deea;border-radius:9px;font:inherit;background:#fbfcff;color:var(--qt-text);box-sizing:border-box}
        .admin-form .form-card input:focus,.admin-form .form-card select:focus,.admin-form .form-card textarea:focus{outline:none;border-color:var(--qt-accent);background:#fff;box-shadow:0 0 0 3px var(--qt-accent-soft)}
        .admin-form .form-card .form-actions{margin-top:22px}
        .admin-form .current-product-image{margin:10px 0 16px}
        .admin-form .current-product-image p{margin:0 0 8px;font-weight:600;color:var(--qt-muted);font-size:13px}
        .admin-form .current-product-image img{border:1px solid var(--qt-border);border-radius:10px;background:#fff}

        /* ===== RESPONSIVE ===== */
        .qt-sidebar-toggle{display:none}
        @media (max-width:900px){
            .qt-sidebar{transform:translateX(-100%);transition:.25s}
            .qt-sidebar.open{transform:translateX(0)}
            .qt-main{margin-left:0}
            .qt-sidebar-toggle{display:inline-flex}
            .qt-content{padding:16px}
        }
        .qt-backdrop{display:none;position:fixed;inset:0;background:#0006;z-index:35}
        .qt-backdrop.open{display:block}
    </style>
</head>
<body>
<div class="qt-app">
    <!-- SIDEBAR -->
    <aside class="qt-sidebar" id="qtSidebar">
        <div class="qt-brand">
            <div class="qt-brand-logo"><i class="fa-solid fa-shirt"></i></div>
            <div><b>Fashion Shop</b><small>Bảng điều khiển quản trị</small></div>
        </div>
        <nav class="qt-nav">
            <div class="qt-nav-section">Menu chính</div>
            <?php foreach ($qt_nav as [$file, $icon, $label, $key]): ?>
                <a class="qt-nav-item <?= $qt_active === $key ? 'active' : '' ?>"
                   href="<?= e($duong_dan_qt) ?>/<?= e($file) ?>">
                    <i class="<?= e($icon) ?>"></i>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>

            <div class="qt-nav-section">Tài khoản</div>
            <a class="qt-nav-item" href="<?= e($duong_dan_goc) ?>">
                <i class="fa-solid fa-store"></i><span>Xem cửa hàng</span>
            </a>
            <a class="qt-nav-item" href="<?= e($duong_dan_qt) ?>/dang_xuat.php">
                <i class="fa-solid fa-right-from-bracket"></i><span>Đăng xuất</span>
            </a>
        </nav>
    </aside>
    <div class="qt-backdrop" id="qtBackdrop" onclick="document.getElementById('qtSidebar').classList.remove('open');this.classList.remove('open')"></div>

    <!-- MAIN -->
    <div class="qt-main">
        <header class="qt-topbar">
            <div class="qt-flex">
                <button class="qt-btn qt-btn-icon qt-sidebar-toggle" onclick="document.getElementById('qtSidebar').classList.add('open');document.getElementById('qtBackdrop').classList.add('open')"><i class="fa-solid fa-bars"></i></button>
                <h1><i class="fa-solid fa-<?= e($tieu_de_icon ?? 'gauge-high') ?>"></i> <?= e($tieu_de) ?></h1>
            </div>
            <div class="qt-admin-chip">
                <i class="fa-solid fa-user-shield"></i> <?= $ten_admin ?>
            </div>
        </header>
        <main class="qt-content">
<?php
// Render thông báo flash (thong_bao() trong ket_noi.php thường đẩy vào $_SESSION['thong_bao'])
if (!empty($_SESSION['thong_bao']) && is_array($_SESSION['thong_bao'])) {
    foreach ($_SESSION['thong_bao'] as $tb) {
        $loai = $tb['loai'] ?? $tb['type'] ?? ($tb[0] ?? 'info');
        $nd   = $tb['nd'] ?? $tb['noi_dung'] ?? $tb['message'] ?? ($tb[1] ?? '');
        $icon = ['ok'=>'fa-circle-check','loi'=>'fa-circle-xmark','canhcao'=>'fa-triangle-exclamation','info'=>'fa-circle-info'][$loai] ?? 'fa-circle-info';
        echo '<div class="qt-flash ' . e($loai) . '"><i class="fa-solid ' . $icon . '"></i>' . e($nd) . '</div>';
    }
    unset($_SESSION['thong_bao']);
}
?>