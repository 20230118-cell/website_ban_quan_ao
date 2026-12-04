
<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';

// Chỉ quản trị viên được quản lý sản phẩm
yeu_cau_admin();

$tieu_de = 'Quản lý sản phẩm';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_quan_tri = $duong_dan_goc . '/quan_tri';

// Lấy danh sách sản phẩm + tên danh mục + tổng tồn kho (SUM biến thể) + số biến thể + số ảnh
$stmt = $conn->query(
    "SELECT s.*, d.ten_danh_muc,
            COALESCE((SELECT SUM(bt.so_luong) FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id), s.so_luong) AS ton_kho_tinh,
            COALESCE((SELECT COUNT(*) FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id), 0) AS so_bien_the,
            COALESCE((SELECT COUNT(*) FROM san_pham_anh a WHERE a.san_pham_id = s.id), 0) AS so_anh
     FROM san_pham s
     LEFT JOIN danh_muc d ON d.id = s.danh_muc_id
     ORDER BY s.id DESC"
);

$items = $stmt->fetchAll();

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<section class="admin-products">
    <div class="qt-flex between" style="margin-bottom:16px">
        <p class="muted" style="margin:0"><i class="fa-solid fa-circle-info"></i> Quản lý thông tin, giá bán, danh mục và tồn kho.</p>
        <a class="qt-btn qt-btn-primary" href="<?= e($duong_dan_quan_tri) ?>/them_san_pham.php"><i class="fa-solid fa-plus"></i> Thêm sản phẩm</a>
    </div>

    <?php if (empty($items)): ?>

        <div class="qt-empty">
            <i class="fa-solid fa-box-open"></i>
            <b>Chưa có sản phẩm</b>
            <span>Hiện chưa có sản phẩm nào trong cơ sở dữ liệu.</span>
            <a class="qt-btn qt-btn-primary" href="<?= e($duong_dan_quan_tri) ?>/them_san_pham.php"><i class="fa-solid fa-plus"></i> Thêm sản phẩm đầu tiên</a>
        </div>

    <?php else: ?>

        <div class="qt-table-wrap">
            <table class="qt-table">
                <thead>
                    <tr>
                        <th><i class="fa-solid fa-hashtag"></i> ID</th>
                        <th><i class="fa-solid fa-image"></i> Ảnh</th>
                        <th><i class="fa-solid fa-tag"></i> Tên sản phẩm</th>
                        <th><i class="fa-solid fa-folder"></i> Danh mục</th>
                        <th><i class="fa-solid fa-money-bill-wave"></i> Giá</th>
                        <th><i class="fa-solid fa-warehouse"></i> Tồn kho</th>
                        <th><i class="fa-solid fa-circle-info"></i> Trạng thái</th>
                        <th><i class="fa-solid fa-gear"></i> Thao tác</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($items as $sp): ?>
                        <?php
                        $id = (int) $sp['id'];
                        $so_luong = (int) ($sp['ton_kho_tinh'] ?? $sp['so_luong']);
                        $so_bien_the = (int) ($sp['so_bien_the'] ?? 0);
                        $anh = trim((string) ($sp['anh'] ?? ''));
                        ?>

                        <tr>
                            <td><?= $id ?></td>

                            <td>
                                <?php $anh = trim((string) ($sp['anh'] ?? '')); ?>
                                <?php if ($anh !== ''): ?>
                                    <img
                                        src="<?= e($duong_dan_goc) ?>/uploads/san_pham/<?= rawurlencode(basename($anh)) ?>"
                                        alt="<?= e($sp['ten_san_pham']) ?>"
                                        style="width:60px;height:60px;object-fit:cover;border-radius:6px;"
                                        loading="lazy"
                                    >
                                    <?php $so_anh_sp = (int) ($sp['so_anh'] ?? 0); ?>
                                    <?php if ($so_anh_sp > 1): ?>
                                        <span class="qt-badge muted" style="font-size:10px;padding:2px 7px">
                                            <i class="fa-solid fa-images"></i> <?= $so_anh_sp ?> ảnh
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="qt-thumb" style="display:inline-flex;align-items:center;justify-content:center;background:#f2f4f9"><i class="fa-solid fa-image" style="color:#c7cdd9"></i></span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <strong>
                                    <?= e($sp['ten_san_pham']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e($sp['ten_danh_muc'] ?? 'Chưa phân loại') ?>
                            </td>

                            <td>
                                <?= tien($sp['gia']) ?>
                            </td>

                            <td>
                                <strong><?= $so_luong ?></strong>
                                <?php if ($so_bien_the > 0): ?>
                                    <br><small class="muted"><?= $so_bien_the ?> biến thể</small>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if ($so_luong <= 0): ?>
                                    <span class="qt-badge loi"><i class="fa-solid fa-circle-xmark"></i> Hết hàng</span>
                                <?php elseif ($so_luong <= 5): ?>
                                    <span class="qt-badge canhcao"><i class="fa-solid fa-triangle-exclamation"></i> Sắp hết</span>
                                <?php else: ?>
                                    <span class="qt-badge ok"><i class="fa-solid fa-circle-check"></i> Còn hàng</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="qt-flex" style="gap:6px">
                                    <a class="qt-btn qt-btn-sm" href="<?= e($duong_dan_quan_tri) ?>/sua_san_pham.php?id=<?= $id ?>" title="Sửa sản phẩm"><i class="fa-solid fa-pen"></i> Sửa</a>
                                    <form method="post" action="<?= e($duong_dan_quan_tri) ?>/xoa_san_pham.php" onsubmit="return confirm('Bạn chắc chắn muốn xóa sản phẩm này?');" style="display:inline">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= $id ?>">
                                        <button class="qt-btn qt-btn-sm qt-btn-danger" type="submit" title="Xóa sản phẩm"><i class="fa-solid fa-trash"></i> Xóa</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <p class="muted"><i class="fa-solid fa-list"></i> Tổng số sản phẩm: <?= count($items) ?></p>

    <?php endif; ?>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>