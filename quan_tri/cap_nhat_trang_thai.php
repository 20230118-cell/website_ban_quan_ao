<?php
/*
|--------------------------------------------------------------------------
| CẬP NHẬT TRẠNG THÁI ĐƠN HÀNG (admin)
| POST: csrf, don_hang_id, trang_thai_moi (giá trị trong enum don_hang.trang_thai)
|       phan_hoi_hoan_tra (tùy chọn — lưu phản hồi khi duyệt/từ chối hoàn trả)
| - Chuyển sang 'da_huy'  → hoàn lại tồn kho cho biến thể (nếu chưa hủy)
| - Chuyển sang 'da_hoan_tra' → hoàn lại tồn kho + đánh dấu đã hoàn tiền
| - Chuyển sang 'da_duyet_hoan_tra' / 'tu_choi_hoan_tra' → lưu phản hồi admin
| - Chuyển sang 'hoan_thanh' → đồng thời đánh dấu đã thanh toán
| Sau đó chuyển về chi_tiet_don_hang.php?id=
|--------------------------------------------------------------------------
*/
ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
require_once __DIR__ . '/../cau_hinh/nang_cap_don_hang.php';

yeu_cau_admin();
don_hang_ensure(); // đảm bảo ENUM + cột thanh toán (qr_het_han...) tồn tại

$duong_dan_goc = '/website_ban_quan_ao';
$duong_dan_qt  = $duong_dan_goc . '/quan_tri';

$hop_le = [
    'cho_xac_nhan','da_xac_nhan','dang_lay_hang','lay_hang_thanh_cong','dang_giao',
    'giao_hang_thanh_cong','cho_xu_ly_khieu_nai','hoan_thanh','da_huy',
    /* ===== HOÀN TRẢ ĐƠN HÀNG ===== */
    'yeu_cau_hoan_tra','da_duyet_hoan_tra','da_hoan_tra','tu_choi_hoan_tra',
];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $duong_dan_qt . '/don_hang.php');
    exit;
}
csrf_kiem_tra();

$id       = (int) ($_POST['don_hang_id'] ?? 0);
$trang_moi= $_POST['trang_thai_moi'] ?? '';

if ($id <= 0 || !in_array($trang_moi, $hop_le, true)) {
    thong_bao('loi', 'Trạng thái không hợp lệ.');
    header('Location: ' . $duong_dan_qt . '/don_hang.php');
    exit;
}

// Lấy trạng thái hiện tại
$st = $conn->prepare(
    'SELECT trang_thai, trang_thai_thanh_toan, phuong_thuc_thanh_toan
     FROM don_hang WHERE id = ? LIMIT 1'
);
$st->execute([$id]);
$don = $st->fetch(PDO::FETCH_ASSOC);

if (!$don) {
    thong_bao('loi', 'Không tìm thấy đơn hàng #' . $id);
    header('Location: ' . $duong_dan_qt . '/don_hang.php');
    exit;
}

/*
 | HÀNH ĐỘNG CHỈ ĐỔI THANH TOÁN (không đổi trạng thái đơn):
 | xac_nhan_da_nhan_tien — admin xác nhận đã nhận tiền của khách
 | (khách chuyển khoản qua QR/MoMo đã báo, hoặc COD đã thu khi giao).
 */
if (($_POST['hanh_dong'] ?? '') === 'xac_nhan_da_nhan_tien') {
    $cho_phep = ['cho_thanh_toan', 'da_chuyen_khoan', 'dang_giao'];
    $ht_hien_tai = (string) ($don['trang_thai_thanh_toan'] ?? 'cho_thanh_toan');

    if ($ht_hien_tai === 'da_nhan_tien' || $ht_hien_tai === 'da_thanh_toan') {
        thong_bao('ok', 'Đơn #' . $id . ' đã ở trạng thái nhận tiền trước đó.');
    } elseif (in_array($ht_hien_tai, $cho_phep, true)) {
        $conn->prepare(
            "UPDATE don_hang SET trang_thai_thanh_toan = 'da_nhan_tien'
             WHERE id = ?"
        )->execute([$id]);
        thong_bao(
            'ok',
            '✔ Đã nhận tiền thành công cho đơn #' . $id
            . '. Trạng thái thanh toán: Đã nhận tiền.'
        );
    } else {
        thong_bao(
            'loi',
            'Không thể xác nhận nhận tiền ở trạng thái thanh toán hiện tại ('
            . $ht_hien_tai . ').'
        );
    }

    header('Location: ' . $duong_dan_qt . '/chi_tiet_don_hang.php?id=' . $id);
    exit;
}

try {
    $conn->beginTransaction();

    /**
     * Hoàn lại tồn kho cho đơn hàng (dùng cho cả HỦY ĐƠN và HOÀN TRẢ).
     * Ưu tiên hoàn vào biến thể (nếu có), rồi tính lại tổng san_pham.so_luong.
     */
    $hoan_ton_kho = function (int $don_hang_id) use ($conn): void {
        $rows = $conn->prepare(
            'SELECT bien_the_id, so_luong, san_pham_id
             FROM chi_tiet_don_hang
             WHERE don_hang_id = ?'
        );
        $rows->execute([$don_hang_id]);

        $updTon = $conn->prepare(
            'UPDATE san_pham_bien_the SET so_luong = so_luong + ? WHERE id = ?'
        );
        $updTonSp = $conn->prepare(
            'UPDATE san_pham SET so_luong = so_luong + ? WHERE id = ?'
        );
        $recompute = $conn->prepare(
            'UPDATE san_pham s SET s.so_luong = (
                 SELECT COALESCE(SUM(bt.so_luong),0) FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id
             ) WHERE s.id = ?'
        );

        foreach ($rows as $r) {
            $so_luong = (int) $r['so_luong'];
            if ($so_luong <= 0) {
                continue;
            }
            if ((int) $r['bien_the_id'] > 0) {
                $updTon->execute([$so_luong, (int) $r['bien_the_id']]);
                $recompute->execute([(int) $r['san_pham_id']]);
            } else {
                // Đơn cũ không có biến thể -> hoàn trực tiếp vào san_pham
                $updTonSp->execute([$so_luong, (int) $r['san_pham_id']]);
            }
        }
    };

    // Chuyển sang hủy → hoàn tồn kho (chỉ nếu chưa hủy trước đó, tránh cộng 2 lần)
    if ($trang_moi === 'da_huy' && $don['trang_thai'] !== 'da_huy') {
        $hoan_ton_kho($id);
    }

    // ===== HOÀN TRẢ: xác nhận đã hoàn trả → hoàn tồn kho + đánh dấu hoàn tiền =====
    if ($trang_moi === 'da_hoan_tra' && $don['trang_thai'] !== 'da_hoan_tra') {
        $hoan_ton_kho($id);

        // Đơn đã thanh toán (COD thu khi giao / QR / MOMO / ZALOPAY) → đánh dấu đã hoàn tiền
        try {
            $conn->prepare(
                "UPDATE don_hang
                 SET trang_thai_thanh_toan = 'da_hoan_tien'
                 WHERE id = ? AND trang_thai_thanh_toan = 'da_thanh_toan'"
            )->execute([$id]);
        } catch (Throwable $e) { /* ENUM cũ không có 'da_hoan_tien' thì bỏ qua */ }
    }

    // Cập nhật trạng thái đơn
    $conn->prepare('UPDATE don_hang SET trang_thai = ? WHERE id = ?')
         ->execute([$trang_moi, $id]);

    // Hoàn thành → đánh dấu đã thanh toán (không hạ cấp "đã nhận tiền")
    if ($trang_moi === 'hoan_thanh') {
        try {
            $conn->prepare(
                "UPDATE don_hang
                 SET trang_thai_thanh_toan = 'da_thanh_toan'
                 WHERE id = ?
                   AND trang_thai_thanh_toan IS NOT NULL
                   AND trang_thai_thanh_toan NOT IN ('da_nhan_tien')"
            )->execute([$id]);
        } catch (Throwable $e) { /* ENUM không có giá trị này thì bỏ qua */ }
    }

    // Giao hàng thành công với đơn COD → coi như đã thu tiền khi giao
    if ($trang_moi === 'giao_hang_thanh_cong'
        && ($don['phuong_thuc_thanh_toan'] ?? '') === 'COD') {
        try {
            $conn->prepare(
                "UPDATE don_hang
                 SET trang_thai_thanh_toan = 'da_nhan_tien'
                 WHERE id = ?
                   AND trang_thai_thanh_toan IN ('cho_thanh_toan','da_chuyen_khoan')"
            )->execute([$id]);
            $ghi_chu_cod = ' Tiền COD đã được thu khi giao hàng.';
        } catch (Throwable $e) { /* bỏ qua */ }
    }

    // ===== HOÀN TRẢ: lưu phản hồi của quản trị viên (duyệt / từ chối) =====
    if (in_array($trang_moi, ['da_duyet_hoan_tra', 'tu_choi_hoan_tra'], true)) {
        $phan_hoi = trim((string) ($_POST['phan_hoi_hoan_tra'] ?? ''));
        if ($phan_hoi !== '') {
            $phan_hoi = mb_substr($phan_hoi, 0, 500);
            try {
                $conn->prepare('UPDATE don_hang SET phan_hoi_hoan_tra = ? WHERE id = ?')
                     ->execute([$phan_hoi, $id]);
            } catch (Throwable $e) { /* cột chưa tồn tại thì bỏ qua */ }
        }
    }

    $conn->commit();

    [$lb] = qt_don_trang_thai_hien_thi($trang_moi);
    $ghi_chu = '';
    if ($trang_moi === 'da_hoan_tra') {
        $ghi_chu = ' Tồn kho đã được hoàn lại.';
    }
    if (!empty($ghi_chu_cod)) {
        $ghi_chu .= $ghi_chu_cod;
    }
    thong_bao('ok', 'Đơn hàng #' . $id . ' đã chuyển sang: ' . $lb . '.' . $ghi_chu);
} catch (Throwable $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    thong_bao('loi', 'Không thể cập nhật trạng thái: ' . $e->getMessage());
}

header('Location: ' . $duong_dan_qt . '/chi_tiet_don_hang.php?id=' . $id);
exit;