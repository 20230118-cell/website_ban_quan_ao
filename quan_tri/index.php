<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';

yeu_cau_admin();

$tieu_de       = 'Dashboard';
$tieu_de_icon  = 'gauge-high';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_qt  = $duong_dan_goc . '/quan_tri';

/* ---------- Truy vấn thống kê ---------- */
$don_moi      = (int) $conn->query("SELECT COUNT(*) FROM don_hang WHERE trang_thai = 'cho_xac_nhan'")->fetchColumn();
$don_danggiao = (int) $conn->query("SELECT COUNT(*) FROM don_hang WHERE trang_thai IN ('dang_lay_hang','lay_hang_thanh_cong','dang_giao')")->fetchColumn();
$don_hoanthanh= (int) $conn->query("SELECT COUNT(*) FROM don_hang WHERE trang_thai = 'hoan_thanh'")->fetchColumn();
$don_huy      = (int) $conn->query("SELECT COUNT(*) FROM don_hang WHERE trang_thai = 'da_huy'")->fetchColumn();
$tong_don     = (int) $conn->query("SELECT COUNT(*) FROM don_hang")->fetchColumn();
$doanh_thu    = (float) $conn->query("SELECT COALESCE(SUM(tong_tien),0) FROM don_hang WHERE trang_thai = 'hoan_thanh'")->fetchColumn();
$so_sp        = (int) $conn->query("SELECT COUNT(*) FROM san_pham")->fetchColumn();
$so_kh        = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'khach_hang' OR vai_tro IS NULL OR vai_tro <> 'admin'")->fetchColumn();
$sap_het      = (int) $conn->query("SELECT COUNT(*) FROM san_pham WHERE so_luong <= 5")->fetchColumn();

// Phân bổ đơn theo trạng thái (cho biểu đồ cột ngang)
$bs = $conn->query("SELECT trang_thai, COUNT(*) AS sl FROM don_hang GROUP BY trang_thai")->fetchAll(PDO::FETCH_ASSOC);
$bs_map = [];
foreach ($bs as $r) { $bs_map[$r['trang_thai']] = (int) $r['sl']; }
$bs_max = max(1, max($bs_map ?: [1]));

// Đơn gần đây
$don_gan_day = $conn->query(
    "SELECT d.id, d.ho_ten_nhan, d.tong_tien, d.trang_thai, d.trang_thai_thanh_toan, d.ngay_dat
     FROM don_hang d ORDER BY d.id DESC LIMIT 6"
)->fetchAll(PDO::FETCH_ASSOC);

// Sản phẩm sắp hết hàng
$sap_het_ds = $conn->query(
    "SELECT id, ten_san_pham, anh, so_luong FROM san_pham WHERE so_luong <= 5 ORDER BY so_luong ASC LIMIT 5"
)->fetchAll(PDO::FETCH_ASSOC);

$tat_ca_tt = ['cho_xac_nhan','da_xac_nhan','dang_lay_hang','lay_hang_thanh_cong','dang_giao','giao_hang_thanh_cong','cho_xu_ly_khieu_nai','hoan_thanh','da_huy'];

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<div class="qt-grid g3" style="margin-bottom:20px">
    <div class="qt-stat">
        <div class="qt-stat-ico xanhla"><i class="fa-solid fa-wallet"></i></div>
        <div><b><?= tien($doanh_thu) ?></b><small>Doanh thu (đơn hoàn thành)</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico cam"><i class="fa-solid fa-clock"></i></div>
        <div><b><?= $don_moi ?></b><small>Đơn chờ xác nhận</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico xanh"><i class="fa-solid fa-truck-fast"></i></div>
        <div><b><?= $don_danggiao ?></b><small>Đơn đang xử lý / giao</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico xanhla"><i class="fa-solid fa-circle-check"></i></div>
        <div><b><?= $don_hoanthanh ?></b><small>Đơn hoàn thành</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico tim"><i class="fa-solid fa-box-open"></i></div>
        <div><b><?= $so_sp ?></b><small>Sản phẩm</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico do"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <div><b><?= $sap_het ?></b><small>Sản phẩm sắp hết hàng</small></div>
    </div>
</div>

<div class="qt-grid" style="grid-template-columns:minmax(0,1.5fr) minmax(280px,1fr)">

    <!-- ĐƠN GẦN ĐÂY -->
    <section class="qt-card">
        <h2><i class="fa-solid fa-clock-rotate-left"></i> Đơn hàng gần đây</h2>
        <?php if (!$don_gan_day): ?>
            <div class="qt-empty">
                <i class="fa-solid fa-inbox"></i>
                <b>Chưa có đơn hàng nào</b>
                <span>Đơn hàng khách đặt sẽ xuất hiện tại đây.</span>
            </div>
        <?php else: ?>
            <div class="qt-table-wrap">
                <table class="qt-table">
                    <thead><tr><th>Mã</th><th>Khách</th><th>Ngày</th><th>Tổng</th><th>Trạng thái</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($don_gan_day as $d):
                        [$lb,$cl,$ic] = qt_don_trang_thai_hien_thi($d['trang_thai']); ?>
                        <tr>
                            <td class="qt-id">#<?= (int)$d['id'] ?></td>
                            <td><?= e($d['ho_ten_nhan'] ?: '—') ?></td>
                            <td class="qt-muted"><?= e($d['ngay_dat'] ?: '—') ?></td>
                            <td><b><?= tien($d['tong_tien']) ?></b></td>
                            <td><?= qt_badge($lb,$cl,$ic) ?></td>
                            <td><a class="qt-btn qt-btn-ghost qt-btn-sm" href="<?= e($duong_dan_qt) ?>/chi_tiet_don_hang.php?id=<?= (int)$d['id'] ?>"><i class="fa-solid fa-eye"></i></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p style="margin:14px 0 0"><a class="qt-btn qt-btn-sm" href="<?= e($duong_dan_qt) ?>/don_hang.php"><i class="fa-solid fa-list"></i> Xem tất cả đơn hàng</a></p>
        <?php endif; ?>
    </section>

    <!-- CỘT PHẢI -->
    <div>
        <section class="qt-card">
            <h2><i class="fa-solid fa-chart-simple"></i> Phân bổ đơn hàng</h2>
            <?php foreach ($tat_ca_tt as $tt):
                [$lb,$cl,$ic] = qt_don_trang_thai_hien_thi($tt);
                $sl = $bs_map[$tt] ?? 0;
                $pct = (int) round($sl / $bs_max * 100); ?>
                <div style="margin-bottom:10px">
                    <div class="qt-flex between" style="margin-bottom:4px;font-size:12px">
                        <span><i class="fa-solid <?= e($ic) ?>" style="color:#737b91;width:14px"></i> <?= e($lb) ?></span>
                        <b><?= $sl ?></b>
                    </div>
                    <div style="height:7px;background:#eef1f7;border-radius:5px;overflow:hidden">
                        <div style="height:100%;width:<?= $pct ?>%;background:linear-gradient(90deg,#a35d4e,#8a4a3e);border-radius:5px"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="qt-card">
            <h2><i class="fa-solid fa-warehouse"></i> Sắp hết hàng</h2>
            <?php if (!$sap_het_ds): ?>
                <p class="qt-muted" style="margin:0"><i class="fa-solid fa-circle-check" style="color:#16a34a"></i> Tất cả sản phẩm đều còn hàng tốt.</p>
            <?php else: ?>
                <div class="qt-table-wrap">
                    <table class="qt-table">
                        <thead><tr><th>Sản phẩm</th><th>Tồn</th></tr></thead>
                        <tbody>
                        <?php foreach ($sap_het_ds as $s): ?>
                            <tr>
                                <td>
                                    <div class="qt-flex">
                                        <?php if (!empty($s['anh'])): ?>
                                            <img class="qt-thumb" src="<?= e($duong_dan_goc) ?>/uploads/san_pham/<?= e($s['anh']) ?>" alt="">
                                        <?php else: ?>
                                            <span class="qt-thumb" style="display:flex;align-items:center;justify-content:center;background:#f2f4f9"><i class="fa-solid fa-image" style="color:#c7cdd9"></i></span>
                                        <?php endif; ?>
                                        <a href="<?= e($duong_dan_qt) ?>/sua_san_pham.php?id=<?= (int)$s['id'] ?>"><?= e($s['ten_san_pham']) ?></a>
                                    </div>
                                </td>
                                <td><?= (int)$s['so_luong'] == 0 ? qt_badge('Hết','loi','fa-circle-xmark') : qt_badge((int)$s['so_luong'],'canhcao','fa-triangle-exclamation') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>