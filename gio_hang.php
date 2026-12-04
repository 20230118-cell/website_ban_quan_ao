<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/cau_hinh/ket_noi.php';

$tieu_de = 'Giỏ hàng';
$duong_dan_goc = '/website_ban_quan_ao';

// Khởi tạo giỏ hàng trong session (key = bien_the_id)
if (!isset($_SESSION['gio_hang']) || !is_array($_SESSION['gio_hang'])) {
    $_SESSION['gio_hang'] = [];
}

// Xử lý các thao tác POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();

    $hanh_dong = $_POST['hanh_dong'] ?? '';

    $da_them_ok = false;

    // 1. Thêm biến thể vào giỏ hàng (cũng dùng cho "Mua ngay")
    if ($hanh_dong === 'them') {
        $bt_id = (int) ($_POST['bien_the_id'] ?? 0);

        // Trang danh sách / trang chủ gửi san_pham_id (chưa chọn biến thể):
        // tự lấy biến thể đầu tiên còn hàng của sản phẩm đó.
        if ($bt_id <= 0) {
            $sp_id = (int) ($_POST['san_pham_id'] ?? 0);
            if ($sp_id > 0) {
                $rs = $conn->prepare(
                    'SELECT bt.id
                     FROM san_pham_bien_the bt
                     WHERE bt.san_pham_id = ? AND bt.so_luong > 0
                     ORDER BY bt.id
                     LIMIT 1'
                );
                $rs->execute([$sp_id]);
                $row = $rs->fetch();
                if ($row) $bt_id = (int) $row['id'];
            }
        }

        $stmt = $conn->prepare(
            'SELECT bt.id, bt.so_luong, sp.ten_san_pham
             FROM san_pham_bien_the bt
             JOIN san_pham sp ON sp.id = bt.san_pham_id
             WHERE bt.id = ?'
        );
        $stmt->execute([$bt_id]);
        $bt = $stmt->fetch();

        $so_luong_them = max(1, (int) ($_POST['so_luong'] ?? 1));

        if (!$bt) {
            thong_bao('loi', 'Sản phẩm không tồn tại.');
        } elseif ((int) $bt['so_luong'] <= 0) {
            thong_bao('loi', 'Sản phẩm đã hết hàng.');
        } else {
            $hien = (int) ($_SESSION['gio_hang'][$bt_id] ?? 0);
            $moi = min((int) $bt['so_luong'], $hien + $so_luong_them);
            $_SESSION['gio_hang'][$bt_id] = $moi;

            if ($moi < $hien + $so_luong_them) {
                $ten_sp = (string) ($bt['ten_san_pham'] ?? 'sản phẩm');
                thong_bao('ok', 'Đã thêm "' . $ten_sp . '". Số lượng trong giỏ được giới hạn theo tồn kho.');
            } else {
                $ten_sp = (string) ($bt['ten_san_pham'] ?? 'sản phẩm');
                thong_bao('ok', '🛒 Đã thêm "' . $ten_sp . '" vào giỏ hàng! Bạn có thể tiếp tục mua sắm.');
            }
            $da_them_ok = true;
        }

    // 2. Cập nhật số lượng
    } elseif ($hanh_dong === 'cap_nhat') {
        $danh_sach = $_POST['so_luong'] ?? [];
        if (is_array($danh_sach)) {
            foreach ($danh_sach as $bt_id => $qty) {
                $bt_id = (int) $bt_id;
                $qty = (int) $qty;
                if ($bt_id <= 0 || !isset($_SESSION['gio_hang'][$bt_id])) continue;
                if ($qty <= 0) { unset($_SESSION['gio_hang'][$bt_id]); continue; }

                $stmt = $conn->prepare('SELECT so_luong FROM san_pham_bien_the WHERE id = ?');
                $stmt->execute([$bt_id]);
                $bt = $stmt->fetch();
                if (!$bt) { unset($_SESSION['gio_hang'][$bt_id]); continue; }
                $ton = max(0, (int) $bt['so_luong']);
                if ($ton <= 0) { unset($_SESSION['gio_hang'][$bt_id]); }
                else { $_SESSION['gio_hang'][$bt_id] = min(99, $ton, $qty); }
            }
        }
        thong_bao('ok', 'Đã cập nhật giỏ hàng.');

    // 3. Xóa một biến thể khỏi giỏ
    } elseif ($hanh_dong === 'xoa') {
        $bt_id = (int) ($_POST['bien_the_id'] ?? 0);
        if ($bt_id > 0) {
            unset($_SESSION['gio_hang'][$bt_id]);
            thong_bao('ok', 'Đã xóa sản phẩm khỏi giỏ hàng.');
        }
    }

    /*
     * AJAX (thêm giỏ không chuyển trang): trả JSON cho JavaScript hiển thị
     * toast "Đã thêm vào giỏ hàng" + cập nhật số trên menu, KHÔNG redirect.
     */
    $la_ajax = !empty($_POST['ajax'])
        || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch');

    if ($la_ajax) {
        header('Content-Type: application/json; charset=utf-8');

        $tin = thong_bao('ok') ?? thong_bao('loi') ?? 'Đã xử lý giỏ hàng.';

        echo json_encode(
            [
                'ok'         => $da_them_ok,
                'thong_diep' => $tin,
                'so_gio'     => (int) array_sum($_SESSION['gio_hang'] ?? []),
                'mua_ngay'   => !empty($_POST['mua_ngay']) && $da_them_ok,
                // "Mua ngay" → JS tự chuyển sang trang thanh toán
                'chuyen_den' => (!empty($_POST['mua_ngay']) && $da_them_ok)
                    ? $duong_dan_goc . '/thanh_toan.php'
                    : null,
            ],
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }

    /*
     * Đích sau khi xử lý (trường hợp KHÔNG phải AJAX — trình duyệt cũ,
     * JS tắt...): vẫn dùng redirect như trước.
     * - "Mua ngay" thêm thành công → thanh_toan.php (giữ nguyên luồng cũ).
     * - "Thêm vào giỏ" (dù thành công hay lỗi) → QUAY LẠI ĐÚNG TRANG NGƯỜI
     *   DÙNG ĐANG XEM (trang chủ / danh sách sản phẩm / chi tiết sản phẩm),
     *   thông báo hiện ngay ở đầu trang đó — không tự nhảy vào trang giỏ.
     * - Các hành động khác (cập nhật số lượng, xóa…) → trang giỏ hàng.
     */
    $goc_so_huu = rtrim($duong_dan_goc, '/') . '/';

    $trang_quay_lai = '';
    foreach ([
        trim($_POST['quay_lai'] ?? ''),
        trim($_SERVER['HTTP_REFERER'] ?? ''),
    ] as $nguon_ve) {
        if ($nguon_ve === '') {
            continue;
        }
        $phan = parse_url($nguon_ve);
        $path = $phan['path'] ?? '';

        if (
            $path === '' ||
            strpos($path, $goc_so_huu) !== 0 ||               // chỉ nhận trang trong website
            strpos($path, 'gio_hang.php') !== false ||        // không về chính trang giỏ
            strpos($path, 'thanh_toan.php') !== false
        ) {
            continue;
        }

        $trang_quay_lai = basename($path);
        if (!empty($phan['query'])) {
            $trang_quay_lai .= '?' . $phan['query'];          // giữ ?id=... ?danh_muc=...
        }
        break;
    }

    if ($trang_quay_lai === '') {
        $trang_quay_lai = 'index.php';
    }
    // Phòng thủ: bỏ ký tự xuống dòng để tránh chèn header HTTP
    $trang_quay_lai = preg_replace('/[\r\n]+/', '', $trang_quay_lai);

    if (!empty($_POST['mua_ngay']) && $da_them_ok) {
        header('Location: ' . $duong_dan_goc . '/thanh_toan.php');
        exit;
    }

    if ($hanh_dong === 'them') {
        header('Location: ' . $duong_dan_goc . '/' . $trang_quay_lai);
        exit;
    }

    header('Location: ' . $duong_dan_goc . '/gio_hang.php');
    exit;
}

// Lấy danh sách biến thể trong giỏ từ CSDL
$items = [];
$tong = 0;

if (!empty($_SESSION['gio_hang'])) {
    // Chuẩn hóa
    $gio_hop_le = [];
    foreach ($_SESSION['gio_hang'] as $bt_id => $qty) {
        $bt_id = (int) $bt_id;
        $qty = (int) $qty;
        if ($bt_id > 0 && $qty > 0) $gio_hop_le[$bt_id] = $qty;
    }
    $_SESSION['gio_hang'] = $gio_hop_le;

    if (!empty($_SESSION['gio_hang'])) {
        $ids = array_keys($_SESSION['gio_hang']);
        $marks = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $conn->prepare(
            "SELECT bt.id AS bien_the_id, bt.so_luong AS ton_kho,
                    sp.id AS san_pham_id, sp.ten_san_pham, sp.gia, sp.anh,
                    kt.ten AS ten_kich_thuoc, ms.ten AS ten_mau_sac, ms.ma_mau
             FROM san_pham_bien_the bt
             JOIN san_pham sp ON sp.id = bt.san_pham_id
             LEFT JOIN kich_thuoc kt ON kt.id = bt.kich_thuoc_id
             LEFT JOIN mau_sac    ms ON ms.id = bt.mau_sac_id
             WHERE bt.id IN ($marks)"
        );
        $stmt->execute($ids);
        $danh_sach = $stmt->fetchAll();

        foreach ($danh_sach as $sp) {
            $bt_id = (int) $sp['bien_the_id'];
            $ton = max(0, (int) $sp['ton_kho']);
            $so_luong_gio = min((int) ($_SESSION['gio_hang'][$bt_id] ?? 0), $ton, 99);
            if ($so_luong_gio <= 0) { unset($_SESSION['gio_hang'][$bt_id]); continue; }
            $_SESSION['gio_hang'][$bt_id] = $so_luong_gio;

            $sp['so_luong_gio'] = $so_luong_gio;
            $sp['thanh_tien'] = (float) $sp['gia'] * $so_luong_gio;
            $tong += $sp['thanh_tien'];
            $items[] = $sp;
        }
    }
}

require __DIR__ . '/giao_dien/dau_trang.php';
?>
<style>
/* ===== GIỎ HÀNG — giao diện mới (card + panel tóm tắt + icon SVG) ===== */
.gh-page{display:grid;grid-template-columns:1fr 340px;gap:26px;align-items:start;margin-top:6px;}

/* Tiêu đề trang + badge số lượng */
.gh-head{display:flex;align-items:center;gap:12px;margin:0 0 18px;flex-wrap:wrap;}
.gh-title-ico{width:44px;height:44px;display:grid;place-items:center;border-radius:12px;background:var(--mau-nen);color:var(--mau-chinh);flex:0 0 44px;}
.gh-title-ico svg{width:24px;height:24px;}
.gh-head h1{margin:0;font-size:26px;line-height:1.2;}
.gh-count{display:inline-flex;align-items:center;justify-content:center;min-width:24px;height:24px;padding:0 8px;margin-left:4px;border-radius:12px;background:var(--mau-chinh);color:#fff;font-size:13px;font-weight:700;}

/* Trạng thái giỏ rỗng */
.gh-empty{max-width:480px;margin:40px auto;padding:40px 28px;text-align:center;border:1px solid var(--mau-vien);border-radius:14px;background:#fff;box-shadow:0 8px 24px rgba(41,41,41,.05);}
.gh-empty-ico{width:84px;height:84px;margin:0 auto 18px;display:grid;place-items:center;border-radius:50%;background:var(--mau-nen);color:#c9a99a;}
.gh-empty-ico svg{width:44px;height:44px;}
.gh-empty h2{margin:0 0 8px;font-size:20px;}
.gh-empty p{margin:0 0 20px;color:#777;}
.gh-empty .btn{display:inline-flex;align-items:center;gap:8px;}

/* Danh sách item dạng card */
.gh-list{display:flex;flex-direction:column;gap:14px;}
.gh-item{display:grid;grid-template-columns:96px 1fr auto;gap:16px;align-items:center;padding:14px;border:1px solid var(--mau-vien);border-radius:12px;background:#fff;transition:box-shadow .2s;}
.gh-item:hover{box-shadow:0 6px 18px rgba(41,41,41,.06);}

.gh-thumb{width:96px;height:96px;border-radius:10px;overflow:hidden;background:var(--mau-nen);}
.gh-thumb img{width:100%;height:100%;object-fit:cover;display:block;}
.gh-thumb .placeholder{width:100%;height:96px;display:grid;place-items:center;color:#b08b7e;letter-spacing:1px;font-size:11px;}

.gh-info{min-width:0;}
.gh-name{font-weight:700;font-size:15px;margin:0 0 6px;color:var(--mau-chu);}
.gh-variant{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px;}
.gh-vtag{display:inline-flex;align-items:center;gap:6px;padding:3px 9px;background:var(--mau-nen);border:1px solid var(--mau-vien);border-radius:20px;font-size:12px;color:#7a4639;font-weight:600;}
.gh-vtag svg{width:12px;height:12px;opacity:.8;}
.gh-swatch{width:12px;height:12px;border-radius:50%;border:1px solid #ddd;display:inline-block;}
.gh-unit{font-size:13px;color:#999;}
.gh-unit strong{color:#666;}

/* Cột phải: thành tiền + stepper + xóa */
.gh-right{display:flex;flex-direction:column;align-items:flex-end;gap:9px;}
.gh-line-total{font-weight:700;color:var(--mau-chinh);font-size:15px;}
.gh-stepper{display:inline-flex;align-items:center;border:1px solid var(--mau-vien);border-radius:8px;overflow:hidden;background:#fff;}
.gh-stepper button{width:32px;height:34px;padding:0;background:#fff;color:var(--mau-chu);border:none;display:grid;place-items:center;cursor:pointer;}
.gh-stepper button:first-child{border-right:1px solid var(--mau-vien);}
.gh-stepper button:last-child{border-left:1px solid var(--mau-vien);}
.gh-stepper button:hover{background:var(--mau-nen);color:var(--mau-chinh);}
.gh-stepper svg{width:14px;height:14px;}
.gh-stepper input{width:46px;height:34px;text-align:center;border:none;padding:0;font:inherit;background:#fff;}

.gh-remove{display:inline-flex;align-items:center;gap:5px;color:#9a6b5e;font-size:12px;background:none;cursor:pointer;padding:5px 9px;border-radius:6px;border:none;}
.gh-remove:hover{background:#fdeaea;color:#8b2525;}
.gh-remove svg{width:14px;height:14px;}

/* Panel tóm tắt đơn hàng (sticky) */
.gh-summary{position:sticky;top:16px;padding:22px;border:1px solid var(--mau-vien);border-radius:14px;background:#fff;box-shadow:0 8px 24px rgba(41,41,41,.05);}
.gh-summary h2{margin:0 0 16px;font-size:18px;display:flex;align-items:center;gap:8px;}
.gh-summary h2 svg{width:20px;height:20px;color:var(--mau-chinh);}
.gh-row{display:flex;justify-content:space-between;align-items:center;font-size:14px;margin-bottom:11px;color:#555;}
.gh-row .gh-val{font-weight:600;color:#333;}
.gh-row.total{font-size:18px;font-weight:700;color:var(--mau-chu);border-top:1px dashed var(--mau-vien);padding-top:15px;margin-top:6px;margin-bottom:18px;}
.gh-row.total .gh-val{color:var(--mau-chinh);font-size:20px;}
.gh-checkout{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;margin-bottom:10px;}
.gh-checkout svg{width:18px;height:18px;}
.gh-continue{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;font-size:13px;color:#777;padding:9px;}
.gh-continue svg{width:15px;height:15px;}
.gh-trust{display:flex;flex-direction:column;gap:10px;margin-top:16px;padding-top:16px;border-top:1px solid var(--mau-vien);}
.gh-tr{display:flex;align-items:center;gap:9px;font-size:12.5px;color:#777;}
.gh-tr svg{width:16px;height:16px;color:var(--mau-chinh);flex:0 0 16px;}

@media (max-width:880px){
    .gh-page{grid-template-columns:1fr;}
    .gh-summary{position:static;}
}
@media (max-width:520px){
    .gh-item{grid-template-columns:72px 1fr;}
    .gh-thumb{width:72px;height:72px;}
    .gh-thumb .placeholder{height:72px;}
    .gh-right{grid-column:1 / -1;flex-direction:row;align-items:center;justify-content:space-between;width:100%;flex-wrap:wrap;gap:10px;}
}
</style>

<main class="container">
    <?php
    // Icon SVG dùng trong loop (định nghĩa 1 lần, echo nhiều lần)
    $gh_ico_cart   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>';
    $gh_ico_tag    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>';
    $gh_ico_minus  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>';
    $gh_ico_plus   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
    $gh_ico_trash  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
    $gh_ico_arrow  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>';
    $gh_ico_bag    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>';
    $gh_ico_receipt= '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1-2-1z"/><path d="M8 7h8M8 11h8M8 15h5"/></svg>';
    $gh_ico_truck  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="13" height="13"/><polygon points="14 8 19 8 23 11 23 16 14 16 14 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>';
    $gh_ico_shield = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>';
    $gh_ico_return = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>';
    ?>

    <div class="gh-head">
        <span class="gh-title-ico"><?= $gh_ico_cart ?></span>
        <h1>Giỏ hàng<?= !empty($items) ? ' <span class="gh-count">' . count($items) . '</span>' : '' ?></h1>
    </div>

    <?php if (empty($items)): ?>
        <div class="gh-empty">
            <div class="gh-empty-ico"><?= $gh_ico_cart ?></div>
            <h2>Giỏ hàng của bạn đang trống</h2>
            <p>Hãy khám phá bộ sưu tập và thêm những sản phẩm yêu thích vào giỏ nhé.</p>
            <a class="btn" href="<?= e($duong_dan_goc) ?>/san_pham.php"><?= $gh_ico_bag ?> Tiếp tục mua sắm</a>
        </div>
    <?php else: ?>
        <div class="gh-page">
            <!-- Cột trái: danh sách sản phẩm -->
            <div class="gh-list">
                <?php foreach ($items as $sp): ?>
                    <?php
                        $bt_id   = (int) $sp['bien_the_id'];
                        $max_qty = max(1, min(99, (int) $sp['ton_kho']));
                        $anh     = !empty($sp['anh']) ? $sp['anh'] : '';
                    ?>
                    <div class="gh-item">
                        <div class="gh-thumb">
                            <?php if ($anh): ?>
                                <img src="<?= e($duong_dan_goc) ?>/uploads/san_pham/<?= e($anh) ?>"
                                     alt="<?= e($sp['ten_san_pham']) ?>">
                            <?php else: ?>
                                <div class="placeholder">FASHION SHOP</div>
                            <?php endif; ?>
                        </div>

                        <div class="gh-info">
                            <p class="gh-name"><?= e($sp['ten_san_pham']) ?></p>
                            <div class="gh-variant">
                                <?php if (!empty($sp['ten_kich_thuoc'])): ?>
                                    <span class="gh-vtag"><?= $gh_ico_tag ?> Size <?= e($sp['ten_kich_thuoc']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($sp['ten_mau_sac'])): ?>
                                    <span class="gh-vtag">
                                        <span class="gh-swatch" style="background:<?= e($sp['ma_mau'] ?? '#ccc') ?>"></span>
                                        <?= e($sp['ten_mau_sac']) ?>
                                    </span>
                                <?php endif; ?>
                                <?php if (empty($sp['ten_kich_thuoc']) && empty($sp['ten_mau_sac'])): ?>
                                    <span class="gh-vtag">Phiên bản mặc định</span>
                                <?php endif; ?>
                            </div>
                            <div class="gh-unit">Đơn giá: <strong><?= tien($sp['gia']) ?></strong></div>
                        </div>

                        <div class="gh-right">
                            <div class="gh-line-total"><?= tien($sp['thanh_tien']) ?></div>

                            <form method="post" action="<?= e($duong_dan_goc) ?>/gio_hang.php" class="gh-stepper-form">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="hanh_dong" value="cap_nhat">
                                <div class="gh-stepper">
                                    <button type="button" onclick="gh_step(this,-1)" aria-label="Giảm số lượng"><?= $gh_ico_minus ?></button>
                                    <input class="qty" type="number"
                                           name="so_luong[<?= $bt_id ?>]"
                                           value="<?= (int) $sp['so_luong_gio'] ?>"
                                           min="1" max="<?= $max_qty ?>" required
                                           onchange="this.form.submit()">
                                    <button type="button" onclick="gh_step(this,1)" aria-label="Tăng số lượng"><?= $gh_ico_plus ?></button>
                                </div>
                            </form>

                            <form method="post" action="<?= e($duong_dan_goc) ?>/gio_hang.php">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="hanh_dong" value="xoa">
                                <input type="hidden" name="bien_the_id" value="<?= $bt_id ?>">
                                <button class="gh-remove" type="submit" aria-label="Xóa sản phẩm"><?= $gh_ico_trash ?> Xóa</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Cột phải: tóm tắt đơn hàng -->
            <aside class="gh-summary">
                <h2><?= $gh_ico_receipt ?> Tóm tắt đơn hàng</h2>

                <div class="gh-row">
                    <span>Tạm tính (<?= count($items) ?> sản phẩm)</span>
                    <span class="gh-val"><?= tien($tong) ?></span>
                </div>
                <div class="gh-row">
                    <span>Phí ship</span>
                    <span class="gh-val">Tính khi giao</span>
                </div>

                <div class="gh-row total">
                    <span>Tổng cộng</span>
                    <span class="gh-val"><?= tien($tong) ?></span>
                </div>

                <a class="btn gh-checkout" href="<?= e($duong_dan_goc) ?>/thanh_toan.php">
                    Tiến hành thanh toán <?= $gh_ico_arrow ?>
                </a>
                <a class="gh-continue" href="<?= e($duong_dan_goc) ?>/san_pham.php">
                    <?= $gh_ico_bag ?> Tiếp tục mua sắm
                </a>

                <div class="gh-trust">
                    <div class="gh-tr"><?= $gh_ico_truck ?> Giao hàng toàn quốc</div>
                    <div class="gh-tr"><?= $gh_ico_shield ?> Thanh toán bảo mật</div>
                    <div class="gh-tr"><?= $gh_ico_return ?> Đổi trả trong 7 ngày</div>
                </div>
            </aside>
        </div>
    <?php endif; ?>
</main>

<script>
// Stepper số lượng: − / + điều chỉnh input rồi submit form cap_nhat
function gh_step(btn, dir) {
    var form = btn.closest('form');
    var input = form.querySelector('input.qty');
    if (!input) return;
    var v = parseInt(input.value || '1', 10) + dir;
    var min = parseInt(input.min || '1', 10);
    var max = parseInt(input.max || '99', 10);
    if (v < min) v = min;
    if (v > max) v = max;
    input.value = v;
    form.submit();
}
</script>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>