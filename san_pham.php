<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/cau_hinh/ket_noi.php';

$duong_dan_goc = '/website_ban_quan_ao';

// Lấy từ khóa tìm kiếm và danh mục
$tu_khoa = trim($_GET['tu_khoa'] ?? '');
$danh_muc_id = max(0, (int)($_GET['danh_muc'] ?? 0));

// Sắp xếp (whitelist an toàn)
$sap_xep = $_GET['sap_xep'] ?? 'moi_nhat';
$hop_le_sap_xep = ['moi_nhat', 'gia_tang', 'gia_giam', 'ten_az'];
if (!in_array($sap_xep, $hop_le_sap_xep, true)) {
    $sap_xep = 'moi_nhat';
}

// Lấy danh sách danh mục
$stmt_danh_muc = $conn->query(
    'SELECT id, ten_danh_muc FROM danh_muc ORDER BY ten_danh_muc'
);
$danh_muc = $stmt_danh_muc->fetchAll(PDO::FETCH_ASSOC);

// Tên danh mục hiện tại (cho tiêu đề + chip)
$danh_muc_hien_tai = '';
if ($danh_muc_id > 0) {
    foreach ($danh_muc as $dm) {
        if ((int)$dm['id'] === $danh_muc_id) {
            $danh_muc_hien_tai = $dm['ten_danh_muc'];
            break;
        }
    }
}

$tieu_de = $danh_muc_hien_tai !== '' ? $danh_muc_hien_tai : 'Tất cả sản phẩm';

// Tạo câu truy vấn sản phẩm (giữ nguyên bộ lọc gốc, thay đổi ORDER BY theo sap_xep)
$sql = 'SELECT s.*, d.ten_danh_muc
        FROM san_pham s
        LEFT JOIN danh_muc d ON d.id = s.danh_muc_id
        WHERE 1 = 1';

$params = [];

if ($tu_khoa !== '') {
    $sql .= ' AND (s.ten_san_pham LIKE ? OR s.mo_ta LIKE ?)';
    $params[] = '%' . $tu_khoa . '%';
    $params[] = '%' . $tu_khoa . '%';
}

if ($danh_muc_id > 0) {
    $sql .= ' AND s.danh_muc_id = ?';
    $params[] = $danh_muc_id;
}

switch ($sap_xep) {
    case 'gia_tang':
        $sql .= ' ORDER BY s.gia ASC';
        break;
    case 'gia_giam':
        $sql .= ' ORDER BY s.gia DESC';
        break;
    case 'ten_az':
        $sql .= ' ORDER BY s.ten_san_pham ASC';
        break;
    default:
        $sql .= ' ORDER BY s.ngay_tao DESC';
        break;
}

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$san_pham = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== NHIỀU ẢNH: nạp ảnh đại diện của từng sản phẩm (bảng san_pham_anh,
// fallback về cột anh cũ nếu DB chưa nâng cấp) =====
$anh_map = tai_anh_san_pham($san_pham);

// Lấy biến thể (kích thước / màu sắc / tồn) cho các sản phẩm đang hiển thị,
// đóng gói thành JSON nhúng vào thẻ để modal chọn biến thể dùng.
$bien_the_map = [];
if (!empty($san_pham)) {
    $sp_ids = array_map(function ($sp) { return (int) $sp['id']; }, $san_pham);
    $placeholders = implode(',', array_fill(0, count($sp_ids), '?'));
    $stmt_bt = $conn->prepare(
        "SELECT bt.id AS bien_the_id, bt.san_pham_id, bt.so_luong,
                bt.kich_thuoc_id, kt.ten AS ten_kich_thuoc,
                bt.mau_sac_id,    ms.ten AS ten_mau_sac, ms.ma_mau
         FROM san_pham_bien_the bt
         LEFT JOIN kich_thuoc kt ON kt.id = bt.kich_thuoc_id
         LEFT JOIN mau_sac    ms ON ms.id = bt.mau_sac_id
         WHERE bt.san_pham_id IN ($placeholders)
         ORDER BY bt.san_pham_id, kt.thu_tu, ms.thu_tu"
    );
    $stmt_bt->execute($sp_ids);
    foreach ($stmt_bt->fetchAll(PDO::FETCH_ASSOC) as $bt) {
        $bien_the_map[(int) $bt['san_pham_id']][] = [
            'id'        => (int) $bt['bien_the_id'],
            'sid'       => $bt['kich_thuoc_id'] !== null ? (int) $bt['kich_thuoc_id'] : 0,
            'ten_size'  => $bt['ten_kich_thuoc'] ?? '',
            'mid'       => $bt['mau_sac_id']    !== null ? (int) $bt['mau_sac_id']    : 0,
            'ten_mau'   => $bt['ten_mau_sac'] ?? '',
            'ma_mau'    => $bt['ma_mau'] ?? '#cccccc',
            'so_luong'  => (int) $bt['so_luong'],
        ];
    }
}

// Điểm sao trung bình + số đánh giá hiển thị của từng sản phẩm (bảng danh_gia).
// Nếu bảng chưa tồn tại (chưa chạy SQL nâng cấp) → không hiển thị sao, trang vẫn chạy bình thường.
$danh_gia_map = [];
if (!empty($san_pham)) {
    try {
        $sp_ids_dg = array_map(function ($sp) { return (int) $sp['id']; }, $san_pham);
        $placeholders_dg = implode(',', array_fill(0, count($sp_ids_dg), '?'));
        $stmt_dg = $conn->prepare(
            "SELECT san_pham_id, AVG(so_sao) AS diem_tb, COUNT(*) AS so_dg
             FROM danh_gia
             WHERE trang_thai = 'hien_thi' AND san_pham_id IN ($placeholders_dg)
             GROUP BY san_pham_id"
        );
        $stmt_dg->execute($sp_ids_dg);
        foreach ($stmt_dg->fetchAll(PDO::FETCH_ASSOC) as $row_dg) {
            $danh_gia_map[(int) $row_dg['san_pham_id']] = [
                'diem_tb' => round((float) $row_dg['diem_tb'], 1),
                'so_dg'   => (int) $row_dg['so_dg'],
            ];
        }
    } catch (Throwable $e) {
        $danh_gia_map = []; // bảng danh_gia chưa có → bỏ qua phần sao
    }
}

// Icon đại diện cho danh mục
function fs_icon_danh_muc($ten) {
    $map = [
        'áo thun'    => '👕',
        'áo sơ mi'   => '👔',
        'quần'       => '👖',
        'áo khoác'   => '🧥',
        'váy'        => '👗',
    ];
    $k = mb_strtolower(trim($ten), 'UTF-8');
    foreach ($map as $tu_khoa => $icon) {
        if (str_contains($k, $tu_khoa)) {
            return $icon;
        }
    }
    return '🛍️';
}

// Tạo query string giữ lại bộ lọc đang hoạt động, loại bỏ các khoá trong $bo
function fs_query($bo = []) {
    $tk = trim($_GET['tu_khoa'] ?? '');
    $dm = max(0, (int)($_GET['danh_muc'] ?? 0));
    $sx = $_GET['sap_xep'] ?? 'moi_nhat';
    if (!in_array($sx, ['moi_nhat', 'gia_tang', 'gia_giam', 'ten_az'], true)) {
        $sx = 'moi_nhat';
    }
    $p = [];
    if (!in_array('tu_khoa', $bo, true) && $tk !== '') {
        $p['tu_khoa'] = $tk;
    }
    if (!in_array('danh_muc', $bo, true) && $dm > 0) {
        $p['danh_muc'] = $dm;
    }
    if (!in_array('sap_xep', $bo, true) && $sx !== 'moi_nhat') {
        $p['sap_xep'] = $sx;
    }
    return $p ? ('?' . http_build_query($p)) : '';
}

// Đang có bộ lọc nào không?
$co_bo_loc = ($tu_khoa !== '') || ($danh_muc_id > 0);

require __DIR__ . '/giao_dien/dau_trang.php';
?>
<style>
/* =====================================================
   FASHION SHOP — TRANG SẢN PHẨM (giao diện chức năng + icon)
   ===================================================== */
:root {
    --sp-terracotta: #a35d4e;
    --sp-terracotta-dark: #7a4639;
    --sp-cream: #f7f3ef;
    --sp-ink: #292929;
    --sp-border: #e8e2dc;
}

/* ---------- Breadcrumb ---------- */
.sp-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 6px 0 18px;
    font-size: 13px;
    color: #888;
}
.sp-breadcrumb a { color: #888; text-decoration: none; }
.sp-breadcrumb a:hover { color: var(--sp-terracotta); }
.sp-breadcrumb .sp-crumb-sep { color: #ccc; }
.sp-breadcrumb .sp-crumb-current { color: var(--sp-ink); font-weight: 600; }
.sp-breadcrumb svg { width: 14px; height: 14px; vertical-align: -2px; }

/* ---------- Tiêu đề trang ---------- */
.sp-page-head {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 6px;
}
.sp-page-head .sp-page-ico {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 46px; height: 46px;
    border-radius: 12px;
    background: linear-gradient(135deg, #f5e8e1, #efe1d6);
    color: var(--sp-terracotta);
    font-size: 22px;
}
.sp-page-head h1 {
    margin: 0;
    font-size: clamp(22px, 3vw, 30px);
    color: var(--sp-ink);
}
.sp-page-sub { margin: 0 0 22px; color: #777; font-size: 14px; }

/* ---------- Pills danh mục ---------- */
.sp-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 22px;
}
.sp-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 16px;
    border: 1px solid var(--sp-border);
    border-radius: 30px;
    background: #fff;
    color: var(--sp-ink);
    font-size: 13.5px;
    font-weight: 600;
    text-decoration: none;
    transition: border-color .2s, background .2s, color .2s, transform .2s;
}
.sp-pill:hover {
    border-color: #e2c9bd;
    background: var(--sp-cream);
    color: var(--sp-terracotta-dark);
}
.sp-pill.active {
    background: linear-gradient(135deg, #b06a5a, #7a4639);
    border-color: transparent;
    color: #fff;
    box-shadow: 0 8px 16px rgba(122, 70, 57, 0.22);
}
.sp-pill .sp-pill-ico { font-size: 16px; }

/* ---------- HIỆU ỨNG CHUYỂN ĐỘNG KHỐI ĐẦU + PILLS DANH MỤC ---------- */
@keyframes sp-nhom-bat-dau {
    from { opacity: 0; transform: translateY(14px); }
    to   { opacity: 1; transform: translateY(0); }
}
@keyframes sp-pill-bat-dau {
    from { opacity: 0; transform: translateY(18px) scale(.92); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}
/* Pill đang chọn: vào với độ nảy nhẹ (overshoot) */
@keyframes sp-pill-pop {
    0%   { opacity: 0; transform: translateY(18px) scale(.8); }
    60%  { opacity: 1; transform: translateY(-3px) scale(1.06); }
    100% { opacity: 1; transform: translateY(0) scale(1); }
}
/* Pill đang chọn: nhấp nháy ánh sáng nhẹ để giữ điểm chú ý */
@keyframes sp-glow-nhip {
    0%, 100% { box-shadow: 0 8px 16px rgba(122, 70, 57, 0.22); }
    50%      { box-shadow: 0 10px 24px rgba(163, 93, 78, 0.40); }
}
@keyframes sp-icon-nhun {
    0%   { transform: scale(1) rotate(0); }
    35%  { transform: scale(1.25) rotate(-10deg); }
    65%  { transform: scale(1.12) rotate(7deg); }
    100% { transform: scale(1) rotate(0); }
}
@keyframes sp-ico-truoi {
    0%, 100% { transform: translateY(0); }
    50%      { transform: translateY(-3px); }
}
@keyframes sp-quet-sang {
    from { left: -60%; }
    to   { left: 120%; }
}

/* Ẩn ban đầu CHỈ khi JS đã sẵn sàng (class thêm trên body) → không JS vẫn thấy đủ */
body.sp-cho-hien .sp-breadcrumb,
body.sp-cho-hien .sp-page-head,
body.sp-cho-hien .sp-page-sub,
body.sp-cho-hien .sp-pill { opacity: 0; }

/* Breadcrumb → tiêu đề → phụ đề: trượt vào nhanh, nối tiếp nhau */
body.sp-da-hien .sp-breadcrumb {
    animation: sp-nhom-bat-dau .5s cubic-bezier(.22, .61, .36, 1) backwards;
}
body.sp-da-hien .sp-page-head {
    animation: sp-nhom-bat-dau .5s cubic-bezier(.22, .61, .36, 1) .08s backwards;
}
body.sp-da-hien .sp-page-sub {
    animation: sp-nhom-bat-dau .5s cubic-bezier(.22, .61, .36, 1) .16s backwards;
}

/* Pills: so le 70ms/vị trí (biến --i gắn trên từng thẻ từ PHP) */
body.sp-da-hien .sp-pill {
    animation: sp-pill-bat-dau .55s cubic-bezier(.22, .61, .36, 1) backwards;
    animation-delay: calc(240ms + 70ms * var(--i, 0));
}
/* Pill đang chọn: pop nảy + sau đó ánh sáng nhấp nháy chậm (delay lệch sau khi pop xong) */
body.sp-da-hien .sp-pill.active {
    animation:
        sp-pill-pop .6s cubic-bezier(.22, .61, .36, 1)
            calc(240ms + 70ms * var(--i, 0)) backwards,
        sp-glow-nhip 2.8s ease-in-out
            calc(1040ms + 70ms * var(--i, 0)) infinite;
}

/* Icon trang trôi lững lờ như điểm nhấn */
.sp-page-ico { animation: sp-ico-truoi 3.6s ease-in-out infinite; }

/* Hover: nâng cao hơn + giữ nguyên gradient cho pill đang chọn */
.sp-pills .sp-pill:hover {
    transform: translateY(-4px);
    border-color: #e2c9bd;
    background: var(--sp-cream);
    color: var(--sp-terracotta-dark);
    box-shadow: 0 12px 22px rgba(163, 93, 78, 0.18);
}
.sp-pills .sp-pill.active:hover {
    background: linear-gradient(135deg, #b06a5a, #7a4639);
    border-color: transparent;
    color: #fff;
}
.sp-pill:hover .sp-pill-ico { animation: sp-icon-nhun .6s ease; }

/* Quét sáng qua pill khi hover (pill đang chọn quét sáng trắng) */
.sp-pill { position: relative; overflow: hidden; }
.sp-pill::after {
    content: '';
    position: absolute;
    top: 0; bottom: 0; left: -60%;
    width: 45%;
    background: linear-gradient(100deg, transparent, rgba(163, 93, 78, 0.12), transparent);
    transform: skewX(-18deg);
    pointer-events: none;
}
.sp-pill.active::after {
    background: linear-gradient(100deg, transparent, rgba(255, 255, 255, 0.22), transparent);
}
.sp-pill:hover::after { animation: sp-quet-sang .7s ease; }

/* Tôn trọng người dùng muốn giảm chuyển động */
@media (prefers-reduced-motion: reduce) {
    body.sp-cho-hien .sp-breadcrumb,
    body.sp-cho-hien .sp-page-head,
    body.sp-cho-hien .sp-page-sub,
    body.sp-cho-hien .sp-pill { opacity: 1; }
    .sp-breadcrumb,
    .sp-page-head,
    .sp-page-sub,
    .sp-pill,
    .sp-page-ico {
        animation: none !important;
        opacity: 1 !important;
        transform: none !important;
    }
    .sp-pill::after { display: none; }
}

/* ---------- Thanh công cụ (search + sort) ---------- */
.sp-toolbar {
    display: grid;
    grid-template-columns: 1fr auto auto;
    gap: 12px;
    align-items: center;
    padding: 14px;
    border: 1px solid var(--sp-border);
    border-radius: 14px;
    background: #fff;
    margin-bottom: 14px;
}
.sp-search {
    position: relative;
    display: flex;
    align-items: center;
}
.sp-search .sp-ico-search {
    position: absolute;
    left: 13px;
    width: 18px; height: 18px;
    color: #b08b7e;
    pointer-events: none;
}
.sp-search .sp-ico-search svg { width: 18px; height: 18px; display: block; }
.sp-search input {
    box-sizing: border-box;
    width: 100%;
    padding: 11px 38px 11px 42px;
    border: 1px solid #d8d0ca;
    border-radius: 9px;
    background: var(--sp-cream);
    font: inherit;
    font-size: 14px;
    color: var(--sp-ink);
    outline: none;
    transition: border-color .2s, box-shadow .2s, background .2s;
}
.sp-search input::placeholder { color: #b6b0a9; }
.sp-search input:focus {
    border-color: var(--sp-terracotta);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(163, 93, 78, 0.12);
}
.sp-clear-input {
    position: absolute;
    right: 8px;
    width: 26px; height: 26px;
    display: none;
    align-items: center;
    justify-content: center;
    border: none;
    border-radius: 50%;
    background: #e8e2dc;
    color: #777;
    cursor: pointer;
}
.sp-clear-input:hover { background: var(--sp-terracotta); color: #fff; }
.sp-clear-input svg { width: 13px; height: 13px; display: block; }

.sp-sort {
    position: relative;
    display: flex;
    align-items: center;
}
.sp-sort .sp-ico-sort {
    position: absolute;
    left: 12px;
    width: 16px; height: 16px;
    color: #b08b7e;
    pointer-events: none;
}
.sp-sort .sp-ico-sort svg { width: 16px; height: 16px; display: block; }
.sp-sort select {
    appearance: none;
    -webkit-appearance: none;
    box-sizing: border-box;
    padding: 11px 32px 11px 38px;
    border: 1px solid #d8d0ca;
    border-radius: 9px;
    background: var(--sp-cream);
    font: inherit;
    font-size: 14px;
    color: var(--sp-ink);
    cursor: pointer;
    outline: none;
    transition: border-color .2s, background .2s;
}
.sp-sort select:focus { border-color: var(--sp-terracotta); background: #fff; }
.sp-sort::after {
    content: "";
    position: absolute;
    right: 14px;
    width: 8px; height: 8px;
    border-right: 2px solid #b08b7e;
    border-bottom: 2px solid #b08b7e;
    transform: rotate(45deg) translateY(-2px);
    pointer-events: none;
}

.sp-btn-clear {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 11px 16px;
    border: 1px solid #d8d0ca;
    border-radius: 9px;
    background: #fff;
    color: #777;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    transition: border-color .2s, color .2s;
}
.sp-btn-clear:hover { border-color: var(--sp-terracotta); color: var(--sp-terracotta); }
.sp-btn-clear svg { width: 15px; height: 15px; display: block; }

/* ---------- Chip bộ lọc đang hoạt động ---------- */
.sp-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 18px;
}
.sp-chip {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 6px 8px 6px 12px;
    border-radius: 20px;
    background: var(--sp-cream);
    border: 1px solid #e2d5cc;
    font-size: 12.5px;
    color: var(--sp-ink);
    text-decoration: none;
}
.sp-chip:hover { border-color: var(--sp-terracotta); color: var(--sp-terracotta); }
.sp-chip strong { font-weight: 600; }
.sp-chip .sp-chip-x {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px; height: 18px;
    border-radius: 50%;
    background: #d8d0ca;
    color: #fff;
    font-size: 12px;
    line-height: 1;
}
.sp-chip:hover .sp-chip-x { background: var(--sp-terracotta); }

/* ---------- Thanh kết quả + view toggle ---------- */
.sp-result-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 16px;
}
.sp-result-count {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    color: #666;
}
.sp-result-count svg { width: 16px; height: 16px; color: var(--sp-terracotta); }
.sp-result-count strong { color: var(--sp-ink); }
.sp-view-toggle {
    display: inline-flex;
    border: 1px solid var(--sp-border);
    border-radius: 9px;
    overflow: hidden;
    background: #fff;
}
.sp-view-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px; height: 38px;
    border: none;
    background: #fff;
    color: #999;
    cursor: pointer;
    transition: background .2s, color .2s;
}
.sp-view-btn svg { width: 17px; height: 17px; display: block; }
.sp-view-btn.active { background: var(--sp-terracotta); color: #fff; }
.sp-view-btn:hover:not(.active) { background: var(--sp-cream); color: var(--sp-terracotta); }

/* ---------- Lưới sản phẩm ---------- */
.sp-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 22px;
}
.sp-product {
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    padding: 14px;
    border: 1px solid var(--sp-border);
    border-radius: 12px;
    background: #fff;
    transition: transform .2s, box-shadow .2s, border-color .2s;
}
.sp-product:hover {
    transform: translateY(-4px);
    box-shadow: 0 16px 30px rgba(41, 41, 41, 0.10);
    border-color: #e2c9bd;
}
.sp-product-media {
    position: relative;
    border-radius: 8px;
    overflow: hidden;
    margin-bottom: 12px;
    background: var(--sp-cream);
}
.sp-product-media img {
    width: 100%;
    height: 230px;
    object-fit: cover;
    display: block;
    transition: transform .35s, opacity .18s ease;
}
.sp-product:hover .sp-product-media img { transform: scale(1.06); }

/* ---------- ẢNH NHỎ 3-4 ẢNH TRÊN THẺ SẢN PHẨM ---------- */
.sp-anh-nho {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 8px;
    margin: 2px 0 12px;
}
.sp-anh-vong {
    width: 38px;
    height: 38px;
    padding: 2px;
    border-radius: 50%;
    border: 1.5px solid var(--sp-border);
    background: #fff;
    cursor: pointer;
    display: grid;
    place-items: center;
    transition: border-color .2s, transform .2s, box-shadow .2s;
}
.sp-anh-vong img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
    display: block;
}
.sp-anh-vong:hover {
    transform: scale(1.12);
    border-color: #e2c9bd;
}
.sp-anh-vong.dang-chon {
    border-color: var(--sp-terracotta);
    box-shadow: 0 0 0 2px rgba(163, 93, 78, 0.18);
}
/* Chế độ xem danh sách (flex ngang): ẩn hàng ảnh nhỏ để giữ layout 2 cột */
.sp-grid.sp-list .sp-anh-nho { display: none; }
.sp-product-media .placeholder {
    width: 100%;
    height: 230px;
    display: grid;
    place-items: center;
    color: #b08b7e;
    letter-spacing: 2px;
    font-size: 13px;
}

/* Badge tồn kho */
.sp-stock {
    position: absolute;
    top: 10px; right: 10px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 9px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    backdrop-filter: blur(2px);
}
.sp-stock.in  { background: rgba(47, 125, 68, 0.92); color: #fff; }
.sp-stock.out { background: rgba(41, 41, 41, 0.85);  color: #fff; }
.sp-stock .sp-dot {
    width: 6px; height: 6px; border-radius: 50%;
    background: #fff;
}

/* Nút quick-view overlay */
.sp-quickview {
    position: absolute;
    bottom: 10px; right: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px; height: 38px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.92);
    color: var(--sp-ink);
    opacity: 0;
    transform: translateY(6px);
    transition: opacity .25s, transform .25s, color .2s;
    text-decoration: none;
}
.sp-product:hover .sp-quickview { opacity: 1; transform: translateY(0); }
.sp-quickview:hover { background: var(--sp-terracotta); color: #fff; }
.sp-quickview svg { width: 18px; height: 18px; display: block; }

/* Thân thẻ */
.sp-product-body { display: flex; flex-direction: column; flex: 1; }
.sp-cat-label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 0 0 5px;
    font-size: 12px;
    color: #999;
}
.sp-cat-label svg { width: 13px; height: 13px; color: #c2a99b; }
.sp-product h3 {
    margin: 0 0 8px;
    font-size: 15px;
    color: var(--sp-ink);
    line-height: 1.35;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.sp-product .price {
    margin: 0 0 12px;
    color: var(--sp-terracotta);
    font-size: 17px;
    font-weight: 700;
}
/* Điểm sao trung bình trên thẻ sản phẩm */
.sp-rating {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    margin: 0 0 10px;
    font-size: 12.5px;
    color: #999;
}
.sp-rating .sp-sao { color: #f0a500; letter-spacing: 2px; font-size: 14px; }
.sp-rating .sp-sao-rong { color: #d8d0ca; }
.sp-rating b { color: var(--sp-ink); font-size: 13px; }
.sp-rating .sp-so-dg { color: #999; }
.sp-actions {
    display: flex;
    gap: 8px;
    margin-top: auto;
}
.sp-product h3 a { color: inherit; text-decoration: none; }
.sp-product h3 a:hover { color: var(--sp-terracotta); }

/* Nút hành động trên thẻ: icon + chữ, bấm mở modal chọn biến thể */
.sp-them-gio, .sp-mua-ngay {
    flex: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 11px 6px;
    border-radius: 8px;
    font-size: 12.5px;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: background .2s, color .2s, border-color .2s, transform .2s;
}
.sp-them-gio {
    background: #fff;
    color: var(--sp-terracotta);
    border: 1px solid var(--sp-border);
}
.sp-them-gio:hover {
    background: #f7f3ef;
    border-color: #b9a89c;
    color: var(--sp-terracotta);
    transform: translateY(-1px);
}
.sp-mua-ngay {
    background: var(--sp-terracotta);
    color: #fff;
    border: 1px solid var(--sp-terracotta);
}
.sp-mua-ngay:hover {
    background: var(--sp-ink);
    border-color: var(--sp-ink);
    transform: translateY(-1px);
}
.sp-them-gio svg, .sp-mua-ngay svg { width: 16px; height: 16px; }
.sp-them-gio:disabled, .sp-mua-ngay:disabled,
.sp-them-gio.sp-disabled, .sp-mua-ngay.sp-disabled {
    background: #f3efea;
    color: #c2b8ae;
    border-color: #ece6e0;
    cursor: not-allowed;
    transform: none;
}

/* View dạng danh sách */
.sp-grid.sp-list { grid-template-columns: 1fr; }
.sp-grid.sp-list .sp-product { flex-direction: row; }
.sp-grid.sp-list .sp-product-media {
    width: 200px;
    flex: 0 0 200px;
    margin-bottom: 0;
}
.sp-grid.sp-list .sp-product-media img,
.sp-grid.sp-list .sp-product-media .placeholder { height: 160px; }
.sp-grid.sp-list .sp-product-body { padding: 2px 2px; }
.sp-grid.sp-list .sp-quickview { opacity: 1; transform: none; }

/* Empty state */
.sp-empty {
    text-align: center;
    padding: 50px 20px;
    border: 1px dashed var(--sp-border);
    border-radius: 14px;
    background: var(--sp-cream);
}
.sp-empty .sp-empty-ico {
    width: 70px; height: 70px;
    margin: 0 auto 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #fff;
    color: var(--sp-terracotta);
    font-size: 32px;
}
.sp-empty h3 { margin: 0 0 8px; color: var(--sp-ink); }
.sp-empty p { margin: 0 0 18px; color: #888; }
.sp-empty .sp-btn-outline {
    display: inline-block;
    padding: 11px 24px;
    border: 1.5px solid var(--sp-terracotta);
    border-radius: 8px;
    background: transparent;
    color: var(--sp-terracotta);
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
}
.sp-empty .sp-btn-outline:hover { background: var(--sp-terracotta); color: #fff; }

/* Responsive */
@media (max-width: 1000px) {
    .sp-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 760px) {
    .sp-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .sp-toolbar { grid-template-columns: 1fr; }
    .sp-view-toggle { display: none; }
    .sp-result-bar { justify-content: flex-start; }
}
@media (max-width: 480px) {
    .sp-grid { grid-template-columns: 1fr; }
}
</style>

<!-- Breadcrumb -->
<nav class="sp-breadcrumb" aria-label="breadcrumb">
    <a href="<?= e($duong_dan_goc) ?>/index.php">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/></svg>
        Trang chủ
    </a>
    <span class="sp-crumb-sep">/</span>
    <a href="<?= e($duong_dan_goc) ?>/san_pham.php">Sản phẩm</a>
    <?php if ($danh_muc_hien_tai !== ''): ?>
        <span class="sp-crumb-sep">/</span>
        <span class="sp-crumb-current"><?= e($danh_muc_hien_tai) ?></span>
    <?php endif; ?>
</nav>

<!-- Tiêu đề trang -->
<div class="sp-page-head">
    <div class="sp-page-ico">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l1 13H5z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
    </div>
    <h1><?= e($tieu_de) ?></h1>
</div>
<p class="sp-page-sub">Khám phá các mẫu quần áo mới nhất tại FASHION SHOP — chọn danh mục hoặc tìm kiếm sản phẩm bạn yêu thích.</p>

<!-- Pills danh mục -->
<div class="sp-pills">
    <a class="sp-pill <?= $danh_muc_id === 0 ? 'active' : '' ?>"
       style="--i: 0"
       href="<?= e($duong_dan_goc) ?>/san_pham.php<?= $sap_xep !== 'moi_nhat' ? '?sap_xep=' . e($sap_xep) : '' ?>">
        <span class="sp-pill-ico">🛍️</span> Tất cả
    </a>
    <?php foreach ($danh_muc as $i_dm => $dm): ?>
        <?php
        $href = '?danh_muc=' . (int)$dm['id'];
        if ($sap_xep !== 'moi_nhat') $href .= '&sap_xep=' . e($sap_xep);
        ?>
        <a class="sp-pill <?= $danh_muc_id === (int)$dm['id'] ? 'active' : '' ?>"
           style="--i: <?= (int) $i_dm + 1 ?>"
           href="<?= e($duong_dan_goc) ?>/san_pham.php<?= e($href) ?>">
            <span class="sp-pill-ico"><?= fs_icon_danh_muc($dm['ten_danh_muc']) ?></span>
            <?= e($dm['ten_danh_muc']) ?>
        </a>
    <?php endforeach; ?>
</div>

<!-- Thanh công cụ: tìm kiếm + sắp xếp + xoá bộ lọc -->
<div class="sp-toolbar">
    <!-- Tìm kiếm (giữ danh_muc + sap_xep hiện tại qua hidden) -->
    <form class="sp-search" method="get" action="<?= e($duong_dan_goc) ?>/san_pham.php" role="search">
        <span class="sp-ico-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
        </span>
        <input type="search" name="tu_khoa" placeholder="Tìm tên sản phẩm..."
               value="<?= e($tu_khoa) ?>" aria-label="Tìm kiếm sản phẩm">
        <button type="button" class="sp-clear-input" aria-label="Xoá tìm kiếm" title="Xoá">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        <?php if ($danh_muc_id > 0): ?>
            <input type="hidden" name="danh_muc" value="<?= (int)$danh_muc_id ?>">
        <?php endif; ?>
        <?php if ($sap_xep !== 'moi_nhat'): ?>
            <input type="hidden" name="sap_xep" value="<?= e($sap_xep) ?>">
        <?php endif; ?>
    </form>

    <!-- Sắp xếp (auto-submit, giữ tu_khoa + danh_muc) -->
    <form class="sp-sort" method="get" action="<?= e($duong_dan_goc) ?>/san_pham.php">
        <span class="sp-ico-sort">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h12M3 12h8M3 18h4"/><path d="M17 8v12M14 17l3 3 3-3"/></svg>
        </span>
        <select name="sap_xep" aria-label="Sắp xếp" onchange="this.form.submit()">
            <option value="moi_nhat"  <?= $sap_xep === 'moi_nhat' ? 'selected' : '' ?>>Mới nhất</option>
            <option value="gia_tang"  <?= $sap_xep === 'gia_tang' ? 'selected' : '' ?>>Giá: thấp → cao</option>
            <option value="gia_giam"  <?= $sap_xep === 'gia_giam' ? 'selected' : '' ?>>Giá: cao → thấp</option>
            <option value="ten_az"    <?= $sap_xep === 'ten_az' ? 'selected' : '' ?>>Tên: A → Z</option>
        </select>
        <?php if ($tu_khoa !== ''): ?>
            <input type="hidden" name="tu_khoa" value="<?= e($tu_khoa) ?>">
        <?php endif; ?>
        <?php if ($danh_muc_id > 0): ?>
            <input type="hidden" name="danh_muc" value="<?= (int)$danh_muc_id ?>">
        <?php endif; ?>
    </form>

    <!-- Nút xoá bộ lọc -->
    <?php if ($co_bo_loc): ?>
        <a class="sp-btn-clear" href="<?= e($duong_dan_goc) ?>/san_pham.php<?= e(fs_query(['tu_khoa', 'danh_muc'])) ?: '' ?>" id="sp-clear-all" title="Xoá bộ lọc">
            <!-- Khi bấm sẽ về san_pham.php (hoặc chỉ còn sap_xep) -->
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/></svg>
            Xoá lọc
        </a>
        <script>
            // Nút này phải xoá cả tu_khoa + danh_muc, giữ lại sap_xep nếu có
            document.getElementById('sp-clear-all').addEventListener('click', function (e) {
                e.preventDefault();
                var sx = <?= json_encode($sap_xep !== 'moi_nhat' ? $sap_xep : '') ?>;
                var url = '<?= e($duong_dan_goc) ?>/san_pham.php' + (sx ? ('?sap_xep=' + sx) : '');
                window.location.href = url;
            });
        </script>
    <?php endif; ?>
</div>

<!-- Chip bộ lọc đang hoạt động -->
<?php if ($co_bo_loc): ?>
    <div class="sp-chips">
        <?php if ($tu_khoa !== ''): ?>
            <a class="sp-chip" href="<?= e($duong_dan_goc) ?>/san_pham.php<?= e(fs_query(['tu_khoa'])) ?>">
                Từ khoá: <strong><?= e($tu_khoa) ?></strong>
                <span class="sp-chip-x">×</span>
            </a>
        <?php endif; ?>
        <?php if ($danh_muc_hien_tai !== ''): ?>
            <a class="sp-chip" href="<?= e($duong_dan_goc) ?>/san_pham.php<?= e(fs_query(['danh_muc'])) ?>">
                Danh mục: <strong><?= e($danh_muc_hien_tai) ?></strong>
                <span class="sp-chip-x">×</span>
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Thanh kết quả + view toggle -->
<div class="sp-result-bar">
    <span class="sp-result-count">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6h13M8 12h13M8 18h13"/><circle cx="4" cy="6" r="1" fill="currentColor"/><circle cx="4" cy="12" r="1" fill="currentColor"/><circle cx="4" cy="18" r="1" fill="currentColor"/></svg>
        Hiển thị <strong><?= count($san_pham) ?></strong> sản phẩm
    </span>
    <div class="sp-view-toggle" role="group" aria-label="Chế độ xem">
        <button type="button" class="sp-view-btn active" data-view="grid" title="Xem lưới" aria-label="Xem lưới">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
        </button>
        <button type="button" class="sp-view-btn" data-view="list" title="Xem danh sách" aria-label="Xem danh sách">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6h13M8 12h13M8 18h13"/><rect x="3" y="4" width="3" height="3"/><rect x="3" y="10" width="3" height="3"/><rect x="3" y="16" width="3" height="3"/></svg>
        </button>
    </div>
</div>

<!-- Danh sách sản phẩm -->
<?php if (empty($san_pham)): ?>
    <div class="sp-empty">
        <div class="sp-empty-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:34px;height:34px"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
        </div>
        <h3>Không tìm thấy sản phẩm phù hợp</h3>
        <p>Thử thay đổi từ khoá, chọn danh mục khác hoặc xoá bộ lọc để xem toàn bộ sản phẩm.</p>
        <a class="sp-btn-outline" href="<?= e($duong_dan_goc) ?>/san_pham.php">Xem tất cả sản phẩm</a>
    </div>
<?php else: ?>
    <div class="sp-grid" id="sp-grid">
        <?php foreach ($san_pham as $sp): ?>
            <?php
            $con_hang = (int)($sp['so_luong'] ?? 0) > 0;
            $anh_chinh_sp = duong_dan_anh_sp($anh_map['chinh'][(int) $sp['id']] ?? null, $duong_dan_goc);
            ?>
            <article class="sp-product"
                     data-ten="<?= e($sp['ten_san_pham']) ?>"
                     data-gia="<?= e(tien($sp['gia'])) ?>"
                     data-anh="<?= e($anh_chinh_sp ?? '') ?>"
                     data-bien-the="<?= e(json_encode($bien_the_map[(int) $sp['id']] ?? [])) ?>">
                <div class="sp-product-media">
                    <span class="sp-stock <?= $con_hang ? 'in' : 'out' ?>">
                        <span class="sp-dot"></span>
                        <?= $con_hang ? 'Còn hàng' : 'Hết hàng' ?>
                    </span>
                    <?php if ($anh_chinh_sp !== null): ?>
                        <img src="<?= e($anh_chinh_sp) ?>"
                             alt="<?= e($sp['ten_san_pham']) ?>" loading="lazy">
                    <?php else: ?>
                        <div class="placeholder">FASHION SHOP</div>
                    <?php endif; ?>
                    <a class="sp-quickview"
                       href="<?= e($duong_dan_goc) ?>/chi_tiet.php?id=<?= (int)$sp['id'] ?>"
                       title="Xem nhanh" aria-label="Xem nhanh">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                    </a>
                </div>

                <?php $ds_anh_sp = array_slice($anh_map['ds'][(int) $sp['id']] ?? [], 0, 4); ?>
                <?php if (count($ds_anh_sp) > 1): ?>
                    <div class="sp-anh-nho" role="group" aria-label="Ảnh của <?= e($sp['ten_san_pham']) ?>">
                        <?php foreach ($ds_anh_sp as $k_anh => $ten_anh_nho):
                            $url_anh_nho = duong_dan_anh_sp($ten_anh_nho, $duong_dan_goc);
                            if ($url_anh_nho === null) continue; ?>
                            <button type="button"
                                    class="sp-anh-vong<?= $k_anh === 0 ? ' dang-chon' : '' ?>"
                                    data-anh="<?= e($url_anh_nho) ?>"
                                    aria-label="Xem ảnh <?= (int) $k_anh + 1 ?>">
                                <img src="<?= e($url_anh_nho) ?>" alt="" loading="lazy">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="sp-product-body">
                    <p class="sp-cat-label">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12l-8 8-9-9V3h8z"/><circle cx="7.5" cy="7.5" r="1.2" fill="currentColor" stroke="none"/></svg>
                        <?= e($sp['ten_danh_muc'] ?? 'Chưa phân loại') ?>
                    </p>
                    <h3><a href="<?= e($duong_dan_goc) ?>/chi_tiet.php?id=<?= (int)$sp['id'] ?>"><?= e($sp['ten_san_pham']) ?></a></h3>
                    <?php $dg_sp = $danh_gia_map[(int) $sp['id']] ?? null; ?>
                    <p class="sp-rating">
                        <?php if ($dg_sp && $dg_sp['so_dg'] > 0): ?>
                            <span class="sp-sao"><?= ve_sao_diem((float) $dg_sp['diem_tb']) ?></span>
                            <b><?= e(number_format($dg_sp['diem_tb'], 1)) ?></b>
                            <span class="sp-so-dg">(<?= (int) $dg_sp['so_dg'] ?> đánh giá)</span>
                        <?php else: ?>
                            <span class="sp-sao sp-sao-rong">☆☆☆☆☆</span>
                            <span class="sp-so-dg">Chưa có đánh giá</span>
                        <?php endif; ?>
                    </p>
                    <p class="price"><?= tien($sp['gia']) ?></p>

                    <div class="sp-actions">
                        <?php if ($con_hang): ?>
                            <button type="button" class="sp-them-gio"
                                    onclick="mnMoModal(this.closest('[data-bien-the]'),'them')"
                                    title="Thêm vào giỏ hàng" aria-label="Thêm vào giỏ hàng">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h2.5l2.2 13.2a2 2 0 0 0 2 1.8h8.6a2 2 0 0 0 2-1.7L21 7H6"/></svg>
                                Thêm vào giỏ
                            </button>
                            <button type="button" class="sp-mua-ngay"
                                    onclick="mnMoModal(this.closest('[data-bien-the]'),'mua_ngay')"
                                    title="Mua ngay" aria-label="Mua ngay">
                                <svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                                Mua ngay
                            </button>
                        <?php else: ?>
                            <button type="button" class="sp-them-gio sp-disabled" disabled
                                    title="Sản phẩm đã hết hàng" aria-label="Hết hàng">Hết hàng</button>
                            <button type="button" class="sp-mua-ngay sp-disabled" disabled
                                    title="Sản phẩm đã hết hàng" aria-label="Hết hàng">Hết hàng</button>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
(function () {
    // Hiện/ẩn nút xoá chữ trong ô tìm kiếm
    var input = document.querySelector('.sp-search input');
    var clearBtn = document.querySelector('.sp-clear-input');
    if (input && clearBtn) {
        var toggle = function () {
            clearBtn.style.display = input.value.trim() !== '' ? 'flex' : 'none';
        };
        input.addEventListener('input', toggle);
        toggle();
        clearBtn.addEventListener('click', function () {
            input.value = '';
            toggle();
            input.focus();
        });
    }

    // Chuyển chế độ xem lưới / danh sách
    var grid = document.getElementById('sp-grid');
    var btns = document.querySelectorAll('.sp-view-btn');
    if (grid && btns.length) {
        btns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var view = btn.getAttribute('data-view');
                btns.forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                if (view === 'list') {
                    grid.classList.add('sp-list');
                } else {
                    grid.classList.remove('sp-list');
                }
            });
        });
    }
})();

/* ===== HIỆU ỨNG KHỐI ĐẦU + PILLS DANH MỤC: XUẤT HIỆN LẦN LƯỢT ===== */
(function () {
    var pills = document.querySelector('.sp-pills');
    if (!pills) return;

    // Người dùng bật giảm chuyển động -> không ẩn gì, không chạy hiệu ứng
    var giamChuyenDong = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (giamChuyenDong || !('IntersectionObserver' in window)) return;

    // Chỉ ẩn sau khi chắc chắn có observer để "mở" lại (không JS = vẫn thấy nội dung)
    document.body.classList.add('sp-cho-hien');

    var quanSat = new IntersectionObserver(function (cacMuc) {
        cacMuc.forEach(function (muc) {
            if (!muc.isIntersecting) return;
            document.body.classList.remove('sp-cho-hien');
            document.body.classList.add('sp-da-hien'); // kích hoạt animation stagger
            quanSat.disconnect();                      // chỉ chạy một lần
        });
    }, { threshold: 0.2 });

    quanSat.observe(pills);
})();

/* ===== ẢNH NHỎ TRÊN THẺ SẢN PHẨM: BẤM ĐỂ ĐỔI ẢNH CHÍNH ===== */
document.addEventListener('click', function (e) {
    const vong = e.target.closest('.sp-anh-vong');
    if (!vong) return;

    const the = vong.closest('.sp-product');
    const url = vong.getAttribute('data-anh');
    if (!the || !url) return;

    const khung = the.querySelector('.sp-product-media');
    const img = khung ? khung.querySelector('img') : null;
    const phoi = khung ? khung.querySelector('.placeholder') : null;

    if (img) {
        // Phai mờ nhẹ rồi đổi ảnh cho mượt
        img.style.opacity = '0';
        setTimeout(function () {
            img.src = url;
            img.style.opacity = '1';
        }, 140);
    } else if (phoi) {
        // Card không có ảnh ban đầu: thay placeholder bằng ảnh đã chọn
        const imgMoi = document.createElement('img');
        imgMoi.src = url;
        imgMoi.alt = '';
        imgMoi.loading = 'lazy';
        khung.replaceChild(imgMoi, phoi);
    }

    // Modal "Mua ngay" đọc ảnh từ data-anh của thẻ -> cập nhật theo ảnh đang xem
    the.setAttribute('data-anh', url);

    // Vòng đang chọn sáng lên, bỏ chọn các vòng khác trong cùng thẻ
    the.querySelectorAll('.sp-anh-vong').forEach(function (b) {
        b.classList.remove('dang-chon');
    });
    vong.classList.add('dang-chon');
});
</script>
<?php require __DIR__ . '/giao_dien/modal_bien_the.php'; ?>
<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>