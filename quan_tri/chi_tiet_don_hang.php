
<?php
require_once __DIR__ . '/../cau_hinh/ket_noi.php';
require_once __DIR__ . '/../cau_hinh/admin_bao_ve.php';
yeu_cau_admin();

$tieu_de = 'Chi tiết đơn hàng';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    http_response_code(400);
    exit('Mã đơn hàng không hợp lệ.');
}   

/* =========================================================
   1. LẤY THÔNG TIN ĐƠN HÀNG VÀ KHÁCH HÀNG
========================================================= */
$stmt = $conn->prepare(
    'SELECT d.*, u.email
     FROM don_hang d
     LEFT JOIN nguoi_dung u ON u.id = d.nguoi_dung_id
     WHERE d.id = ?'
);
$stmt->execute([$id]);
$don = $stmt->fetch();

if (!$don) {
    http_response_code(404);
    exit('Không tìm thấy đơn hàng.');
}

/* =========================================================
   2. LẤY DANH SÁCH SẢN PHẨM
========================================================= */
 $stmt = $conn->prepare(
    'SELECT c.*,
            COALESCE(NULLIF(c.ten_san_pham, \'\'), s.ten_san_pham, \'Sản phẩm đã ngừng bán\') AS ten_san_pham
     FROM chi_tiet_don_hang c
     LEFT JOIN san_pham s ON s.id = c.san_pham_id
     WHERE c.don_hang_id = ?'
);
$stmt->execute([$id]);
$items = $stmt->fetchAll();

/* =========================================================
   3. ÁNH XẠ TRẠNG THÁI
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

$trang_thai = (string) ($don['trang_thai'] ?? '');

$trang_thai_hien_thi = $ten_trang_thai[$trang_thai]
    ?? ($trang_thai !== '' ? $trang_thai : 'Chưa xác định');

$lop_trang_thai = [
    'cho_xac_nhan'         => 'status-pending',
    'da_xac_nhan'          => 'status-confirmed',
    'dang_lay_hang'        => 'status-processing',
    'lay_hang_thanh_cong'  => 'status-processing',
    'dang_giao'            => 'status-shipping',
    'giao_hang_thanh_cong' => 'status-delivered',
    'cho_xu_ly_khieu_nai'  => 'status-warning',
    'hoan_thanh'           => 'status-completed',
    'da_huy'               => 'status-cancelled',
    /* ===== HOÀN TRẢ ĐƠN HÀNG ===== */
    'yeu_cau_hoan_tra'     => 'status-pending',
    'da_duyet_hoan_tra'    => 'status-confirmed',
    'da_hoan_tra'          => 'status-returned',
    'tu_choi_hoan_tra'     => 'status-cancelled',
];

$icon_trang_thai = [
    'cho_xac_nhan'         => 'fa-clock',
    'da_xac_nhan'          => 'fa-circle-check',
    'dang_lay_hang'        => 'fa-box',
    'lay_hang_thanh_cong'  => 'fa-box-open',
    'dang_giao'            => 'fa-truck-fast',
    'giao_hang_thanh_cong' => 'fa-house-circle-check',
    'cho_xu_ly_khieu_nai'  => 'fa-triangle-exclamation',
    'hoan_thanh'           => 'fa-circle-check',
    'da_huy'               => 'fa-circle-xmark',
    /* ===== HOÀN TRẢ ĐƠN HÀNG ===== */
    'yeu_cau_hoan_tra'     => 'fa-rotate-left',
    'da_duyet_hoan_tra'    => 'fa-clipboard-check',
    'da_hoan_tra'          => 'fa-rotate-right',
    'tu_choi_hoan_tra'     => 'fa-ban',
];

$lop_trang_thai_hien_tai =
    $lop_trang_thai[$trang_thai] ?? 'status-unknown';

$icon_trang_thai_hien_tai =
    $icon_trang_thai[$trang_thai] ?? 'fa-circle-info';

$tong_tien = (float) ($don['tong_tien'] ?? 0);

$tong_so_luong = 0;
foreach ($items as $it) {
    $tong_so_luong += (int) ($it['so_luong'] ?? 0);
}

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<!-- Font Awesome: dùng biểu tượng cho giao diện quản trị -->
<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
>

<style>
/* =========================================================
   GIAO DIỆN CHI TIẾT ĐƠN HÀNG
========================================================= */
.order-detail-page,
.order-detail-page * {
    box-sizing: border-box;
}

.order-detail-page {
    --od-primary: #4f46e5;
    --od-primary-dark: #4338ca;
    --od-text: #172033;
    --od-muted: #64748b;
    --od-border: #e8edf4;
    --od-bg: #f5f7fb;

    width: 100%;
    max-width: 1440px;
    margin: 0 auto;
    padding: 30px 28px 50px;
    color: var(--od-text);
    font-family: inherit;
}

.order-detail-page a {
    text-decoration: none;
}

.od-page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
    margin-bottom: 28px;
}

.od-heading {
    display: flex;
    align-items: flex-start;
    gap: 15px;
}

.od-heading-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 54px;
    height: 54px;
    color: #fff;
    background: linear-gradient(135deg, #6366f1, #4338ca);
    border-radius: 16px;
    font-size: 22px;
    box-shadow: 0 8px 18px rgba(79, 70, 229, .2);
}

.od-title {
    margin: 0 0 7px;
    font-size: clamp(25px, 3vw, 32px);
    font-weight: 850;
    letter-spacing: -.8px;
    line-height: 1.3;
}

.od-subtitle {
    margin: 0;
    color: var(--od-muted);
    font-size: 14px;
    line-height: 1.7;
}

.od-header-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.od-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 43px;
    padding: 11px 16px;
    border: 1px solid transparent;
    border-radius: 10px;
    font: inherit;
    font-size: 13px;
    font-weight: 750;
    cursor: pointer;
    transition: background .2s, border-color .2s, transform .2s;
}

.od-btn:hover {
    transform: translateY(-1px);
}

.od-btn-back {
    color: #334155;
    background: #fff;
    border-color: #e2e8f0;
}

.od-btn-back:hover {
    color: var(--od-primary);
    border-color: #c7d2fe;
    background: #f8faff;
}

.od-btn-primary {
    color: #fff;
    background: var(--od-primary);
}

.od-btn-primary:hover {
    color: #fff;
    background: var(--od-primary-dark);
}

.od-status-banner {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 19px 22px;
    margin-bottom: 24px;
    border: 1px solid;
    border-radius: 15px;
}

.od-status-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 46px;
    height: 46px;
    border-radius: 13px;
    font-size: 19px;
}

.od-status-text {
    min-width: 0;
    flex: 1;
}

.od-status-label {
    display: block;
    margin-bottom: 4px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .8px;
    text-transform: uppercase;
    opacity: .75;
}

.od-status-text strong {
    display: block;
    font-size: 17px;
    font-weight: 850;
}

.od-status-text p {
    margin: 5px 0 0;
    font-size: 13px;
    line-height: 1.6;
}

.status-pending {
    color: #92400e;
    background: #fffbeb;
    border-color: #fde68a;
}

.status-confirmed {
    color: #1d4ed8;
    background: #eff6ff;
    border-color: #bfdbfe;
}

.status-processing {
    color: #4338ca;
    background: #eef2ff;
    border-color: #c7d2fe;
}

.status-shipping {
    color: #6d28d9;
    background: #f5f3ff;
    border-color: #ddd6fe;
}

.status-delivered,
.status-completed {
    color: #166534;
    background: #f0fdf4;
    border-color: #bbf7d0;
}

.status-warning {
    color: #9a3412;
    background: #fff7ed;
    border-color: #fed7aa;
}

.status-cancelled {
    color: #991b1b;
    background: #fef2f2;
    border-color: #fecaca;
}

.status-unknown {
    color: #475569;
    background: #f8fafc;
    border-color: #e2e8f0;
}

/* Trạng thái hoàn trả xong (teal) */
.status-returned {
    color: #0f766e;
    background: #f0fdfa;
    border-color: #99f6e4;
}

.od-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(280px, .85fr);
    gap: 24px;
    align-items: start;
}

.od-main-column,
.od-side-column {
    display: grid;
    gap: 24px;
    min-width: 0;
}

.od-card {
    min-width: 0;
    padding: 24px;
    background: #fff;
    border: 1px solid var(--od-border);
    border-radius: 17px;
    box-shadow: 0 5px 20px rgba(15, 23, 42, .035);
}

.od-card-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    padding-bottom: 19px;
    margin-bottom: 21px;
    border-bottom: 1px solid #edf1f6;
}

.od-card-heading-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 40px;
    height: 40px;
    color: var(--od-primary);
    background: #eef2ff;
    border-radius: 12px;
    font-size: 16px;
}

.od-card-heading h2 {
    margin: 0 0 4px;
    font-size: 17px;
    font-weight: 850;
}

.od-card-heading p {
    margin: 0;
    color: var(--od-muted);
    font-size: 12px;
    line-height: 1.6;
}

.od-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px 18px;
}

.od-info-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    min-width: 0;
}

.od-info-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 37px;
    height: 37px;
    color: #64748b;
    background: #f1f5f9;
    border-radius: 11px;
    font-size: 14px;
}

.od-info-content {
    min-width: 0;
    flex: 1;
    padding-top: 1px;
}

.od-map-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 8px;
    padding: 7px 13px;
    border: 1px solid #c9d4f2;
    border-radius: 9px;
    background: #f0f4ff;
    color: #3b5bd0;
    font-size: 12.5px;
    font-weight: 700;
    text-decoration: none;
    transition: 0.2s;
}

.od-map-btn:hover {
    background: #e3eaff;
    border-color: #8aa2e0;
}

.od-info-content small {
    display: block;
    margin-bottom: 6px;
    color: var(--od-muted);
    font-size: 11px;
    font-weight: 750;
    letter-spacing: .35px;
    text-transform: uppercase;
}

.od-info-content strong {
    display: block;
    color: #1e293b;
    font-size: 13px;
    font-weight: 750;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.od-info-content .od-value-muted {
    color: #94a3b8;
    font-weight: 500;
}

.od-email {
    color: var(--od-primary) !important;
    overflow-wrap: anywhere;
}

.od-table-wrap {
    width: 100%;
    overflow-x: auto;
}

.od-table {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
}

.od-table th {
    padding: 13px 12px;
    color: #64748b;
    background: #f8fafc;
    border-top: 1px solid #edf1f6;
    border-bottom: 1px solid #edf1f6;
    font-size: 10px;
    font-weight: 850;
    letter-spacing: .6px;
    text-transform: uppercase;
    white-space: nowrap;
}

.od-table th:first-child {
    border-radius: 9px 0 0 9px;
}

.od-table th:last-child {
    border-radius: 0 9px 9px 0;
}

.od-table td {
    padding: 17px 12px;
    border-bottom: 1px solid #f0f3f7;
    color: #334155;
    font-size: 13px;
    vertical-align: middle;
}

.od-table tbody tr:last-child td {
    border-bottom: none;
}

.od-table tbody tr:hover td {
    background: #fcfdff;
}

.od-product-name {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 170px;
}

.od-product-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 39px;
    height: 39px;
    color: #64748b;
    background: #f1f5f9;
    border-radius: 10px;
    font-size: 15px;
}

.od-product-name strong {
    display: block;
    max-width: 260px;
    color: #1e293b;
    font-size: 13px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.od-price {
    white-space: nowrap;
    font-weight: 700;
}

.od-quantity {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 33px;
    padding: 6px 9px;
    color: #475569;
    background: #f1f5f9;
    border-radius: 8px;
    font-weight: 800;
}

.od-line-total {
    color: #111827 !important;
    font-weight: 850;
    white-space: nowrap;
}

.od-empty {
    padding: 32px 15px !important;
    text-align: center;
    color: #94a3b8 !important;
}

.od-empty i {
    display: block;
    margin-bottom: 12px;
    font-size: 26px;
}

.od-summary {
    position: sticky;
    top: 20px;
}

.od-summary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 12px 0;
    color: #64748b;
    font-size: 13px;
}

.od-summary-row strong {
    color: #334155;
    font-weight: 800;
    text-align: right;
}

.od-summary-divider {
    height: 1px;
    margin: 8px 0;
    background: #edf1f6;
}

.od-total-box {
    padding: 19px;
    margin-top: 17px;
    background: linear-gradient(135deg, #eef2ff, #f5f3ff);
    border: 1px solid #e0e7ff;
    border-radius: 13px;
}

.od-total-label {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 9px;
    color: #4f46e5;
    font-size: 12px;
    font-weight: 800;
}

.od-total-amount {
    display: block;
    color: #312e81;
    font-size: clamp(23px, 2.2vw, 29px);
    font-weight: 900;
    line-height: 1.4;
    overflow-wrap: anywhere;
}

.od-total-note {
    margin: 8px 0 0;
    color: #6366a3;
    font-size: 11px;
    line-height: 1.6;
}

.od-alert {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 18px;
    border: 1px solid;
    border-radius: 14px;
}

.od-alert-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 39px;
    height: 39px;
    border-radius: 11px;
}

.od-alert h3 {
    margin: 0 0 7px;
    font-size: 14px;
    font-weight: 850;
}

.od-alert p {
    margin: 0;
    font-size: 12px;
    line-height: 1.8;
}

.od-alert-warning {
    color: #9a3412;
    background: #fff7ed;
    border-color: #fed7aa;
}

.od-alert-warning .od-alert-icon {
    color: #c2410c;
    background: #ffedd5;
}

.od-alert-info {
    color: #1d4ed8;
    background: #eff6ff;
    border-color: #bfdbfe;
}

.od-alert-info .od-alert-icon {
    color: #2563eb;
    background: #dbeafe;
}

.od-alert-success {
    color: #166534;
    background: #f0fdf4;
    border-color: #bbf7d0;
}

.od-alert-success .od-alert-icon {
    color: #15803d;
    background: #dcfce7;
}

.od-alert-danger {
    color: #991b1b;
    background: #fef2f2;
    border-color: #fecaca;
}

.od-alert-danger .od-alert-icon {
    color: #dc2626;
    background: #fee2e2;
}

.od-footer-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 25px;
}

@media (max-width: 1000px) {
    .order-detail-page {
        padding: 25px 18px 40px;
    }

    .od-layout {
        grid-template-columns: minmax(0, 1fr);
    }

    .od-side-column {
        grid-template-columns: minmax(0, 1fr);
    }

    .od-summary {
        position: static;
    }
}

@media (max-width: 600px) {
    .order-detail-page {
        padding: 20px 12px 35px;
    }

    .od-page-header {
        align-items: flex-start;
    }

    .od-heading {
        gap: 11px;
    }

    .od-heading-icon {
        width: 45px;
        height: 45px;
        border-radius: 13px;
    }

    .od-title {
        font-size: 24px;
    }

    .od-header-actions {
        width: 100%;
    }

    .od-header-actions .od-btn {
        flex: 1;
    }

    .od-card {
        padding: 17px;
        border-radius: 14px;
    }

    .od-info-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 18px;
    }

    .od-status-banner {
        align-items: flex-start;
        padding: 15px;
    }

    .od-status-text strong {
        font-size: 15px;
    }

    .od-table {
        min-width: 540px;
    }

    .od-footer-actions .od-btn {
        width: 100%;
    }
}
</style>

<main class="order-detail-page">

    <!-- TIÊU ĐỀ TRANG -->
    <header class="od-page-header">
        <div class="od-heading">
            <div class="od-heading-icon">
                <i class="fa-solid fa-receipt"></i>
            </div>

            <div>
                <h1 class="od-title">
                    Chi tiết đơn hàng #<?= (int) $don['id'] ?>
                </h1>

                <p class="od-subtitle">
                    Theo dõi thông tin khách hàng, sản phẩm và trạng thái đơn hàng.
                </p>
            </div>
        </div>

        <div class="od-header-actions">
            <a class="od-btn od-btn-back" href="don_hang.php">
                <i class="fa-solid fa-arrow-left"></i>
                Quay lại
            </a>

            <button
                type="button"
                class="od-btn od-btn-primary"
                onclick="window.print()"
            >
                <i class="fa-solid fa-print"></i>
                In đơn hàng
            </button>
        </div>
    </header>

    <!-- TRẠNG THÁI ĐƠN HÀNG -->
    <section class="od-status-banner <?= e($lop_trang_thai_hien_tai) ?>">
        <div class="od-status-icon">
            <i class="fa-solid <?= e($icon_trang_thai_hien_tai) ?>"></i>
        </div>

        <div class="od-status-text">
            <span class="od-status-label">Trạng thái đơn hàng</span>

            <strong><?= e($trang_thai_hien_thi) ?></strong>

            <p>
                <?php if ($trang_thai === 'cho_xu_ly_khieu_nai'): ?>
                    Khách hàng báo chưa nhận được hàng. Cần kiểm tra trước khi xử lý tiếp.
                <?php elseif ($trang_thai === 'hoan_thanh'): ?>
                    Đơn hàng đã hoàn tất.
                <?php elseif ($trang_thai === 'da_huy'): ?>
                    Đơn hàng đã bị hủy.
                <?php elseif ($trang_thai === 'giao_hang_thanh_cong'): ?>
                    Đơn vị vận chuyển đã cập nhật giao hàng thành công.
                <?php elseif ($trang_thai === 'yeu_cau_hoan_tra'): ?>
                    Khách hàng gửi yêu cầu hoàn trả. Vui lòng xem lý do và duyệt / từ chối bên dưới.
                <?php elseif ($trang_thai === 'da_duyet_hoan_tra'): ?>
                    Đã duyệt hoàn trả. Sau khi thu hồi sản phẩm, bấm "Xác nhận đã hoàn trả" để hoàn kho.
                <?php elseif ($trang_thai === 'da_hoan_tra'): ?>
                    Đơn hàng đã hoàn trả xong — tồn kho đã được hoàn lại.
                <?php elseif ($trang_thai === 'tu_choi_hoan_tra'): ?>
                    Yêu cầu hoàn trả của khách đã bị từ chối.
                <?php else: ?>
                    Đây là trạng thái hiện tại được ghi nhận trong hệ thống.
                <?php endif; ?>
            </p>
        </div>
    </section>

    <!-- HÀNH ĐỘNG XỬ LÝ ĐƠN (admin) -->
    <?php
    $qt_flow = ['cho_xac_nhan','da_xac_nhan','dang_lay_hang','lay_hang_thanh_cong','dang_giao','giao_hang_thanh_cong','hoan_thanh'];
    $qt_hop_le = [
        'cho_xac_nhan','da_xac_nhan','dang_lay_hang','lay_hang_thanh_cong','dang_giao',
        'giao_hang_thanh_cong','cho_xu_ly_khieu_nai','hoan_thanh','da_huy',
        'yeu_cau_hoan_tra','da_duyet_hoan_tra','da_hoan_tra','tu_choi_hoan_tra',
    ];
    $qt_idx = array_search($trang_thai, $qt_flow);
    $qt_next = ($qt_idx !== false && isset($qt_flow[$qt_idx + 1])) ? $qt_flow[$qt_idx + 1] : null;
    $qt_ket_thuc = in_array($trang_thai, ['hoan_thanh','da_huy','da_hoan_tra','tu_choi_hoan_tra'], true);
    ?>

    <!-- ===== XỬ LÝ YÊU CẦU HOÀN TRẢ (chỉ hiện khi đơn đang trong nhánh hoàn trả) ===== -->
    <?php if ($trang_thai === 'yeu_cau_hoan_tra' || $trang_thai === 'da_duyet_hoan_tra'): ?>
        <section class="qt-card" style="margin:20px 0;border-left:4px solid #f59e0b">
            <h2><i class="fa-solid fa-rotate-left"></i> Xử lý yêu cầu hoàn trả</h2>

            <div style="margin:12px 0 16px;padding:14px 16px;background:#fffbeb;border:1px solid #fde68a;border-radius:10px">
                <?php if (!empty($don['ngay_yeu_cau_hoan_tra'])): ?>
                    <p class="qt-muted" style="margin:0 0 8px">
                        <i class="fa-regular fa-clock"></i>
                        Khách gửi yêu cầu lúc: <b><?= e($don['ngay_yeu_cau_hoan_tra']) ?></b>
                    </p>
                <?php endif; ?>
                <p style="margin:0">
                    <b>Lý do khách khai báo:</b><br>
                    <?= e($don['ly_do_hoan_tra'] ?: 'Không có thông tin lý do.') ?>
                </p>
            </div>

            <?php if ($trang_thai === 'yeu_cau_hoan_tra'): ?>
                <div class="qt-flex" style="gap:16px;flex-wrap:wrap;align-items:stretch">
                    <!-- DUYỆT hoàn trả -->
                    <form method="post" action="cap_nhat_trang_thai.php" style="flex:1;min-width:300px">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                        <input type="hidden" name="trang_thai_moi" value="da_duyet_hoan_tra">
                        <label style="display:block;margin-bottom:6px;font-weight:700;font-size:13px">
                            Duyệt yêu cầu — phản hồi gửi khách (không bắt buộc):
                        </label>
                        <textarea class="qt-input" name="phan_hoi_hoan_tra" rows="2" maxlength="500"
                                  placeholder="Ví dụ: Cửa hàng duyệt hoàn trả, nhân viên sẽ liên hệ bạn trong 24h..."></textarea>
                        <button class="qt-btn qt-btn-primary" style="margin-top:8px"
                                onclick="return confirm('Duyệt yêu cầu hoàn trả đơn hàng này?');">
                            <i class="fa-solid fa-clipboard-check"></i> Duyệt hoàn trả
                        </button>
                    </form>

                    <!-- TỪ CHỐI hoàn trả -->
                    <form method="post" action="cap_nhat_trang_thai.php" style="flex:1;min-width:300px">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                        <input type="hidden" name="trang_thai_moi" value="tu_choi_hoan_tra">
                        <label style="display:block;margin-bottom:6px;font-weight:700;font-size:13px">
                            Từ chối yêu cầu — lý do gửi khách (nên điền):
                        </label>
                        <textarea class="qt-input" name="phan_hoi_hoan_tra" rows="2" maxlength="500"
                                  placeholder="Ví dụ: Sản phẩm đã qua sử dụng, không đáp ứng điều kiện đổi trả..."></textarea>
                        <button class="qt-btn qt-btn-danger" style="margin-top:8px"
                                onclick="return confirm('Từ chối yêu cầu hoàn trả đơn hàng này?');">
                            <i class="fa-solid fa-ban"></i> Từ chối hoàn trả
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <!-- da_duyet_hoan_tra: xác nhận hoàn tất hoàn trả -->
                <p class="qt-muted" style="margin:8px 0 12px">
                    <i class="fa-solid fa-circle-info"></i>
                    Yêu cầu đã được duyệt. Khi đã <b>nhận lại được sản phẩm</b> từ khách,
                    bấm nút bên dưới — hệ thống sẽ <b>hoàn lại tồn kho</b> và đánh dấu
                    <b>đã hoàn tiền</b> (nếu đơn đã thanh toán).
                </p>
                <form method="post" action="cap_nhat_trang_thai.php">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                    <input type="hidden" name="trang_thai_moi" value="da_hoan_tra">
                    <button class="qt-btn qt-btn-primary"
                            onclick="return confirm('Xác nhận đã hoàn trả xong? Tồn kho sẽ được hoàn lại.');">
                        <i class="fa-solid fa-rotate-right"></i> Xác nhận đã hoàn trả (hoàn kho)
                    </button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="qt-card" style="margin:20px 0">
        <h2><i class="fa-solid fa-circle-right"></i> Hành động xử lý đơn</h2>
        <div class="qt-flex" style="gap:10px;flex-wrap:wrap">
            <?php
            // ===== THANH TOÁN: nút xác nhận đã nhận tiền =====
            $pt_ht = (string) ($don['trang_thai_thanh_toan'] ?? 'cho_thanh_toan');
            if (in_array($pt_ht, ['cho_thanh_toan', 'da_chuyen_khoan'], true)
                && !in_array($trang_thai, ['da_huy', 'da_hoan_tra'], true)): ?>
                <?php if ($pt_ht === 'da_chuyen_khoan'): ?>
                    <p class="qt-hint" style="flex-basis:100%;margin:0 0 4px;color:#b45309">
                        <i class="fa-solid fa-paper-plane"></i>
                        Khách đã bấm xác nhận chuyển khoản — kiểm tra sao kê rồi xác nhận bên dưới.
                    </p>
                <?php endif; ?>
                <form method="post" action="cap_nhat_trang_thai.php"
                      onsubmit="return confirm('Xác nhận ĐÃ NHẬN TIỀN cho đơn hàng này?');">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                    <input type="hidden" name="hanh_dong" value="xac_nhan_da_nhan_tien">
                    <button class="qt-btn qt-btn-primary">
                        <i class="fa-solid fa-sack-dollar"></i> Đã nhận tiền thành công
                    </button>
                </form>
            <?php endif; ?>

            <?php if (!$qt_ket_thuc): ?>
                <?php if ($trang_thai === 'cho_xu_ly_khieu_nai'): ?>
                    <form method="post" action="cap_nhat_trang_thai.php" onsubmit="return confirm('Tiếp tục giao đơn hàng này?');">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                        <input type="hidden" name="trang_thai_moi" value="dang_giao">
                        <button class="qt-btn qt-btn-primary"><i class="fa-solid fa-truck-fast"></i> Tiếp tục giao hàng</button>
                    </form>
                    <form method="post" action="cap_nhat_trang_thai.php" onsubmit="return confirm('Xác nhận hoàn thành đơn hàng?');">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                        <input type="hidden" name="trang_thai_moi" value="hoan_thanh">
                        <button class="qt-btn"><i class="fa-solid fa-circle-check"></i> Hoàn thành</button>
                    </form>
                <?php elseif ($qt_next): ?>
                    <?php [$qt_nlb] = qt_don_trang_thai_hien_thi($qt_next); ?>
                    <form method="post" action="cap_nhat_trang_thai.php" onsubmit="return confirm('Chuyển đơn sang: <?= e($qt_nlb) ?>?');">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                        <input type="hidden" name="trang_thai_moi" value="<?= e($qt_next) ?>">
                        <button class="qt-btn qt-btn-primary"><i class="fa-solid fa-forward"></i> Chuyển sang: <?= e($qt_nlb) ?></button>
                    </form>
                <?php endif; ?>

                <!-- Chuyển trạng thái thủ công -->
                <form method="post" action="cap_nhat_trang_thai.php" style="display:flex;gap:8px;align-items:center">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                    <select class="qt-select" name="trang_thai_moi" style="width:auto">
                        <?php foreach ($qt_hop_le as $qt_tt):
                            [$qt_lb] = qt_don_trang_thai_hien_thi($qt_tt); ?>
                            <option value="<?= e($qt_tt) ?>" <?= $qt_tt === $trang_thai ? 'selected' : '' ?>><?= e($qt_lb) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="qt-btn"><i class="fa-solid fa-floppy-disk"></i> Cập nhật</button>
                </form>

                <!-- Hủy đơn (hoàn tồn kho) -->
                <form method="post" action="cap_nhat_trang_thai.php" onsubmit="return confirm('Hủy đơn hàng này? Tồn kho sẽ được hoàn lại.');" style="margin-left:auto">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                    <input type="hidden" name="trang_thai_moi" value="da_huy">
                    <button class="qt-btn qt-btn-danger"><i class="fa-solid fa-circle-xmark"></i> Hủy đơn hàng</button>
                </form>
            <?php else: ?>
                <p class="qt-muted" style="margin:0"><i class="fa-solid fa-lock"></i> Đơn hàng đang ở trạng thái kết thúc.</p>
                <?php if ($trang_thai === 'da_huy'): ?>
                    <form method="post" action="cap_nhat_trang_thai.php" onsubmit="return confirm('Mở lại đơn hàng này?');">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                        <input type="hidden" name="trang_thai_moi" value="cho_xac_nhan">
                        <button class="qt-btn qt-btn-sm"><i class="fa-solid fa-rotate-left"></i> Mở lại đơn</button>
                    </form>
                <?php elseif ($trang_thai === 'tu_choi_hoan_tra'): ?>
                    <form method="post" action="cap_nhat_trang_thai.php" onsubmit="return confirm('Mở lại đơn về trạng thái hoàn thành?');">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="don_hang_id" value="<?= (int)$id ?>">
                        <input type="hidden" name="trang_thai_moi" value="hoan_thanh">
                        <button class="qt-btn qt-btn-sm"><i class="fa-solid fa-rotate-left"></i> Mở lại đơn (Hoàn thành)</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if ($trang_thai === 'da_huy'): ?>
            <p class="qt-hint" style="margin-top:12px"><i class="fa-solid fa-circle-info"></i> Đơn đã hủy — tồn kho đã được hoàn lại tự động. Mở lại đơn sẽ <b>không</b> trừ lại tồn; hãy kiểm tra kho trước khi mở.</p>
        <?php elseif ($trang_thai === 'da_hoan_tra'): ?>
            <p class="qt-hint" style="margin-top:12px"><i class="fa-solid fa-circle-info"></i> Đơn đã hoàn trả — tồn kho đã được hoàn lại và thanh toán được đánh dấu "đã hoàn tiền" (nếu đơn đã thanh toán).</p>
        <?php endif; ?>
    </section>

    <!-- CẢNH BÁO KHIẾU NẠI -->
    <?php if ($trang_thai === 'cho_xu_ly_khieu_nai'): ?>
        <section class="od-alert od-alert-warning" style="margin-bottom:24px;">
            <div class="od-alert-icon">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>

            <div>
                <h3>Đơn hàng cần được kiểm tra</h3>
                <p>
                    Khách hàng thông báo chưa nhận được hàng.
                    Vui lòng kiểm tra với đơn vị vận chuyển trước khi cập nhật trạng thái.
                </p>
            </div>
        </section>
    <?php endif; ?>

    <!-- BỐ CỤC NỘI DUNG -->
    <div class="od-layout">

        <!-- CỘT NỘI DUNG CHÍNH -->
        <div class="od-main-column">

            <!-- THÔNG TIN KHÁCH HÀNG VÀ GIAO HÀNG -->
            <section class="od-card">
                <div class="od-card-heading">
                    <div class="od-card-heading-icon">
                        <i class="fa-solid fa-user"></i>
                    </div>

                    <div>
                        <h2>Thông tin đơn hàng</h2>
                        <p>Thông tin liên hệ và địa chỉ nhận hàng</p>
                    </div>
                </div>

                <div class="od-info-grid">

                    <div class="od-info-item">
                        <div class="od-info-icon">
                            <i class="fa-solid fa-hashtag"></i>
                        </div>

                        <div class="od-info-content">
                            <small>Mã đơn hàng</small>
                            <strong>#<?= (int) $don['id'] ?></strong>
                        </div>
                    </div>

                    <div class="od-info-item">
                        <div class="od-info-icon">
                            <i class="fa-regular fa-envelope"></i>
                        </div>

                        <div class="od-info-content">
                            <small>Email khách hàng</small>
                            <strong class="od-email">
                                <?= e($don['email'] ?? 'Không có thông tin') ?>
                            </strong>
                        </div>
                    </div>

                    <div class="od-info-item">
                        <div class="od-info-icon">
                            <i class="fa-solid fa-user-tag"></i>
                        </div>

                        <div class="od-info-content">
                            <small>Người nhận</small>
                            <strong>
                                <?= e(
                                    $don['ten_nguoi_nhan']
                                    ?? $don['ho_ten_nhan']
                                    ?? 'Chưa cập nhật'
                                ) ?>
                            </strong>
                        </div>
                    </div>

                    <div class="od-info-item">
                        <div class="od-info-icon">
                            <i class="fa-solid fa-phone"></i>
                        </div>

                        <div class="od-info-content">
                            <small>Số điện thoại</small>
                            <strong>
                                <?= e($don['so_dien_thoai'] ?? 'Chưa cập nhật') ?>
                            </strong>
                        </div>
                    </div>

                    <div class="od-info-item">
                        <div class="od-info-icon">
                            <i class="fa-solid fa-location-dot"></i>
                        </div>

                        <div class="od-info-content">
                            <small>Địa chỉ giao hàng</small>
                            <strong>
                                <?= e($don['dia_chi'] ?? 'Chưa cập nhật') ?>
                            </strong>
                            <?php if (!empty($don['link_google_map'])): ?>
                                <a class="od-map-btn"
                                   href="<?= e($don['link_google_map']) ?>"
                                   target="_blank" rel="noopener">
                                    🗺️ Xem bản đồ trên Google Maps
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="od-info-item">
                        <div class="od-info-icon">
                            <i class="fa-regular fa-calendar"></i>
                        </div>

                        <div class="od-info-content">
                            <small>Ngày đặt hàng</small>
                            <strong>
                                <?= e($don['ngay_dat'] ?? 'Chưa cập nhật') ?>
                            </strong>
                        </div>
                    </div>

                    <?php if (!empty($don['phuong_thuc_thanh_toan'])): ?>
                        <div class="od-info-item">
                            <div class="od-info-icon">
                                <i class="fa-solid fa-credit-card"></i>
                            </div>

                            <div class="od-info-content">
                                <small>Phương thức thanh toán</small>
                                <strong>
                                    <?= e($don['phuong_thuc_thanh_toan']) ?>
                                </strong>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php
                    // Trạng thái thanh toán chi tiết (nhãn + màu) — dùng helper chung
                    [$tt_lbl, $tt_cl, $tt_ic] = qt_thanhtoan_hien_thi(
                        (string) ($don['trang_thai_thanh_toan'] ?? 'cho_thanh_toan')
                    );
                    ?>
                    <div class="od-info-item">
                        <div class="od-info-icon">
                            <i class="fa-solid <?= e($tt_ic) ?>"></i>
                        </div>

                        <div class="od-info-content">
                            <small>Trạng thái thanh toán</small>
                            <strong>
                                <?= e($tt_lbl) ?>
                                <?php if (!empty($don['qr_het_han'])
                                    && in_array(($don['trang_thai_thanh_toan'] ?? ''), ['cho_thanh_toan','da_chuyen_khoan'], true)): ?>
                                    <span style="font-weight:400;color:#8a90a6;font-size:12px">
                                        (mã QR hạn đến <?= e(date('H:i d/m', strtotime((string) $don['qr_het_han']))) ?>)
                                    </span>
                                <?php endif; ?>
                            </strong>
                        </div>
                    </div>

                </div>
            </section>

            <!-- DANH SÁCH SẢN PHẨM -->
            <section class="od-card">
                <div class="od-card-heading">
                    <div class="od-card-heading-icon">
                        <i class="fa-solid fa-box-open"></i>
                    </div>

                    <div>
                        <h2>Sản phẩm trong đơn hàng</h2>
                        <p>
                            <?= count($items) ?> dòng sản phẩm,
                            tổng <?= $tong_so_luong ?> sản phẩm
                        </p>
                    </div>
                </div>

                <div class="od-table-wrap">
                    <table class="od-table">
                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th>Đơn giá</th>
                                <th>Số lượng</th>
                                <th>Thành tiền</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (empty($items)): ?>
                            <tr>
                                <td colspan="4" class="od-empty">
                                    <i class="fa-regular fa-folder-open"></i>
                                    Không có sản phẩm trong đơn hàng.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($items as $it): ?>
                                <?php
                                $don_gia = (float) ($it['don_gia'] ?? 0);
                                $so_luong = (int) ($it['so_luong'] ?? 0);
                                $thanh_tien = $don_gia * $so_luong;
                                $ten_san_pham = $it['ten_san_pham']
                                    ?? 'Sản phẩm không còn tồn tại';
                                ?>

                                <tr>
                                    <td>
                                        <div class="od-product-name">
                                            <div class="od-product-icon">
                                                <i class="fa-solid fa-shirt"></i>
                                            </div>

                                            <div>
                                                <strong>
                                                    <?= e($ten_san_pham) ?>
                                                </strong>
                                                <?php if (!empty($it['ten_kich_thuoc']) || !empty($it['ten_mau_sac'])): ?>
                                                    <div style="margin-top:5px;display:flex;gap:6px;flex-wrap:wrap;">
                                                        <?php if (!empty($it['ten_kich_thuoc'])): ?>
                                                            <span style="padding:2px 8px;background:#f1f5f9;border-radius:10px;font-size:11px;color:#475569;">Size: <?= e($it['ten_kich_thuoc']) ?></span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($it['ten_mau_sac'])): ?>
                                                            <span style="padding:2px 8px;background:#f1f5f9;border-radius:10px;font-size:11px;color:#475569;">Màu: <?= e($it['ten_mau_sac']) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="od-price">
                                        <?= tien($don_gia) ?>
                                    </td>

                                    <td>
                                        <span class="od-quantity">
                                            <?= $so_luong ?>
                                        </span>
                                    </td>

                                    <td class="od-line-total">
                                        <?= tien($thanh_tien) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- GHI CHÚ THEO TRẠNG THÁI -->
            <?php if ($trang_thai === 'hoan_thanh'): ?>
                <section class="od-alert od-alert-success">
                    <div class="od-alert-icon">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>

                    <div>
                        <h3>Đơn hàng đã hoàn thành</h3>
                        <p>Đơn hàng đã được hoàn tất theo trạng thái hiện tại.</p>
                    </div>
                </section>

            <?php elseif ($trang_thai === 'da_huy'): ?>
                <section class="od-alert od-alert-danger">
                    <div class="od-alert-icon">
                        <i class="fa-solid fa-circle-xmark"></i>
                    </div>

                    <div>
                        <h3>Đơn hàng đã bị hủy</h3>
                        <p>
                            <?php if (!empty($don['ly_do_huy'])): ?>
                                Lý do: <?= e($don['ly_do_huy']) ?>
                            <?php else: ?>
                                Chưa có thông tin lý do hủy.
                            <?php endif; ?>
                        </p>
                    </div>
                </section>

            <?php elseif (
                $trang_thai === 'yeu_cau_hoan_tra'
                || $trang_thai === 'da_duyet_hoan_tra'
                || $trang_thai === 'da_hoan_tra'
                || $trang_thai === 'tu_choi_hoan_tra'
            ): ?>
                <section class="od-alert od-alert-warning">
                    <div class="od-alert-icon">
                        <i class="fa-solid fa-rotate-left"></i>
                    </div>

                    <div>
                        <h3>Thông tin hoàn trả đơn hàng</h3>
                        <p>
                            <?php if (!empty($don['ngay_yeu_cau_hoan_tra'])): ?>
                                Khách gửi yêu cầu lúc: <b><?= e($don['ngay_yeu_cau_hoan_tra']) ?></b><br>
                            <?php endif; ?>
                            Lý do của khách: <b><?= e($don['ly_do_hoan_tra'] ?: 'Không có thông tin') ?></b>
                            <?php if (!empty($don['phan_hoi_hoan_tra'])): ?>
                                <br>Phản hồi của cửa hàng: <?= e($don['phan_hoi_hoan_tra']) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </section>
            <?php endif; ?>

        </div>

        <!-- CỘT TỔNG KẾT -->
        <aside class="od-side-column">

            <section class="od-card od-summary">
                <div class="od-card-heading">
                    <div class="od-card-heading-icon">
                        <i class="fa-solid fa-calculator"></i>
                    </div>

                    <div>
                        <h2>Tổng kết đơn hàng</h2>
                        <p>Thông tin thanh toán</p>
                    </div>
                </div>

                <div class="od-summary-row">
                    <span>Mã đơn hàng</span>
                    <strong>#<?= (int) $don['id'] ?></strong>
                </div>

                <div class="od-summary-row">
                    <span>Số loại sản phẩm</span>
                    <strong><?= count($items) ?></strong>
                </div>

                <div class="od-summary-row">
                    <span>Tổng số lượng</span>
                    <strong><?= $tong_so_luong ?> sản phẩm</strong>
                </div>

                <div class="od-summary-divider"></div>

                <?php
                // Voucher áp dụng (cột mới trên don_hang — bỏ qua nếu DB chưa nâng cấp)
                $phi_vc_dh    = isset($don['phi_van_chuyen']) ? (float) $don['phi_van_chuyen'] : null;
                $giam_gia_dh  = isset($don['tien_giam_gia']) ? (float) $don['tien_giam_gia'] : null;
                $ma_gg_dh     = $don['voucher_giam_gia'] ?? null;
                $ma_vc_dh     = $don['voucher_van_chuyen'] ?? null;
                ?>

                <?php if ($phi_vc_dh !== null): ?>
                    <div class="od-summary-row">
                        <span>Phí vận chuyển</span>
                        <strong><?= $phi_vc_dh > 0 ? tien($phi_vc_dh) : 'Miễn phí' ?></strong>
                    </div>
                <?php endif; ?>

                <?php if ($giam_gia_dh !== null && $giam_gia_dh > 0): ?>
                    <div class="od-summary-row">
                        <span>Voucher <?= e($ma_gg_dh !== null && $ma_gg_dh !== '' ? $ma_gg_dh : 'giảm giá') ?></span>
                        <strong style="color:#2e7d5b">- <?= tien($giam_gia_dh) ?></strong>
                    </div>
                <?php endif; ?>

                <?php if ($ma_vc_dh !== null && $ma_vc_dh !== ''): ?>
                    <div class="od-summary-row">
                        <span>Mã vận chuyển</span>
                        <strong><?= e($ma_vc_dh) ?></strong>
                    </div>
                <?php endif; ?>

                <div class="od-total-box">
                    <div class="od-total-label">
                        <i class="fa-solid fa-wallet"></i>
                        TỔNG THANH TOÁN
                    </div>

                    <strong class="od-total-amount">
                        <?= tien($tong_tien) ?>
                    </strong>

                    <p class="od-total-note">
                        Số tiền theo thông tin đơn hàng được lưu trong hệ thống.
                    </p>
                </div>

                <div class="od-footer-actions">
                    <a href="don_hang.php" class="od-btn od-btn-back">
                        <i class="fa-solid fa-arrow-left"></i>
                        Danh sách đơn hàng
                    </a>

                    <button
                        type="button"
                        class="od-btn od-btn-primary"
                        onclick="window.print()"
                    >
                        <i class="fa-solid fa-print"></i>
                        In chi tiết
                    </button>
                </div>
            </section>

            <section class="od-alert od-alert-info">
                <div class="od-alert-icon">
                    <i class="fa-solid fa-circle-info"></i>
                </div>

                <div>
                    <h3>Lưu ý quản trị</h3>
                    <p>
                        Kiểm tra trạng thái, thông tin nhận hàng và sản phẩm
                        trước khi xử lý các yêu cầu liên quan đến đơn hàng.
                    </p>
                </div>
            </section>

        </aside>
    </div>

</main>

<style>
@media print {
    body {
        background: #fff !important;
    }

    .order-detail-page {
        max-width: none;
        padding: 0;
    }

    .od-header-actions,
    .od-footer-actions,
    .od-btn {
        display: none !important;
    }

    .od-layout {
        grid-template-columns: minmax(0, 1fr) minmax(240px, .7fr);
        gap: 14px;
    }

    .od-card,
    .od-status-banner,
    .od-alert {
        break-inside: avoid;
        box-shadow: none;
    }

    .od-summary {
        position: static;
    }
}
</style>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>