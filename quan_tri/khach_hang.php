<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
yeu_cau_admin();

$tieu_de       = 'Khách hàng';
$tieu_de_icon  = 'users';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_qt  = $duong_dan_goc . '/quan_tri';

// Tìm kiếm
$q = trim($_GET['q'] ?? '');
$where = "WHERE (u.vai_tro IS NULL OR u.vai_tro <> 'admin')";
$args = [];
if ($q !== '') {
    $where .= " AND (u.ho_ten LIKE ? OR u.email LIKE ?)";
    $kw = '%' . $q . '%';
    array_push($args, $kw, $kw);
}

$sql = "SELECT u.id, u.ho_ten, u.email, u.vai_tro,
               COUNT(d.id) AS so_don,
               COALESCE(SUM(CASE WHEN d.trang_thai <> 'da_huy' THEN d.tong_tien ELSE 0 END), 0) AS tong_chi,
               MAX(d.ngay_dat) AS don_cuoi
        FROM nguoi_dung u
        LEFT JOIN don_hang d ON d.nguoi_dung_id = u.id
        $where
        GROUP BY u.id, u.ho_ten, u.email, u.vai_tro
        ORDER BY tong_chi DESC, so_don DESC, u.id DESC";
$stmt = $conn->prepare($sql);
$stmt->execute($args);
$ds = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Tổng quan
$tong_kh  = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro IS NULL OR vai_tro <> 'admin'")->fetchColumn();
$tong_don = (int) $conn->query("SELECT COUNT(*) FROM don_hang d JOIN nguoi_dung u ON u.id=d.nguoi_dung_id WHERE u.vai_tro IS NULL OR u.vai_tro <> 'admin'")->fetchColumn();
$tong_chi = (float) $conn->query("SELECT COALESCE(SUM(d.tong_tien),0) FROM don_hang d JOIN nguoi_dung u ON u.id=d.nguoi_dung_id WHERE d.trang_thai <> 'da_huy' AND (u.vai_tro IS NULL OR u.vai_tro <> 'admin')")->fetchColumn();

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<div class="qt-grid g3" style="margin-bottom:20px">
    <div class="qt-stat">
        <div class="qt-stat-ico tim"><i class="fa-solid fa-users"></i></div>
        <div><b><?= $tong_kh ?></b><small>Tổng khách hàng</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico xanh"><i class="fa-solid fa-receipt"></i></div>
        <div><b><?= $tong_don ?></b><small>Đơn hàng của khách</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico xanhla"><i class="fa-solid fa-wallet"></i></div>
        <div><b><?= tien($tong_chi) ?></b><small>Tổng chi tiêu (trừ đơn hủy)</small></div>
    </div>
</div>

<section class="qt-card">
    <div class="qt-flex between" style="margin-bottom:14px">
        <h2 style="margin:0"><i class="fa-solid fa-users"></i> Danh sách khách hàng</h2>
        <form method="get" class="qt-flex" style="gap:8px">
            <input class="qt-input" type="text" name="q" value="<?= e($q) ?>" placeholder="Tìm theo tên hoặc email..." style="width:240px">
            <button class="qt-btn qt-btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
            <?php if ($q): ?><a class="qt-btn" href="<?= e($duong_dan_qt) ?>/khach_hang.php"><i class="fa-solid fa-rotate-left"></i></a><?php endif; ?>
        </form>
    </div>

    <?php if (!$ds): ?>
        <div class="qt-empty">
            <i class="fa-solid fa-user-slash"></i>
            <b>Không có khách hàng nào</b>
            <span>Khách hàng sẽ xuất hiện tại đây sau khi đăng ký.</span>
        </div>
    <?php else: ?>
        <div class="qt-table-wrap">
            <table class="qt-table">
                <thead><tr>
                    <th>ID</th><th>Khách hàng</th><th>Email</th>
                    <th>Số đơn</th><th>Tổng chi</th><th>Đơn cuối</th>
                </tr></thead>
                <tbody>
                <?php foreach ($ds as $k): ?>
                    <tr>
                        <td class="qt-id">#<?= (int)$k['id'] ?></td>
                        <td>
                            <div class="qt-flex" style="gap:8px">
                                <span class="qt-stat-ico tim" style="width:34px;height:34px;font-size:14px;border-radius:50%"><i class="fa-solid fa-user"></i></span>
                                <b><?= e($k['ho_ten'] ?: '—') ?></b>
                            </div>
                        </td>
                        <td class="qt-muted"><i class="fa-solid fa-envelope" style="font-size:11px"></i> <?= e($k['email'] ?: '—') ?></td>
                        <td>
                            <?php if ((int)$k['so_don'] > 0): ?>
                                <a href="<?= e($duong_dan_qt) ?>/don_hang.php?q=<?= e($k['email']) ?>" class="qt-badge info"><i class="fa-solid fa-receipt"></i> <?= (int)$k['so_don'] ?></a>
                            <?php else: ?>
                                <span class="qt-badge muted">0</span>
                            <?php endif; ?>
                        </td>
                        <td><b><?= tien($k['tong_chi']) ?></b></td>
                        <td class="qt-muted"><?= e($k['don_cuoi'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>