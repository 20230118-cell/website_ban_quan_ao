<?php
/*
|--------------------------------------------------------------------------
| ĐÁNH GIÁ SẢN PHẨM — xử lý POST từ form đánh giá ở chi_tiet.php
| POST: csrf, san_pham_id, so_sao, binh_luan, hanh_dong (luu | xoa)
| Điều kiện: chỉ được đánh giá sản phẩm ĐÃ MUA HÀNG XONG (đơn ở trạng thái
| "Giao thành công" / "Hoàn thành" có chứa sản phẩm đó). Mua 2 sản phẩm
| khác nhau thì được đánh giá từng sản phẩm đó.
| Mỗi người dùng chỉ có 1 đánh giá cho 1 sản phẩm (bấm lại = cập nhật).
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/cau_hinh/ket_noi.php';
yeu_cau_dang_nhap();

 $duong_dan_goc = '/website_ban_quan_ao';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $duong_dan_goc . '/index.php');
    exit;
}
csrf_kiem_tra();

 $nguoi_dung_id = (int) ($_SESSION['nguoi_dung']['id'] ?? 0);
 $san_pham_id   = (int) ($_POST['san_pham_id'] ?? 0);
 $hanh_dong     = $_POST['hanh_dong'] ?? 'luu';

 $tro_ve = $duong_dan_goc . '/chi_tiet.php?id=' . $san_pham_id . '#danh-gia';

// Kiểm tra sản phẩm tồn tại
 $stmt = $conn->prepare('SELECT id FROM san_pham WHERE id = ? LIMIT 1');
 $stmt->execute([$san_pham_id]);
if (!$stmt->fetchColumn()) {
    thong_bao('loi', 'Sản phẩm không tồn tại, không thể đánh giá.');
    header('Location: ' . $duong_dan_goc . '/san_pham.php');
    exit;
}

/* ---------- Điều kiện bắt buộc: đã mua hàng xong mới được đánh giá ---------- */
// Đặt SAU khối "xóa" phía trên: xóa đánh giá của mình luôn cho phép,
// còn thêm/cập nhật đánh giá thì phải có đơn hàng "mua xong" chứa sản phẩm này.
if ($hanh_dong !== 'xoa' && !da_mua_san_pham($nguoi_dung_id, $san_pham_id)) {
    thong_bao(
        'loi',
        'Bạn chỉ có thể đánh giá sản phẩm sau khi đã mua và nhận hàng thành công '
        . '(đơn hàng ở trạng thái "Giao thành công" hoặc "Hoàn thành"). '
        . 'Hãy hoàn tất đơn hàng chứa sản phẩm này rồi quay lại đánh giá nhé!'
    );
    header('Location: ' . $tro_ve);
    exit;
}

/* ---------- Xóa đánh giá của chính mình ---------- */
if ($hanh_dong === 'xoa') {
    $stmt = $conn->prepare(
        'DELETE FROM danh_gia WHERE san_pham_id = ? AND nguoi_dung_id = ?'
    );
    $stmt->execute([$san_pham_id, $nguoi_dung_id]);

    thong_bao(
        $stmt->rowCount() > 0 ? 'ok' : 'loi',
        $stmt->rowCount() > 0
            ? 'Đã xóa đánh giá của bạn.'
            : 'Bạn chưa có đánh giá nào để xóa.'
    );
    header('Location: ' . $tro_ve);
    exit;
}

/* ---------- Lưu / cập nhật đánh giá ---------- */
 $so_sao = (int) ($_POST['so_sao'] ?? 0);
 $binh_luan = trim((string) ($_POST['binh_luan'] ?? ''));

if ($so_sao < 1 || $so_sao > 5) {
    thong_bao('loi', 'Vui lòng chọn số sao từ 1 đến 5.');
    header('Location: ' . $tro_ve);
    exit;
}
if (mb_strlen($binh_luan) > 1000) {
    thong_bao('loi', 'Nội dung đánh giá tối đa 1000 ký tự.');
    header('Location: ' . $tro_ve);
    exit;
}

// Đã có đánh giá trước đó của chính người dùng này hay chưa
// (mỗi người chỉ được 1 đánh giá cho 1 sản phẩm → bấm lại là cập nhật)
 $stmt = $conn->prepare(
    'SELECT 1 FROM danh_gia WHERE san_pham_id = ? AND nguoi_dung_id = ? LIMIT 1'
);
 $stmt->execute([$san_pham_id, $nguoi_dung_id]);
 $da_co_danh_gia = (bool) $stmt->fetchColumn();

// Upsert: đã có đánh giá → cập nhật, chưa có → thêm mới
// (ràng buộc UNIQUE (nguoi_dung_id, san_pham_id) trong bảng danh_gia)
 $stmt = $conn->prepare(
    "INSERT INTO danh_gia (san_pham_id, nguoi_dung_id, so_sao, binh_luan, trang_thai)
     VALUES (?, ?, ?, ?, 'hien_thi')
     ON DUPLICATE KEY UPDATE
         so_sao        = VALUES(so_sao),
         binh_luan     = VALUES(binh_luan),
         trang_thai    = 'hien_thi',
         ngay_cap_nhat = CURRENT_TIMESTAMP"
);
 $stmt->execute([$san_pham_id, $nguoi_dung_id, $so_sao, $binh_luan]);

thong_bao(
    'ok',
    $da_co_danh_gia
        ? 'Đã cập nhật đánh giá của bạn cho sản phẩm này.'
        : 'Cảm ơn bạn đã đánh giá sản phẩm!'
);

header('Location: ' . $tro_ve);
exit;