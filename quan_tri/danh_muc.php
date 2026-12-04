<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
yeu_cau_admin();

$tieu_de       = 'Danh mục';
$tieu_de_icon  = 'tags';
$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_qt  = $duong_dan_goc . '/quan_tri';

/* ---------- POST handler ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();
    $hanh_dong = $_POST['hanh_dong'] ?? '';
    $ten = trim($_POST['ten_danh_muc'] ?? '');
    $id  = (int) ($_POST['id'] ?? 0);

    try {
        if ($hanh_dong === 'them') {
            if ($ten === '' || mb_strlen($ten) > 100) {
                throw new RuntimeException('Tên danh mục không được để trống và tối đa 100 ký tự.');
            }
            // Tránh trùng tên
            $kiem = $conn->prepare('SELECT id FROM danh_muc WHERE ten_danh_muc = ? LIMIT 1');
            $kiem->execute([$ten]);
            if ($kiem->fetch()) throw new RuntimeException('Tên danh mục đã tồn tại.');

            $conn->prepare('INSERT INTO danh_muc (ten_danh_muc) VALUES (?)')->execute([$ten]);
            thong_bao('ok', 'Đã thêm danh mục "' . e($ten) . '".');
        } elseif ($hanh_dong === 'sua') {
            if ($id <= 0 || $ten === '' || mb_strlen($ten) > 100) {
                throw new RuntimeException('Dữ liệu chỉnh sửa không hợp lệ.');
            }
            $conn->prepare('UPDATE danh_muc SET ten_danh_muc = ? WHERE id = ?')->execute([$ten, $id]);
            thong_bao('ok', 'Đã cập nhật danh mục #' . $id . '.');
        } elseif ($hanh_dong === 'xoa') {
            if ($id <= 0) throw new RuntimeException('Danh mục không hợp lệ.');
            // Kiểm tra SP đang dùng
            $dem = $conn->prepare('SELECT COUNT(*) FROM san_pham WHERE danh_muc_id = ?');
            $dem->execute([$id]);
            $so_sp = (int) $dem->fetchColumn();
            if ($so_sp > 0) {
                throw new RuntimeException('Không thể xóa: còn ' . $so_sp . ' sản phẩm thuộc danh mục này. Hãy chuyển sản phẩm sang danh mục khác trước.');
            }
            $conn->prepare('DELETE FROM danh_muc WHERE id = ?')->execute([$id]);
            thong_bao('ok', 'Đã xóa danh mục #' . $id . '.');
        } else {
            throw new RuntimeException('Hành động không hợp lệ.');
        }
    } catch (Throwable $e) {
        thong_bao('loi', $e->getMessage());
    }
    header('Location: ' . $duong_dan_qt . '/danh_muc.php');
    exit;
}

/* ---------- Danh sách ---------- */
$ds = $conn->query(
    "SELECT d.id, d.ten_danh_muc,
            (SELECT COUNT(*) FROM san_pham s WHERE s.danh_muc_id = d.id) AS so_sp
     FROM danh_muc d
     ORDER BY d.ten_danh_muc ASC"
)->fetchAll(PDO::FETCH_ASSOC);

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<div class="qt-grid" style="grid-template-columns:minmax(0,1fr) 320px;gap:24px">

    <!-- DANH SÁCH -->
    <section class="qt-card">
        <h2><i class="fa-solid fa-tags"></i> Danh sách danh mục (<?= count($ds) ?>)</h2>
        <?php if (!$ds): ?>
            <div class="qt-empty">
                <i class="fa-solid fa-folder-open"></i>
                <b>Chưa có danh mục nào</b>
                <span>Thêm danh mục đầu tiên ở ô bên phải.</span>
            </div>
        <?php else: ?>
            <div class="qt-table-wrap">
                <table class="qt-table">
                    <thead><tr><th>ID</th><th>Tên danh mục</th><th>Số sản phẩm</th><th>Thao tác</th></tr></thead>
                    <tbody>
                    <?php foreach ($ds as $d): ?>
                        <tr>
                            <td class="qt-id">#<?= (int)$d['id'] ?></td>
                            <td>
                                <form method="post" action="danh_muc.php" style="display:flex;gap:6px;align-items:center">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="hanh_dong" value="sua">
                                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                    <input class="qt-input" type="text" name="ten_danh_muc" value="<?= e($d['ten_danh_muc']) ?>" maxlength="100" required style="padding:7px 10px">
                                    <button class="qt-btn qt-btn-sm qt-btn-primary" title="Lưu"><i class="fa-solid fa-floppy-disk"></i></button>
                                </form>
                            </td>
                            <td>
                                <?php if ((int)$d['so_sp'] > 0): ?>
                                    <a href="<?= e($duong_dan_qt) ?>/san_pham.php" class="qt-badge info"><i class="fa-solid fa-box-open"></i> <?= (int)$d['so_sp'] ?> SP</a>
                                <?php else: ?>
                                    <span class="qt-badge muted"><i class="fa-solid fa-minus"></i> 0 SP</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="post" action="danh_muc.php" onsubmit="return confirm('Xóa danh mục này?');" style="display:inline">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="hanh_dong" value="xoa">
                                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                    <button class="qt-btn qt-btn-sm qt-btn-danger" title="Xóa"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- THÊM MỚI -->
    <section class="qt-card">
        <h2><i class="fa-solid fa-plus"></i> Thêm danh mục</h2>
        <form method="post" action="danh_muc.php">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="hanh_dong" value="them">
            <div class="qt-field">
                <label>Tên danh mục <span class="req">*</span></label>
                <input class="qt-input" type="text" name="ten_danh_muc" maxlength="100" required placeholder="VD: Áo nam, Quần nữ, Phụ kiện...">
                <div class="qt-hint">Tối đa 100 ký tự. Không trùng tên đã có.</div>
            </div>
            <button class="qt-btn qt-btn-primary" type="submit"><i class="fa-solid fa-plus"></i> Thêm danh mục</button>
        </form>

        <div class="qt-divider"></div>
        <div class="qt-hint">
            <i class="fa-solid fa-circle-info"></i> Danh mục có sản phẩm đang dùng <b>không thể xóa</b>. Hãy chuyển sản phẩm sang danh mục khác (hoặc "Chưa phân loại") trước khi xóa.
        </div>
    </section>
</div>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>