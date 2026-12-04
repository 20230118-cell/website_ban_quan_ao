<?php
/*
|--------------------------------------------------------------------------
| QUẢN TRỊ — ĐÁNH GIÁ SẢN PHẨM
| - Liệt kê mọi đánh giá, lọc theo trạng thái / tìm kiếm
| - Hành động: ẩn, hiện, xóa (POST + CSRF, PRG redirect)
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
yeu_cau_admin();

 $duong_dan_goc = '/website_ban_quan_ao';

 $tieu_de      = 'Đánh giá sản phẩm';
 $tieu_de_icon = 'star';

/* ---------- Xử lý hành động POST (ẩn / hiện / xóa) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();

    $hanh_dong = $_POST['hanh_dong'] ?? '';
    $id_dg     = (int) ($_POST['id'] ?? 0);

    if ($id_dg <= 0 || !in_array($hanh_dong, ['an', 'hien', 'xoa'], true)) {
        thong_bao('loi', 'Yêu cầu không hợp lệ.');
    } else {
        try {
            if ($hanh_dong === 'xoa') {
                $stmt = $conn->prepare('DELETE FROM danh_gia WHERE id = ?');
                $stmt->execute([$id_dg]);
                thong_bao(
                    $stmt->rowCount() > 0 ? 'ok' : 'loi',
                    $stmt->rowCount() > 0 ? 'Đã xóa đánh giá #' . $id_dg . '.' : 'Đánh giá không tồn tại.'
                );
            } else {
                $trang_thai_moi = $hanh_dong === 'an' ? 'an' : 'hien_thi';
                $stmt = $conn->prepare('UPDATE danh_gia SET trang_thai = ? WHERE id = ?');
                $stmt->execute([$trang_thai_moi, $id_dg]);
                thong_bao(
                    $stmt->rowCount() > 0 ? 'ok' : 'loi',
                    $stmt->rowCount() > 0
                        ? ($hanh_dong === 'an' ? 'Đã ẩn đánh giá #' . $id_dg . '.' : 'Đã hiển thị lại đánh giá #' . $id_dg . '.')
                        : 'Đánh giá không tồn tại.'
                );
            }
        } catch (Throwable $e) {
            thong_bao('loi', 'Không thể xử lý đánh giá: ' . $e->getMessage());
        }
    }

    header('Location: ' . $duong_dan_goc . '/quan_tri/danh_gia.php');
    exit;
}

/* ---------- Bộ lọc + tìm kiếm ---------- */
 $loc_trang_thai = $_GET['trang_thai'] ?? 'tat_ca';
 $tu_khoa        = trim((string) ($_GET['q'] ?? ''));

 $trang_thai_hop_le = ['tat_ca', 'hien_thi', 'an'];
if (!in_array($loc_trang_thai, $trang_thai_hop_le, true)) {
    $loc_trang_thai = 'tat_ca';
}

/* ---------- Thống kê nhanh ---------- */
 $tk = $conn->query(
    "SELECT COUNT(*) AS tong,
            COALESCE(AVG(so_sao), 0) AS diem_tb,
            SUM(trang_thai = 'hien_thi') AS dang_hien,
            SUM(trang_thai = 'an') AS bi_an
     FROM danh_gia"
)->fetch(PDO::FETCH_ASSOC);

/* ---------- Danh sách đánh giá ---------- */
 $where  = [];
 $bind   = [];
if ($loc_trang_thai !== 'tat_ca') {
    $where[] = 'dg.trang_thai = :trang_thai';
    $bind[':trang_thai'] = $loc_trang_thai;
}
if ($tu_khoa !== '') {
    $where[] = '(sp.ten_san_pham LIKE :tu_khoa OR nd.ho_ten LIKE :tu_khoa OR dg.binh_luan LIKE :tu_khoa)';
    $bind[':tu_khoa'] = '%' . $tu_khoa . '%';
}

 $sql = "SELECT dg.id, dg.so_sao, dg.binh_luan, dg.trang_thai, dg.ngay_tao,
               nd.ho_ten AS ten_nguoi_dung,
               sp.id AS san_pham_id, sp.ten_san_pham
        FROM danh_gia dg
        JOIN nguoi_dung nd ON nd.id = dg.nguoi_dung_id
        LEFT JOIN san_pham sp ON sp.id = dg.san_pham_id";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
 $sql .= ' ORDER BY dg.ngay_tao DESC LIMIT 200';

 $stmt = $conn->prepare($sql);
 $stmt->execute($bind);
 $danh_gia_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<div class="qt-grid g4" style="margin-bottom:20px">
    <div class="qt-stat">
        <div class="qt-stat-ico tim"><i class="fa-solid fa-star"></i></div>
        <div><b><?= (int) ($tk['tong'] ?? 0) ?></b><small>Tổng số đánh giá</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico cam"><i class="fa-solid fa-star-half-stroke"></i></div>
        <div><b><?= e(number_format((float) ($tk['diem_tb'] ?? 0), 1)) ?> / 5</b><small>Điểm trung bình toàn shop</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico xanhla"><i class="fa-solid fa-eye"></i></div>
        <div><b><?= (int) ($tk['dang_hien'] ?? 0) ?></b><small>Đang hiển thị</small></div>
    </div>
    <div class="qt-stat">
        <div class="qt-stat-ico do"><i class="fa-solid fa-eye-slash"></i></div>
        <div><b><?= (int) ($tk['bi_an'] ?? 0) ?></b><small>Đã ẩn</small></div>
    </div>
</div>

<div class="qt-card">
    <h2><i class="fa-solid fa-comments"></i> Quản lý đánh giá</h2>

    <form class="qt-toolbar" method="get">
        <input class="qt-input" style="max-width:320px" type="text" name="q"
               placeholder="Tìm theo sản phẩm, người đánh giá, nội dung…"
               value="<?= e($tu_khoa) ?>">
        <select class="qt-select" style="max-width:190px" name="trang_thai" onchange="this.form.submit()">
            <option value="tat_ca" <?= $loc_trang_thai === 'tat_ca' ? 'selected' : '' ?>>Tất cả trạng thái</option>
            <option value="hien_thi" <?= $loc_trang_thai === 'hien_thi' ? 'selected' : '' ?>>Đang hiển thị</option>
            <option value="an" <?= $loc_trang_thai === 'an' ? 'selected' : '' ?>>Đã ẩn</option>
        </select>
        <button class="qt-btn qt-btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Lọc</button>
        <span class="qt-spacer"></span>
        <?php if ($loc_trang_thai !== 'tat_ca' || $tu_khoa !== ''): ?>
            <a class="qt-btn qt-btn-ghost" href="danh_gia.php"><i class="fa-solid fa-rotate-left"></i> Bỏ lọc</a>
        <?php endif; ?>
    </form>

    <?php if (empty($danh_gia_list)): ?>
        <div class="qt-empty">
            <i class="fa-regular fa-comment-dots"></i>
            <b>Chưa có đánh giá nào</b>
            <span class="qt-muted">Đánh giá của khách hàng sẽ xuất hiện ở đây sau khi họ gửi trên trang sản phẩm.</span>
        </div>
    <?php else: ?>
        <div class="qt-table-wrap">
            <table class="qt-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Sản phẩm</th>
                        <th>Người đánh giá</th>
                        <th>Số sao</th>
                        <th>Nội dung</th>
                        <th>Ngày gửi</th>
                        <th>Trạng thái</th>
                        <th style="width:170px">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($danh_gia_list as $dg): ?>
                        <tr>
                            <td class="qt-id">#<?= (int) $dg['id'] ?></td>
                            <td>
                                <?php if (!empty($dg['san_pham_id'])): ?>
                                    <a href="<?= e($duong_dan_goc) ?>/chi_tiet.php?id=<?= (int) $dg['san_pham_id'] ?>" target="_blank">
                                        <?= e($dg['ten_san_pham']) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="qt-muted">Sản phẩm đã ngừng bán</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($dg['ten_nguoi_dung']) ?></td>
                            <td>
                                <span style="color:#f0a500;letter-spacing:1px;white-space:nowrap">
                                    <?= str_repeat('★', (int) $dg['so_sao']) . str_repeat('☆', 5 - (int) $dg['so_sao']) ?>
                                </span>
                            </td>
                            <td style="max-width:340px">
                                <?= e($dg['binh_luan'] !== '' ? $dg['binh_luan'] : '(chỉ chấm sao, không có nội dung)') ?>
                            </td>
                            <td class="qt-id"><?= e(date('d/m/Y H:i', strtotime((string) $dg['ngay_tao']))) ?></td>
                            <td>
                                <?= $dg['trang_thai'] === 'hien_thi'
                                    ? '<span class="qt-badge ok"><i class="fa-solid fa-eye"></i> Đang hiển thị</span>'
                                    : '<span class="qt-badge muted"><i class="fa-solid fa-eye-slash"></i> Đã ẩn</span>' ?>
                            </td>
                            <td>
                                <div class="qt-flex" style="gap:6px">
                                    <?php if ($dg['trang_thai'] === 'hien_thi'): ?>
                                        <form method="post" style="display:inline">
                                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $dg['id'] ?>">
                                            <input type="hidden" name="hanh_dong" value="an">
                                            <button class="qt-btn qt-btn-sm" type="submit" title="Ẩn đánh giá này khỏi trang sản phẩm">
                                                <i class="fa-solid fa-eye-slash"></i> Ẩn
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" style="display:inline">
                                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $dg['id'] ?>">
                                            <input type="hidden" name="hanh_dong" value="hien">
                                            <button class="qt-btn qt-btn-sm" type="submit" title="Hiển thị lại đánh giá">
                                                <i class="fa-solid fa-eye"></i> Hiện
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" style="display:inline" data-xac-nhan="Xóa vĩnh viễn đánh giá #<?= (int) $dg['id'] ?>?">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $dg['id'] ?>">
                                        <input type="hidden" name="hanh_dong" value="xoa">
                                        <button class="qt-btn qt-btn-sm qt-btn-danger" type="submit" data-xac-nhan="Xóa vĩnh viễn đánh giá #<?= (int) $dg['id'] ?>?">
                                            <i class="fa-solid fa-trash"></i> Xóa
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="qt-hint" style="margin-top:12px">
            <i class="fa-solid fa-circle-info"></i>
            Đánh giá bị ẩn sẽ không hiển thị trên trang sản phẩm nhưng vẫn giữ trong hệ thống.
            Xóa là vĩnh viễn.
        </p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>