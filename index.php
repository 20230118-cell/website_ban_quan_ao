<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/cau_hinh/ket_noi.php';
require_once __DIR__ . '/cau_hinh/voucher.php';

$tieu_de = 'Trang chủ';
$duong_dan_goc = '/website_ban_quan_ao';

// ===== TỰ PHỤC HỒI ẢNH SẢN PHẨM =====
// Sản phẩm thiếu ảnh trong DB (mất liên kết sau khi import lại CSDL) được tự
// gán ảnh có sẵn trong uploads/san_pham — đúng pattern tự nâng cấp của dự án
// (như nang_cap_bien_the_anh / voucher_ensure). Chỉ ghi khi thực sự có sản
// phẩm thiếu ảnh; mọi lỗi bị nuốt để trang không bao giờ chết vì phần này.
function phuc_hoi_anh_san_pham(PDO $conn): void
{
    static $da_chay = false;
    if ($da_chay) {
        return; // chỉ chạy một lần mỗi request
    }
    $da_chay = true;

    try {
        $thu_muc = __DIR__ . '/uploads/san_pham';
        if (!is_dir($thu_muc)) {
            return;
        }

        // 1. Quét các file ảnh thật trong thư mục
        $ds_file = [];
        foreach (scandir($thu_muc) as $file) {
            $duoi = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (in_array($duoi, ['jpg', 'jpeg', 'png', 'webp'], true)
                && is_file($thu_muc . '/' . $file)) {
                $ds_file[] = $file;
            }
        }
        if (empty($ds_file)) {
            return;
        }
        sort($ds_file);

        // 2. Bảo đảm bảng san_pham_anh tồn tại (giống các trang quản trị)
        $co_bang_anh = false;
        try {
            require_once __DIR__ . '/cau_hinh/nang_cap_san_pham.php';
            nang_cap_bien_the_anh();
            $co_bang_anh = (bool) $conn->query("SHOW TABLES LIKE 'san_pham_anh'")->fetch();
        } catch (Throwable $e) {
            $co_bang_anh = false; // không có bảng thì chỉ gán cột anh cũ
        }

        // 3. Tìm sản phẩm chưa có ảnh hợp lệ (không có tên ảnh hoặc file đã mất)
        $ds_sp = $conn->query('SELECT id, anh FROM san_pham ORDER BY id ASC')
                      ->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ds_sp)) {
            return;
        }

        $anh_theo_sp = [];
        if ($co_bang_anh) {
            foreach ($conn->query('SELECT san_pham_id, ten_anh FROM san_pham_anh')
                           ->fetchAll(PDO::FETCH_ASSOC) as $dong) {
                $anh_theo_sp[(int) $dong['san_pham_id']][] = basename((string) $dong['ten_anh']);
            }
        }

        $can_gan = [];
        foreach ($ds_sp as $sp) {
            $id = (int) $sp['id'];
            $ung_cu = array_merge(
                $anh_theo_sp[$id] ?? [],
                $sp['anh'] !== null && $sp['anh'] !== '' ? [basename((string) $sp['anh'])] : []
            );
            foreach ($ung_cu as $ten) {
                if ($ten !== '' && is_file($thu_muc . '/' . $ten)) {
                    continue 2; // sản phẩm này đã có ảnh hợp lệ → giữ nguyên
                }
            }
            $can_gan[] = $id;
        }
        if (empty($can_gan)) {
            return; // mọi sản phẩm đều đã có ảnh, không ghi gì cả
        }

        // 4. Gán ảnh theo vòng lặp (mỗi sản phẩm một file khác nhau nếu đủ ảnh)
        $conn->beginTransaction();
        $vi_tri = 0;
        foreach ($can_gan as $id) {
            $ten_anh = $ds_file[$vi_tri % count($ds_file)];
            $vi_tri++;

            if ($co_bang_anh) {
                $st = $conn->prepare('DELETE FROM san_pham_anh WHERE san_pham_id = ?');
                $st->execute([$id]);
                $st = $conn->prepare(
                    'INSERT INTO san_pham_anh (san_pham_id, ten_anh, la_anh_chinh, thu_tu)
                     VALUES (?, ?, 1, 0)'
                );
                $st->execute([$id, $ten_anh]);
            }

            $st = $conn->prepare('UPDATE san_pham SET anh = ? WHERE id = ?');
            $st->execute([$ten_anh, $id]);
        }
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        // nuốt lỗi như voucher_ensure() — trang vẫn chạy bình thường
    }
}

phuc_hoi_anh_san_pham($conn);

// Danh mục + số lượng sản phẩm tương ứng
$danh_muc = $conn->query(
    "SELECT d.id, d.ten_danh_muc, COUNT(s.id) AS so_luong
     FROM danh_muc d
     LEFT JOIN san_pham s ON s.danh_muc_id = d.id
     GROUP BY d.id, d.ten_danh_muc
     ORDER BY d.ten_danh_muc"
)->fetchAll(PDO::FETCH_ASSOC);

// 8 sản phẩm mới nhất (giữ nguyên thứ tự gốc, thêm danh_muc_id để hiển thị nhãn danh mục)
$san_pham = $conn->query(
    "SELECT id, ten_san_pham, gia, anh, mo_ta, so_luong, danh_muc_id
     FROM san_pham
     ORDER BY ngay_tao DESC
     LIMIT 8"
)->fetchAll(PDO::FETCH_ASSOC);

// ===== SẢN PHẨM BÁN CHẠY NHẤT: tổng số lượng bán từ chi_tiet_don_hang
// (bỏ qua đơn đã hủy). Nếu chưa có đơn hàng nào thì ẩn phần này đi.
$ban_chay = [];
try {
    $ban_chay = $conn->query(
        "SELECT sp.id, sp.ten_san_pham, sp.gia, sp.anh, sp.mo_ta, sp.so_luong,
                sp.danh_muc_id, SUM(ct.so_luong) AS da_ban
         FROM chi_tiet_don_hang ct
         JOIN san_pham sp ON sp.id = ct.san_pham_id
         LEFT JOIN don_hang d ON d.id = ct.don_hang_id
         WHERE (d.trang_thai IS NULL OR d.trang_thai <> 'da_huy')
         GROUP BY sp.id, sp.ten_san_pham, sp.gia, sp.anh, sp.mo_ta,
                  sp.so_luong, sp.danh_muc_id
         ORDER BY da_ban DESC, sp.id ASC
         LIMIT 4"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $ban_chay = []; // lỗi DB → ẩn phần bán chạy, trang vẫn chạy bình thường
}

// ===== VOUCHER: mã giảm giá + mã vận chuyển đang hoạt động
$voucher_ds = voucher_danh_sach_hien_thi();
$voucher_giam_gia = array_values(array_filter($voucher_ds, fn($v) => $v['loai'] === 'giam_gia'));
$voucher_van_chuyen = array_values(array_filter($voucher_ds, fn($v) => $v['loai'] === 'van_chuyen'));

// ===== NHIỀU ẢNH: nạp ảnh đại diện của từng sản phẩm (bảng san_pham_anh,
// fallback về cột anh cũ nếu DB chưa nâng cấp). Gộp cả sản phẩm mới + bán chạy
// để grid "BÁN CHẠY" cũng tra được ảnh — trước đây chỉ nạp cho $san_pham nên
// card bán chạy ngoài 8 sản phẩm mới luôn mất ảnh dù DB có ảnh đầy đủ. =====
$anh_map = tai_anh_san_pham(array_merge($san_pham, $ban_chay));

// Lấy biến thể (kích thước / màu sắc / tồn) cho các sản phẩm đang hiển thị,
// đóng gói thành JSON nhúng vào thẻ để modal chọn biến thể dùng.
$bien_the_map = [];
$sp_nhap_bien_the = array_merge($san_pham, $ban_chay);
if (!empty($sp_nhap_bien_the)) {
    $sp_ids = array_map(function ($sp) { return (int) $sp['id']; }, $sp_nhap_bien_the);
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
if (!empty($sp_nhap_bien_the)) {
    try {
        $sp_ids_dg = array_map(function ($sp) { return (int) $sp['id']; }, $sp_nhap_bien_the);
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

// Bản đồ id danh mục -> tên (dùng cho nhãn trên thẻ sản phẩm)
$ten_danh_muc = [];
foreach ($danh_muc as $dm) {
    $ten_danh_muc[(int) $dm['id']] = $dm['ten_danh_muc'];
}

// Icon đại diện cho từng danh mục (theo tên)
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

require __DIR__ . '/giao_dien/dau_trang.php';
?>
<style>
/* =====================================================
   FASHION SHOP — TRANG CHỦ (bám sát thương hiệu)
   ===================================================== */
:root {
    --fs-terracotta: #a35d4e;
    --fs-terracotta-dark: #7a4639;
    --fs-cream: #f7f3ef;
    --fs-ink: #292929;
    --fs-border: #e8e2dc;
}

/* ---------- HERO (phong cách banner thời trang cổ điển: nền beige, ảnh người mẫu trái) ---------- */
.fs-hero {
    position: relative;
    margin: 28px 0 36px;
    padding: 0;
    border-radius: 0;
    overflow: hidden;
    color: #2f2b26;
    background: #e7dcc7;
    box-shadow: 0 18px 40px rgba(41, 41, 41, 0.10);
    min-height: 480px;
    display: flex;
    align-items: stretch;
}
/* Ảnh người mẫu bên trái, mép phải hoà mềm vào nền beige */
.fs-hero-anh {
    position: absolute;
    top: 0; left: 0; bottom: 0;
    width: 44%;
    -webkit-mask-image: linear-gradient(90deg, #000 68%, transparent 100%);
    mask-image: linear-gradient(90deg, #000 68%, transparent 100%);
}
.fs-hero-anh img {
    width: 100%; height: 100%;
    object-fit: cover;
    object-position: center top;
    display: block;
}
/* Khối chữ bên phải */
.fs-hero-inner {
    position: relative;
    z-index: 1;
    margin-left: 46%;
    max-width: 640px;
    padding: 64px 48px 56px 12px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
.fs-hero h1 {
    margin: 0 0 18px;
    font-size: clamp(20px, 2.6vw, 34px);
    line-height: 1.35;
    font-weight: 700;
    letter-spacing: clamp(3px, 0.5vw, 7px);
    text-transform: uppercase;
    color: #2f2b26;
}
.fs-hero .eyebrow {
    color: #7a6f5d;
    font-weight: 400;
    letter-spacing: 4px;
    font-size: clamp(10px, 1vw, 13px);
    margin: 0 0 26px;
    text-transform: uppercase;
}
.fs-hero p.fs-lead {
    margin: 0 0 34px;
    font-size: clamp(13px, 1.3vw, 15px);
    line-height: 1.8;
    color: #5d5548;
    max-width: 520px;
}
.fs-hero-cta { display: flex; flex-wrap: wrap; gap: 14px; }
/* Nút tối giản vuông cạnh, chỉ áp dụng cho hero (không ảnh hưởng banner khác) */
.fs-hero-cta .fs-btn-primary {
    display: inline-block;
    padding: 13px 30px;
    border: 1px solid #3a332a;
    border-radius: 0;
    background: #3a332a;
    color: #f3ecdd;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 2.5px;
    text-transform: uppercase;
    text-decoration: none;
    transition: background .2s, color .2s;
    box-shadow: none;
}
.fs-hero-cta .fs-btn-primary:hover {
    background: #57503f;
    color: #fff;
    transform: none;
    box-shadow: none;
}
.fs-hero-cta .fs-btn-ghost {
    display: inline-block;
    padding: 13px 26px;
    border: 1px solid #8a7f6a;
    border-radius: 0;
    background: transparent;
    color: #3a332a;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: 2.5px;
    text-transform: uppercase;
    text-decoration: none;
    transition: background .2s, border-color .2s, color .2s;
}
.fs-hero-cta .fs-btn-ghost:hover {
    background: rgba(58, 51, 42, 0.08);
    border-color: #3a332a;
    color: #3a332a;
}
/* Nút dùng chung cho banner quảng cáo bên dưới (giữ nguyên như cũ) */
.fs-btn-primary {
    display: inline-block;
    padding: 13px 26px;
    border: none;
    border-radius: 8px;
    background: #fff;
    color: var(--fs-terracotta-dark);
    font-size: 15px;
    font-weight: 700;
    text-decoration: none;
    transition: transform .2s, box-shadow .2s;
    box-shadow: 0 8px 18px rgba(0, 0, 0, 0.18);
}
.fs-btn-primary:hover { transform: translateY(-2px); color: var(--fs-terracotta-dark); box-shadow: 0 12px 22px rgba(0, 0, 0, 0.24); }
.fs-btn-ghost {
    display: inline-block;
    padding: 13px 24px;
    border: 1.5px solid rgba(255, 255, 255, 0.6);
    border-radius: 8px;
    background: transparent;
    color: #fff;
    font-size: 15px;
    font-weight: 600;
    text-decoration: none;
    transition: background .2s, border-color .2s;
}
.fs-btn-ghost:hover { background: rgba(255, 255, 255, 0.12); border-color: #fff; color: #fff; }

/* ---------- DẢI ƯU ĐIỂM ---------- */
.fs-features {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin: 0 0 44px;
}
.fs-feature {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 18px 16px;
    border: 1px solid var(--fs-border);
    border-radius: 12px;
    background: #fff;
}
.fs-feature-ico {
    flex: 0 0 42px;
    width: 42px; height: 42px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 11px;
    background: var(--fs-cream);
    font-size: 20px;
}
.fs-feature h3 { margin: 0 0 3px; font-size: 14px; color: var(--fs-ink); }
.fs-feature p { margin: 0; font-size: 12.5px; color: #777; line-height: 1.5; }

/* ---------- TIÊU ĐỀ KHỐI ---------- */
.fs-block-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    margin: 0 0 22px;
}
.fs-block-head .fs-eyebrow {
    color: var(--fs-terracotta);
    font-weight: 700;
    letter-spacing: 2px;
    font-size: 12px;
    margin: 0 0 6px;
}
.fs-block-head h2 {
    margin: 0;
    font-size: clamp(22px, 3vw, 30px);
    color: var(--fs-ink);
}
.fs-block-head a.fs-xem-tat-ca {
    white-space: nowrap;
    font-size: 14px;
    font-weight: 600;
    color: var(--fs-terracotta);
    text-decoration: none;
}
.fs-block-head a.fs-xem-tat-ca:hover { text-decoration: underline; }

/* ---------- DANH MỤC ---------- */
.fs-danh-muc { margin: 0 0 48px; }
/* Danh mục thu gọn: hàng pill nhỏ, tiết diện cho sản phẩm */
.fs-cat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 10px;
}
.fs-cat {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    border: 1px solid var(--fs-border);
    border-radius: 999px;
    background: #fff;
    text-decoration: none;
    color: inherit;
    transition: transform .2s, box-shadow .2s, border-color .2s;
}
.fs-cat:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 16px rgba(163, 93, 78, 0.14);
    border-color: #e2c9bd;
    color: inherit;
}
.fs-cat-tile {
    flex: 0 0 34px;
    width: 34px; height: 34px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 50%;
    background: linear-gradient(135deg, #f5e8e1, #efe1d6);
    font-size: 17px;
}
.fs-cat-van-ban {
    display: flex;
    flex-direction: column;
    min-width: 0;
}
.fs-cat h3 { margin: 0; font-size: 13.5px; color: var(--fs-ink); white-space: nowrap; }
.fs-cat small { color: #999; font-size: 11px; }
.fs-cat .fs-cat-so {
    margin-left: auto;
    flex: 0 0 auto;
    padding: 3px 9px;
    border-radius: 999px;
    background: var(--fs-cream);
    color: var(--fs-terracotta-dark);
    font-size: 11px;
    font-weight: 700;
}
.fs-cat .fs-cat-link { display: none; }

/* ---------- HIỆU ỨNG CHUYỂN ĐỘNG DANH MỤC ---------- */
/* 1) Vào khung nhìn: tiêu đề + pill trượt lên, xuất hiện lần lượt (stagger) */
@keyframes fs-nhom-bat-dau {
    from { opacity: 0; transform: translateY(16px); }
    to   { opacity: 1; transform: translateY(0); }
}
@keyframes fs-cat-bat-dau {
    from { opacity: 0; transform: translateY(20px) scale(.94); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}
/* Chỉ ẩn khi JS đã sẵn sàng (class fs-cho-hien do JS thêm vào) → không JS vẫn thấy đủ nội dung */
.fs-danh-muc.fs-cho-hien .fs-block-head > div,
.fs-danh-muc.fs-cho-hien .fs-xem-tat-ca,
.fs-danh-muc.fs-cho-hien .fs-cat { opacity: 0; }
.fs-danh-muc.fs-da-hien .fs-block-head > div {
    animation: fs-nhom-bat-dau .55s cubic-bezier(.22, .61, .36, 1) backwards;
}
.fs-danh-muc.fs-da-hien .fs-xem-tat-ca {
    animation: fs-nhom-bat-dau .55s cubic-bezier(.22, .61, .36, 1) .15s backwards;
}
/* Độ trễ mỗi pill = 70ms × vị trí (biến --i do PHP gắn trên từng thẻ) */
.fs-danh-muc.fs-da-hien .fs-cat {
    animation: fs-cat-bat-dau .55s cubic-bezier(.22, .61, .36, 1) backwards;
    animation-delay: calc(100ms + 70ms * var(--i, 0));
}

/* 2) Hover: nâng cao hơn một chút so với bản cũ */
.fs-danh-muc .fs-cat:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 22px rgba(163, 93, 78, 0.18);
}

/* 3) Icon nhún nhảy khi hover + trôi lững lờ lúc nghỉ */
@keyframes fs-icon-nhun {
    0%   { transform: scale(1) rotate(0); }
    35%  { transform: scale(1.18) rotate(-9deg); }
    65%  { transform: scale(1.10) rotate(6deg); }
    100% { transform: scale(1) rotate(0); }
}
@keyframes fs-icon-truoi {
    0%, 100% { transform: translateY(0); }
    50%      { transform: translateY(-3px); }
}
.fs-cat-tile { animation: fs-icon-truoi 3.4s ease-in-out infinite; }
.fs-cat:nth-child(2) .fs-cat-tile { animation-delay: .35s; }
.fs-cat:nth-child(3) .fs-cat-tile { animation-delay: .7s; }
.fs-cat:nth-child(4) .fs-cat-tile { animation-delay: 1.05s; }
.fs-cat:nth-child(5) .fs-cat-tile { animation-delay: 1.4s; }
.fs-cat:hover .fs-cat-tile {
    animation: fs-icon-nhun .6s ease;
    box-shadow: 0 0 0 4px rgba(163, 93, 78, 0.12);
}

/* 4) Quét sáng qua pill khi hover */
@keyframes fs-quet-sang {
    from { left: -60%; }
    to   { left: 120%; }
}
.fs-cat { position: relative; overflow: hidden; }
.fs-cat::after {
    content: '';
    position: absolute;
    top: 0; bottom: 0; left: -60%;
    width: 45%;
    background: linear-gradient(100deg, transparent, rgba(163, 93, 78, 0.12), transparent);
    transform: skewX(-18deg);
    pointer-events: none;
}
.fs-cat:hover::after { animation: fs-quet-sang .7s ease; }

/* 5) Badge số lượng: đổi màu + pop khi hover */
@keyframes fs-badge-pop {
    0%   { transform: scale(1); }
    50%  { transform: scale(1.28); }
    100% { transform: scale(1); }
}
.fs-cat .fs-cat-so { transition: background .25s, color .25s; }
.fs-cat:hover .fs-cat-so {
    animation: fs-badge-pop .45s ease;
    background: var(--fs-terracotta);
    color: #fff;
}

/* 6) Tôn trọng người dùng muốn giảm chuyển động */
@media (prefers-reduced-motion: reduce) {
    .fs-danh-muc .fs-cat,
    .fs-danh-muc .fs-cat-tile,
    .fs-danh-muc .fs-cat-so,
    .fs-danh-muc .fs-block-head > div,
    .fs-danh-muc .fs-xem-tat-ca {
        animation: none !important;
        opacity: 1 !important;
        transform: none !important;
    }
    .fs-danh-muc .fs-cat::after { display: none; }
}

/* ---------- LƯỚI SẢN PHẨM ---------- */
.fs-san-pham { margin: 0 0 48px; }
.fs-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 22px;
}
.fs-product {
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    padding: 14px;
    border: 1px solid var(--fs-border);
    border-radius: 12px;
    background: #fff;
    transition: transform .2s, box-shadow .2s, border-color .2s;
}
.fs-product:hover {
    transform: translateY(-4px);
    box-shadow: 0 16px 30px rgba(41, 41, 41, 0.10);
    border-color: #e2c9bd;
}
.fs-product-media {
    position: relative;
    border-radius: 8px;
    overflow: hidden;
    margin-bottom: 12px;
    background: var(--fs-cream);
}
.fs-product-media img {
    width: 100%;
    height: 230px;
    object-fit: cover;
    display: block;
    transition: transform .35s, opacity .18s ease;
}
.fs-product:hover .fs-product-media img { transform: scale(1.05); }

/* ---------- ẢNH NHỎ 3-4 ẢNH TRÊN THẺ SẢN PHẨM ---------- */
.fs-anh-nho {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 8px;
    margin: 2px 0 12px;
}
.fs-anh-vong {
    width: 38px;
    height: 38px;
    padding: 2px;
    border-radius: 50%;
    border: 1.5px solid var(--fs-border);
    background: #fff;
    cursor: pointer;
    display: grid;
    place-items: center;
    transition: border-color .2s, transform .2s, box-shadow .2s;
}
.fs-anh-vong img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
    display: block;
}
.fs-anh-vong:hover {
    transform: scale(1.12);
    border-color: #e2c9bd;
}
.fs-anh-vong.dang-chon {
    border-color: var(--fs-terracotta);
    box-shadow: 0 0 0 2px rgba(163, 93, 78, 0.18);
}
.fs-product-media .placeholder {
    width: 100%;
    height: 230px;
    display: grid;
    place-items: center;
    color: #b08b7e;
    letter-spacing: 2px;
    font-size: 13px;
}
.fs-badge-moi {
    position: absolute;
    top: 10px; left: 10px;
    padding: 4px 10px;
    border-radius: 20px;
    background: var(--fs-terracotta);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.5px;
}
.fs-product h3 {
    margin: 0 0 4px;
    font-size: 15px;
    color: var(--fs-ink);
    line-height: 1.35;
    /* giới hạn 2 dòng */
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.fs-product .fs-cat-label {
    margin: 0 0 8px;
    font-size: 12px;
    color: #999;
}
.fs-product .price {
    margin: 0 0 12px;
    color: var(--fs-terracotta);
    font-size: 17px;
    font-weight: 700;
}
/* Điểm sao trung bình trên thẻ sản phẩm */
.fs-rating {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    margin: 0 0 10px;
    font-size: 12.5px;
    color: #999;
}
.fs-rating .fs-sao { color: #f0a500; letter-spacing: 2px; font-size: 14px; }
.fs-rating .fs-sao-rong { color: #d8d0ca; }
.fs-rating b { color: var(--fs-ink); font-size: 13px; }
.fs-rating .fs-so-dg { color: #999; }
.fs-product .btn {
    margin-top: auto;
    width: 100%;
    padding: 10px;
    border: none;
    border-radius: 8px;
    background: var(--fs-ink);
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    text-align: center;
    transition: background .2s;
}
.fs-product .btn:hover { background: var(--fs-terracotta); color: #fff; }

/* Thanh hành động thẻ sản phẩm: nền đen chia 2 nửa "Mua nhanh | Xem chi tiết"
   (theo thiết kế mẫu), kéo dính 2 biên + đáy thẻ và CHỈ hiển thị khi
   di chuột vào thẻ (hover) hoặc khi focus bằng bàn phím. */
.fs-actions {
    display: flex;
    align-items: stretch;
    margin: 12px -14px -14px; /* phủ trọn chiều rộng/đáy thẻ (bù padding 14px) */
    margin-top: auto;         /* luôn đẩy xuống đáy thẻ dù nội dung cao thấp */
    border-radius: 0 0 11px 11px;
    overflow: hidden;
    opacity: 0;
    visibility: hidden;
    transform: translateY(6px);
    transition: opacity .22s ease, transform .22s ease, visibility .22s;
    z-index: 3;
}
.fs-product:hover .fs-actions,
.fs-product:focus-within .fs-actions {
    opacity: 1;
    visibility: visible;
    transform: none;
}
/* Thiết bị cảm ứng (không có hover): luôn hiển thị thanh nút để bấm được */
@media (hover: none) {
    .fs-actions { opacity: 1; visibility: visible; transform: none; }
}
.fs-product h3 a { color: inherit; text-decoration: none; }
.fs-product h3 a:hover { color: var(--fs-terracotta); }
.fs-actions .fs-hd {
    flex: 1;
    display: inline-flex; align-items: center; justify-content: center;
    gap: 8px;
    min-height: 50px;
    border: none;
    background: #161616;
    color: #fff;
    font-size: 13.5px; font-weight: 600;
    text-decoration: none;
    cursor: pointer; white-space: nowrap;
    transition: background .2s, color .2s;
}
/* Vạch phân cách mảnh giữa 2 nửa như thiết kế mẫu */
.fs-actions .fs-hd + .fs-hd { border-left: 1px solid rgba(255, 255, 255, 0.22); }
.fs-actions .fs-hd:hover { background: var(--fs-terracotta); color: #fff; }
.fs-actions .fs-hd svg { width: 17px; height: 17px; flex: 0 0 auto; }
.fs-actions .fs-hd:disabled, .fs-actions .fs-hd.sp-disabled {
    background: #161616; color: #8d8d8d; cursor: not-allowed;
}

.fs-xem-tat-ca-wrap { text-align: center; margin-top: 26px; }
.fs-xem-tat-ca-wrap .fs-btn-outline {
    display: inline-block;
    padding: 12px 28px;
    border: 1.5px solid var(--fs-terracotta);
    border-radius: 8px;
    background: transparent;
    color: var(--fs-terracotta);
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    transition: background .2s, color .2s;
}
.fs-xem-tat-ca-wrap .fs-btn-outline:hover { background: var(--fs-terracotta); color: #fff; }

/* ---------- DẢI CTA ƯU ĐÃI (ảnh cửa hàng bên trái, chữ bên phải) ---------- */
.fs-promo {
    position: relative;
    margin: 10px 0 50px;
    padding: 48px 8% 48px 46%;
    border-radius: 18px;
    overflow: hidden;
    color: #fff;
    background: linear-gradient(120deg, rgba(122, 70, 57, 0.96), rgba(54, 30, 23, 0.96));
    text-align: center;
}
/* Ảnh cửa hàng bên trái, mép phải hoà mềm vào nền banner */
.fs-promo-anh {
    position: absolute;
    top: 0; left: 0; bottom: 0;
    width: 42%;
    -webkit-mask-image: linear-gradient(90deg, #000 65%, transparent 100%);
    mask-image: linear-gradient(90deg, #000 65%, transparent 100%);
}
.fs-promo-anh img {
    width: 100%; height: 100%;
    object-fit: cover;
    object-position: center;
    display: block;
}
/* Lớp phủ nâu giúp ảnh sáng hoà với nền tối của banner */
.fs-promo-anh::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, rgba(54, 30, 23, 0.30), rgba(122, 70, 57, 0.55) 80%, rgba(122, 70, 57, 0.92));
}
.fs-promo .fs-promo-eyebrow {
    color: #f0d9cf;
    font-weight: 700;
    letter-spacing: 3px;
    font-size: 12px;
    margin: 0 0 12px;
}
.fs-promo h2 {
    margin: 0 0 12px;
    font-size: clamp(22px, 3vw, 30px);
    font-weight: 800;
}
.fs-promo p {
    margin: 0 auto 24px;
    max-width: 560px;
    color: #f3e2d8;
    line-height: 1.7;
    font-size: 15px;
}
.fs-promo .fs-btn-light {
    display: inline-block;
    padding: 13px 30px;
    border: none;
    border-radius: 8px;
    background: #fff;
    color: var(--fs-terracotta-dark);
    font-size: 15px;
    font-weight: 700;
    text-decoration: none;
    transition: transform .2s, box-shadow .2s;
    box-shadow: 0 8px 18px rgba(0, 0, 0, 0.18);
}
.fs-promo .fs-btn-light:hover { transform: translateY(-2px); color: var(--fs-terracotta-dark); }

/* ---------- RESPONSIVE ---------- */
@media (max-width: 1000px) {
    .fs-features { grid-template-columns: repeat(2, 1fr); }
    .fs-hero-anh { width: 40%; }
    .fs-hero-inner { margin-left: 42%; padding: 48px 36px 44px 8px; }
}
@media (max-width: 760px) {
    .fs-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .fs-cat-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px; }
    /* Hero: ảnh nằm trên, chữ nằm dưới, căn giữa */
    .fs-hero { flex-direction: column; display: block; min-height: 0; }
    .fs-hero-anh {
        position: relative;
        width: 100%;
        height: 320px;
        -webkit-mask-image: linear-gradient(180deg, #000 72%, transparent 100%);
        mask-image: linear-gradient(180deg, #000 72%, transparent 100%);
    }
    .fs-hero-inner {
        margin: 0;
        max-width: none;
        padding: 8px 24px 44px;
        text-align: center;
        align-items: center;
    }
    .fs-hero-cta { justify-content: center; }
    /* Dải CTA ưu đãi: ảnh nằm trên, chữ nằm dưới */
    .fs-promo { padding: 0 6% 42px; }
    .fs-promo-anh {
        position: relative;
        width: auto;
        height: 250px;
        margin: 0 -6% 4px;
        -webkit-mask-image: linear-gradient(180deg, #000 72%, transparent 100%);
        mask-image: linear-gradient(180deg, #000 72%, transparent 100%);
    }
    .fs-promo-anh::after {
        background: linear-gradient(180deg, rgba(54, 30, 23, 0.30), rgba(122, 70, 57, 0.45) 70%, rgba(122, 70, 57, 0.92));
    }
}
@media (max-width: 480px) {
    .fs-grid { grid-template-columns: 1fr; }
    .fs-features { grid-template-columns: 1fr; }
    .fs-block-head { flex-direction: column; align-items: flex-start; }
    .fs-cat { padding: 8px 10px; }
    .fs-hero-anh { height: 260px; }
    .fs-hero h1 { letter-spacing: 2.5px; }
    .fs-hero .eyebrow { letter-spacing: 2px; }
    .fs-promo-anh { height: 210px; }
}

/* ---------- DẢI LED QUẢNG CÁO CHẠY LIÊN TỤC ---------- */
.fs-led {
    display: flex;
    align-items: center;
    overflow: hidden;
    height: 40px;
    margin: 0 0 46px;
    border-radius: 10px;
    background: linear-gradient(90deg, #1c1c1c, #2e2320 60%, #1c1c1c);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.16);
    user-select: none;
}
.fs-led-nhan {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 100%;
    padding: 0 14px;
    background: var(--fs-terracotta);
    color: #fff;
    font-size: 12.5px;
    font-weight: 800;
    letter-spacing: 0.6px;
    z-index: 1;
}
.fs-led-vung-truot {
    flex: 1;
    overflow: hidden;
    display: flex;
    align-items: center;
    -webkit-mask-image: linear-gradient(90deg, transparent, #000 4%, #000 96%, transparent);
    mask-image: linear-gradient(90deg, transparent, #000 4%, #000 96%, transparent);
}
.fs-led-chuoi {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 44px;
    padding-left: 24px;
    white-space: nowrap;
    animation: fs_led_chay 30s linear infinite;
}
.fs-led:hover .fs-led-chuoi { animation-play-state: paused; }
.fs-led-chuoi span {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #ffd9a8;
    font-size: 12.5px;
    font-weight: 600;
    letter-spacing: 0.4px;
}
.fs-led-chuoi span b { color: #fff; }
.fs-led-chuoi .led-sao { color: var(--fs-terracotta); font-size: 11px; }
@keyframes fs_led_chay {
    from { transform: translateX(0); }
    to   { transform: translateX(-50%); }
}
@media (prefers-reduced-motion: reduce) {
    .fs-led-chuoi { animation: none; }
}
@media (max-width: 760px) {
    .fs-led { height: 36px; margin: 0 0 34px; }
    .fs-led-chuoi { animation-duration: 22s; gap: 30px; }
    .fs-led-chuoi span { font-size: 11.5px; }
}

/* ---------- BẢNG QUẢNG CÁO (CAROUSEL) ---------- */
.fs-banner {
    position: relative;
    margin: 18px 0 8px;
    border-radius: 14px;
    overflow: hidden;
    height: clamp(160px, 18vw, 235px);
    box-shadow: 0 14px 32px rgba(41, 41, 41, 0.14);
    background: var(--fs-ink);
}
.fs-banner-slide {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    padding: 18px 7%;
    opacity: 0;
    transform: translateX(28px);
    transition: opacity .7s ease, transform .7s ease;
    pointer-events: none;
}
.fs-banner-slide.hoat-dong { opacity: 1; transform: none; pointer-events: auto; }
.fs-banner-slide::before,
.fs-banner-slide::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.07);
}
.fs-banner-slide::before {
    width: 220px; height: 220px;
    top: -90px; right: -50px;
    animation: fs_bay_nhe 9s ease-in-out infinite;
}
.fs-banner-slide::after {
    width: 140px; height: 140px;
    bottom: -70px; right: 24%;
    animation: fs_bay_nhe 11s ease-in-out infinite reverse;
}
@keyframes fs_bay_nhe {
    0%, 100% { transform: translateY(0); }
    50%      { transform: translateY(16px); }
}
.fs-banner-slide-1 { background: linear-gradient(115deg, #5d3227 0%, #7a4639 45%, #a35d4e 100%); }
.fs-banner-slide-2 { background: linear-gradient(115deg, #16352d 0%, #1f4a3e 50%, #2e6b5e 100%); }
.fs-banner-slide-3 { background: linear-gradient(115deg, #1e2440 0%, #2c3560 50%, #46538f 100%); }
/* Ảnh minh hoạ bên phải mỗi slide, mép trái hoà mềm vào nền */
.fs-banner-anh {
    position: absolute;
    top: 0; right: 0; bottom: 0;
    width: 36%;
    z-index: 0;
    -webkit-mask-image: linear-gradient(270deg, #000 68%, transparent 100%);
    mask-image: linear-gradient(270deg, #000 68%, transparent 100%);
}
.fs-banner-anh img {
    width: 100%; height: 100%;
    object-fit: cover;
    object-position: center top;
    display: block;
}
/* Lớp phủ màu theo từng slide để ảnh hoà với nền banner */
.fs-banner-anh::after {
    content: "";
    position: absolute;
    inset: 0;
}
.fs-banner-slide-1 .fs-banner-anh::after {
    background: linear-gradient(90deg, rgba(93, 50, 39, 0.95) 0%, rgba(122, 70, 57, 0.40) 50%, rgba(122, 70, 57, 0.15) 100%);
}
.fs-banner-slide-2 .fs-banner-anh::after {
    background: linear-gradient(90deg, rgba(22, 53, 45, 0.95) 0%, rgba(31, 74, 62, 0.40) 50%, rgba(31, 74, 62, 0.15) 100%);
}
.fs-banner-slide-3 .fs-banner-anh::after {
    background: linear-gradient(90deg, rgba(30, 36, 64, 0.95) 0%, rgba(44, 53, 96, 0.40) 50%, rgba(44, 53, 96, 0.15) 100%);
}
.fs-banner .noi-dung { position: relative; z-index: 1; max-width: 560px; }
.fs-banner .nhan {
    display: inline-block;
    margin: 0 0 10px;
    padding: 4px 12px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.35);
    color: #ffe9de;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.8px;
}
.fs-banner h2 {
    margin: 0 0 8px;
    color: #fff;
    font-size: clamp(20px, 2.7vw, 31px);
    line-height: 1.15;
    font-weight: 800;
}
.fs-banner p {
    margin: 0 0 14px;
    color: rgba(255, 255, 255, 0.85);
    font-size: clamp(12.5px, 1.3vw, 14.5px);
    line-height: 1.6;
    max-width: 480px;
}
.fs-banner .fs-btn-primary {
    font-size: 13px;
    padding: 10px 22px;
}
/* Icon nền lớn bên phải: lơ lửng nhẹ tạo cảm giác chuyển động */
.fs-banner-ico {
    /* ẩn icon trang trí — thay bằng ảnh thật bên phải slide */
    display: none;
    position: absolute;
    right: 9%;
    top: 50%;
    transform: translateY(-50%);
    font-size: clamp(54px, 7vw, 92px);
    color: rgba(255, 255, 255, 0.18);
    z-index: 1;
    animation: fs_luon_luot 4s ease-in-out infinite;
}
@keyframes fs_luon_luot {
    0%, 100% { transform: translateY(-50%); }
    50%      { transform: translateY(calc(-50% - 12px)); }
}
/* Chữ trượt vào từng phần mỗi khi banner bật lên */
.fs-banner-slide .nhan,
.fs-banner-slide h2,
.fs-banner-slide p,
.fs-banner-slide .fs-btn-primary {
    opacity: 0;
    transform: translateY(14px);
}
.fs-banner-slide.hoat-dong .nhan           { animation: fs_truot_len .5s .15s ease forwards; }
.fs-banner-slide.hoat-dong h2              { animation: fs_truot_len .5s .25s ease forwards; }
.fs-banner-slide.hoat-dong p               { animation: fs_truot_len .5s .35s ease forwards; }
.fs-banner-slide.hoat-dong .fs-btn-primary { animation: fs_truot_len .5s .45s ease forwards; }
@keyframes fs_truot_len {
    from { opacity: 0; transform: translateY(14px); }
    to   { opacity: 1; transform: translateY(0); }
}
.fs-banner-mui-ten {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    z-index: 2;
    width: 34px; height: 34px;
    display: grid;
    place-items: center;
    border: none;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.22);
    color: #fff;
    font-size: 13px;
    cursor: pointer;
    transition: background .2s;
}
.fs-banner-mui-ten:hover { background: rgba(255, 255, 255, 0.38); }
.fs-banner-mui-ten.truoc { left: 12px; }
.fs-banner-mui-ten.sau { right: 12px; }
.fs-banner-cham {
    position: absolute;
    left: 50%;
    bottom: 11px;
    transform: translateX(-50%);
    display: flex;
    gap: 7px;
    z-index: 2;
}
.fs-banner-dot {
    width: 8px; height: 8px;
    padding: 0;
    border: none;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.4);
    cursor: pointer;
    transition: width .25s, background .25s;
}
.fs-banner-dot.hoat-dong { width: 24px; background: #fff; }

/* ---------- NHÃN BÁN CHẠY TRÊN THẺ SẢN PHẨM ---------- */
.fs-badge-hot {
    position: absolute;
    top: 10px; left: 10px;
    padding: 4px 10px;
    border-radius: 20px;
    background: #d63e2b;
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.5px;
    z-index: 1;
}
.fs-da-ban {
    margin: 0 0 10px;
    font-size: 12.5px;
    color: #999;
}
.fs-da-ban b { color: #d63e2b; }

/* Voucher thu gọn: thẻ nhỏ hơn, font nhẹ hơn cho trang chủ gọn gàng */
.fs-voucher { margin: 0 0 34px; }
/* Tiêu đề phần voucher nhỏ gọn hơn các phần khác */
.fs-voucher .fs-block-head { margin: 0 0 14px; align-items: center; }
.fs-voucher .fs-block-head .fs-eyebrow { font-size: 10.5px; letter-spacing: 1.5px; margin: 0 0 2px; }
.fs-voucher .fs-block-head h2 { font-size: 18px; }
/* Cụm nút bên phải tiêu đề: link áp dụng + nút mở danh sách */
.fs-vc-head-ctas {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.fs-voucher .fs-xem-tat-ca { font-size: 12.5px; }
/* Nút bấm để mở / thu gọn danh sách voucher */
.fs-vc-toggle {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 14px;
    border: 1.5px solid var(--fs-terracotta);
    border-radius: 999px;
    background: #fff;
    color: var(--fs-terracotta);
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: background .2s, color .2s;
}
.fs-vc-toggle:hover { background: var(--fs-terracotta); color: #fff; }
.fs-vc-toggle i { transition: transform .25s; font-size: 11px; }
.fs-voucher.da-mo .fs-vc-toggle i { transform: rotate(180deg); }
/* Nội dung voucher: ẨN MẶC ĐỊNH — bấm mới hiển thị */
.fs-vc-khu-vuc { display: none; }
.fs-voucher.da-mo .fs-vc-khu-vuc { display: block; animation: fsVcHien .25s ease; }
@keyframes fsVcHien {
    from { opacity: 0; transform: translateY(-6px); }
    to   { opacity: 1; transform: none; }
}
.fs-voucher-nhom {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
    gap: 8px;
    margin-bottom: 10px;
}
.fs-voucher-nhom-tieu {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 0 0 6px;
    font-size: 12px;
    font-weight: 700;
    color: var(--fs-ink);
}
.fs-voucher-nhom-tieu i { color: var(--fs-terracotta); font-size: 12px; }
.fs-voucher-nhom-tieu small { font-weight: 400; color: #999; font-size: 10px; }
.fs-vc-the {
    position: relative;
    display: flex;
    align-items: stretch;
    border: 1px solid var(--fs-border);
    border-radius: 8px;
    background: #fff;
    overflow: hidden;
    transition: transform .2s, box-shadow .2s;
}
.fs-vc-the:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 12px rgba(41, 41, 41, 0.10);
}
/* viền trái phân biệt 2 loại mã */
.fs-vc-the.giam-gia { border-left: 3px solid var(--fs-terracotta); }
.fs-vc-the.van-chuyen { border-left: 3px solid #1f8a70; }
.fs-vc-trai {
    flex: 0 0 46px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 2px;
    background: var(--fs-cream);
    font-size: 14px;
    border-right: 2px dashed var(--fs-border);
}
.fs-vc-the.van-chuyen .fs-vc-trai { background: #eef6f3; color: #1f8a70; }
.fs-vc-the.giam-gia .fs-vc-trai { background: #f9eeea; color: var(--fs-terracotta); }
.fs-vc-trai small { font-size: 7.5px; letter-spacing: 0.5px; color: #999; }
.fs-vc-phai {
    flex: 1;
    min-width: 0;
    padding: 7px 9px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.fs-vc-gia-tri {
    font-size: 12px;
    font-weight: 800;
    color: var(--fs-ink);
    line-height: 1.3;
}
.fs-vc-dieu-kien {
    font-size: 10.5px;
    color: #777;
    line-height: 1.4;
}
.fs-vc-cot-ma {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 2px;
    flex-wrap: wrap;
}
.fs-vc-ma {
    padding: 2px 7px;
    border: 1.5px dashed var(--fs-terracotta);
    border-radius: 5px;
    background: #fdf7f5;
    font-family: "Courier New", monospace;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;
    color: var(--fs-terracotta-dark);
}
.fs-vc-the.van-chuyen .fs-vc-ma {
    border-color: #1f8a70;
    background: #f2faf7;
    color: #14574a;
}
.fs-vc-copy {
    padding: 3px 8px;
    border: none;
    border-radius: 5px;
    background: var(--fs-ink);
    color: #fff;
    font-size: 10.5px;
    font-weight: 600;
    cursor: pointer;
    transition: background .2s, transform .15s;
}
.fs-vc-copy:hover { background: var(--fs-terracotta); transform: translateY(-1px); }
.fs-vc-copy.da-copy { background: #1f8a70; }
.fs-vc-han {
    font-size: 10px;
    color: #a09a94;
}
.fs-vc-han b { color: #777; }
.fs-vc-trong {
    padding: 9px 12px;
    border: 1px dashed var(--fs-border);
    border-radius: 8px;
    background: var(--fs-cream);
    color: #999;
    font-size: 11.5px;
    text-align: center;
}

/* ---------- RESPONSIVE BANNER + VOUCHER ---------- */
@media (max-width: 760px) {
    .fs-banner { margin-top: 14px; border-radius: 12px; height: clamp(180px, 48vw, 210px); }
    .fs-banner-slide { padding: 14px 6%; }
    .fs-banner-slide .nhan,
    .fs-banner-slide h2,
    .fs-banner-slide p,
    .fs-banner-slide .fs-btn-primary { transform: translateY(0); opacity: 1; }
    .fs-banner p { max-width: 100%; }
    .fs-banner-ico { display: none; }
    .fs-voucher-nhom { grid-template-columns: 1fr; gap: 6px; }
    .fs-vc-trai { flex-basis: 40px; font-size: 12.5px; }
    .fs-vc-phai { padding: 6px 8px; }
    .fs-vc-head-ctas { width: 100%; justify-content: space-between; }
}
</style>

<!-- ===================== HERO ===================== -->
<section class="fs-hero">
    <div class="fs-hero-anh">
        <img src="<?= e($duong_dan_goc) ?>/uploads/san_pham/406b5bf6eafb333ad7296e0bcc3ab07d.jpg"
             alt="Bộ sưu tập mới Thu Đông 2026">
    </div>
    <div class="fs-hero-inner">
        <h1>Phong cách của bạn,<br>bắt đầu từ đây.</h1>
        <p class="eyebrow">BỘ SƯU TẬP MỚI — THU ĐÔNG 2026</p>
        <p class="fs-lead">
            Khám phá những trang phục được tuyển chọn kỹ lưỡng tại FASHION SHOP —
            từ áo thun mặc hằng ngày đến những thiết kế thanh lịch cho mọi dịp.
            Chất liệu tốt, kiểu dáng tinh tế, giá hợp lý.
        </p>
        <div class="fs-hero-cta">
            <a class="fs-btn-primary" href="<?= e($duong_dan_goc) ?>/san_pham.php">Mua sắm ngay</a>
            <a class="fs-btn-ghost" href="#fs-danh-muc">Xem danh mục</a>
        </div>
    </div>
</section>

<!-- ===================== BẢNG QUẢNG CÁO (CAROUSEL) ===================== -->
<section class="fs-banner" aria-label="Bảng quảng cáo">
    <div class="fs-banner-slide fs-banner-slide-1 hoat-dong">
        <div class="fs-banner-anh">
            <img src="<?= e($duong_dan_goc) ?>/uploads/san_pham/3a9ebc043f3315a49a2bccae7e63fa63.jpg" alt="Sale cuối tuần">
        </div>
        <i class="fa-solid fa-bolt fs-banner-ico"></i>
        <div class="noi-dung">
            <span class="nhan">🔥 FLASH SALE</span>
            <h2>Sale cuối tuần — giảm đến 50%</h2>
            <p>Dùng mã <b>SALE50</b> cho đơn từ 500.000đ hoặc <b>GIAM10</b> cho mọi đơn từ 200.000đ. Số lượng có hạn!</p>
            <a class="fs-btn-primary" href="<?= e($duong_dan_goc) ?>/san_pham.php">Mua sắm ngay</a>
        </div>
    </div>

    <div class="fs-banner-slide fs-banner-slide-2">
        <div class="fs-banner-anh">
            <img src="<?= e($duong_dan_goc) ?>/uploads/san_pham/1af55a2f9c8e76f729f7fd5feb5839da.jpg" alt="Miễn phí vận chuyển">
        </div>
        <i class="fa-solid fa-truck-fast fs-banner-ico"></i>
        <div class="noi-dung">
            <span class="nhan">🚚 MIỄN PHÍ VẬN CHUYỂN</span>
            <h2>Freeship mọi đơn từ 150.000đ</h2>
            <p>Nhập mã <b>FREESHIP</b> khi thanh toán — giao hàng toàn quốc nhanh chóng, đơn từ 500.000đ đã tự động freeship.</p>
            <a class="fs-btn-primary" href="#fs-voucher">Xem voucher</a>
        </div>
    </div>

    <div class="fs-banner-slide fs-banner-slide-3">
        <div class="fs-banner-anh">
            <img src="<?= e($duong_dan_goc) ?>/uploads/san_pham/dccb0de399d05222924237e0070ef555.jpg" alt="Hàng mới về">
        </div>
        <i class="fa-solid fa-shirt fs-banner-ico"></i>
        <div class="noi-dung">
            <span class="nhan">✨ HÀNG MỚI VỀ</span>
            <h2>Bộ sưu tập Thu Đông 2026</h2>
            <p>Áo thun, sơ mi, quần jeans và váy mới cập nhật mỗi tuần — chất liệu tốt, giá hợp lý, luôn có size cho bạn.</p>
            <a class="fs-btn-primary" href="<?= e($duong_dan_goc) ?>/san_pham.php">Khám phá ngay</a>
        </div>
    </div>

    <button type="button" class="fs-banner-mui-ten truoc" aria-label="Banner trước">
        <i class="fa-solid fa-chevron-left"></i>
    </button>
    <button type="button" class="fs-banner-mui-ten sau" aria-label="Banner sau">
        <i class="fa-solid fa-chevron-right"></i>
    </button>

    <div class="fs-banner-cham">
        <button type="button" class="fs-banner-dot hoat-dong" aria-label="Banner 1"></button>
        <button type="button" class="fs-banner-dot" aria-label="Banner 2"></button>
        <button type="button" class="fs-banner-dot" aria-label="Banner 3"></button>
    </div>
</section>

<!-- ===================== DẢI ƯU ĐIỂM ===================== -->
<section class="fs-features">
    <div class="fs-feature">
        <div class="fs-feature-ico">🚚</div>
        <div>
            <h3>Giao hàng toàn quốc</h3>
            <p>Miễn phí vận chuyển cho đơn hàng từ 500.000đ.</p>
        </div>
    </div>
    <div class="fs-feature">
        <div class="fs-feature-ico">🔒</div>
        <div>
            <h3>Thanh toán an toàn</h3>
            <p>Đa dạng phương thức, bảo mật tuyệt đối.</p>
        </div>
    </div>
    <div class="fs-feature">
        <div class="fs-feature-ico">↩️</div>
        <div>
            <h3>Đổi trả dễ dàng</h3>
            <p>Đổi trả trong 7 ngày, hoàn tiền minh bạch.</p>
        </div>
    </div>
    <div class="fs-feature">
        <div class="fs-feature-ico">🎁</div>
        <div>
            <h3>Ưu đãi thành viên</h3>
            <p>Tích điểm và giảm giá độc quyền cho tài khoản.</p>
        </div>
    </div>
</section>

<!-- ===================== DANH MỤC ===================== -->
<section class="fs-danh-muc" id="fs-danh-muc">
    <div class="fs-block-head">
        <div>
            <p class="fs-eyebrow">KHÁM PHÁ</p>
            <h2>Danh mục nổi bật</h2>
        </div>
        <a class="fs-xem-tat-ca" href="<?= e($duong_dan_goc) ?>/san_pham.php">Xem tất cả →</a>
    </div>

    <?php if (empty($danh_muc)): ?>
        <div class="panel">
            <p>Chưa có danh mục. Quản trị viên hãy thêm danh mục trong trang quản trị.</p>
        </div>
    <?php else: ?>
        <div class="fs-cat-grid">
            <?php foreach ($danh_muc as $i_dm => $dm): ?>
                <a class="fs-cat"
                   style="--i: <?= (int) $i_dm ?>"
                   href="<?= e($duong_dan_goc) ?>/san_pham.php?danh_muc=<?= (int) $dm['id'] ?>">
                    <div class="fs-cat-tile"><?= fs_icon_danh_muc($dm['ten_danh_muc']) ?></div>
                    <div class="fs-cat-van-ban">
                        <h3><?= e($dm['ten_danh_muc']) ?></h3>
                        <small><?= (int) $dm['so_luong'] ?> sản phẩm</small>
                    </div>
                    <span class="fs-cat-so"><?= (int) $dm['so_luong'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- ===================== SẢN PHẨM BÁN CHẠY NHẤT ===================== -->
<?php if (!empty($ban_chay)): ?>
<section class="fs-san-pham">
    <div class="fs-block-head">
        <div>
            <p class="fs-eyebrow">🔥 ƯA CHUỘN NHẤT</p>
            <h2>Sản phẩm bán chạy nhất</h2>
        </div>
        <a class="fs-xem-tat-ca" href="<?= e($duong_dan_goc) ?>/san_pham.php">Xem tất cả →</a>
    </div>

    <div class="fs-grid">
        <?php foreach ($ban_chay as $sp): ?>
            <?php $anh_chinh_sp = duong_dan_anh_sp($anh_map['chinh'][(int) $sp['id']] ?? null, $duong_dan_goc); ?>
            <article class="fs-product"
                     data-ten="<?= e($sp['ten_san_pham']) ?>"
                     data-gia="<?= e(tien($sp['gia'])) ?>"
                     data-anh="<?= e($anh_chinh_sp ?? '') ?>"
                     data-bien-the="<?= e(json_encode($bien_the_map[(int) $sp['id']] ?? [])) ?>">
                <div class="fs-product-media">
                    <span class="fs-badge-hot">🔥 BÁN CHẠY</span>
                    <?php if ($anh_chinh_sp !== null): ?>
                        <img
                            src="<?= e($anh_chinh_sp) ?>"
                            alt="<?= e($sp['ten_san_pham']) ?>"
                            loading="lazy"
                        >
                    <?php else: ?>
                        <div class="placeholder">FASHION SHOP</div>
                    <?php endif; ?>
                </div>

                <?php $ds_anh_sp = array_slice($anh_map['ds'][(int) $sp['id']] ?? [], 0, 4); ?>
                <?php if (count($ds_anh_sp) > 1): ?>
                    <div class="fs-anh-nho" role="group" aria-label="Ảnh của <?= e($sp['ten_san_pham']) ?>">
                        <?php foreach ($ds_anh_sp as $k_anh => $ten_anh_nho):
                            $url_anh_nho = duong_dan_anh_sp($ten_anh_nho, $duong_dan_goc);
                            if ($url_anh_nho === null) continue; ?>
                            <button type="button"
                                    class="fs-anh-vong<?= $k_anh === 0 ? ' dang-chon' : '' ?>"
                                    data-anh="<?= e($url_anh_nho) ?>"
                                    aria-label="Xem ảnh <?= (int) $k_anh + 1 ?>">
                                <img src="<?= e($url_anh_nho) ?>" alt="" loading="lazy">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h3><a href="<?= e($duong_dan_goc) ?>/chi_tiet.php?id=<?= (int)$sp['id'] ?>"><?= e($sp['ten_san_pham']) ?></a></h3>
                <p class="fs-cat-label">
                    <?= e($ten_danh_muc[(int) ($sp['danh_muc_id'] ?? 0)] ?? 'Chưa phân loại') ?>
                </p>
                <?php $dg_sp = $danh_gia_map[(int) $sp['id']] ?? null; ?>
                <p class="fs-rating">
                    <?php if ($dg_sp && $dg_sp['so_dg'] > 0): ?>
                        <span class="fs-sao"><?= ve_sao_diem((float) $dg_sp['diem_tb']) ?></span>
                        <b><?= e(number_format($dg_sp['diem_tb'], 1)) ?></b>
                        <span class="fs-so-dg">(<?= (int) $dg_sp['so_dg'] ?> đánh giá)</span>
                    <?php else: ?>
                        <span class="fs-sao fs-sao-rong">☆☆☆☆☆</span>
                        <span class="fs-so-dg">Chưa có đánh giá</span>
                    <?php endif; ?>
                </p>
                <p class="fs-da-ban">
                    Đã bán <b><?= (int) $sp['da_ban'] ?></b> sản phẩm
                </p>
                <p class="price"><?= tien($sp['gia']) ?></p>

                <?php $con_hang = (int)($sp['so_luong'] ?? 0) > 0; ?>
                <div class="fs-actions">
                    <?php if ($con_hang): ?>
                        <button type="button" class="fs-hd"
                                onclick="mnMoModal(this.closest('[data-bien-the]'),'mua_ngay')"
                                title="Mua nhanh" aria-label="Mua nhanh">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h2.5l2.2 13.2a2 2 0 0 0 2 1.8h8.6a2 2 0 0 0 2-1.7L21 7H6"/></svg>
                            Mua nhanh
                        </button>
                    <?php else: ?>
                        <button type="button" class="fs-hd sp-disabled" disabled
                                title="Sản phẩm đã hết hàng" aria-label="Hết hàng">Hết hàng</button>
                    <?php endif; ?>
                    <a class="fs-hd" href="<?= e($duong_dan_goc) ?>/chi_tiet.php?id=<?= (int)$sp['id'] ?>"
                       title="Xem chi tiết" aria-label="Xem chi tiết">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        Xem chi tiết
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ===================== DẢI LED QUẢNG CÁO CHẠY LIÊN TỤC ===================== -->
<section class="fs-led" aria-label="Thông báo cửa hàng">
    <span class="fs-led-nhan"><i class="fa-solid fa-bullhorn"></i> SHOP</span>
    <div class="fs-led-vung-truot">
        <div class="fs-led-chuoi">
            <span>🚚 <b>Miễn phí giao hàng</b> cho đơn từ 500.000đ toàn quốc</span>
            <span class="led-sao">✦</span>
            <span>🔥 Flash sale — dùng mã <b>SALE50</b> giảm đến 50%</span>
            <span class="led-sao">✦</span>
            <span>↩️ Đổi trả miễn phí trong <b>7 ngày</b>, hoàn tiền minh bạch</span>
            <span class="led-sao">✦</span>
            <span>✨ Hàng mới cập nhật <b>mỗi tuần</b> — luôn đủ size</span>
            <span class="led-sao">✦</span>
            <span>🎁 Tích điểm thành viên, ưu đãi độc quyền mỗi tháng</span>
            <span class="led-sao">✦</span>
            <span>☎️ Hotline hỗ trợ <b>0971 128 774</b> — 8h đến 21h hằng ngày</span>
            <span class="led-sao">✦</span>
            <span>💯 Chất liệu chọn lọc, may chắc tay, giá xưởng tại FASHION SHOP</span>
            <span class="led-sao">✦</span>
            <!-- bản copy thứ hai để vòng chạy liền mạch, không bị đứt -->
            <span aria-hidden="true">🚚 <b>Miễn phí giao hàng</b> cho đơn từ 500.000đ toàn quốc</span>
            <span class="led-sao" aria-hidden="true">✦</span>
            <span aria-hidden="true">🔥 Flash sale — dùng mã <b>SALE50</b> giảm đến 50%</span>
            <span class="led-sao" aria-hidden="true">✦</span>
            <span aria-hidden="true">↩️ Đổi trả miễn phí trong <b>7 ngày</b>, hoàn tiền minh bạch</span>
            <span class="led-sao" aria-hidden="true">✦</span>
            <span aria-hidden="true">✨ Hàng mới cập nhật <b>mỗi tuần</b> — luôn đủ size</span>
            <span class="led-sao" aria-hidden="true">✦</span>
            <span aria-hidden="true">🎁 Tích điểm thành viên, ưu đãi độc quyền mỗi tháng</span>
            <span class="led-sao" aria-hidden="true">✦</span>
            <span aria-hidden="true">☎️ Hotline hỗ trợ <b>0971 128 774</b> — 8h đến 21h hằng ngày</span>
            <span class="led-sao" aria-hidden="true">✦</span>
            <span aria-hidden="true">💯 Chất liệu chọn lọc, may chắc tay, giá xưởng tại FASHION SHOP</span>
            <span class="led-sao" aria-hidden="true">✦</span>
        </div>
    </div>
</section>

<!-- ===================== SẢN PHẨM MỚI ===================== -->
<section class="fs-san-pham">
    <div class="fs-block-head">
        <div>
            <p class="fs-eyebrow">MỚI NHẤT</p>
            <h2>Sản phẩm mới về</h2>
        </div>
        <a class="fs-xem-tat-ca" href="<?= e($duong_dan_goc) ?>/san_pham.php">Xem tất cả →</a>
    </div>

    <?php if (empty($san_pham)): ?>
        <div class="panel">
            <p>Chưa có sản phẩm. Quản trị viên hãy thêm sản phẩm trong trang quản trị.</p>
            <a class="btn" href="<?= e($duong_dan_goc) ?>/san_pham.php">Xem tất cả sản phẩm</a>
        </div>
    <?php else: ?>
        <div class="fs-grid">
            <?php foreach ($san_pham as $sp): ?>
                <?php $anh_chinh_sp = duong_dan_anh_sp($anh_map['chinh'][(int) $sp['id']] ?? null, $duong_dan_goc); ?>
                <article class="fs-product"
                         data-ten="<?= e($sp['ten_san_pham']) ?>"
                         data-gia="<?= e(tien($sp['gia'])) ?>"
                         data-anh="<?= e($anh_chinh_sp ?? '') ?>"
                         data-bien-the="<?= e(json_encode($bien_the_map[(int) $sp['id']] ?? [])) ?>">
                    <div class="fs-product-media">
                        <span class="fs-badge-moi">MỚI</span>
                        <?php if ($anh_chinh_sp !== null): ?>
                            <img
                                src="<?= e($anh_chinh_sp) ?>"
                                alt="<?= e($sp['ten_san_pham']) ?>"
                                loading="lazy"
                            >
                        <?php else: ?>
                            <div class="placeholder">FASHION SHOP</div>
                        <?php endif; ?>
                    </div>

                    <?php $ds_anh_sp = array_slice($anh_map['ds'][(int) $sp['id']] ?? [], 0, 4); ?>
                    <?php if (count($ds_anh_sp) > 1): ?>
                        <div class="fs-anh-nho" role="group" aria-label="Ảnh của <?= e($sp['ten_san_pham']) ?>">
                            <?php foreach ($ds_anh_sp as $k_anh => $ten_anh_nho):
                                $url_anh_nho = duong_dan_anh_sp($ten_anh_nho, $duong_dan_goc);
                                if ($url_anh_nho === null) continue; ?>
                                <button type="button"
                                        class="fs-anh-vong<?= $k_anh === 0 ? ' dang-chon' : '' ?>"
                                        data-anh="<?= e($url_anh_nho) ?>"
                                        aria-label="Xem ảnh <?= (int) $k_anh + 1 ?>">
                                    <img src="<?= e($url_anh_nho) ?>" alt="" loading="lazy">
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <h3><a href="<?= e($duong_dan_goc) ?>/chi_tiet.php?id=<?= (int)$sp['id'] ?>"><?= e($sp['ten_san_pham']) ?></a></h3>
                    <p class="fs-cat-label">
                        <?= e($ten_danh_muc[(int) ($sp['danh_muc_id'] ?? 0)] ?? 'Chưa phân loại') ?>
                    </p>
                    <?php $dg_sp = $danh_gia_map[(int) $sp['id']] ?? null; ?>
                    <p class="fs-rating">
                        <?php if ($dg_sp && $dg_sp['so_dg'] > 0): ?>
                            <span class="fs-sao"><?= ve_sao_diem((float) $dg_sp['diem_tb']) ?></span>
                            <b><?= e(number_format($dg_sp['diem_tb'], 1)) ?></b>
                            <span class="fs-so-dg">(<?= (int) $dg_sp['so_dg'] ?> đánh giá)</span>
                        <?php else: ?>
                            <span class="fs-sao fs-sao-rong">☆☆☆☆☆</span>
                            <span class="fs-so-dg">Chưa có đánh giá</span>
                        <?php endif; ?>
                    </p>
                    <p class="price"><?= tien($sp['gia']) ?></p>

                    <?php $con_hang = (int)($sp['so_luong'] ?? 0) > 0; ?>
                    <div class="fs-actions">
                        <?php if ($con_hang): ?>
                            <button type="button" class="fs-hd"
                                    onclick="mnMoModal(this.closest('[data-bien-the]'),'mua_ngay')"
                                    title="Mua nhanh" aria-label="Mua nhanh">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h2.5l2.2 13.2a2 2 0 0 0 2 1.8h8.6a2 2 0 0 0 2-1.7L21 7H6"/></svg>
                                Mua nhanh
                            </button>
                        <?php else: ?>
                            <button type="button" class="fs-hd sp-disabled" disabled
                                    title="Sản phẩm đã hết hàng" aria-label="Hết hàng">Hết hàng</button>
                        <?php endif; ?>
                        <a class="fs-hd" href="<?= e($duong_dan_goc) ?>/chi_tiet.php?id=<?= (int)$sp['id'] ?>"
                           title="Xem chi tiết" aria-label="Xem chi tiết">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            Xem chi tiết
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="fs-xem-tat-ca-wrap">
            <a class="fs-btn-outline" href="<?= e($duong_dan_goc) ?>/san_pham.php">
                Xem tất cả sản phẩm
            </a>
        </div>
    <?php endif; ?>
</section>

<!-- ===================== BẢNG VOUCHER ===================== -->
<section class="fs-voucher" id="fs-voucher">
    <div class="fs-block-head">
        <div>
            <p class="fs-eyebrow">🎁 ƯU ĐÃI HÔM NAY</p>
            <h2>Voucher dành cho bạn</h2>
        </div>
        <div class="fs-vc-head-ctas">
            <a class="fs-xem-tat-ca" href="<?= e($duong_dan_goc) ?>/thanh_toan.php">Áp dụng khi thanh toán →</a>
            <button type="button" class="fs-vc-toggle" aria-expanded="false" aria-controls="fs-vc-noi-dung"
                    title="Bấm để mở / thu gọn danh sách voucher">
                <span class="fs-vc-toggle-chu">Xem voucher</span>
                <i class="fa-solid fa-chevron-down"></i>
            </button>
        </div>
    </div>

    <!-- Nội dung voucher: ẨN MẶC ĐỊNH — bấm nút "Xem voucher" (hoặc tiêu đề) mới hiển thị -->
    <div class="fs-vc-khu-vuc" id="fs-vc-noi-dung">
    <?php if (empty($voucher_ds)): ?>
        <div class="fs-vc-trong">
            Hiện chưa có voucher nào. Hãy quay lại sau nhé!
        </div>
    <?php else: ?>

        <?php if (!empty($voucher_giam_gia)): ?>
            <p class="fs-voucher-nhom-tieu">
                <i class="fa-solid fa-tags"></i>
                Mã giảm giá
                <small>— trừ trực tiếp vào tiền hàng</small>
            </p>
            <div class="fs-voucher-nhom">
                <?php foreach ($voucher_giam_gia as $vc): ?>
                    <div class="fs-vc-the giam-gia">
                        <div class="fs-vc-trai">
                            <i class="fa-solid fa-percent"></i>
                            <small>GIẢM GIÁ</small>
                        </div>
                        <div class="fs-vc-phai">
                            <span class="fs-vc-gia-tri"><?= e(voucher_mo_ta_gia_tri($vc)) ?></span>
                            <span class="fs-vc-dieu-kien">
                                <?= $vc['don_toi_thieu'] > 0
                                    ? 'Áp dụng cho đơn từ ' . tien($vc['don_toi_thieu'])
                                    : 'Áp dụng cho mọi đơn hàng' ?>
                            </span>
                            <span class="fs-vc-han">
                                HSD: <b><?= $vc['ngay_het_han'] !== null ? e(date('d/m/Y', strtotime((string) $vc['ngay_het_han']))) : 'Không giới hạn' ?></b>
                                · <?= (int) $vc['so_luong'] > 0
                                    ? 'Còn lại: ' . ((int) $vc['so_luong'] - (int) $vc['da_dung']) . ' lượt'
                                    : 'Số lượt không giới hạn' ?>
                            </span>
                            <div class="fs-vc-cot-ma">
                                <code class="fs-vc-ma"><?= e($vc['ma']) ?></code>
                                <button type="button" class="fs-vc-copy" data-ma="<?= e($vc['ma']) ?>">Sao chép</button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($voucher_van_chuyen)): ?>
            <p class="fs-voucher-nhom-tieu">
                <i class="fa-solid fa-truck-fast"></i>
                Mã vận chuyển
                <small>— giảm / miễn phí ship</small>
            </p>
            <div class="fs-voucher-nhom">
                <?php foreach ($voucher_van_chuyen as $vc): ?>
                    <div class="fs-vc-the van-chuyen">
                        <div class="fs-vc-trai">
                            <i class="fa-solid fa-truck-fast"></i>
                            <small>VẬN CHUYỂN</small>
                        </div>
                        <div class="fs-vc-phai">
                            <span class="fs-vc-gia-tri"><?= e(voucher_mo_ta_gia_tri($vc)) ?></span>
                            <span class="fs-vc-dieu-kien">
                                <?= $vc['don_toi_thieu'] > 0
                                    ? 'Áp dụng cho đơn từ ' . tien($vc['don_toi_thieu'])
                                    : 'Áp dụng cho mọi đơn hàng' ?>
                            </span>
                            <span class="fs-vc-han">
                                HSD: <b><?= $vc['ngay_het_han'] !== null ? e(date('d/m/Y', strtotime((string) $vc['ngay_het_han']))) : 'Không giới hạn' ?></b>
                                · <?= (int) $vc['so_luong'] > 0
                                    ? 'Còn lại: ' . ((int) $vc['so_luong'] - (int) $vc['da_dung']) . ' lượt'
                                    : 'Số lượt không giới hạn' ?>
                            </span>
                            <div class="fs-vc-cot-ma">
                                <code class="fs-vc-ma"><?= e($vc['ma']) ?></code>
                                <button type="button" class="fs-vc-copy" data-ma="<?= e($vc['ma']) ?>">Sao chép</button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="fs-vc-trong" style="border-style: solid; background: #fff; color: #777;">
            💡 Nhấn <b>Sao chép</b> rồi dán mã vào ô voucher khi thanh toán.
            Phí vận chuyển hiện tại là <b>30.000đ</b> — miễn phí cho đơn từ 500.000đ.
        </div>

    <?php endif; ?>
    </div><!-- /.fs-vc-khu-vuc -->
</section>

<!-- ===================== DẢI CTA ƯU ĐÃI ===================== -->
<section class="fs-promo">
    <div class="fs-promo-anh">
        <img src="<?= e($duong_dan_goc) ?>/images/cua-hang-quan-ao.webp" alt="Cửa hàng FASHION SHOP">
    </div>
    <p class="fs-promo-eyebrow">ƯU ĐÃI THÀNH VIÊN</p>
    <h2>Đăng ký tài khoản — nhận ưu đãi độc quyền</h2>
    <p>
        Tạo tài khoản FASHION SHOP để theo dõi đơn hàng, lưu sản phẩm yêu thích,
        tích điểm và nhận thông báo ưu đãi sớm nhất trước mọi người.
    </p>
    <a class="fs-btn-light" href="<?= e($duong_dan_goc) ?>/dang_ky.php">Đăng ký ngay — miễn phí</a>
</section>

<script>
/* ===== BẢNG QUẢNG CÁO: TỰ CHẠY LIÊN TỤC + nút trước/sau + chấm trang =====
   Lưu ý: KHÔNG dừng khi rê chuột vào banner (để banner luôn tự chạy).
   Chỉ dừng khi người dùng chủ động bấm nút / chấm, rồi tự chạy lại sau 8 giây. */
(function () {
    const banner = document.querySelector('.fs-banner');
    if (!banner) return;

    const slides = banner.querySelectorAll('.fs-banner-slide');
    const dots   = banner.querySelectorAll('.fs-banner-dot');
    let viTri = 0, boHut = null;

    function di(i) {
        viTri = (i + slides.length) % slides.length;
        slides.forEach((s, k) => s.classList.toggle('hoat-dong', k === viTri));
        dots.forEach((d, k) => d.classList.toggle('hoat-dong', k === viTri));
    }

    function chay() {
        clearInterval(boHut);
        boHut = setInterval(() => di(viTri + 1), 4000);
    }

    function cham_tay() {
        // Người dùng vừa tương tác: tạm dừng 8 giây rồi tự chạy tiếp
        clearInterval(boHut);
        boHut = setInterval(() => di(viTri + 1), 8000);
    }

    banner.querySelectorAll('.fs-banner-dot').forEach((d, k) => {
        d.addEventListener('click', () => { di(k); cham_tay(); });
    });
    banner.querySelector('.fs-banner-mui-ten.truoc').addEventListener('click', () => { di(viTri - 1); cham_tay(); });
    banner.querySelector('.fs-banner-mui-ten.sau').addEventListener('click', () => { di(viTri + 1); cham_tay(); });

    // Vuốt ngang trên điện thoại để đổi banner
    let vi_tri_cham = 0;
    banner.addEventListener('touchstart', (e) => {
        vi_tri_cham = e.changedTouches[0].clientX;
    }, { passive: true });
    banner.addEventListener('touchend', (e) => {
        const do_lech = e.changedTouches[0].clientX - vi_tri_cham;
        if (Math.abs(do_lech) > 40) {
            di(viTri + (do_lech < 0 ? 1 : -1));
            cham_tay();
        }
    }, { passive: true });

    chay();
})();

/* ===== VOUCHER: sao chép mã vào bộ nhớ tạm ===== */
document.querySelectorAll('.fs-vc-copy').forEach(btn => {
    btn.addEventListener('click', async () => {
        const ma = btn.dataset.ma || '';

        try {
            await navigator.clipboard.writeText(ma);
        } catch (e) {
            // Cách cũ cho trình duyệt không hỗ trợ clipboard API
            const tam = document.createElement('textarea');
            tam.value = ma;
            tam.style.position = 'fixed';
            tam.style.opacity = '0';
            document.body.appendChild(tam);
            tam.select();
            document.execCommand('copy');
            tam.remove();
        }

        const chu_goc = btn.textContent;
        btn.textContent = 'Đã sao chép ✓';
        btn.classList.add('da-copy');
        setTimeout(() => {
            btn.textContent = chu_goc;
            btn.classList.remove('da-copy');
        }, 1800);
    });
});

/* ===== VOUCHER TRANG CHỦ: ẨN MẶC ĐỊNH — BẤM NÚT / TIÊU ĐỀ MỚI MỞ ===== */
(function () {
    const khuVuc = document.getElementById('fs-voucher');
    if (!khuVuc) return;

    const nut = khuVuc.querySelector('.fs-vc-toggle');
    if (!nut) return;

    // Cập nhật trạng thái mở/thu: class trên section + chữ trên nút + aria
    function datTrangThai(mo) {
        khuVuc.classList.toggle('da-mo', mo);
        nut.setAttribute('aria-expanded', mo ? 'true' : 'false');
        const chu = nut.querySelector('.fs-vc-toggle-chu');
        if (chu) chu.textContent = mo ? 'Thu gọn' : 'Xem voucher';
    }

    // Bấm nút toggle -> mở / thu gọn
    nut.addEventListener('click', function (e) {
        e.stopPropagation(); // tránh lặp 2 lần vì nút nằm trong tiêu đề cũng bắt click
        datTrangThai(!khuVuc.classList.contains('da-mo'));
    });

    // Bấm vào cả hàng tiêu đề cũng mở/thu (trừ link "Áp dụng khi thanh toán")
    const head = khuVuc.querySelector('.fs-block-head');
    if (head) {
        head.addEventListener('click', function (e) {
            if (e.target.closest('a')) return;
            datTrangThai(!khuVuc.classList.contains('da-mo'));
        });
    }

    // Banner slide "Xem voucher" hoặc link nào trỏ tới #fs-voucher -> tự mở trước khi cuộn tới
    document.querySelectorAll('a[href="#fs-voucher"]').forEach(function (a) {
        a.addEventListener('click', function () { datTrangThai(true); });
    });
    if (window.location.hash === '#fs-voucher') datTrangThai(true);
})();

/* ===== HIỆU ỨNG DANH MỤC: XUẤT HIỆN LẦN LƯỢT KHI CUỘN TỚI ===== */
(function () {
    const khu = document.getElementById('fs-danh-muc');
    if (!khu) return;

    // Người dùng bật giảm chuyển động -> không ẩn gì, không chạy hiệu ứng
    const giamChuyenDong = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (giamChuyenDong || !('IntersectionObserver' in window)) return;

    // Chỉ ẩn pill sau khi chắc chắn có observer để "mở" lại (không JS = vẫn thấy nội dung)
    khu.classList.add('fs-cho-hien');

    const quanSat = new IntersectionObserver(function (cacMuc) {
        cacMuc.forEach(function (muc) {
            if (!muc.isIntersecting) return;
            khu.classList.remove('fs-cho-hien');
            khu.classList.add('fs-da-hien'); // kích hoạt animation stagger (delay 70ms/pill)
            quanSat.disconnect();            // chỉ chạy hiệu ứng một lần
        });
    }, { threshold: 0.2 });

    quanSat.observe(khu);
})();

/* ===== ẢNH NHỎ TRÊN THẺ SẢN PHẨM: BẤM ĐỂ ĐỔI ẢNH CHÍNH ===== */
document.addEventListener('click', function (e) {
    const vong = e.target.closest('.fs-anh-vong');
    if (!vong) return;

    const the = vong.closest('.fs-product');
    const url = vong.getAttribute('data-anh');
    if (!the || !url) return;

    const khung = the.querySelector('.fs-product-media');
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

    // Modal "Mua nhanh" đọc ảnh từ data-anh của thẻ -> cập nhật theo ảnh đang xem
    the.setAttribute('data-anh', url);

    // Vòng đang chọn sáng lên, bỏ chọn các vòng khác trong cùng thẻ
    the.querySelectorAll('.fs-anh-vong').forEach(function (b) {
        b.classList.remove('dang-chon');
    });
    vong.classList.add('dang-chon');
});
</script>

<?php require __DIR__ . '/giao_dien/modal_bien_the.php'; ?>
<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>