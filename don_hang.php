<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

yeu_cau_dang_nhap();

$nguoi_dung_id = (int) ($_SESSION['nguoi_dung']['id'] ?? 0);

/* =========================================================
   1. DANH SÁCH TRẠNG THÁI ĐƠN HÀNG
========================================================= */
$ten_trang_thai = [
    'cho_xac_nhan'         => 'Chờ xác nhận',
    'da_xac_nhan'          => 'Đã xác nhận',
    'dang_lay_hang'        => 'Đang lấy hàng',
    'lay_hang_thanh_cong'  => 'Đã lấy hàng',
    'dang_giao'            => 'Đang giao hàng',
    'giao_hang_thanh_cong' => 'Giao hàng thành công',
    'cho_xu_ly_khieu_nai'  => 'Chờ xử lý khiếu nại',
    'hoan_thanh'           => 'Hoàn thành',
    'da_huy'               => 'Đã hủy',
    /* ===== HOÀN TRẢ ĐƠN HÀNG ===== */
    'yeu_cau_hoan_tra'     => 'Yêu cầu hoàn trả',
    'da_duyet_hoan_tra'    => 'Đã duyệt hoàn trả',
    'da_hoan_tra'          => 'Đã hoàn trả',
    'tu_choi_hoan_tra'     => 'Từ chối hoàn trả',
];

/* =========================================================
   2. LÝ DO HỦY ĐƠN HÀNG
========================================================= */
$ly_do_huy_hop_le = [
    'dat_nham'    => 'Tôi đặt nhầm sản phẩm hoặc số lượng',
    'doi_y_dinh'  => 'Tôi đã thay đổi ý định mua hàng',
    'thoi_gian'   => 'Thời gian giao hàng chưa phù hợp',
    'gia_tot_hon' => 'Tôi tìm được sản phẩm hoặc giá phù hợp hơn',
    'ly_do_khac'  => 'Lý do khác',
];

/* =========================================================
   2b. LÝ DO HOÀN TRẢ ĐƠN HÀNG
========================================================= */
$ly_do_hoan_tra_hop_le = [
    'loi_kich_co_mau'  => 'Kích cỡ / màu sắc không vừa hoặc không giống hình',
    'loi_san_pham'     => 'Sản phẩm bị lỗi, rách, bẩn khi nhận hàng',
    'giao_nham'        => 'Giao sai sản phẩm / thiếu sản phẩm',
    'khong_dung_mo_ta' => 'Sản phẩm không đúng mô tả, chất lượng kém',
    'doi_y_dinh'       => 'Tôi đổi ý, không muốn dùng nữa',
    'ly_do_khac'       => 'Lý do khác',
];

/* =========================================================
   3. HÀM HỖ TRỢ
========================================================= */
if (!function_exists('don_hang_e')) {
    function don_hang_e($gia_tri): string
    {
        return htmlspecialchars(
            (string) ($gia_tri ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('don_hang_tien')) {
    function don_hang_tien($so_tien): string
    {
        return number_format((float) $so_tien, 0, ',', '.') . 'đ';
    }
}

if (!function_exists('don_hang_ngay')) {
    function don_hang_ngay($ngay): string
    {
        if (empty($ngay)) {
            return 'Chưa cập nhật';
        }

        $timestamp = strtotime((string) $ngay);

        return $timestamp !== false
            ? date('d/m/Y H:i', $timestamp)
            : (string) $ngay;
    }
}

if (!function_exists('chuyen_ve_don_hang')) {
    function chuyen_ve_don_hang(int $id = 0): never
    {
        $url = 'don_hang.php';

        if ($id > 0) {
            $url .= '?id=' . $id;
        }

        header('Location: ' . $url);
        exit;
    }
}

/* =========================================================
   4. XỬ LÝ HỦY ĐƠN HÀNG
========================================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['hanh_dong'] ?? '') === 'huy_don_hang'
) {
    $id_huy = filter_var(
        $_POST['don_hang_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $ma_ly_do = trim((string) ($_POST['ly_do_huy'] ?? ''));

    try {
        // Hàm đọc token từ $_POST['csrf'].
        csrf_kiem_tra();

        if (!$id_huy || $id_huy <= 0) {
            throw new RuntimeException(
                'Mã đơn hàng không hợp lệ.'
            );
        }

        if (!array_key_exists($ma_ly_do, $ly_do_huy_hop_le)) {
            throw new RuntimeException(
                'Vui lòng chọn lý do hủy đơn hàng.'
            );
        }

        $ly_do_huy = $ly_do_huy_hop_le[$ma_ly_do];

        $conn->beginTransaction();

        $stmt = $conn->prepare("
            SELECT id, trang_thai
            FROM don_hang
            WHERE id = :id
              AND nguoi_dung_id = :nguoi_dung_id
            FOR UPDATE
        ");

        $stmt->execute([
            ':id' => $id_huy,
            ':nguoi_dung_id' => $nguoi_dung_id,
        ]);

        $don_hang_huy = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$don_hang_huy) {
            throw new RuntimeException(
                'Không tìm thấy đơn hàng hoặc bạn không có quyền hủy đơn này.'
            );
        }

        if ($don_hang_huy['trang_thai'] !== 'cho_xac_nhan') {
            throw new RuntimeException(
                'Đơn hàng không còn ở trạng thái chờ xác nhận nên không thể hủy.'
            );
        }

        // Lấy sản phẩm để hoàn lại tồn kho.
        $stmt_chi_tiet = $conn->prepare("
            SELECT san_pham_id, bien_the_id, so_luong
            FROM chi_tiet_don_hang
            WHERE don_hang_id = :don_hang_id
        ");

        $stmt_chi_tiet->execute([
            ':don_hang_id' => $id_huy,
        ]);

        $danh_sach_san_pham = $stmt_chi_tiet->fetchAll(
            PDO::FETCH_ASSOC
        );

        // Cập nhật trạng thái đơn hàng.
        $stmt_cap_nhat = $conn->prepare("
            UPDATE don_hang
            SET trang_thai = 'da_huy',
                ly_do_huy = :ly_do_huy
            WHERE id = :id
              AND nguoi_dung_id = :nguoi_dung_id
              AND trang_thai = 'cho_xac_nhan'
        ");

        $stmt_cap_nhat->execute([
            ':ly_do_huy' => $ly_do_huy,
            ':id' => $id_huy,
            ':nguoi_dung_id' => $nguoi_dung_id,
        ]);

        if ($stmt_cap_nhat->rowCount() !== 1) {
            throw new RuntimeException(
                'Không thể hủy đơn hàng. Vui lòng tải lại trang và thử lại.'
            );
        }

        // Hoàn lại tồn kho trong cùng giao dịch.
        // Ưu tiên hoàn vào biến thể (nếu có), rồi tính lại tổng san_pham.so_luong.
        $stmt_hoan_bt = $conn->prepare("
            UPDATE san_pham_bien_the
            SET so_luong = so_luong + :so_luong
            WHERE id = :bien_the_id
        ");
        $stmt_hoan_sp = $conn->prepare("
            UPDATE san_pham
            SET so_luong = so_luong + :so_luong
            WHERE id = :san_pham_id
        ");
        $stmt_tinh_lai_sp = $conn->prepare("
            UPDATE san_pham s
            SET s.so_luong = (
                SELECT COALESCE(SUM(bt.so_luong), 0)
                FROM san_pham_bien_the bt WHERE bt.san_pham_id = s.id
            )
            WHERE s.id = :san_pham_id
        ");

        foreach ($danh_sach_san_pham as $san_pham) {
            $so_luong = (int) ($san_pham['so_luong'] ?? 0);
            $san_pham_id = (int) ($san_pham['san_pham_id'] ?? 0);
            $bien_the_id = (int) ($san_pham['bien_the_id'] ?? 0);

            if ($so_luong <= 0 || $san_pham_id <= 0) {
                continue;
            }

            if ($bien_the_id > 0) {
                // Hoàn vào biến thể + tính lại tổng sản phẩm
                $stmt_hoan_bt->execute([
                    ':so_luong' => $so_luong,
                    ':bien_the_id' => $bien_the_id,
                ]);
                $stmt_tinh_lai_sp->execute([
                    ':san_pham_id' => $san_pham_id,
                ]);
            } else {
                // Đơn cũ không có biến thể -> hoàn trực tiếp vào san_pham
                $stmt_hoan_sp->execute([
                    ':so_luong' => $so_luong,
                    ':san_pham_id' => $san_pham_id,
                ]);
            }
        }

        $conn->commit();

        $_SESSION['thong_bao_don_hang'] = [
            'loai' => 'thanh_cong',
            'noi_dung' => 'Hủy đơn hàng thành công.',
        ];

        chuyen_ve_don_hang((int) $id_huy);

    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $_SESSION['thong_bao_don_hang'] = [
            'loai' => 'that_bai',
            'noi_dung' => $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Có lỗi xảy ra khi hủy đơn hàng. Vui lòng thử lại.',
        ];

        chuyen_ve_don_hang(
            isset($id_huy) && is_numeric($id_huy) && (int) $id_huy > 0
                ? (int) $id_huy
                : 0
        );
    }
}

/* =========================================================
   4b. XỬ LÝ YÊU CẦU HOÀN TRẢ ĐƠN HÀNG
========================================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['hanh_dong'] ?? '') === 'yeu_cau_hoan_tra'
) {
    $id_ht = filter_var($_POST['don_hang_id'] ?? null, FILTER_VALIDATE_INT);
    $ma_ly_do_ht = trim((string) ($_POST['ly_do_hoan_tra'] ?? ''));
    $chi_tiet_ht = trim((string) ($_POST['chi_tiet_hoan_tra'] ?? ''));

    try {
        csrf_kiem_tra();

        if (!$id_ht || $id_ht <= 0) {
            throw new RuntimeException('Mã đơn hàng không hợp lệ.');
        }

        if (!array_key_exists($ma_ly_do_ht, $ly_do_hoan_tra_hop_le)) {
            throw new RuntimeException('Vui lòng chọn lý do hoàn trả.');
        }

        // Ghép lý do chọn + mô tả thêm của khách (nếu có)
        $ly_do_hoan_tra = $ly_do_hoan_tra_hop_le[$ma_ly_do_ht];
        if ($chi_tiet_ht !== '') {
            $chi_tiet_ht = mb_substr($chi_tiet_ht, 0, 400);
            $ly_do_hoan_tra .= ' — ' . $chi_tiet_ht;
        }

        // Chỉ cho phép hoàn trả với đơn đã giao/đã hoàn thành (đã nhận được hàng)
        $trang_thai_cho_phep = ['hoan_thanh', 'giao_hang_thanh_cong'];

        $conn->beginTransaction();

        $stmt = $conn->prepare("
            SELECT id, trang_thai
            FROM don_hang
            WHERE id = :id
              AND nguoi_dung_id = :nguoi_dung_id
            FOR UPDATE
        ");
        $stmt->execute([
            ':id' => $id_ht,
            ':nguoi_dung_id' => $nguoi_dung_id,
        ]);

        $don_hang_ht = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$don_hang_ht) {
            throw new RuntimeException(
                'Không tìm thấy đơn hàng hoặc bạn không có quyền yêu cầu hoàn trả đơn này.'
            );
        }

        if (!in_array($don_hang_ht['trang_thai'], $trang_thai_cho_phep, true)) {
            throw new RuntimeException(
                'Đơn hàng hiện không ở trạng thái được phép yêu cầu hoàn trả.'
            );
        }

        $stmt_cap_nhat = $conn->prepare("
            UPDATE don_hang
            SET trang_thai = 'yeu_cau_hoan_tra',
                ly_do_hoan_tra = :ly_do_hoan_tra,
                ngay_yeu_cau_hoan_tra = NOW(),
                phan_hoi_hoan_tra = NULL
            WHERE id = :id
              AND nguoi_dung_id = :nguoi_dung_id
        ");
        $stmt_cap_nhat->execute([
            ':ly_do_hoan_tra' => $ly_do_hoan_tra,
            ':id' => $id_ht,
            ':nguoi_dung_id' => $nguoi_dung_id,
        ]);

        if ($stmt_cap_nhat->rowCount() !== 1) {
            throw new RuntimeException(
                'Không thể gửi yêu cầu hoàn trả. Vui lòng tải lại trang và thử lại.'
            );
        }

        $conn->commit();

        $_SESSION['thong_bao_don_hang'] = [
            'loai' => 'thanh_cong',
            'noi_dung' => 'Đã gửi yêu cầu hoàn trả cho đơn hàng #' . $id_ht
                . '. Quản trị viên sẽ xem xét và phản hồi trong thời gian sớm nhất.',
        ];

        chuyen_ve_don_hang((int) $id_ht);

    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $_SESSION['thong_bao_don_hang'] = [
            'loai' => 'that_bai',
            'noi_dung' => $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Có lỗi xảy ra khi gửi yêu cầu hoàn trả. Vui lòng thử lại.',
        ];

        chuyen_ve_don_hang(
            isset($id_ht) && is_numeric($id_ht) && (int) $id_ht > 0
                ? (int) $id_ht
                : 0
        );
    }
}

/* =========================================================
   4c. KHÁCH HỦY YÊU CẦU HOÀN TRẢ (đơn quay lại "hoàn thành")
========================================================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['hanh_dong'] ?? '') === 'huy_yeu_cau_hoan_tra'
) {
    $id_ht = filter_var($_POST['don_hang_id'] ?? null, FILTER_VALIDATE_INT);

    try {
        csrf_kiem_tra();

        if (!$id_ht || $id_ht <= 0) {
            throw new RuntimeException('Mã đơn hàng không hợp lệ.');
        }

        $conn->beginTransaction();

        $stmt_cap_nhat = $conn->prepare("
            UPDATE don_hang
            SET trang_thai = 'hoan_thanh',
                ly_do_hoan_tra = NULL,
                ngay_yeu_cau_hoan_tra = NULL,
                phan_hoi_hoan_tra = NULL
            WHERE id = :id
              AND nguoi_dung_id = :nguoi_dung_id
              AND trang_thai = 'yeu_cau_hoan_tra'
        ");
        $stmt_cap_nhat->execute([
            ':id' => $id_ht,
            ':nguoi_dung_id' => $nguoi_dung_id,
        ]);

        if ($stmt_cap_nhat->rowCount() !== 1) {
            throw new RuntimeException(
                'Không thể hủy yêu cầu hoàn trả (yêu cầu có thể đã được duyệt).'
            );
        }

        $conn->commit();

        $_SESSION['thong_bao_don_hang'] = [
            'loai' => 'thanh_cong',
            'noi_dung' => 'Đã hủy yêu cầu hoàn trả đơn hàng #' . $id_ht . '.',
        ];

        chuyen_ve_don_hang((int) $id_ht);

    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $_SESSION['thong_bao_don_hang'] = [
            'loai' => 'that_bai',
            'noi_dung' => $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Có lỗi xảy ra khi hủy yêu cầu hoàn trả. Vui lòng thử lại.',
        ];

        chuyen_ve_don_hang(
            isset($id_ht) && is_numeric($id_ht) && (int) $id_ht > 0
                ? (int) $id_ht
                : 0
        );
    }
}

/* =========================================================
   5. LẤY THÔNG BÁO
========================================================= */
$thong_bao_don_hang = $_SESSION['thong_bao_don_hang'] ?? null;
unset($_SESSION['thong_bao_don_hang']);

/* =========================================================
   6. LẤY DANH SÁCH ĐƠN HÀNG CỦA KHÁCH HÀNG
========================================================= */
$stmt = $conn->prepare("
    SELECT *
    FROM don_hang
    WHERE nguoi_dung_id = :nguoi_dung_id
    ORDER BY id DESC
");

$stmt->execute([
    ':nguoi_dung_id' => $nguoi_dung_id,
]);

$danh_sach_don_hang = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   7. LẤY CHI TIẾT ĐƠN HÀNG
========================================================= */
$don_hang_chi_tiet = null;
$chi_tiet_san_pham = [];

$id_don_hang = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if ($id_don_hang && $id_don_hang > 0) {
    $stmt = $conn->prepare("
        SELECT *
        FROM don_hang
        WHERE id = :id
          AND nguoi_dung_id = :nguoi_dung_id
        LIMIT 1
    ");

    $stmt->execute([
        ':id' => $id_don_hang,
        ':nguoi_dung_id' => $nguoi_dung_id,
    ]);

    $don_hang_chi_tiet = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($don_hang_chi_tiet) {
        $stmt = $conn->prepare("
            SELECT
                ctdh.*,
                sp.id AS sp_con_ban,
                COALESCE(NULLIF(ctdh.ten_san_pham, ''), sp.ten_san_pham, 'Sản phẩm đã ngừng bán') AS ten_san_pham
            FROM chi_tiet_don_hang AS ctdh
            LEFT JOIN san_pham AS sp
                ON sp.id = ctdh.san_pham_id
            WHERE ctdh.don_hang_id = :don_hang_id
        ");

        // LỖI CŨ: thiếu execute() nên danh sách sản phẩm luôn rỗng — đã sửa
        $stmt->execute([
            ':don_hang_id' => $id_don_hang,
        ]);

        $chi_tiet_san_pham = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} // đóng if ($id_don_hang ...) — code gốc thiếu ngoặc này khiến trang bị lỗi parse

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<style>
:root{
    --dh-primary:#292929;
    --dh-primary-hover:var(--mau-chinh,#a35d4e);
    --dh-border:var(--mau-vien,#e8e2dc);
    --dh-muted:#8a837c;
    --dh-nen:var(--mau-nen,#f7f3ef);
}
.don-hang-trang,.don-hang-trang *{box-sizing:border-box;}
.don-hang-trang{max-width:1240px;margin:30px auto 60px;padding:0 22px;color:#292929;font-family:inherit;}

/* Breadcrumb */
.dh-breadcrumb{display:flex;align-items:center;flex-wrap:wrap;gap:6px;font-size:13px;color:#888;margin-bottom:18px;}
.dh-breadcrumb a{display:inline-flex;align-items:center;gap:5px;color:#888;text-decoration:none;transition:color .15s;}
.dh-breadcrumb a:hover{color:var(--mau-chinh,#a35d4e);}
.dh-breadcrumb a svg{width:14px;height:14px;}
.dh-breadcrumb .dh-sep{color:#c9c2bb;display:inline-flex;}
.dh-breadcrumb .dh-sep svg{width:13px;height:13px;}
.dh-breadcrumb .dh-current{color:#292929;font-weight:600;}

/* Tiêu đề trang */
.dh-dau-trang{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:18px;margin-bottom:24px;}
.dh-tieu-de{display:flex;align-items:center;gap:11px;margin:0 0 8px;font-size:clamp(26px,4vw,34px);line-height:1.25;font-weight:800;letter-spacing:-.7px;}
.dh-tieu-de svg{width:30px;height:30px;color:var(--mau-chinh,#a35d4e);}
.dh-mo-ta{margin:0;color:var(--dh-muted);font-size:15px;line-height:1.7;max-width:560px;}

/* Nút */
.dh-nut{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:11px 17px;border:1px solid transparent;border-radius:9px;font-size:14px;font-weight:700;text-decoration:none;cursor:pointer;transition:background .2s,transform .2s,color .2s;}
.dh-nut:hover{transform:translateY(-1px);}
.dh-nut svg{width:16px;height:16px;}
.dh-nut-chinh{color:#fff;background:var(--dh-primary);}
.dh-nut-chinh:hover{color:#fff;background:var(--dh-primary-hover);}
.dh-nut-xem{color:#fff;background:var(--mau-chinh,#a35d4e);}
.dh-nut-xem:hover{color:#fff;background:#8b4141;}
.dh-nut-huy{color:#fff;background:#c0392b;}
.dh-nut-huy:hover{background:#a93226;}
.dh-nut-phu{color:#5a4640;background:var(--dh-nen);border-color:var(--dh-border);}
.dh-nut-phu:hover{background:#efe7e1;color:#292929;}
.dh-nut-canhb{color:#fff;background:#d68a2b;}
.dh-nut-canhb:hover{background:#c2781f;}

/* Khung card */
.dh-khung{margin-bottom:24px;padding:26px;background:#fff;border:1px solid var(--dh-border);border-radius:16px;box-shadow:0 10px 28px rgba(41,41,41,.06);}
.dh-khung-dau{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;}
.dh-khung-tieu-de{display:flex;align-items:center;gap:9px;margin:0;font-size:21px;font-weight:800;}
.dh-khung-tieu-de svg{width:20px;height:20px;color:var(--mau-chinh,#a35d4e);}
.dh-so-luong{padding:6px 12px;border-radius:20px;background:var(--dh-nen);color:#7a6f66;font-size:12px;font-weight:700;}

/* Bảng */
.dh-bang-bao{overflow-x:auto;width:100%;}
.dh-bang{width:100%;min-width:690px;border-collapse:separate;border-spacing:0;}
.dh-bang th{padding:14px;background:var(--dh-nen);color:#7a6f66;text-align:left;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:.45px;border-top:1px solid var(--dh-border);border-bottom:1px solid var(--dh-border);}
.dh-bang th:first-child{border-radius:9px 0 0 9px;}
.dh-bang th:last-child{border-radius:0 9px 9px 0;}
.dh-bang td{padding:16px 14px;border-bottom:1px solid #f0ebe6;vertical-align:middle;font-size:14px;}
.dh-bang tbody tr:last-child td{border-bottom:0;}
.dh-bang tbody tr:hover td{background:#fcfaf8;}
.dh-ma-don{color:#292929;font-weight:800;}
.dh-ngay{color:#8a837c;white-space:nowrap;}
.dh-tien{color:#292929;font-weight:800;white-space:nowrap;}

/* Trạng thái badge (class dh-{status} động — giữ nguyên tên) */
.dh-trang-thai{display:inline-flex;align-items:center;gap:7px;padding:7px 12px;border-radius:30px;font-size:12px;font-weight:800;line-height:1.4;white-space:nowrap;}
.dh-trang-thai::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor;}
.dh-cho_xac_nhan{color:#92400e;background:#fef3c7;}
.dh-da_xac_nhan,.dh-dang_lay_hang,.dh-lay_hang_thanh_cong{color:#1d4ed8;background:#dbeafe;}
.dh-dang_giao{color:#6d28d9;background:#ede9fe;}
.dh-giao_hang_thanh_cong,.dh-hoan_thanh{color:#166534;background:#dcfce7;}
.dh-cho_xu_ly_khieu_nai{color:#9a3412;background:#ffedd5;}
.dh-da_huy{color:#991b1b;background:#fee2e2;}
/* Badge trạng thái hoàn trả */
.dh-yeu_cau_hoan_tra{color:#92400e;background:#fef3c7;}
.dh-da_duyet_hoan_tra{color:#1d4ed8;background:#dbeafe;}
.dh-da_hoan_tra{color:#0f766e;background:#ccfbf1;}
.dh-tu_choi_hoan_tra{color:#991b1b;background:#fee2e2;}

/* Khu yêu cầu hoàn trả */
.dh-khu-hoan-tra{padding:22px;margin:20px 0;border:1px solid #f0d9a8;border-radius:13px;background:linear-gradient(135deg,#fffaef,#fff);}
.dh-khu-hoan-tra h3{display:flex;align-items:center;gap:8px;margin:0 0 9px;color:#92400e;font-size:18px;font-weight:800;}
.dh-khu-hoan-tra h3 svg{width:20px;height:20px;}
.dh-khu-hoan-tra p{margin:0 0 16px;color:#8a6a1f;font-size:14px;line-height:1.7;}
.dh-van-ban-hoan-tra{display:block;width:100%;max-width:620px;min-height:88px;padding:12px 14px;margin-bottom:14px;color:#292929;background:#fff;border:1px solid var(--dh-border);border-radius:9px;font:inherit;font-size:14px;resize:vertical;outline:none;}
.dh-van-ban-hoan-tra:focus{border-color:var(--mau-chinh,#a35d4e);box-shadow:0 0 0 3px rgba(163,93,78,.12);}
.dh-chi-tiet-hoan-tra{margin:14px 0 0;padding:14px 16px;border-radius:10px;background:var(--dh-nen);font-size:14px;line-height:1.7;color:#5a4640;overflow-wrap:anywhere;}
.dh-chi-tiet-hoan-tra b{display:block;margin-bottom:5px;color:#292929;}

/* Chip size/màu trong bảng sản phẩm */
.dh-chip-row{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px;}
.dh-chip{display:inline-flex;align-items:center;padding:2px 9px;background:var(--dh-nen);border:1px solid var(--dh-border);border-radius:10px;font-size:12px;color:#7a6f66;}

/* Thông báo flash (class dh-thanh-cong/that-bai/thong-tin động — giữ tên) */
.dh-thong-bao{display:flex;align-items:flex-start;gap:12px;padding:15px 17px;margin-bottom:22px;border:1px solid;border-radius:11px;font-size:14px;line-height:1.7;}
.dh-thong-bao .dh-thong-bao-ico{flex:0 0 22px;display:grid;place-items:center;}
.dh-thong-bao .dh-thong-bao-ico svg{width:20px;height:20px;}
.dh-thanh-cong{color:#166534;background:#f0fdf4;border-color:#bbf7d0;}
.dh-that-bai{color:#991b1b;background:#fef2f2;border-color:#fecaca;}
.dh-thong-tin{color:#1e40af;background:#eff6ff;border-color:#bfdbfe;}

/* Đầu chi tiết */
.dh-chi-tiet-dau{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:16px;padding-bottom:21px;margin-bottom:23px;border-bottom:1px solid #efe9e4;}
.dh-chi-tiet-ma{display:flex;align-items:center;gap:10px;margin:0 0 7px;font-size:23px;font-weight:850;}
.dh-chi-tiet-ma svg{width:24px;height:24px;color:var(--mau-chinh,#a35d4e);}
.dh-chi-tiet-ngay{color:#8a837c;font-size:13px;}

/* Lưới thông tin (tách khỏi .dh-thong-tin để tránh trùng class) */
.dh-thong-tin-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:24px;}
.dh-thong-tin-item{min-width:0;padding:16px 17px;background:var(--dh-nen);border:1px solid var(--dh-border);border-radius:11px;}
.dh-thong-tin-item small{display:flex;align-items:center;gap:6px;margin-bottom:8px;color:#8a837c;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.35px;}
.dh-thong-tin-item small svg{width:14px;height:14px;color:var(--mau-chinh,#a35d4e);}
.dh-thong-tin-item strong{display:block;color:#292929;font-size:14px;line-height:1.6;overflow-wrap:anywhere;font-weight:700;}

/* Phân tiêu đề */
.dh-phan-tieu-de{display:flex;align-items:center;gap:9px;margin:26px 0 16px;font-size:18px;font-weight:800;color:#292929;}
.dh-phan-tieu-de svg{width:18px;height:18px;color:var(--mau-chinh,#a35d4e);}

/* Khu hủy đơn */
.dh-khu-huy{padding:22px;margin:20px 0;border:1px solid #f3d4ce;border-radius:13px;background:linear-gradient(135deg,#fdf6f4,#fff);}
.dh-khu-huy h3{display:flex;align-items:center;gap:8px;margin:0 0 9px;color:#991b1b;font-size:18px;font-weight:800;}
.dh-khu-huy h3 svg{width:20px;height:20px;}
.dh-khu-huy p{margin:0 0 18px;color:#7f4a44;font-size:14px;line-height:1.7;}
.dh-nhan{display:block;margin-bottom:9px;color:#5a4640;font-size:14px;font-weight:700;}
.dh-chon-ly-do{display:block;width:100%;max-width:620px;padding:12px 14px;margin-bottom:16px;color:#292929;background:#fff;border:1px solid var(--dh-border);border-radius:9px;font-size:14px;outline:none;}
.dh-chon-ly-do:focus{border-color:var(--mau-chinh,#a35d4e);box-shadow:0 0 0 3px rgba(163,93,78,.12);}

/* Nhóm nút xác nhận nhận hàng */
.dh-nhom-xac-nhan{display:flex;flex-wrap:wrap;gap:10px;margin-top:4px;}
.dh-nhom-xac-nhan form{margin:0;}

/* Tổng tiền */
.dh-tong-khung{display:flex;justify-content:flex-end;margin-top:20px;}
.dh-tong-tien{min-width:300px;padding:18px 22px;border-radius:12px;background:var(--dh-nen);border:1px solid var(--dh-border);text-align:right;}
.dh-tong-tien small{display:block;margin-bottom:7px;color:#8a837c;font-size:13px;}
.dh-tong-tien strong{color:var(--mau-chinh,#a35d4e);font-size:26px;font-weight:900;}

/* Rỗng / không tìm thấy */
.dh-rong{padding:50px 15px;text-align:center;}
.dh-rong-icon{display:grid;place-items:center;width:80px;height:80px;margin:0 auto 20px;border-radius:50%;background:var(--dh-nen);color:#c9a99a;}
.dh-rong-icon svg{width:38px;height:38px;}
.dh-rong h3{margin:0 0 10px;color:#292929;font-size:21px;}
.dh-rong p{margin:0 auto 22px;color:#8a837c;line-height:1.7;max-width:420px;}

/* Cuối chi tiết */
.dh-cuoi-chi-tiet{display:flex;flex-wrap:wrap;gap:10px;margin-top:24px;padding-top:22px;border-top:1px solid #efe9e4;}

@media (max-width:900px){
    .dh-thong-tin-grid{grid-template-columns:repeat(2,minmax(0,1fr));}
}
@media (max-width:768px){
    .don-hang-trang{margin:22px auto 40px;padding:0 14px;}
    .dh-khung{padding:18px;border-radius:12px;}
    .dh-thong-tin-grid{grid-template-columns:1fr;}
    .dh-dau-trang{align-items:flex-start;}
    .dh-tong-tien{width:100%;min-width:0;}
    .dh-tong-tien strong{font-size:23px;}
}
@media (max-width:480px){
    .dh-tieu-de{font-size:25px;}
    .dh-khung-tieu-de{font-size:19px;}
    .dh-khu-huy{padding:16px;}
    .dh-nut{padding:10px 13px;}
}
/* Nút "Đánh giá" từng sản phẩm trong đơn đã mua hàng xong */
.dh-nut-danh-gia{display:inline-flex;align-items:center;gap:5px;padding:7px 13px;border:1.5px solid var(--mau-chinh,#a35d4e);color:var(--mau-chinh,#a35d4e);border-radius:999px;font-size:12.5px;font-weight:700;text-decoration:none;white-space:nowrap;transition:all .18s;}
.dh-nut-danh-gia:hover{background:var(--mau-chinh,#a35d4e);color:#fff;}
.dh-danh-gia-none{color:#c9c2bb;}
</style>

<main class="don-hang-trang">
<?php
$dh_ico_home = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5 12 3l9 6.5"/><path d="M5 10v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V10"/><path d="M9 21v-6h6v6"/></svg>';
$dh_ico_chev = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>';
$dh_ico_pkg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>';
$dh_ico_list = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 1 0 6 5.3L3 8"/><path d="M12 7v5l4 2"/></svg>';
$dh_ico_info = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>';
$dh_ico_box = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/></svg>';
$dh_ico_arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>';
$dh_ico_check = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
$dh_ico_alert = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
$dh_ico_x = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';
$dh_ico_clock = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>';
$dh_ico_search = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>';
$dh_ico_bag = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>';
$dh_ico_id = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg>';
$dh_ico_user = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
$dh_ico_phone = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>';
$dh_ico_map = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>';
$dh_ico_card = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>';
$dh_ico_status = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>';
$dh_ico_empty = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>';
$dh_ico_hoan_tra = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>';
$dh_ico_money = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>';
?>

    <nav class="dh-breadcrumb" aria-label="breadcrumb">
        <a href="/website_ban_quan_ao/"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5 12 3l9 6.5"/><path d="M5 10v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V10"/><path d="M9 21v-6h6v6"/></svg> Trang chủ</a>
        <span class="dh-sep"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></span>
        <span class="dh-current">Đơn hàng của tôi</span>
    </nav>

    <!-- TIÊU ĐỀ -->
    <div class="dh-dau-trang">
        <div>
            <h1 class="dh-tieu-de"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg> Đơn hàng của tôi</h1>
            <p class="dh-mo-ta">
                Xin chào! Theo dõi đơn hàng và cập nhật tình trạng mua sắm
                của bạn tại FASHION SHOP.
            </p>
        </div>

        <a href="/website_ban_quan_ao/" class="dh-nut dh-nut-chinh">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg> Tiếp tục mua sắm
        </a>
    </div>

    <!-- THÔNG BÁO -->
    <?php if ($thong_bao_don_hang): ?>
        <?php
        $loai_thong_bao = (string) (
            $thong_bao_don_hang['loai'] ?? 'thong-tin'
        );

        $lop_thong_bao = in_array(
            $loai_thong_bao,
            ['thanh_cong', 'that_bai'],
            true
        ) ? (
            $loai_thong_bao === 'thanh_cong'
                ? 'dh-thanh-cong'
                : 'dh-that-bai'
        ) : 'dh-thong-tin';

        $tb_ico = $loai_thong_bao === 'thanh_cong'
            ? $dh_ico_check
            : ($loai_thong_bao === 'that_bai' ? $dh_ico_alert : $dh_ico_info);
        ?>

        <div class="dh-thong-bao <?= don_hang_e($lop_thong_bao) ?>">
            <span class="dh-thong-bao-ico"><?= $tb_ico ?></span>
            <div>
                <?= don_hang_e($thong_bao_don_hang['noi_dung'] ?? '') ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- DANH SÁCH ĐƠN HÀNG -->
    <section class="dh-khung">
        <div class="dh-khung-dau">
            <h2 class="dh-khung-tieu-de"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 1 0 6 5.3L3 8"/><path d="M12 7v5l4 2"/></svg> Lịch sử mua hàng</h2>
            <span class="dh-so-luong">
                <?= count($danh_sach_don_hang) ?> đơn hàng
            </span>
        </div>

        <?php if (empty($danh_sach_don_hang)): ?>
            <div class="dh-rong">
                <div class="dh-rong-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg></div>
                <h3>Bạn chưa có đơn hàng nào</h3>
                <p>
                    Các đơn hàng bạn đặt sẽ xuất hiện tại đây.
                    Hãy khám phá các sản phẩm mới của chúng tôi nhé!
                </p>
                <a href="/website_ban_quan_ao/" class="dh-nut dh-nut-chinh">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg> Khám phá sản phẩm
                </a>
            </div>
        <?php else: ?>
            <div class="dh-bang-bao">
                <table class="dh-bang">
                    <thead>
                        <tr>
                            <th>Mã đơn hàng</th>
                            <th>Ngày đặt</th>
                            <th>Tổng tiền</th>
                            <th>Trạng thái</th>
                            <th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($danh_sach_don_hang as $don): ?>
                        <?php
                        $trang_thai = (string) ($don['trang_thai'] ?? '');
                        $ten_trang_thai_hien_tai =
                            $ten_trang_thai[$trang_thai] ?? $trang_thai;
                        $lop_trang_thai = 'dh-' . $trang_thai;
                        ?>
                        <tr>
                            <td>
                                <span class="dh-ma-don">
                                    #<?= (int) $don['id'] ?>
                                </span>
                            </td>
                            <td class="dh-ngay">
                                <?= don_hang_e(don_hang_ngay(
                                    $don['ngay_dat']
                                    ?? $don['created_at']
                                    ?? ''
                                )) ?>
                            </td>
                            <td>
                                <span class="dh-tien">
                                    <?= don_hang_tien($don['tong_tien'] ?? 0) ?>
                                </span>
                            </td>
                            <td>
                                <span class="dh-trang-thai <?= don_hang_e($lop_trang_thai) ?>">
                                    <?= don_hang_e($ten_trang_thai_hien_tai) ?>
                                </span>
                            </td>
                            <td>
                                <a
                                    href="don_hang.php?id=<?= (int) $don['id'] ?>"
                                    class="dh-nut dh-nut-xem"
                                >
                                    Chi tiết <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- CHI TIẾT ĐƠN HÀNG -->
    <?php if ($don_hang_chi_tiet): ?>
        <?php
        $ma_trang_thai = (string) (
            $don_hang_chi_tiet['trang_thai'] ?? ''
        );

        $ten_trang_thai_chi_tiet =
            $ten_trang_thai[$ma_trang_thai] ?? $ma_trang_thai;

        $lop_trang_thai_chi_tiet = 'dh-' . $ma_trang_thai;
        ?>

        <section class="dh-khung">
            <div class="dh-chi-tiet-dau">
                <div>
                    <h2 class="dh-chi-tiet-ma">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg> Đơn hàng #<?= (int) $don_hang_chi_tiet['id'] ?>
                    </h2>
                    <div class="dh-chi-tiet-ngay">
                        Ngày đặt:
                        <?= don_hang_e(don_hang_ngay(
                            $don_hang_chi_tiet['ngay_dat']
                            ?? $don_hang_chi_tiet['created_at']
                            ?? ''
                        )) ?>
                    </div>
                </div>

                <span class="dh-trang-thai <?= don_hang_e($lop_trang_thai_chi_tiet) ?>">
                    <?= don_hang_e($ten_trang_thai_chi_tiet) ?>
                </span>
            </div>

            <!-- THÔNG TIN ĐƠN HÀNG -->
            <h3 class="dh-phan-tieu-de"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg> Thông tin đơn hàng</h3>

            <div class="dh-thong-tin-grid">
                <div class="dh-thong-tin-item">
                    <small><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg> Mã đơn hàng</small>
                    <strong>
                        #<?= (int) $don_hang_chi_tiet['id'] ?>
                    </strong>
                </div>

                <div class="dh-thong-tin-item">
                    <small><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg> Người nhận</small>
                    <strong>
                        <?= don_hang_e(
                            $don_hang_chi_tiet['ten_nguoi_nhan'] ?? $don_hang_chi_tiet['ho_ten_nhan'] ?? 'Chưa cập nhật'
                        ) ?>
                    </strong>
                </div>

                <div class="dh-thong-tin-item">
                    <small><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg> Số điện thoại</small>
                    <strong>
                        <?= don_hang_e(
                            $don_hang_chi_tiet['so_dien_thoai'] ?? 'Chưa cập nhật'
                        ) ?>
                    </strong>
                </div>

                <div class="dh-thong-tin-item">
                    <small><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg> Địa chỉ giao hàng</small>
                    <strong>
                        <?= don_hang_e(
                            $don_hang_chi_tiet['dia_chi'] ?? 'Chưa cập nhật'
                        ) ?>
                    </strong>
                </div>

                <div class="dh-thong-tin-item">
                    <small><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg> Phương thức thanh toán</small>
                    <strong>
                        <?= don_hang_e(
                            $don_hang_chi_tiet['phuong_thuc_thanh_toan']
                            ?? 'Chưa cập nhật'
                        ) ?>
                    </strong>
                </div>

                <div class="dh-thong-tin-item">
                    <small><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg> Trạng thái hiện tại</small>
                    <strong>
                        <?= don_hang_e($ten_trang_thai_chi_tiet) ?>
                    </strong>
                </div>
            </div>

            <!-- HỦY ĐƠN HÀNG / NHẮC TRẠNG THÁI -->
            <?php if ($ma_trang_thai === 'cho_xac_nhan'): ?>
                <div class="dh-khu-huy">
                    <h3><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg> Hủy đơn hàng</h3>
                    <p>
                        Đơn hàng đang chờ xác nhận. Nếu không muốn tiếp tục
                        mua hàng, bạn có thể chọn lý do và hủy đơn tại đây.
                    </p>

                    <form
                        method="POST"
                        action="don_hang.php?id=<?= (int) $don_hang_chi_tiet['id'] ?>"
                        onsubmit="return confirm('Bạn có chắc chắn muốn hủy đơn hàng này không?');"
                    >
                        <input
                            type="hidden"
                            name="csrf"
                            value="<?= don_hang_e(csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="hanh_dong"
                            value="huy_don_hang"
                        >

                        <input
                            type="hidden"
                            name="don_hang_id"
                            value="<?= (int) $don_hang_chi_tiet['id'] ?>"
                        >

                        <label class="dh-nhan" for="ly_do_huy">
                            Lý do hủy đơn hàng
                        </label>

                        <select
                            class="dh-chon-ly-do"
                            name="ly_do_huy"
                            id="ly_do_huy"
                            required
                        >
                            <option value="">-- Vui lòng chọn lý do --</option>
                            <?php foreach ($ly_do_huy_hop_le as $ma => $ly_do): ?>
                                <option value="<?= don_hang_e($ma) ?>">
                                    <?= don_hang_e($ly_do) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="dh-nut dh-nut-huy">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg> Hủy đơn hàng
                        </button>
                    </form>
                </div>

            <?php elseif ($ma_trang_thai === 'da_xac_nhan'): ?>
                <div class="dh-thong-bao dh-thong-tin">
                    <span class="dh-thong-bao-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></span>
                    <div>
                        <strong>Đơn hàng đã được xác nhận.</strong><br>
                        Bạn không thể tự hủy đơn hàng này trên website.
                    </div>
                </div>

            <?php elseif ($ma_trang_thai === 'da_huy'): ?>
                <div class="dh-thong-bao dh-that-bai">
                    <span class="dh-thong-bao-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>
                    <div>
                        <strong>Đơn hàng đã được hủy.</strong><br>
                        Lý do:
                        <?= don_hang_e(
                            $don_hang_chi_tiet['ly_do_huy'] ?? 'Không có thông tin'
                        ) ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- XÁC NHẬN ĐÃ NHẬN HÀNG -->
            <?php if ($ma_trang_thai === 'giao_hang_thanh_cong'): ?>
                <div class="dh-thong-bao dh-thong-tin">
                    <span class="dh-thong-bao-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></span>
                    <div>
                        Đơn hàng đã được cập nhật là giao hàng thành công.
                        Vui lòng xác nhận nếu bạn đã nhận được hàng.
                    </div>
                </div>

                <div class="dh-nhom-xac-nhan">
                    <form
                        method="POST"
                        action="xac_nhan_nhan_hang.php"
                        onsubmit="return confirm('Bạn xác nhận đã nhận được hàng?');"
                    >
                        <input
                            type="hidden"
                            name="csrf"
                            value="<?= don_hang_e(csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="don_hang_id"
                            value="<?= (int) $don_hang_chi_tiet['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="hanh_dong"
                            value="xac_nhan"
                        >

                        <button type="submit" class="dh-nut dh-nut-chinh">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> Xác nhận đã nhận hàng
                        </button>
                    </form>

                    <form
                        method="POST"
                        action="xac_nhan_nhan_hang.php"
                        onsubmit="return confirm('Bạn xác nhận chưa nhận được hàng?');"
                    >
                        <input
                            type="hidden"
                            name="csrf"
                            value="<?= don_hang_e(csrf_token()) ?>"
                        >

                        <input
                            type="hidden"
                            name="don_hang_id"
                            value="<?= (int) $don_hang_chi_tiet['id'] ?>"
                        >

                        <input
                            type="hidden"
                            name="hanh_dong"
                            value="chua_nhan"
                        >

                        <button type="submit" class="dh-nut dh-nut-canhb">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg> Chưa nhận được hàng
                        </button>
                    </form>
                </div>

                <!-- Gửi yêu cầu hoàn trả ngay ở trạng thái giao thành công -->
                <details class="dh-khu-hoan-tra" style="margin-top:18px">
                    <summary style="cursor:pointer;font-weight:800;color:#92400e;font-size:15px;list-style:none;display:flex;align-items:center;gap:8px;">
                        <?= $dh_ico_hoan_tra ?> Sản phẩm có vấn đề? Gửi yêu cầu hoàn trả
                    </summary>
                    <form
                        method="POST"
                        action="don_hang.php?id=<?= (int) $don_hang_chi_tiet['id'] ?>"
                        style="margin-top:16px"
                        onsubmit="return confirm('Gửi yêu cầu hoàn trả đơn hàng này?');"
                    >
                        <input type="hidden" name="csrf" value="<?= don_hang_e(csrf_token()) ?>">
                        <input type="hidden" name="hanh_dong" value="yeu_cau_hoan_tra">
                        <input type="hidden" name="don_hang_id" value="<?= (int) $don_hang_chi_tiet['id'] ?>">

                        <label class="dh-nhan" for="ly_do_hoan_tra_gc">Lý do hoàn trả</label>
                        <select class="dh-chon-ly-do" name="ly_do_hoan_tra" id="ly_do_hoan_tra_gc" required>
                            <option value="">-- Vui lòng chọn lý do --</option>
                            <?php foreach ($ly_do_hoan_tra_hop_le as $ma => $ly_do): ?>
                                <option value="<?= don_hang_e($ma) ?>"><?= don_hang_e($ly_do) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label class="dh-nhan" for="chi_tiet_hoan_tra_gc">Mô tả thêm (không bắt buộc)</label>
                        <textarea
                            class="dh-van-ban-hoan-tra"
                            name="chi_tiet_hoan_tra"
                            id="chi_tiet_hoan_tra_gc"
                            maxlength="400"
                            placeholder="Mô tả cụ thể vấn đề của sản phẩm..."
                        ></textarea>

                        <button type="submit" class="dh-nut dh-nut-canhb">
                            <?= $dh_ico_hoan_tra ?> Gửi yêu cầu hoàn trả
                        </button>
                    </form>
                </details>

            <?php elseif ($ma_trang_thai === 'cho_xu_ly_khieu_nai'): ?>
                <div class="dh-thong-bao dh-thong-tin">
                    <span class="dh-thong-bao-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></span>
                    <div>
                        Yêu cầu của bạn đang chờ quản trị viên xử lý.
                    </div>
                </div>

            <?php elseif ($ma_trang_thai === 'hoan_thanh'): ?>
                <div class="dh-thong-bao dh-thanh-cong">
                    <span class="dh-thong-bao-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
                    <div>
                        <strong>Đơn hàng đã hoàn thành.</strong><br>
                        Cảm ơn bạn đã mua sắm tại FASHION SHOP!
                    </div>
                </div>

                <!-- ===== YÊU CẦU HOÀN TRẢ ĐƠN HÀNG ===== -->
                <div class="dh-khu-hoan-tra">
                    <h3><?= $dh_ico_hoan_tra ?> Yêu cầu hoàn trả đơn hàng</h3>
                    <p>
                        Sản phẩm có vấn đề hoặc bạn muốn trả hàng? Bạn có thể gửi yêu cầu
                        hoàn trả trong vòng <strong>7 ngày</strong> kể từ khi nhận hàng.
                        Quản trị viên sẽ xem xét và phản hồi tại trang này.
                    </p>

                    <form
                        method="POST"
                        action="don_hang.php?id=<?= (int) $don_hang_chi_tiet['id'] ?>"
                        onsubmit="return confirm('Gửi yêu cầu hoàn trả đơn hàng này?');"
                    >
                        <input type="hidden" name="csrf" value="<?= don_hang_e(csrf_token()) ?>">
                        <input type="hidden" name="hanh_dong" value="yeu_cau_hoan_tra">
                        <input type="hidden" name="don_hang_id" value="<?= (int) $don_hang_chi_tiet['id'] ?>">

                        <label class="dh-nhan" for="ly_do_hoan_tra">Lý do hoàn trả</label>
                        <select class="dh-chon-ly-do" name="ly_do_hoan_tra" id="ly_do_hoan_tra" required>
                            <option value="">-- Vui lòng chọn lý do --</option>
                            <?php foreach ($ly_do_hoan_tra_hop_le as $ma => $ly_do): ?>
                                <option value="<?= don_hang_e($ma) ?>"><?= don_hang_e($ly_do) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label class="dh-nhan" for="chi_tiet_hoan_tra">Mô tả thêm (không bắt buộc)</label>
                        <textarea
                            class="dh-van-ban-hoan-tra"
                            name="chi_tiet_hoan_tra"
                            id="chi_tiet_hoan_tra"
                            maxlength="400"
                            placeholder="Ví dụ: áo size L hơi rộng, muốn đổi sang size M..."
                        ></textarea>

                        <button type="submit" class="dh-nut dh-nut-canhb">
                            <?= $dh_ico_hoan_tra ?> Gửi yêu cầu hoàn trả
                        </button>
                    </form>
                </div>

            <?php elseif ($ma_trang_thai === 'yeu_cau_hoan_tra'): ?>
                <!-- ===== ĐANG CHỜ ADMIN DUYỆT HOÀN TRẢ ===== -->
                <div class="dh-khu-hoan-tra">
                    <h3><?= $dh_ico_hoan_tra ?> Yêu cầu hoàn trả đang chờ xử lý</h3>
                    <p>
                        Yêu cầu của bạn đã được gửi đến FASHION SHOP.
                        Quản trị viên sẽ xem xét và phản hồi trong thời gian sớm nhất.
                    </p>

                    <?php if (!empty($don_hang_chi_tiet['ngay_yeu_cau_hoan_tra'])): ?>
                        <div class="dh-chi-tiet-hoan-tra">
                            <b>Thời điểm gửi yêu cầu</b>
                            <?= don_hang_e(don_hang_ngay($don_hang_chi_tiet['ngay_yeu_cau_hoan_tra'])) ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($don_hang_chi_tiet['ly_do_hoan_tra'])): ?>
                        <div class="dh-chi-tiet-hoan-tra">
                            <b>Lý do bạn đã chọn</b>
                            <?= don_hang_e($don_hang_chi_tiet['ly_do_hoan_tra']) ?>
                        </div>
                    <?php endif; ?>

                    <form
                        method="POST"
                        action="don_hang.php?id=<?= (int) $don_hang_chi_tiet['id'] ?>"
                        style="margin-top:16px"
                        onsubmit="return confirm('Hủy yêu cầu hoàn trả này?');"
                    >
                        <input type="hidden" name="csrf" value="<?= don_hang_e(csrf_token()) ?>">
                        <input type="hidden" name="hanh_dong" value="huy_yeu_cau_hoan_tra">
                        <input type="hidden" name="don_hang_id" value="<?= (int) $don_hang_chi_tiet['id'] ?>">

                        <button type="submit" class="dh-nut dh-nut-phu">
                            <?= $dh_ico_x ?> Hủy yêu cầu hoàn trả
                        </button>
                    </form>
                </div>

            <?php elseif ($ma_trang_thai === 'da_duyet_hoan_tra'): ?>
                <!-- ===== ADMIN ĐÃ DUYỆT, CHỜ NHẬN LẠI HÀNG ===== -->
                <div class="dh-thong-bao dh-thong-tin">
                    <span class="dh-thong-bao-ico"><?= $dh_ico_hoan_tra ?></span>
                    <div>
                        <strong>Yêu cầu hoàn trả đã được duyệt.</strong><br>
                        Nhân viên sẽ liên hệ với bạn để thu hồi sản phẩm. Sau khi nhận lại hàng
                        và kiểm tra, tiền sẽ được hoàn theo phương thức thanh toán của đơn hàng.
                    </div>
                </div>

                <?php if (!empty($don_hang_chi_tiet['phan_hoi_hoan_tra'])): ?>
                    <div class="dh-chi-tiet-hoan-tra">
                        <b>Phản hồi từ cửa hàng</b>
                        <?= don_hang_e($don_hang_chi_tiet['phan_hoi_hoan_tra']) ?>
                    </div>
                <?php endif; ?>

            <?php elseif ($ma_trang_thai === 'da_hoan_tra'): ?>
                <!-- ===== HOÀN TẤT HOÀN TRẢ ===== -->
                <div class="dh-thong-bao dh-thanh-cong">
                    <span class="dh-thong-bao-ico"><?= $dh_ico_money ?></span>
                    <div>
                        <strong>Đơn hàng đã được hoàn trả.</strong><br>
                        Sản phẩm đã được thu hồi và tiền sẽ được hoàn về cho bạn
                        theo phương thức thanh toán của đơn hàng. Cảm ơn bạn đã sử dụng dịch vụ!
                    </div>
                </div>

            <?php elseif ($ma_trang_thai === 'tu_choi_hoan_tra'): ?>
                <!-- ===== YÊU CẦU BỊ TỪ CHỐI ===== -->
                <div class="dh-thong-bao dh-that-bai">
                    <span class="dh-thong-bao-ico"><?= $dh_ico_x ?></span>
                    <div>
                        <strong>Rất tiếc, yêu cầu hoàn trả đã bị từ chối.</strong><br>
                        <?php if (!empty($don_hang_chi_tiet['phan_hoi_hoan_tra'])): ?>
                            Lý do từ cửa hàng: <?= don_hang_e($don_hang_chi_tiet['phan_hoi_hoan_tra']) ?><br>
                        <?php endif; ?>
                        Nếu bạn có thắc mắc, vui lòng liên hệ hotline hoặc
                        <a href="<?= don_hang_e($duong_dan_goc ?? '/website_ban_quan_ao') ?>/lien_he.php">trang liên hệ</a>.
                    </div>
                </div>
            <?php endif; ?>

            <!-- SẢN PHẨM TRONG ĐƠN HÀNG -->
            <h3 class="dh-phan-tieu-de"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/></svg> Sản phẩm trong đơn hàng</h3>

            <?php if (empty($chi_tiet_san_pham)): ?>
                <div class="dh-thong-bao dh-thong-tin">
                    <span class="dh-thong-bao-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></span>
                    <div>
                        Không có thông tin sản phẩm trong đơn hàng này.
                    </div>
                </div>
            <?php else: ?>
                <div class="dh-bang-bao">
                    <table class="dh-bang">
                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th>Đơn giá</th>
                                <th>Số lượng</th>
                                <th>Thành tiền</th>
                                <th>Đánh giá</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($chi_tiet_san_pham as $sp): ?>
                            <?php
                            $don_gia = (float) ($sp['don_gia'] ?? 0);
                            $so_luong = (int) ($sp['so_luong'] ?? 0);
                            $thanh_tien = $don_gia * $so_luong;

                            $ten_san_pham = $sp['ten_san_pham']
                                ?? 'Sản phẩm đã ngừng kinh doanh';
                            ?>

                            <tr>
                                <td>
                                    <strong>
                                        <?= don_hang_e($ten_san_pham) ?>
                                    </strong>
                                    <?php if (!empty($sp['ten_kich_thuoc']) || !empty($sp['ten_mau_sac'])): ?>
                                        <div class="dh-chip-row">
                                            <?php if (!empty($sp['ten_kich_thuoc'])): ?>
                                                <span class="dh-chip">Size: <?= don_hang_e($sp['ten_kich_thuoc']) ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($sp['ten_mau_sac'])): ?>
                                                <span class="dh-chip">Màu: <?= don_hang_e($sp['ten_mau_sac']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td><?= don_hang_tien($don_gia) ?></td>
                                <td><?= $so_luong ?></td>
                                <td>
                                    <strong>
                                        <?= don_hang_tien($thanh_tien) ?>
                                    </strong>
                                </td>
                                <td>
                                    <?php
                                    // Nút "Đánh giá" từng sản phẩm: chỉ hiện với đơn
                                    // đã mua hàng xong (Giao thành công / Hoàn thành)
                                    // và sản phẩm vẫn còn tồn tại. Mua 2 sản phẩm khác
                                    // nhau thì mỗi sản phẩm có nút đánh giá riêng.
                                    $du_kien_dg = in_array($ma_trang_thai, trang_thai_mua_xong(), true)
                                        && !empty($sp['sp_con_ban']);
                                    ?>
                                    <?php if ($du_kien_dg): ?>
                                        <a class="dh-nut-danh-gia"
                                           href="<?= don_hang_e($duong_dan_goc ?? '/website_ban_quan_ao') ?>/chi_tiet.php?id=<?= (int) $sp['san_pham_id'] ?>#danh-gia"
                                           title="Viết đánh giá cho sản phẩm này">★ Đánh giá</a>
                                    <?php else: ?>
                                        <span class="dh-danh-gia-none">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <!-- TỔNG TIỀN -->
            <div class="dh-tong-khung">
                <div class="dh-tong-tien">
                    <small>Tổng thanh toán</small>
                    <strong>
                        <?= don_hang_tien(
                            $don_hang_chi_tiet['tong_tien'] ?? 0
                        ) ?>
                    </strong>
                </div>
            </div>

            <!-- NÚT ĐIỀU HƯỚNG -->
            <div class="dh-cuoi-chi-tiet">
                <a href="don_hang.php" class="dh-nut dh-nut-phu">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg> Quay lại danh sách
                </a>

                <a href="/website_ban_quan_ao/" class="dh-nut dh-nut-chinh">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg> Tiếp tục mua sắm
                </a>
            </div>
        </section>

    <?php elseif ($id_don_hang): ?>
        <section class="dh-khung">
            <div class="dh-rong">
                <div class="dh-rong-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></div>
                <h3>Không tìm thấy đơn hàng</h3>
                <p>
                    Đơn hàng không tồn tại hoặc bạn không có quyền xem đơn hàng này.
                </p>
                <a href="don_hang.php" class="dh-nut dh-nut-chinh">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg> Quay lại danh sách đơn hàng
                </a>
            </div>
        </section>
    <?php endif; ?>

</main>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>