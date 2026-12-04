<?php
/*
|------------------------------------------------------------------
| BÁO CÁO THỐNG KÊ — Fashion Shop (Quản trị)
|  - KPI: doanh thu / số đơn / sản phẩm đã bán / giá trị tồn kho
|  - Biểu đồ (Chart.js):
|      1) Doanh thu theo ngày (hoặc theo tháng nếu khoảng > 90 ngày)
|      2) Đơn hàng theo trạng thái (doughnut)
|      3) Doanh thu theo danh mục (bar)
|  - Danh sách sản phẩm bán chạy nhất (top 10)
|  - Danh sách tồn kho (sắp xếp theo tồn tăng dần, cảnh báo sắp hết)
|  - Bộ lọc khoảng thời gian: 7 / 30 / 90 / Tất cả + tuỳ chỉnh từ–đến
|  Doanh thu & bán chạy loại trừ đơn 'da_huy'.
|------------------------------------------------------------------
*/

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';

yeu_cau_admin();

$tieu_de       = 'Báo cáo thống kê';
$tieu_de_icon  = 'chart-line';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_qt  = $duong_dan_goc . '/quan_tri';

/* ---------- Bộ lọc khoảng thời gian ---------- */
$range  = $_GET['range'] ?? '30';
$tuy_chon = ['7' => 7, '30' => 30, '90' => 90, 'all' => null];
$so_ngay = array_key_exists($range, $tuy_chon) ? $tuy_chon[$range] : 30;

$tu  = trim($_GET['tu']  ?? '');   // YYYY-MM-DD (tuỳ chỉnh)
$den = trim($_GET['den'] ?? '');   // YYYY-MM-DD (tuỳ chỉnh)
$loc_ngay = '';
$binds    = [];
$dung_tuy_chinh = ($tu !== '' && $den !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tu) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $den));

if ($dung_tuy_chinh) {
    // Tuỳ chỉnh: ưu tiên hơn preset
    $tu_ngay  = $tu;
    $den_ngay = $den;
    $loc_ngay = ' AND d.ngay_dat >= ? AND d.ngay_dat <= ?';
    $binds    = [$tu . ' 00:00:00', $den . ' 23:59:59'];
} elseif ($so_ngay !== null) {
    $den_ngay = date('Y-m-d');
    $tu_ngay  = date('Y-m-d', strtotime('-' . ($so_ngay - 1) . ' days'));
    $loc_ngay = ' AND d.ngay_dat >= ? AND d.ngay_dat <= ?';
    $binds    = [$tu_ngay . ' 00:00:00', $den_ngay . ' 23:59:59'];
} else {
    // Tất cả: lấy min/max từ DB
    $r = $conn->query("SELECT MIN(ngay_dat) AS mn, MAX(ngay_dat) AS mx FROM don_hang")->fetch(PDO::FETCH_ASSOC);
    $tu_ngay  = !empty($r['mn']) ? substr($r['mn'], 0, 10) : date('Y-m-d', strtotime('-29 days'));
    $den_ngay = !empty($r['mx']) ? substr($r['mx'], 0, 10) : date('Y-m-d');
}

// Nhóm theo tháng nếu khoảng thời gian > 90 ngày (tránh biểu đồ quá dày)
$nhom_thang = (strtotime($den_ngay) - strtotime($tu_ngay)) > 90 * 86400;

/* ---------- Hằng số ---------- */
$nguong_sap_het = 5;            // tồn <= 5 => sắp hết
$mau_da_huy     = 'da_huy';

/* ---------- KPI ---------- */
// Doanh thu + số đơn (order-level, loại da_huy)
$stmt = $conn->prepare("SELECT COALESCE(SUM(d.tong_tien),0) AS doanh_thu, COUNT(*) AS so_don
                        FROM don_hang d WHERE d.trang_thai <> ? " . $loc_ngay);
$args = array_merge([$mau_da_huy], $binds);
$stmt->execute($args);
$kpi        = $stmt->fetch(PDO::FETCH_ASSOC);
$doanh_thu  = (float) $kpi['doanh_thu'];
$so_don     = (int)   $kpi['so_don'];
$aov        = $so_don > 0 ? $doanh_thu / $so_don : 0;

// Số sản phẩm đã bán (item-level)
$stmt = $conn->prepare("SELECT COALESCE(SUM(c.so_luong),0) AS sl_ban
                        FROM chi_tiet_don_hang c
                        JOIN don_hang d ON d.id = c.don_hang_id
                        WHERE d.trang_thai <> ? " . $loc_ngay);
$stmt->execute(array_merge([$mau_da_huy], $binds));
$sl_ban = (int) $stmt->fetchColumn();

// Giá trị tồn kho & số SP sắp hết (hiện tại, không theo ngày)
$gia_tri_ton = (float) $conn->query(
    "SELECT COALESCE(SUM(s.gia *
        COALESCE((SELECT SUM(bt.so_luong) FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id), s.so_luong)
    ),0)
     FROM san_pham s"
)->fetchColumn();

$sap_het_sl = (int) $conn->query(
    "SELECT COUNT(*) FROM san_pham s
     WHERE COALESCE((SELECT SUM(bt.so_luong) FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id), s.so_luong) <= $nguong_sap_het"
)->fetchColumn();

/* ---------- BIỂU ĐỒ 1: Doanh thu theo ngày/tháng (line) ---------- */
if ($nhom_thang) {
    $stmt = $conn->prepare(
        "SELECT DATE_FORMAT(d.ngay_dat,'%Y-%m') AS nhom, COALESCE(SUM(d.tong_tien),0) AS tt
         FROM don_hang d WHERE d.trang_thai <> ? " . $loc_ngay . "
         GROUP BY nhom ORDER BY nhom");
} else {
    $stmt = $conn->prepare(
        "SELECT DATE(d.ngay_dat) AS nhom, COALESCE(SUM(d.tong_tien),0) AS tt
         FROM don_hang d WHERE d.trang_thai <> ? " . $loc_ngay . "
         GROUP BY nhom ORDER BY nhom");
}
$stmt->execute(array_merge([$mau_da_huy], $binds));
$dt_ban_dau = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $dt_ban_dau[$row['nhom']] = (float) $row['tt'];
}

// Dùng điền đầy đủ các ngày/tháng bị thiếu = 0
$nhan_bieu_do = [];
$gia_tri_bieu_do = [];
if ($nhom_thang) {
    $bd = (new DateTime($tu_ngay))->modify('first day of this month');
    $kt = (new DateTime($den_ngay))->modify('last day of this month');
    while ($bd <= $kt) {
        $khoa = $bd->format('Y-m');
        $nhan_bieu_do[]      = $bd->format('m/Y');
        $gia_tri_bieu_do[]   = isset($dt_ban_dau[$khoa]) ? $dt_ban_dau[$khoa] : 0;
        $bd->modify('+1 month');
    }
} else {
    $bd = new DateTime($tu_ngay);
    $kt = new DateTime($den_ngay);
    while ($bd <= $kt) {
        $khoa = $bd->format('Y-m-d');
        $nhan_bieu_do[]      = $bd->format('d/m');
        $gia_tri_bieu_do[]   = isset($dt_ban_dau[$khoa]) ? $dt_ban_dau[$khoa] : 0;
        $bd->modify('+1 day');
    }
}

/* ---------- BIỂU ĐỒ 2: Đơn theo trạng thái (doughnut) ---------- */
$stmt = $conn->prepare("SELECT d.trang_thai AS tt, COUNT(*) AS sl
                        FROM don_hang d WHERE 1=1 " . $loc_ngay . "
                        GROUP BY d.trang_thai ORDER BY sl DESC");
$stmt->execute($binds);
$dem_tt = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $dem_tt[$row['tt']] = (int) $row['sl'];
}
$tat_ca_tt = ['cho_xac_nhan','da_xac_nhan','dang_lay_hang','lay_hang_thanh_cong','dang_giao','giao_hang_thanh_cong','cho_xu_ly_khieu_nai','hoan_thanh','da_huy'];
$mau_trang_thai = [
    'cho_xac_nhan'        => '#f59e0b',
    'da_xac_nhan'         => '#3b82f6',
    'dang_lay_hang'       => '#06b6d4',
    'lay_hang_thanh_cong' => '#0891b2',
    'dang_giao'           => '#8b5cf6',
    'giao_hang_thanh_cong'=> '#6366f1',
    'cho_xu_ly_khieu_nai' => '#ef4444',
    'hoan_thanh'          => '#16a34a',
    'da_huy'              => '#dc2626',
];
$tt_nhan = []; $tt_gia_tri = []; $tt_mau = [];
foreach ($tat_ca_tt as $tt) {
    if (!isset($dem_tt[$tt])) continue;
    [$lb] = qt_don_trang_thai_hien_thi($tt);
    $tt_nhan[]      = $lb;
    $tt_gia_tri[]   = $dem_tt[$tt];
    $tt_mau[]       = $mau_trang_thai[$tt];
}

/* ---------- BIỂU ĐỒ 3: Doanh thu theo danh mục (bar) ---------- */
$stmt = $conn->prepare(
    "SELECT COALESCE(dm.ten_danh_muc,'(chưa phân loại)') AS ten,
            COALESCE(SUM(c.so_luong * c.don_gia),0) AS tt
     FROM chi_tiet_don_hang c
     JOIN don_hang d  ON d.id = c.don_hang_id
     JOIN san_pham s  ON s.id = c.san_pham_id
     LEFT JOIN danh_muc dm ON dm.id = s.danh_muc_id
     WHERE d.trang_thai <> ? " . $loc_ngay . "
     GROUP BY dm.id, dm.ten_danh_muc
     ORDER BY tt DESC LIMIT 8");
$stmt->execute(array_merge([$mau_da_huy], $binds));
$dm_nhan = []; $dm_gia_tri = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $dm_nhan[]     = $row['ten'];
    $dm_gia_tri[]  = (float) $row['tt'];
}

/* ---------- DANH SÁCH BÁN CHẠY (top 10) ---------- */
$stmt = $conn->prepare(
    "SELECT s.id, s.ten_san_pham, s.anh, s.gia,
            COALESCE(dm.ten_danh_muc,'—') AS ten_danh_muc,
            COALESCE(SUM(c.so_luong),0) AS da_ban,
            COALESCE(SUM(c.so_luong * c.don_gia),0) AS doanh_thu_sp,
            COALESCE((SELECT SUM(bt.so_luong) FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id), s.so_luong) AS ton_kho
     FROM chi_tiet_don_hang c
     JOIN don_hang d  ON d.id = c.don_hang_id
     JOIN san_pham s  ON s.id = c.san_pham_id
     LEFT JOIN danh_muc dm ON dm.id = s.danh_muc_id
     WHERE d.trang_thai <> ? " . $loc_ngay . "
     GROUP BY s.id
     ORDER BY da_ban DESC, doanh_thu_sp DESC
     LIMIT 10");
$stmt->execute(array_merge([$mau_da_huy], $binds));
$ban_chay = $stmt->fetchAll(PDO::FETCH_ASSOC);
$da_ban_max = 1;
foreach ($ban_chay as $bc) {
    if ((int) $bc['da_ban'] > $da_ban_max) $da_ban_max = (int) $bc['da_ban'];
}

/* ---------- DANH SÁCH TỒN KHO ---------- */
$loc_ton = $_GET['ton'] ?? '';
$chi_sap_het = ($loc_ton === 'sap_het') ? 1 : 0;
$stmt = $conn->prepare(
    "SELECT s.id, s.ten_san_pham, s.anh, s.gia,
            COALESCE(dm.ten_danh_muc,'—') AS ten_danh_muc,
            COALESCE((SELECT SUM(bt.so_luong) FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id), s.so_luong) AS ton
     FROM san_pham s
     LEFT JOIN danh_muc dm ON dm.id = s.danh_muc_id
     HAVING (? = 0 OR ton <= $nguong_sap_het)
     ORDER BY ton ASC");
$stmt->execute([$chi_sap_het]);
$ton_kho_ds = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ---------- Dữ liệu xuất ra JS ---------- */
$mau_bieu_do = ['#a35d4e','#8a4a3e','#c98a78','#6b8e9e','#9c7b5e','#7a8c6e','#b5838d','#5e7491'];
// Màu cho biểu đồ danh mục (tối đa 8 danh mục do LIMIT 8)
$dm_mau = [];
for ($i = 0, $n = count($dm_nhan); $i < $n; $i++) {
    $dm_mau[] = $mau_bieu_do[$i % count($mau_bieu_do)];
}

require __DIR__ . '/giao_dien/dau_trang.php';
?>
<style>
.bc-kpi{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:22px}
.bc-kpi .qt-stat{margin:0}
.bc-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(300px,1fr);gap:20px;margin-bottom:20px}
@media (max-width:1000px){.bc-grid{grid-template-columns:1fr}}
.bc-chart-card{background:var(--qt-card);border:1px solid var(--qt-border);border-radius:14px;padding:20px;box-shadow:var(--qt-shadow)}
.bc-chart-card h3{margin:0 0 14px;font-size:15px;color:var(--qt-text);display:flex;align-items:center;gap:8px}
.bc-canvas-wrap{position:relative;height:300px}
.bc-canvas-wrap.bc-sm{height:300px}
.bc-filter{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:18px}
.bc-filter .bc-presets a{margin-right:6px}
.bc-filter form{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.bc-filter input[type=date]{padding:8px 10px;border:1px solid #d9deea;border-radius:8px;font:inherit;background:#fbfcff}
.bc-rank{display:inline-flex;width:26px;height:26px;align-items:center;justify-content:center;border-radius:50%;background:var(--qt-accent-soft);color:var(--qt-accent-dark);font-weight:700;font-size:13px}
.bc-rank.r1{background:#fde2c6;color:#a35d4e}
.bc-bar{height:8px;border-radius:5px;background:linear-gradient(90deg,#a35d4e,#8a4a3e)}
.bc-empty-note{padding:30px;text-align:center;color:var(--qt-muted)}
</style>

<!-- TIÊU ĐỀ + BỘ LỌC -->
<div class="qt-flex between" style="flex-wrap:wrap;gap:12px;margin-bottom:14px">
    <div>
        <h2 style="margin:0"><i class="fa-solid fa-chart-line"></i> Báo cáo thống kê</h2>
        <p class="muted" style="margin:4px 0 0">
            Khoảng:
            <b><?= e($tu_ngay) ?></b> → <b><?= e($den_ngay) ?></b>
            <?php if ($nhom_thang): ?> · nhóm theo tháng<?php else: ?> · nhóm theo ngày<?php endif ?>
        </p>
    </div>
    <div class="bc-filter">
        <div class="bc-presets">
            <?php foreach (['7'=>'7 ngày','30'=>'30 ngày','90'=>'90 ngày','all'=>'Tất cả'] as $k=>$lbl): ?>
                <a class="qt-btn qt-btn-sm <?= ($range === $k && !$dung_tuy_chinh) ? 'qt-btn-primary' : '' ?>"
                   href="?range=<?= e($k) ?>"><?= e($lbl) ?></a>
            <?php endforeach ?>
        </div>
        <form method="get" autocomplete="off">
            <input type="hidden" name="range" value="all">
            <input type="date" name="tu"  value="<?= e($tu) ?: e($tu_ngay) ?>" max="<?= e($den_ngay) ?>">
            <span class="muted">→</span>
            <input type="date" name="den" value="<?= e($den) ?: e($den_ngay) ?>" min="<?= e($tu_ngay) ?>">
            <button class="qt-btn qt-btn-sm qt-btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Lọc</button>
        </form>
    </div>
</div>

<!-- KPI -->
<div class="bc-kpi">
    <div class="qt-stat">
        <div class="qt-stat-ico cam"><i class="fa-solid fa-sack-dollar"></i></div>
        <div><b><?= tien($doanh_thu) ?></b><small>Doanh thu (loại đơn huỷ)</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico xanh"><i class="fa-solid fa-receipt"></i></div>
        <div><b><?= $so_don ?></b><small>Đơn hàng trong kỳ</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico tim"><i class="fa-solid fa-cart-shopping"></i></div>
        <div><b><?= number_format($sl_ban, 0, ',', '.') ?></b><small>Sản phẩm đã bán</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico xanhla"><i class="fa-solid fa-coins"></i></div>
        <div><b><?= tien($gia_tri_ton) ?></b><small>Giá trị tồn kho</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico do"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <div><b><?= $sap_het_sl ?></b><small>Sản phẩm sắp hết (≤<?= $nguong_sap_het ?>)</small></div>
    </div>
</div>

<!-- BIỂU ĐỒ -->
<div class="bc-grid">
    <section class="bc-chart-card">
        <h3><i class="fa-solid fa-chart-line"></i> Doanh thu theo <?= $nhom_thang ? 'tháng' : 'ngày' ?></h3>
        <div class="bc-canvas-wrap"><canvas id="bcDoanhThu"></canvas></div>
        <?php if (!$gia_tri_bieu_do): ?>
            <p class="bc-empty-note"><i class="fa-solid fa-inbox"></i> Chưa có dữ liệu doanh thu trong khoảng này.</p>
        <?php endif ?>
    </section>
    <section class="bc-chart-card">
        <h3><i class="fa-solid fa-circle-half-stroke"></i> Đơn hàng theo trạng thái</h3>
        <div class="bc-canvas-wrap bc-sm"><canvas id="bcTrangThai"></canvas></div>
        <?php if (!$tt_gia_tri): ?>
            <p class="bc-empty-note"><i class="fa-solid fa-inbox"></i> Chưa có đơn hàng trong khoảng này.</p>
        <?php endif ?>
    </section>
</div>

<section class="bc-chart-card" style="margin-bottom:20px">
    <h3><i class="fa-solid fa-chart-column"></i> Doanh thu theo danh mục</h3>
    <div class="bc-canvas-wrap" style="height:280px"><canvas id="bcDanhMuc"></canvas></div>
    <?php if (!$dm_gia_tri): ?>
        <p class="bc-empty-note"><i class="fa-solid fa-inbox"></i> Chưa có doanh thu theo danh mục trong khoảng này.</p>
    <?php endif ?>
</section>

<!-- DANH SÁCH BÁN CHẠY -->
<section class="qt-card">
    <h2 style="margin:0 0 14px"><i class="fa-solid fa-trophy"></i> Top sản phẩm bán chạy nhất</h2>
    <?php if (!$ban_chay): ?>
        <div class="qt-empty">
            <i class="fa-solid fa-inbox"></i>
            <b>Chưa có sản phẩm nào được bán trong kỳ</b>
            <span>Sản phẩm bán chạy sẽ hiển thị tại đây khi có đơn hàng hoàn tất.</span>
        </div>
    <?php else: ?>
        <div class="qt-table-wrap">
            <table class="qt-table">
                <thead><tr>
                    <th>#</th><th>Sản phẩm</th><th>Danh mục</th>
                    <th class="qt-right">Đã bán</th>
                    <th class="qt-right">Doanh thu</th>
                    <th class="qt-right">Tồn</th>
                </tr></thead>
                <tbody>
                <?php foreach ($ban_chay as $i => $bc): ?>
                    <tr>
                        <td><span class="bc-rank <?= $i === 0 ? 'r1' : '' ?>"><?= $i + 1 ?></span></td>
                        <td>
                            <div class="qt-flex">
                                <?php if (!empty($bc['anh'])): ?>
                                    <img class="qt-thumb" src="<?= e($duong_dan_goc) ?>/uploads/san_pham/<?= e($bc['anh']) ?>" alt="">
                                <?php else: ?>
                                    <span class="qt-thumb" style="display:flex;align-items:center;justify-content:center;background:#f2f4f9"><i class="fa-solid fa-image" style="color:#c7cdd9"></i></span>
                                <?php endif ?>
                                <a href="<?= e($duong_dan_qt) ?>/sua_san_pham.php?id=<?= (int)$bc['id'] ?>"><?= e($bc['ten_san_pham']) ?></a>
                            </div>
                        </td>
                        <td class="qt-muted"><?= e($bc['ten_danh_muc']) ?></td>
                        <td class="qt-right">
                            <b><?= number_format((int)$bc['da_ban'], 0, ',', '.') ?></b>
                            <div style="height:6px;background:#eef1f7;border-radius:4px;margin-top:4px;overflow:hidden">
                                <div class="bc-bar" style="width:<?= max(2, (int)round((int)$bc['da_ban'] / $da_ban_max * 100)) ?>%"></div>
                            </div>
                        </td>
                        <td class="qt-right"><b><?= tien($bc['doanh_thu_sp']) ?></b></td>
                        <td class="qt-right"><?= (int)$bc['ton_kho'] <= $nguong_sap_het
                            ? qt_badge(((int)$bc['ton_kho'] === 0 ? 'Hết' : (int)$bc['ton_kho']), ((int)$bc['ton_kho'] === 0 ? 'loi' : 'canhcao'), 'fa-triangle-exclamation')
                            : '<span class="qt-muted">' . (int)$bc['ton_kho'] . '</span>' ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>

<!-- DANH SÁCH TỒN KHO -->
<section class="qt-card" style="margin-top:20px">
    <div class="qt-flex between" style="margin-bottom:14px;flex-wrap:wrap;gap:10px">
        <h2 style="margin:0"><i class="fa-solid fa-warehouse"></i> Tồn kho</h2>
        <div>
            <a class="qt-btn qt-btn-sm <?= $chi_sap_het ? '' : 'qt-btn-primary' ?>" href="?<?= http_build_query(array_filter(['range'=>$dung_tuy_chinh?null:$range,'tu'=>$tu ?: null,'den'=>$den ?: null,'ton'=>null])) ?: '' ?>">Tất cả sản phẩm</a>
            <a class="qt-btn qt-btn-sm <?= $chi_sap_het ? 'qt-btn-primary' : '' ?>" href="?<?= http_build_query(array_filter(['range'=>$dung_tuy_chinh?null:$range,'tu'=>$tu ?: null,'den'=>$den ?: null,'ton'=>'sap_het'])) ?>">Chỉ sắp hết</a>
        </div>
    </div>
    <?php if (!$ton_kho_ds): ?>
        <div class="qt-empty">
            <i class="fa-solid fa-circle-check"></i>
            <b>Không có sản phẩm nào<?php if ($chi_sap_het): ?> sắp hết<?php endif ?></b>
            <span>Tất cả sản phẩm đều còn hàng tốt.</span>
        </div>
    <?php else: ?>
        <div class="qt-table-wrap">
            <table class="qt-table">
                <thead><tr>
                    <th><i class="fa-solid fa-hashtag"></i> ID</th>
                    <th>Sản phẩm</th><th>Danh mục</th>
                    <th class="qt-right">Giá bán</th>
                    <th class="qt-right">Tồn kho</th><th>Trạng thái</th>
                </tr></thead>
                <tbody>
                <?php foreach ($ton_kho_ds as $s): $ton = (int)$s['ton']; ?>
                    <tr>
                        <td class="qt-id">#<?= (int)$s['id'] ?></td>
                        <td>
                            <div class="qt-flex">
                                <?php if (!empty($s['anh'])): ?>
                                    <img class="qt-thumb" src="<?= e($duong_dan_goc) ?>/uploads/san_pham/<?= e($s['anh']) ?>" alt="">
                                <?php else: ?>
                                    <span class="qt-thumb" style="display:flex;align-items:center;justify-content:center;background:#f2f4f9"><i class="fa-solid fa-image" style="color:#c7cdd9"></i></span>
                                <?php endif ?>
                                <a href="<?= e($duong_dan_qt) ?>/sua_san_pham.php?id=<?= (int)$s['id'] ?>"><?= e($s['ten_san_pham']) ?></a>
                            </div>
                        </td>
                        <td class="qt-muted"><?= e($s['ten_danh_muc']) ?></td>
                        <td class="qt-right"><?= tien($s['gia']) ?></td>
                        <td class="qt-right"><b><?= number_format($ton, 0, ',', '.') ?></b></td>
                        <td><?php if ($ton === 0):
                                echo qt_badge('Hết hàng','loi','fa-circle-xmark');
                            elseif ($ton <= $nguong_sap_het):
                                echo qt_badge('Sắp hết','canhcao','fa-triangle-exclamation');
                            else:
                                echo qt_badge('Còn hàng','ok','fa-circle-check');
                            endif ?></td>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function init(){
    if (typeof Chart === 'undefined') { setTimeout(init, 60); return; }
    const fmtVND = v => new Intl.NumberFormat('vi-VN').format(Math.round(v || 0)) + '₫';
    const tongQuan = { responsive:true, maintainAspectRatio:false,
        plugins:{ legend:{ labels:{ color:'#1f2433', font:{size:12} } } },
        scales:{ x:{ ticks:{ color:'#737b91', maxRotation:45, minRotation:0 }, grid:{ color:'#eef1f7' } },
                 y:{ ticks:{ color:'#737b91' }, grid:{ color:'#eef1f7' }, beginAtZero:true } } };

    /* 1) Doanh thu theo ngày/tháng */
    const dtNhan = <?= json_encode($nhan_bieu_do) ?>;
    const dtGiaTri = <?= json_encode($gia_tri_bieu_do) ?>;
    if (document.getElementById('bcDoanhThu') && dtNhan.length){
        new Chart(document.getElementById('bcDoanhThu'), {
            type:'line',
            data:{ labels: dtNhan, datasets:[{
                label:'Doanh thu', data: dtGiaTri,
                borderColor:'#a35d4e', backgroundColor:'rgba(163,93,78,.15)',
                borderWidth:2, fill:true, tension:.35, pointRadius: dtNhan.length > 45 ? 0 : 3,
                pointBackgroundColor:'#a35d4e'
            }]},
            options: Object.assign({}, tongQuan, {
                plugins:{ legend:{ display:false },
                    tooltip:{ callbacks:{ label: c => fmtVND(c.raw) } } },
                scales:{ x:{ ticks:{ color:'#737b91', autoSkip:true, maxTicksLimit:12 }, grid:{ color:'#eef1f7' } },
                         y:{ ticks:{ color:'#737b91', callback: v => new Intl.NumberFormat('vi-VN',{notation:'compact'}).format(v) }, grid:{ color:'#eef1f7' }, beginAtZero:true } }
            })
        });
    }

    /* 2) Đơn theo trạng thái */
    const ttNhan = <?= json_encode($tt_nhan) ?>;
    const ttGiaTri = <?= json_encode($tt_gia_tri) ?>;
    const ttMau = <?= json_encode($tt_mau) ?>;
    if (document.getElementById('bcTrangThai') && ttNhan.length){
        new Chart(document.getElementById('bcTrangThai'), {
            type:'doughnut',
            data:{ labels: ttNhan, datasets:[{ data: ttGiaTri, backgroundColor: ttMau, borderWidth:2, borderColor:'#fff' }]},
            options:{ responsive:true, maintainAspectRatio:false, cutout:'58%',
                plugins:{ legend:{ position:'bottom', labels:{ color:'#1f2433', font:{size:11}, boxWidth:12, padding:10 } },
                    tooltip:{ callbacks:{ label: c => c.label + ': ' + c.raw + ' đơn' } } } }
        });
    }

    /* 3) Doanh thu theo danh mục */
    const dmNhan = <?= json_encode($dm_nhan) ?>;
    const dmGiaTri = <?= json_encode($dm_gia_tri) ?>;
    const dmMau = <?= json_encode($dm_mau) ?>;
    if (document.getElementById('bcDanhMuc') && dmNhan.length){
        new Chart(document.getElementById('bcDanhMuc'), {
            type:'bar',
            data:{ labels: dmNhan, datasets:[{
                label:'Doanh thu', data: dmGiaTri,
                backgroundColor: dmMau, borderRadius:6, maxBarThickness:54
            }]},
            options: Object.assign({}, tongQuan, {
                plugins:{ legend:{ display:false },
                    tooltip:{ callbacks:{ label: c => fmtVND(c.raw) } } },
                scales:{ x:{ ticks:{ color:'#737b91' }, grid:{ display:false } },
                         y:{ ticks:{ color:'#737b91', callback: v => new Intl.NumberFormat('vi-VN',{notation:'compact'}).format(v) }, grid:{ color:'#eef1f7' }, beginAtZero:true } }
            })
        });
    }
})();
</script>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>