<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';

yeu_cau_admin();

$tieu_de       = 'Đơn hàng';
$tieu_de_icon  = 'receipt';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_qt  = $duong_dan_goc . '/quan_tri';

$tat_ca_tt = [
    'cho_xac_nhan','da_xac_nhan','dang_lay_hang','lay_hang_thanh_cong','dang_giao',
    'giao_hang_thanh_cong','cho_xu_ly_khieu_nai','hoan_thanh','da_huy',
    /* ===== HOÀN TRẢ ĐƠN HÀNG ===== */
    'yeu_cau_hoan_tra','da_duyet_hoan_tra','da_hoan_tra','tu_choi_hoan_tra',
];
$tat_ca_pt = ['cho_thanh_toan','da_thanh_toan'];

// Bộ lọc
$trang_thai = $_GET['trang_thai'] ?? '';
if (!in_array($trang_thai, $tat_ca_tt, true)) $trang_thai = '';
$pt = $_GET['tt'] ?? '';
if (!in_array($pt, $tat_ca_pt, true)) $pt = '';
$q = trim($_GET['q'] ?? '');

// Xây WHERE động
$where = []; $args = [];
if ($trang_thai !== '') { $where[] = 'd.trang_thai = ?'; $args[] = $trang_thai; }
if ($pt !== '')         { $where[] = 'd.trang_thai_thanh_toan = ?'; $args[] = $pt; }
if ($q !== '') {
    if (ctype_digit($q)) {
        $where[] = 'd.id = ?'; $args[] = (int)$q;
    } else {
        $where[] = '(d.ho_ten_nhan LIKE ? OR d.so_dien_thoai LIKE ? OR u.email LIKE ?)';
        $kw = '%' . $q . '%';
        array_push($args, $kw, $kw, $kw);
    }
}
$sql_where = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Số đơn theo filter (cho badge)
$dem = $conn->prepare("SELECT COUNT(*) FROM don_hang d LEFT JOIN nguoi_dung u ON u.id = d.nguoi_dung_id $sql_where");
$dem->execute($args);
$tong = (int) $dem->fetchColumn();

// Phân trang đơn giản
$trang = max(1, (int)($_GET['trang'] ?? 1));
$moi_trang = 20;
$trang = min($trang, max(1, (int)ceil($tong / $moi_trang)));
$offset = ($trang - 1) * $moi_trang;

$sql = "SELECT d.id, d.ho_ten_nhan, d.so_dien_thoai, u.email, d.ngay_dat,
               d.tong_tien, d.phuong_thuc_thanh_toan, d.trang_thai_thanh_toan, d.trang_thai
        FROM don_hang d LEFT JOIN nguoi_dung u ON u.id = d.nguoi_dung_id
        $sql_where
        ORDER BY d.id DESC LIMIT $moi_trang OFFSET $offset";
$stmt = $conn->prepare($sql);
$stmt->execute($args);
$ds = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Đếm nhanh từng trạng thái (cho bộ lọc nhanh)
$dem_tt = [];
$r = $conn->query("SELECT trang_thai, COUNT(*) sl FROM don_hang GROUP BY trang_thai");
foreach ($r as $row) $dem_tt[$row['trang_thai']] = (int)$row['sl'];

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<!-- BỘ LỌC NHANH THEO TRẠNG THÁI -->
<div class="qt-toolbar">
    <?php foreach ($tat_ca_tt as $tt):
        [$lb,$cl,$ic] = qt_don_trang_thai_hien_thi($tt);
        $sl = $dem_tt[$tt] ?? 0; ?>
        <a class="qt-btn qt-btn-sm <?= $trang_thai === $tt ? 'qt-btn-primary' : '' ?>"
           href="?<?= http_build_query(array_filter(['trang_thai'=>$trang_thai===$tt?null:$tt,'tt'=>$pt,'q'=>$q])) ?: '' ?>">
            <i class="fa-solid <?= e($ic) ?>"></i> <?= e($lb) ?> <span class="qt-muted">(<?= $sl ?>)</span>
        </a>
    <?php endforeach; ?>
</div>

<!-- TOOLBAR TÌM KIẾM -->
<section class="qt-card" style="padding:14px 18px">
    <form method="get" class="qt-flex" style="gap:10px">
        <?php if ($trang_thai): ?><input type="hidden" name="trang_thai" value="<?= e($trang_thai) ?>"><?php endif; ?>
        <?php if ($pt): ?><input type="hidden" name="tt" value="<?= e($pt) ?>"><?php endif; ?>
        <div class="qt-field" style="margin:0;flex:1;min-width:220px">
            <input class="qt-input" type="text" name="q" value="<?= e($q) ?>" placeholder="Tìm theo mã đơn, tên khách, SĐT hoặc email...">
        </div>
        <select class="qt-select" name="tt" style="width:auto">
            <option value="">Tất cả thanh toán</option>
            <?php foreach ($tat_ca_pt as $p):
                [$plbl,$pcl,$pic] = qt_thanhtoan_hien_thi($p); ?>
                <option value="<?= e($p) ?>" <?= $pt===$p?'selected':'' ?>><?= e($plbl) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="qt-btn qt-btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Lọc</button>
        <a class="qt-btn" href="<?= e($duong_dan_qt) ?>/don_hang.php"><i class="fa-solid fa-rotate-left"></i> Xóa lọc</a>
    </form>
</section>

<!-- DANH SÁCH -->
<section class="qt-card">
    <div class="qt-flex between" style="margin-bottom:14px">
        <h2 style="margin:0"><i class="fa-solid fa-receipt"></i> Danh sách đơn hàng</h2>
        <span class="qt-muted"><b><?= $tong ?></b> đơn<?= $trang>1 ? " · trang $trang" : '' ?></span>
    </div>

    <?php if (!$ds): ?>
        <div class="qt-empty">
            <i class="fa-solid fa-inbox"></i>
            <b>Không có đơn hàng phù hợp</b>
            <span>Thử bỏ bộ lọc hoặc thay từ khoá tìm kiếm.</span>
        </div>
    <?php else: ?>
        <div class="qt-table-wrap">
            <table class="qt-table">
                <thead><tr>
                    <th>Mã</th><th>Khách hàng</th><th>Ngày đặt</th><th>Tổng</th>
                    <th>PT thanh toán</th><th>Thanh toán</th><th>Trạng thái</th><th></th>
                </tr></thead>
                <tbody>
                <?php foreach ($ds as $d):
                    [$lb,$cl,$ic] = qt_don_trang_thai_hien_thi($d['trang_thai']);
                    [$plb,$pcl,$pic] = qt_thanhtoan_hien_thi($d['trang_thai_thanh_toan']); ?>
                    <tr>
                        <td class="qt-id"><b>#<?= (int)$d['id'] ?></b></td>
                        <td>
                            <b><?= e($d['ho_ten_nhan'] ?: '—') ?></b><br>
                            <small class="qt-muted"><i class="fa-solid fa-phone" style="font-size:10px"></i> <?= e($d['so_dien_thoai'] ?: '—') ?>
                            <?php if (!empty($d['email'])): ?> · <i class="fa-solid fa-envelope" style="font-size:10px"></i> <?= e($d['email']) ?><?php endif; ?></small>
                        </td>
                        <td class="qt-muted"><?= e($d['ngay_dat'] ?: '—') ?></td>
                        <td><b><?= tien($d['tong_tien']) ?></b></td>
                        <td><span class="qt-badge muted"><i class="fa-solid fa-credit-card"></i> <?= e($d['phuong_thuc_thanh_toan']) ?></span></td>
                        <td><?= qt_badge($plb,$pcl,$pic) ?></td>
                        <td><?= qt_badge($lb,$cl,$ic) ?></td>
                        <td><a class="qt-btn qt-btn-ghost qt-btn-sm" href="<?= e($duong_dan_qt) ?>/chi_tiet_don_hang.php?id=<?= (int)$d['id'] ?>" title="Xem chi tiết"><i class="fa-solid fa-eye"></i> Chi tiết</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($tong > $moi_trang):
            $so_trang = (int)ceil($tong/$moi_trang); ?>
            <div class="qt-flex" style="margin-top:16px;gap:6px">
                <?php for ($i=1;$i<=$so_trang;$i++):
                    $url = '?' . http_build_query(array_filter(['trang_thai'=>$trang_thai,'tt'=>$pt,'q'=>$q,'trang'=>$i])); ?>
                    <a class="qt-btn qt-btn-sm <?= $i===$trang?'qt-btn-primary':'' ?>" href="<?= e($url) ?>"><?= $i ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>