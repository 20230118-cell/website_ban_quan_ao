<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/cau_hinh/ket_noi.php';

 $tieu_de = 'Chi tiết sản phẩm';
 $duong_dan_goc = '/website_ban_quan_ao';

// Lấy ID sản phẩm từ URL
 $id = max(0, (int)($_GET['id'] ?? 0));

 $stmt = $conn->prepare(
    'SELECT s.*, d.ten_danh_muc
     FROM san_pham s
     LEFT JOIN danh_muc d ON d.id = s.danh_muc_id
     WHERE s.id = ?'
);
 $stmt->execute([$id]);
 $sp = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sp) {
    http_response_code(404);
    require __DIR__ . '/giao_dien/dau_trang.php';
    ?>
    <section class="panel" style="text-align:center;max-width:460px;">
        <div style="width:84px;height:84px;margin:0 auto 16px;display:grid;place-items:center;border-radius:50%;background:var(--mau-nen,#f7f3ef);color:#c9a99a;">
            <svg viewBox="0 0 24 24" width="44" height="44" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
        </div>
        <h1 style="margin:0 0 8px;">Không tìm thấy sản phẩm</h1>
        <p style="color:#777;margin:0 0 22px;">Sản phẩm bạn tìm không tồn tại hoặc đã bị xóa khỏi cửa hàng.</p>
        <a class="btn" href="<?= e($duong_dan_goc) ?>/san_pham.php">Quay lại danh sách sản phẩm</a>
    </section>
    <?php
    require __DIR__ . '/giao_dien/chan_trang.php';
    exit;
}

 $tieu_de = $sp['ten_san_pham'];

// Lấy biến thể: kich_thuoc + mau_sac + so_luong
 $stmt_bt = $conn->prepare(
    'SELECT bt.id AS bien_the_id, bt.so_luong,
            bt.kich_thuoc_id, kt.ten AS ten_kich_thuoc,
            bt.mau_sac_id,    ms.ten AS ten_mau_sac, ms.ma_mau
     FROM san_pham_bien_the bt
     LEFT JOIN kich_thuoc kt ON kt.id = bt.kich_thuoc_id
     LEFT JOIN mau_sac    ms ON ms.id = bt.mau_sac_id
     WHERE bt.san_pham_id = ?
     ORDER BY kt.thu_tu, ms.thu_tu'
);
 $stmt_bt->execute([$id]);
 $bien_the = $stmt_bt->fetchAll(PDO::FETCH_ASSOC);

// Tổng tồn kho = SUM(variants) (san_pham.so_luong đã được sync)
 $tong_ton = (int) $sp['so_luong'];

// ===== NHIỀU ẢNH SẢN PHẨM: nạp thư viện ảnh của sản phẩm =====
// Ưu tiên bảng san_pham_anh; nếu DB chưa nâng cấp thì fallback về cột anh cũ.
 $anh_dai_dien = !empty($sp['anh']) ? basename((string) $sp['anh']) : null;
 $thu_vien_anh = $anh_dai_dien ? [$anh_dai_dien] : [];
try {
    $stmt_anh_ct = $conn->prepare(
        'SELECT ten_anh, la_anh_chinh
         FROM san_pham_anh
         WHERE san_pham_id = ?
         ORDER BY la_anh_chinh DESC, thu_tu ASC, id ASC'
    );
    $stmt_anh_ct->execute([$id]);
    $ds_anh_ct = $stmt_anh_ct->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($ds_anh_ct)) {
        $thu_vien_anh = [];
        foreach ($ds_anh_ct as $row_anh) {
            $thu_vien_anh[] = basename((string) $row_anh['ten_anh']);
            if ((int) $row_anh['la_anh_chinh'] === 1) {
                $anh_dai_dien = basename((string) $row_anh['ten_anh']);
            }
        }
        // Không có ảnh nào được đánh dấu chính -> lấy ảnh đầu tiên làm đại diện
        if ($anh_dai_dien === null && !empty($thu_vien_anh)) {
            $anh_dai_dien = $thu_vien_anh[0];
        }
        // Đưa ảnh chính lên đầu danh sách
        if ($anh_dai_dien !== null) {
            $thu_vien_anh = array_values(array_unique(
                array_merge([$anh_dai_dien], $thu_vien_anh)
            ));
        }
    }
} catch (Throwable $e) {
    // bảng chưa tồn tại -> giữ ảnh từ cột cũ
}

// Phân loại chế độ hiển thị
 $co_size = false; // có biến thể dùng size
 $co_mau  = false; // có biến thể dùng màu
 $don_gian = false; // 1 biến thể mặc định (không size/màu)
foreach ($bien_the as $bt) {
    if ($bt['kich_thuoc_id'] !== null) $co_size = true;
    if ($bt['mau_sac_id']    !== null) $co_mau  = true;
}
if (count($bien_the) === 1 && $bien_the[0]['kich_thuoc_id'] === null && $bien_the[0]['mau_sac_id'] === null) {
    $don_gian = true;
}

// Build danh sách size/màu để hiển thị (duy nhất, theo thứ tự)
 $danh_sach_size = [];
 $danh_sach_mau  = [];
foreach ($bien_the as $bt) {
    if ($bt['kich_thuoc_id'] !== null && !isset($danh_sach_size[$bt['kich_thuoc_id']])) {
        $danh_sach_size[$bt['kich_thuoc_id']] = $bt['ten_kich_thuoc'];
    }
    if ($bt['mau_sac_id'] !== null && !isset($danh_sach_mau[$bt['mau_sac_id']])) {
        $danh_sach_mau[$bt['mau_sac_id']] = ['ten' => $bt['ten_mau_sac'], 'ma_mau' => $bt['ma_mau']];
    }
}

require __DIR__ . '/giao_dien/dau_trang.php';

/* =========================================================
   ĐÁNH GIÁ SẢN PHẨM
========================================================= */

// Thống kê điểm trung bình + số lượng đánh giá hiển thị
 $tk_stmt = $conn->prepare(
    "SELECT AVG(so_sao) AS diem_tb, COUNT(*) AS so_luong,
            SUM(so_sao = 5) AS s5, SUM(so_sao = 4) AS s4, SUM(so_sao = 3) AS s3,
            SUM(so_sao = 2) AS s2, SUM(so_sao = 1) AS s1
     FROM danh_gia
     WHERE san_pham_id = ? AND trang_thai = 'hien_thi'"
);
 $tk_stmt->execute([$id]);
 $dg_thong_ke = $tk_stmt->fetch(PDO::FETCH_ASSOC);

 $dg_so_luong = (int) ($dg_thong_ke['so_luong'] ?? 0);
 $dg_diem_tb  = $dg_so_luong > 0 ? round((float) $dg_thong_ke['diem_tb'], 1) : 0.0;

// Danh sách đánh giá đang hiển thị (kèm tên người đánh giá)
 $dg_stmt = $conn->prepare(
    "SELECT dg.id, dg.so_sao, dg.binh_luan, dg.ngay_tao, dg.nguoi_dung_id,
            nd.ho_ten
     FROM danh_gia dg
     JOIN nguoi_dung nd ON nd.id = dg.nguoi_dung_id
     WHERE dg.san_pham_id = ? AND dg.trang_thai = 'hien_thi'
     ORDER BY dg.ngay_tao DESC"
);
 $dg_stmt->execute([$id]);
 $danh_gia_list = $dg_stmt->fetchAll(PDO::FETCH_ASSOC);

// Tập người dùng đã mua sản phẩm này (đơn "mua xong": Giao thành công /
// Hoàn thành) → gắn nhãn "Đã mua hàng". Đơn chưa nhận hàng / đã hủy /
// hoàn trả không được tính.
 $mua_xong = trang_thai_mua_xong();
 $placeholders_mua = implode(',', array_fill(0, count($mua_xong), '?'));
 $mua_stmt = $conn->prepare(
    "SELECT DISTINCT d.nguoi_dung_id
     FROM don_hang d
     JOIN chi_tiet_don_hang c ON c.don_hang_id = d.id
     WHERE c.san_pham_id = ? AND d.trang_thai IN ($placeholders_mua)"
);
 $mua_stmt->execute(array_merge([$id], $mua_xong));
 $nguoi_da_mua = [];
foreach ($mua_stmt->fetchAll(PDO::FETCH_ASSOC) as $row_mua) {
    $nguoi_da_mua[(int) $row_mua['nguoi_dung_id']] = true;
}

// Đánh giá hiện có của người dùng đang đăng nhập (để điền lại form)
 $danh_gia_cua_toi = null;
if (da_dang_nhap()) {
    $mine_stmt = $conn->prepare(
        'SELECT id, so_sao, binh_luan FROM danh_gia
         WHERE san_pham_id = ? AND nguoi_dung_id = ? LIMIT 1'
    );
    $mine_stmt->execute([$id, (int) ($_SESSION['nguoi_dung']['id'] ?? 0)]);
    $danh_gia_cua_toi = $mine_stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Quyền đánh giá của người đang đăng nhập: phải đã mua hàng xong
// (đơn "Giao thành công" / "Hoàn thành" có chứa sản phẩm này).
 $duoc_danh_gia = da_dang_nhap()
    && da_mua_san_pham((int) ($_SESSION['nguoi_dung']['id'] ?? 0), (int) $id);

// Helper: vẽ dãy sao theo điểm (★ / ☆)
function dg_ve_sao($diem, $so_sao_toi_da = 5): string
{
    $sao = '';
    for ($i = 1; $i <= $so_sao_toi_da; $i++) {
        $sao .= $i <= (int) round($diem) ? '★' : '☆';
    }
    return $sao;
}
?>
<style>
/* ===== CHI TIẾT SẢN PHẨM — giao diện mới ===== */
.ct-breadcrumb{display:flex;align-items:center;flex-wrap:wrap;gap:6px;font-size:13px;color:#888;margin-bottom:12px;}
.ct-breadcrumb a{display:inline-flex;align-items:center;gap:5px;color:#888;text-decoration:none;transition:color .15s;}
.ct-breadcrumb a:hover{color:var(--mau-chinh,#a35d4e);}
.ct-breadcrumb a svg{width:14px;height:14px;}
.ct-breadcrumb .ct-sep{color:#c9c2bb;display:inline-flex;}
.ct-breadcrumb .ct-sep svg{width:13px;height:13px;}
.ct-breadcrumb .ct-current{color:#292929;font-weight:600;}

.ct-detail{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,1fr);gap:26px;align-items:start;}

/* Cột ảnh — thư viện kiểu Atino: cột ảnh nhỏ DỌC bên trái + ảnh lớn bên phải */
.ct-gallery{display:flex;gap:14px;align-items:stretch;}
.ct-rail{display:flex;flex-direction:column;gap:6px;flex:0 0 106px;width:106px;max-height:clamp(420px,46vw,580px);}
.ct-rail-nav{width:40px;height:26px;margin:0 auto;padding:0;display:grid;place-items:center;border:1px solid var(--mau-vien,#e8e2dc);border-radius:8px;background:#fff;color:#8a8177;cursor:pointer;transition:border-color .15s,color .15s;}
.ct-rail-nav:hover{color:#292929;border-color:#b9a89c;}
.ct-rail-nav svg{width:14px;height:14px;}
.ct-rail-list{flex:1;min-height:0;display:flex;flex-direction:column;gap:8px;overflow-y:auto;scrollbar-width:none;padding:2px;}
.ct-rail-list::-webkit-scrollbar{display:none;}
.ct-rail-thumb{width:100%;height:84px;padding:0;border:1.5px solid var(--mau-vien,#e8e2dc);border-radius:10px;overflow:hidden;cursor:pointer;background:var(--mau-nen,#f7f3ef);opacity:.85;transition:border-color .15s,opacity .15s;}
.ct-rail-thumb img{width:100%;height:100%;object-fit:cover;display:block;}
.ct-rail-thumb:hover{opacity:1;border-color:#b9a89c;}
.ct-rail-thumb.active{border:2px solid #292929;opacity:1;}
.ct-image-card{position:relative;flex:1;min-width:0;border:1px solid var(--mau-vien,#e8e2dc);border-radius:16px;overflow:hidden;background:var(--mau-nen,#f7f3ef);box-shadow:0 10px 28px rgba(41,41,41,.07);}
.ct-image-card .ct-detail-image{width:100%;height:clamp(420px,46vw,580px);display:block;object-fit:cover;background:var(--mau-nen,#f7f3ef);transition:opacity .26s ease,transform .26s ease;}
/* trạng thái chuyển ảnh: mờ dần + trượt theo hướng bấm (--ct-x do JS đặt) */
.ct-image-card .ct-detail-image.ct-dang-chuyen{opacity:0;transform:translateX(var(--ct-x,18px));}
.ct-image-card .placeholder{width:100%;height:clamp(420px,46vw,580px);display:grid;place-items:center;color:#b08b7e;letter-spacing:2px;border-radius:0;background:var(--mau-nen,#f7f3ef);min-height:0;}
/* nút ‹ › trên ảnh lớn */
.ct-gallery-nav{position:absolute;top:50%;transform:translateY(-50%);width:42px;height:42px;display:grid;place-items:center;border:none;border-radius:50%;background:rgba(255,255,255,.9);color:#5c564f;cursor:pointer;box-shadow:0 4px 14px rgba(41,41,41,.18);transition:background .15s;z-index:2;}
.ct-gallery-nav:hover{background:#fff;}
.ct-gallery-nav.truoc{left:12px;}
.ct-gallery-nav.sau{right:12px;}
.ct-gallery-nav svg{width:18px;height:18px;}
.ct-cat-chip{position:absolute;top:14px;left:14px;display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:20px;background:rgba(255,255,255,.94);border:1px solid var(--mau-vien,#e8e2dc);font-size:12px;font-weight:600;color:#7a4639;z-index:1;}
.ct-cat-chip svg{width:13px;height:13px;}

/* Cột thông tin */
.ct-info{padding:4px 2px;min-width:0;}
.ct-cat-line{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:#999;margin:0 0 8px;}
.ct-cat-line svg{width:14px;height:14px;color:#c9a99a;}
.ct-info h1{margin:0 0 8px;font-size:clamp(21px,2.4vw,26px);line-height:1.22;}
.ct-gia{font-size:24px;font-weight:800;color:var(--mau-chinh,#a35d4e);margin:0 0 10px;letter-spacing:.3px;}
.ct-mo-ta{line-height:1.6;color:#444;margin:0 0 12px;padding:12px 14px;background:var(--mau-nen,#f7f3ef);border:1px solid var(--mau-vien,#e8e2dc);border-radius:12px;white-space:pre-wrap;font-size:14px;}

/* Nhãn nhóm + selector size/màu */
.ct-nhan-nhom{display:flex;align-items:center;gap:7px;font-size:14px;font-weight:700;color:#292929;margin:12px 0 8px;}
.ct-nhan-nhom svg{width:15px;height:15px;color:var(--mau-chinh,#a35d4e);}
.ct-size-list{display:flex;flex-wrap:wrap;gap:8px;}
.ct-size-pill{display:inline-flex;align-items:center;justify-content:center;min-width:48px;padding:8px 14px;border:1px solid #d8d0ca;border-radius:10px;cursor:pointer;font-size:14px;font-weight:600;background:#fff;transition:border-color .15s,background .15s,color .15s;}
.ct-size-pill input{position:absolute;opacity:0;width:0;height:0;}
.ct-size-pill:hover{border-color:#b9a89c;}
.ct-size-pill:has(input:checked){background:#292929;border-color:#292929;color:#fff;}
.ct-mau-list{display:flex;flex-wrap:wrap;gap:10px;}
.ct-mau-swatch{display:inline-flex;flex-direction:column;align-items:center;gap:6px;cursor:pointer;font-size:12px;color:#666;}
.ct-mau-swatch input{position:absolute;opacity:0;width:0;height:0;}
.ct-mau-vong{width:36px;height:36px;border-radius:50%;border:2px solid #e8e2dc;transition:border-color .15s,transform .15s,box-shadow .15s;}
.ct-mau-swatch:hover .ct-mau-vong{border-color:#c9b8ab;}
.ct-mau-swatch:has(input:checked) .ct-mau-vong{border-color:var(--mau-chinh,#a35d4e);transform:scale(1.08);box-shadow:0 0 0 2px #fff,0 0 0 4px var(--mau-chinh,#a35d4e);}
.ct-mau-swatch:has(input:checked){color:#292929;font-weight:700;}

/* Stepper số lượng */
.ct-qty-row{display:flex;align-items:center;gap:10px;margin:12px 0;}
.ct-qty-row label{font-size:14px;font-weight:700;margin:0;}
.ct-stepper{display:inline-flex;align-items:center;border:1px solid #d8d0ca;border-radius:9px;overflow:hidden;background:#fff;}
.ct-stepper button{width:38px;height:40px;padding:0;background:#fff;color:#292929;border:none;display:grid;place-items:center;cursor:pointer;}
.ct-stepper button:first-child{border-right:1px solid #d8d0ca;}
.ct-stepper button:last-child{border-left:1px solid #d8d0ca;}
.ct-stepper button:hover{background:var(--mau-nen,#f7f3ef);color:var(--mau-chinh,#a35d4e);}
.ct-stepper svg{width:15px;height:15px;}
.ct-stepper input{width:54px;height:40px;text-align:center;border:none;padding:0;font:inherit;background:#fff;}

/* Form thêm giỏ + actions */
.ct-form-them-gio{display:flex;flex-direction:column;gap:10px;margin-top:4px;}
.ct-form-them-gio .btn{display:flex;align-items:center;justify-content:center;gap:9px;width:100%;padding:12px;font-size:15px;font-weight:700;}
.ct-form-them-gio .btn svg{width:19px;height:19px;}
.ct-form-them-gio .btn:disabled{background:#c9bcb4;color:#fff;cursor:not-allowed;}
.ct-nut-doi{display:flex;gap:10px;flex-wrap:wrap;margin-top:6px;}
.ct-nut-doi .btn{flex:1 1 180px;width:auto;}
.ct-detail-actions{margin-top:10px;display:flex;gap:10px;flex-wrap:wrap;}
.ct-detail-actions .btn{display:inline-flex;align-items:center;gap:7px;}
.ct-detail-actions .btn svg{width:16px;height:16px;}

/* Trust badges (đồng bộ với giỏ hàng) */
.ct-trust{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:14px;padding-top:12px;border-top:1px dashed var(--mau-vien,#e8e2dc);}
.ct-trust-item{display:flex;align-items:center;gap:9px;font-size:13px;color:#666;}
.ct-trust-item svg{width:20px;height:20px;color:var(--mau-chinh,#a35d4e);flex:0 0 20px;}

/* ===== ĐÁNH GIÁ SẢN PHẨM ===== */
.ct-diem-nhanh{display:inline-flex;align-items:center;gap:8px;margin:0 0 12px;font-size:13px;color:#666;text-decoration:none;}
.ct-diem-nhanh b{color:#292929;font-size:14px;}
.ct-diem-nhanh:hover .ct-sao-nhanh{transform:scale(1.05);}
.ct-sao-nhanh{color:#f0a500;letter-spacing:2px;font-size:15px;transition:transform .15s;}

.dg-section{margin:28px 0 18px;border:1px solid var(--mau-vien,#e8e2dc);border-radius:16px;background:#fff;padding:20px;box-shadow:0 10px 28px rgba(41,41,41,.06);}
.dg-section>h2{margin:0 0 4px;font-size:22px;color:#292929;display:flex;align-items:center;gap:9px;}
.dg-section>h2 .dg-sao-tieu-de{color:#f0a500;font-size:20px;}
.dg-mo-ta{margin:0 0 14px;color:#888;font-size:13.5px;}

/* Tóm tắt: điểm trung bình + thanh theo số sao */
.dg-tong-quan{display:grid;grid-template-columns:180px 1fr;gap:18px;align-items:center;padding:14px;background:var(--mau-nen,#f7f3ef);border-radius:14px;margin-bottom:16px;}
.dg-diem-lon{text-align:center;}
.dg-diem-lon b{display:block;font-size:40px;line-height:1;color:#292929;font-weight:800;}
.dg-diem-lon .dg-sao-lon{color:#f0a500;font-size:20px;letter-spacing:3px;margin:8px 0 4px;}
.dg-diem-lon small{color:#888;font-size:12.5px;}
.dg-thanh-row{display:flex;align-items:center;gap:10px;font-size:12.5px;color:#777;margin:6px 0;}
.dg-thanh-row .dg-sao-nho{color:#f0a500;letter-spacing:1px;white-space:nowrap;}
.dg-thanh{flex:1;height:9px;border-radius:6px;background:#e8e2dc;overflow:hidden;}
.dg-thanh i{display:block;height:100%;background:linear-gradient(90deg,#f0a500,#f6c04a);border-radius:6px;}
.dg-thanh-row .dg-muc{min-width:46px;text-align:right;color:#999;}

/* Form đánh giá */
.dg-form{padding:16px;border:1px dashed #d8d0ca;border-radius:14px;margin-bottom:18px;background:#fffdf9;}
.dg-form>h3{margin:0 0 12px;font-size:16px;color:#292929;}
.dg-chon-sao{display:flex;flex-direction:row-reverse;justify-content:flex-end;gap:6px;margin:0 0 6px;}
.dg-chon-sao input{position:absolute;opacity:0;width:0;height:0;}
.dg-chon-sao label{font-size:30px;line-height:1;cursor:pointer;color:#d8d0ca;transition:color .12s,transform .12s;}
.dg-chon-sao label:hover{transform:scale(1.15);}
.dg-chon-sao label.dg-on{color:#f0a500;}
.dg-form textarea{width:100%;min-height:96px;resize:vertical;padding:12px 14px;border:1px solid #d8d0ca;border-radius:10px;font:inherit;font-size:14px;background:#fff;}
.dg-form textarea:focus{outline:none;border-color:var(--mau-chinh,#a35d4e);box-shadow:0 0 0 3px rgba(163,93,78,.12);}
.dg-form-hanh-dong{display:flex;align-items:center;gap:12px;margin-top:12px;flex-wrap:wrap;}
.dg-form-hanh-dong .btn{padding:11px 26px;}
.dg-nhap-dang-nhap{display:flex;align-items:center;gap:10px;padding:16px;background:var(--mau-nen,#f7f3ef);border-radius:12px;color:#666;font-size:14px;}
.dg-nhap-dang-nhap a{color:var(--mau-chinh,#a35d4e);font-weight:700;}

/* Danh sách đánh giá */
.dg-list{display:flex;flex-direction:column;gap:16px;}
.dg-item{display:flex;gap:14px;padding:18px;border:1px solid var(--mau-vien,#e8e2dc);border-radius:12px;background:#fff;}
.dg-avatar{flex:0 0 46px;width:46px;height:46px;border-radius:50%;display:grid;place-items:center;font-weight:800;font-size:17px;color:#fff;background:linear-gradient(135deg,#a35d4e,#7a4639);text-transform:uppercase;}
.dg-noi-dung{flex:1;min-width:0;}
.dg-dau{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:5px;}
.dg-ten{font-weight:700;color:#292929;font-size:14.5px;}
.dg-badge-mua{padding:2px 9px;border-radius:20px;background:#e6f4ea;color:#1e7e34;font-size:11.5px;font-weight:700;}
.dng-cua-toi-badge{padding:2px 9px;border-radius:20px;background:#f6e9e5;color:#7a4639;font-size:11.5px;font-weight:700;}
.dg-ngay{color:#aaa;font-size:12px;margin-left:auto;}
.dg-sao-hien{color:#f0a500;letter-spacing:2px;font-size:15px;margin-bottom:6px;}
.dg-sao-hien .dg-sao-rong{color:#d8d0ca;}
.dg-binh-luan{margin:0;color:#444;line-height:1.7;font-size:14px;white-space:pre-wrap;word-break:break-word;}
.dg-khong-co{text-align:center;color:#999;padding:34px 10px;border:1px dashed var(--mau-vien,#e8e2dc);border-radius:12px;background:var(--mau-nen,#f7f3ef);}
.dg-khong-co b{display:block;color:#555;margin-bottom:5px;font-size:15px;}
.dg-cua-toi-hanh-dong{display:flex;gap:10px;margin-top:10px;}
.dg-cua-toi-hanh-dong form{display:inline;}
.dg-btn-nho{padding:7px 14px;border-radius:8px;border:1px solid var(--mau-vien,#e8e2dc);background:#fff;color:#555;font-size:12.5px;font-weight:600;cursor:pointer;transition:.15s;}
.dg-btn-nho:hover{border-color:var(--mau-chinh,#a35d4e);color:var(--mau-chinh,#a35d4e);}
.dg-btn-nho.dg-do:hover{border-color:#c0392b;color:#c0392b;}

@media (max-width:760px){
    /* minmax(0,1fr) để dải ảnh nhỏ cuộn ngang trong cột, không đẩy cột giãn ra */
    .ct-detail{grid-template-columns:minmax(0,1fr);gap:24px;}
    /* Gallery: ảnh lớn trên, dải ảnh nhỏ nằm ngang dưới (ẩn nút lên/xuống) */
    .ct-gallery{flex-direction:column;}
    .ct-image-card{order:1;}
    .ct-rail{order:2;flex-direction:row;width:100%;flex:0 0 auto;max-height:none;}
    .ct-rail-nav{display:none;}
    .ct-rail-list{flex-direction:row;overflow-x:auto;overflow-y:hidden;width:100%;}
    .ct-rail-thumb{flex:0 0 84px;height:84px;}
    .ct-image-card .ct-detail-image{height:clamp(340px,88vw,460px);}
    .ct-image-card .placeholder{height:clamp(340px,88vw,460px);}
    .ct-gallery-nav{width:36px;height:36px;}
    .ct-trust{grid-template-columns:1fr;gap:11px;}
    .dg-section{padding:18px;}
    .dg-tong-quan{grid-template-columns:1fr;gap:14px;}
    .dg-item{flex-direction:column;}
    .dg-ngay{margin-left:0;}
}
</style>

<section class="chi-tiet-san-pham">
    <?php
    // Icon SVG (định nghĩa 1 lần, echo nhiều lần)
    $ct_ico_home   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5 12 3l9 6.5"/><path d="M5 10v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V10"/><path d="M9 21v-6h6v6"/></svg>';
    $ct_ico_chev   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>';
    $ct_ico_tag    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>';
    $ct_ico_size   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.3 8.7 8.7 21.3a1 1 0 0 1-1.4 0l-4.6-4.6a1 1 0 0 1 0-1.4L15.3 2.7a1 1 0 0 1 1.4 0l4.6 4.6a1 1 0 0 1 0 1.4z"/><path d="M7.5 10.5 9 12M10.5 7.5 12 9M13.5 4.5 15 6M4.5 13.5 6 15"/></svg>';
    $ct_ico_color  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="13.5" cy="6.5" r="1.5" fill="currentColor" stroke="none"/><circle cx="17.5" cy="10.5" r="1.5" fill="currentColor" stroke="none"/><circle cx="8.5" cy="7.5" r="1.5" fill="currentColor" stroke="none"/><circle cx="6.5" cy="12.5" r="1.5" fill="currentColor" stroke="none"/><path d="M12 2a10 10 0 0 0 0 20 2.5 2.5 0 0 0 2.5-2.5c0-.7-.3-1.3-.7-1.7-.4-.4-.7-1-.7-1.6a2.5 2.5 0 0 1 2.5-2.5H17a5 5 0 0 0 5-5c0-4.4-4.5-8-10-8z"/></svg>';
    $ct_ico_minus  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>';
    $ct_ico_plus   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
    $ct_ico_cart   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>';
    $ct_ico_bolt   = '<svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>';
    $ct_ico_bag    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>';
    $ct_ico_truck  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="13" height="13"/><polygon points="14 8 19 8 23 11 23 16 14 16 14 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>';
    $ct_ico_shield = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>';
    $ct_ico_return = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>';
    $ten_dm = $sp['ten_danh_muc'] ?? 'Chưa phân loại';
    ?>

    <nav class="ct-breadcrumb" aria-label="breadcrumb">
        <a href="<?= e($duong_dan_goc) ?>/index.php"><?= $ct_ico_home ?> Trang chủ</a>
        <span class="ct-sep"><?= $ct_ico_chev ?></span>
        <a href="<?= e($duong_dan_goc) ?>/san_pham.php">Sản phẩm</a>
        <span class="ct-sep"><?= $ct_ico_chev ?></span>
        <span class="ct-current"><?= e($sp['ten_san_pham']) ?></span>
    </nav>

    <div class="ct-detail">
        <!-- Ảnh sản phẩm (thư viện kiểu Atino: cột ảnh nhỏ dọc + ảnh lớn + nút ‹ ›) -->
        <div class="ct-image-col">
            <?php
            $anh_hien = duong_dan_anh_sp($anh_dai_dien, $duong_dan_goc);
            // danh sách ảnh hợp lệ của thư viện (loại ảnh trống)
            $ct_anh_ds = [];
            foreach ($thu_vien_anh as $ten_anh) {
                $dd_anh = duong_dan_anh_sp($ten_anh, $duong_dan_goc);
                if ($dd_anh !== null) {
                    $ct_anh_ds[] = $dd_anh;
                }
            }
            ?>
            <?php if (count($ct_anh_ds) >= 2): ?>
                <div class="ct-gallery">
                    <div class="ct-rail">
                        <button type="button" class="ct-rail-nav" id="ct-rail-len" aria-label="Cuộn ảnh nhỏ lên">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 15l6-6 6 6"/></svg>
                        </button>
                        <div class="ct-rail-list" id="ct-rail-list">
                            <?php foreach ($ct_anh_ds as $i => $dd_anh): ?>
                                <button type="button"
                                        class="ct-rail-thumb <?= $dd_anh === $anh_hien ? 'active' : '' ?>"
                                        data-anh="<?= e($dd_anh) ?>"
                                        title="Xem ảnh <?= $i + 1 ?>">
                                    <img src="<?= e($dd_anh) ?>" alt="Ảnh <?= $i + 1 ?> của <?= e($sp['ten_san_pham']) ?>" loading="lazy">
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="ct-rail-nav" id="ct-rail-xuong" aria-label="Cuộn ảnh nhỏ xuống">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
                        </button>
                    </div>

                    <div class="ct-image-card">
                        <img id="ct-main-img" class="ct-detail-image"
                             src="<?= e($anh_hien) ?>"
                             alt="<?= e($sp['ten_san_pham']) ?>">
                        <button type="button" class="ct-gallery-nav truoc" id="ct-anh-truoc" aria-label="Ảnh trước">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg>
                        </button>
                        <button type="button" class="ct-gallery-nav sau" id="ct-anh-sau" aria-label="Ảnh sau">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
                        </button>
                        <span class="ct-cat-chip"><?= $ct_ico_tag ?> <?= e($ten_dm) ?></span>
                    </div>
                </div>
            <?php elseif ($anh_hien !== null): ?>
                <div class="ct-image-card">
                    <img id="ct-main-img" class="ct-detail-image"
                         src="<?= e($anh_hien) ?>"
                         alt="<?= e($sp['ten_san_pham']) ?>">
                    <span class="ct-cat-chip"><?= $ct_ico_tag ?> <?= e($ten_dm) ?></span>
                </div>
            <?php else: ?>
                <div class="ct-image-card">
                    <div class="placeholder">FASHION SHOP</div>
                    <span class="ct-cat-chip"><?= $ct_ico_tag ?> <?= e($ten_dm) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Thông tin sản phẩm -->
        <div class="ct-info">
            <p class="ct-cat-line"><?= $ct_ico_tag ?> <?= e($ten_dm) ?></p>
            <h1><?= e($sp['ten_san_pham']) ?></h1>
            <p class="ct-gia"><?= tien($sp['gia']) ?></p>

            <?php if ($dg_so_luong > 0): ?>
                <a class="ct-diem-nhanh" href="#danh-gia">
                    <span class="ct-sao-nhanh"><?= dg_ve_sao($dg_diem_tb) ?></span>
                    <b><?= e(number_format($dg_diem_tb, 1)) ?>/5</b>
                    <span>(<?= $dg_so_luong ?> đánh giá)</span>
                </a>
            <?php endif; ?>

            <?php if (empty($bien_the)): ?>
                <!-- Trường hợp không có biến thể (dự phòng): gửi san_pham_id,
                     gio_hang.php sẽ tự lấy biến thể đầu tiên còn hàng -->
                <?php if ($tong_ton > 0): ?>
                    <form action="<?= e($duong_dan_goc) ?>/gio_hang.php" method="post" class="ct-form-them-gio">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="hanh_dong" value="them">
                        <input type="hidden" name="san_pham_id" value="<?= (int) $sp['id'] ?>">
                        <div class="ct-qty-row">
                            <label for="so_luong">Số lượng</label>
                            <div class="ct-stepper">
                                <button type="button" onclick="ct_qty_step(this,-1)" aria-label="Giảm số lượng"><?= $ct_ico_minus ?></button>
                                <input id="so_luong" type="number" name="so_luong" value="1" min="1" max="<?= (int) $tong_ton ?>" required>
                                <button type="button" onclick="ct_qty_step(this,1)" aria-label="Tăng số lượng"><?= $ct_ico_plus ?></button>
                            </div>
                        </div>
                        <div class="ct-nut-doi">
                            <button class="btn secondary" type="submit"><?= $ct_ico_cart ?> Thêm vào giỏ hàng</button>
                            <button class="btn" type="submit" name="mua_ngay" value="1"><?= $ct_ico_bolt ?> Mua ngay</button>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="alert error">Sản phẩm đã hết hàng, hiện chưa thể thêm vào giỏ.</p>
                <?php endif; ?>
            <?php elseif ($don_gian): ?>
                <!-- Sản phẩm đơn giản: 1 biến thể mặc định -->
                <?php if ($tong_ton > 0): ?>
                    <form action="<?= e($duong_dan_goc) ?>/gio_hang.php" method="post" class="ct-form-them-gio">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="hanh_dong" value="them">
                        <input type="hidden" name="bien_the_id" value="<?= (int) $bien_the[0]['bien_the_id'] ?>">
                        <div class="ct-qty-row">
                            <label for="so_luong">Số lượng</label>
                            <div class="ct-stepper">
                                <button type="button" onclick="ct_qty_step(this,-1)" aria-label="Giảm số lượng"><?= $ct_ico_minus ?></button>
                                <input id="so_luong" type="number" name="so_luong" value="1" min="1" max="<?= (int) $tong_ton ?>" required>
                                <button type="button" onclick="ct_qty_step(this,1)" aria-label="Tăng số lượng"><?= $ct_ico_plus ?></button>
                            </div>
                        </div>
                        <div class="ct-nut-doi">
                            <button class="btn secondary" type="submit"><?= $ct_ico_cart ?> Thêm vào giỏ hàng</button>
                            <button class="btn" type="submit" name="mua_ngay" value="1"><?= $ct_ico_bolt ?> Mua ngay</button>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="alert error">Sản phẩm đã hết hàng, hiện chưa thể thêm vào giỏ.</p>
                <?php endif; ?>
            <?php else: ?>
                <!-- Sản phẩm có biến thể: chọn size/màu -->
                <?php if ($co_size): ?>
                    <div class="ct-nhan-nhom"><?= $ct_ico_size ?> Kích thước</div>
                    <div class="ct-size-list">
                        <?php $i = 0; foreach ($danh_sach_size as $sid => $ten): $i++; ?>
                            <label class="ct-size-pill">
                                <input type="radio" name="ct_size" value="<?= (int) $sid ?>" <?= $i === 1 ? 'checked' : '' ?>>
                                <?= e($ten) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($co_mau): ?>
                    <div class="ct-nhan-nhom"><?= $ct_ico_color ?> Màu sắc</div>
                    <div class="ct-mau-list">
                        <?php $i = 0; foreach ($danh_sach_mau as $mid => $info): $i++; ?>
                            <label class="ct-mau-swatch">
                                <input type="radio" name="ct_mau" value="<?= (int) $mid ?>" <?= $i === 1 ? 'checked' : '' ?>>
                                <span class="ct-mau-vong" style="background:<?= e($info['ma_mau']) ?>"></span>
                                <?= e($info['ten']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($tong_ton > 0): ?>
                    <form action="<?= e($duong_dan_goc) ?>/gio_hang.php" method="post" class="ct-form-them-gio" id="ct-them-gio">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="hanh_dong" value="them">
                        <input type="hidden" name="bien_the_id" id="ct-bien-the-id" value="">
                        <div class="ct-qty-row">
                            <label for="so_luong">Số lượng</label>
                            <div class="ct-stepper">
                                <button type="button" onclick="ct_qty_step(this,-1)" aria-label="Giảm số lượng"><?= $ct_ico_minus ?></button>
                                <input id="so_luong" type="number" name="so_luong" value="1" min="1" max="1" required>
                                <button type="button" onclick="ct_qty_step(this,1)" aria-label="Tăng số lượng"><?= $ct_ico_plus ?></button>
                            </div>
                        </div>
                        <div class="ct-nut-doi">
                            <button class="btn secondary" type="submit" id="ct-them-btn" disabled><?= $ct_ico_cart ?> Thêm vào giỏ hàng</button>
                            <button class="btn" type="submit" name="mua_ngay" value="1" id="ct-mua-ngay-btn" disabled><?= $ct_ico_bolt ?> Mua ngay</button>
                        </div>
                    </form>
                <?php else: ?>
                    <p class="alert error">Sản phẩm đã hết hàng ở mọi tổ hợp.</p>
                <?php endif; ?>
            <?php endif; ?>

            <div class="ct-detail-actions">
                <a class="btn secondary" href="<?= e($duong_dan_goc) ?>/san_pham.php"><?= $ct_ico_bag ?> Tiếp tục mua sắm</a>
                <a class="btn" href="<?= e($duong_dan_goc) ?>/gio_hang.php"><?= $ct_ico_cart ?> Xem giỏ hàng</a>
            </div>

            <div class="ct-trust">
                <div class="ct-trust-item"><?= $ct_ico_truck ?> Giao hàng toàn quốc</div>
                <div class="ct-trust-item"><?= $ct_ico_shield ?> Thanh toán bảo mật</div>
                <div class="ct-trust-item"><?= $ct_ico_return ?> Đổi trả trong 7 ngày</div>
            </div>

            <!-- Mô tả chuyển xuống cuối để khối mua hàng nằm sát ảnh, gọn gàng hơn -->
            <div class="ct-nhan-nhom"><?= $ct_ico_tag ?> Mô tả sản phẩm</div>
            <div class="ct-mo-ta-san-pham ct-mo-ta"><?= nl2br(e($sp['mo_ta'] ?? 'Chưa có mô tả sản phẩm.')) ?></div>
        </div>
    </div>
</section>

<!-- ===================== ĐÁNH GIÁ SẢN PHẨM ===================== -->
<section class="dg-section" id="danh-gia">
    <h2><span class="dg-sao-tieu-de">★</span> Đánh giá sản phẩm</h2>
    <p class="dg-mo-ta">Chia sẻ trải nghiệm của bạn về <?= e($sp['ten_san_pham']) ?> để giúp những khách hàng khác lựa chọn dễ dàng hơn.</p>

    <?php if ($dg_so_luong > 0): ?>
        <div class="dg-tong-quan">
            <div class="dg-diem-lon">
                <b><?= e(number_format($dg_diem_tb, 1)) ?></b>
                <div class="dg-sao-lon"><?= dg_ve_sao($dg_diem_tb) ?></div>
                <small><?= $dg_so_luong ?> đánh giá</small>
            </div>
            <div class="dg-cot-thanh">
                <?php
                // Hiển thị từ 5 sao xuống 1 sao
                $dg_muc_sao = [
                    5 => (int) ($dg_thong_ke['s5'] ?? 0),
                    4 => (int) ($dg_thong_ke['s4'] ?? 0),
                    3 => (int) ($dg_thong_ke['s3'] ?? 0),
                    2 => (int) ($dg_thong_ke['s2'] ?? 0),
                    1 => (int) ($dg_thong_ke['s1'] ?? 0),
                ];
                foreach ($dg_muc_sao as $muc => $so_dem):
                    $phan_tram = $dg_so_luong > 0 ? (int) round($so_dem / $dg_so_luong * 100) : 0;
                ?>
                <div class="dg-thanh-row">
                    <span class="dg-sao-nho"><?= $muc ?> ★</span>
                    <span class="dg-thanh"><i style="width:<?= $phan_tram ?>%"></i></span>
                    <span class="dg-muc"><?= $so_dem ?> (<?= $phan_tram ?>%)</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (da_dang_nhap() && $duoc_danh_gia): ?>
        <form class="dg-form" method="post" action="<?= e($duong_dan_goc) ?>/danh_gia.php" id="dg-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="san_pham_id" value="<?= (int) $sp['id'] ?>">
            <input type="hidden" name="hanh_dong" value="luu">

            <h3><?= $danh_gia_cua_toi ? 'Cập nhật đánh giá của bạn' : 'Hãy chia sẻ cảm nhận của bạn' ?></h3>

            <div class="dg-chon-sao" id="dg-chon-sao">
                <?php $sao_mac_dinh = (int) ($danh_gia_cua_toi['so_sao'] ?? 0); ?>
                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <label data-sao="<?= $i ?>" title="<?= $i ?> sao">
                        <input type="radio" name="so_sao" value="<?= $i ?>" <?= $sao_mac_dinh === $i ? 'checked' : '' ?>>★
                    </label>
                <?php endfor; ?>
            </div>
            <p class="dg-mo-ta" style="margin:0 0 14px;" id="dg-goi-y-sao">Chọn số sao (1 = không hài lòng, 5 = rất hài lòng)</p>

            <textarea name="binh_luan" maxlength="1000"
                      placeholder="Sản phẩm có chất lượng thế nào? Form có vừa vặn không? … (có thể để trống)"><?= e($danh_gia_cua_toi['binh_luan'] ?? '') ?></textarea>

            <div class="dg-form-hanh-dong">
                <button type="submit" class="btn"><?= $danh_gia_cua_toi ? 'Cập nhật đánh giá' : 'Gửi đánh giá' ?></button>
                <?php if ($danh_gia_cua_toi): ?>
                    <button type="button" class="dg-btn-nho dg-do"
                            onclick="dg_gui_form_xoa()">Xóa đánh giá của tôi</button>
                <?php endif; ?>
            </div>
        </form>

        <?php if ($danh_gia_cua_toi): ?>
            <!-- Form ẩn dùng cho nút xóa đánh giá của tôi -->
            <form id="dg-form-xoa" method="post" action="<?= e($duong_dan_goc) ?>/danh_gia.php" style="display:none">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="san_pham_id" value="<?= (int) $sp['id'] ?>">
                <input type="hidden" name="hanh_dong" value="xoa">
                <input type="hidden" name="xac_nhan_xoa" value="1" data-xac-nhan="Bạn chắc chắn muốn xóa đánh giá này?">
            </form>
            <script>
            function dg_gui_form_xoa() {
                var nut = document.querySelector('#dg-form-xoa [data-xac-nhan]');
                if (nut && !confirm(nut.getAttribute('data-xac-nhan'))) return;
                document.getElementById('dg-form-xoa').submit();
            }
            </script>
        <?php endif; ?>
    <?php elseif (da_dang_nhap() && $danh_gia_cua_toi): ?>
        <!-- Đã từng đánh giá (đơn sau đó bị hủy/hoàn trả...) → chỉ còn được xóa đánh giá của mình -->
        <div class="dg-nhap-dang-nhap" style="margin-bottom:10px;">
            🛒 Đơn hàng chứa sản phẩm này không còn ở trạng thái mua hàng thành công,
            nên bạn không thể thêm/cập nhật đánh giá — chỉ có thể xóa đánh giá cũ.
        </div>
        <form id="dg-form-xoa" method="post" action="<?= e($duong_dan_goc) ?>/danh_gia.php" style="display:none">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="san_pham_id" value="<?= (int) $sp['id'] ?>">
            <input type="hidden" name="hanh_dong" value="xoa">
            <input type="hidden" name="xac_nhan_xoa" value="1" data-xac-nhan="Bạn chắc chắn muốn xóa đánh giá này?">
        </form>
        <div class="dg-form-hanh-dong">
            <button type="button" class="dg-btn-nho dg-do" onclick="dg_gui_form_xoa()">Xóa đánh giá của tôi</button>
        </div>
        <script>
        function dg_gui_form_xoa() {
            var nut = document.querySelector('#dg-form-xoa [data-xac-nhan]');
            if (nut && !confirm(nut.getAttribute('data-xac-nhan'))) return;
            document.getElementById('dg-form-xoa').submit();
        }
        </script>
    <?php elseif (da_dang_nhap()): ?>
        <!-- Đã đăng nhập nhưng chưa mua hàng xong → chưa được đánh giá -->
        <div class="dg-nhap-dang-nhap">
            🛒 <span>Chỉ khách hàng <b>đã mua và nhận hàng thành công</b> (đơn hàng ở trạng thái
            "Giao thành công" hoặc "Hoàn thành") mới có thể đánh giá sản phẩm này.
            <a href="<?= e($duong_dan_goc) ?>/san_pham.php">Mua sản phẩm</a>
            rồi quay lại chia sẻ cảm nhận nhé!</span>
        </div>
    <?php else: ?>
        <div class="dg-nhap-dang-nhap">
            🔒 <span>Vui lòng <a href="<?= e($duong_dan_goc) ?>/dang_nhap.php">đăng nhập</a>
            hoặc <a href="<?= e($duong_dan_goc) ?>/dang_ky.php">đăng ký</a> để đánh giá sản phẩm này.</span>
        </div>
    <?php endif; ?>

    <div class="dg-list">
        <?php if (empty($danh_gia_list)): ?>
            <div class="dg-khong-co">
                <b>Chưa có đánh giá nào cho sản phẩm này</b>
                Hãy là người đầu tiên chia sẻ trải nghiệm của bạn!
            </div>
        <?php else: ?>
            <?php foreach ($danh_gia_list as $dg):
                $la_danh_gia_cua_toi = da_dang_nhap()
                    && (int) $dg['nguoi_dung_id'] === (int) ($_SESSION['nguoi_dung']['id'] ?? 0);
                $chu_cai_dau = mb_substr(trim((string) $dg['ho_ten']), 0, 1);
            ?>
            <article class="dg-item">
                <div class="dg-avatar"><?= e($chu_cai_dau !== '' ? $chu_cai_dau : '?') ?></div>
                <div class="dg-noi-dung">
                    <div class="dg-dau">
                        <span class="dg-ten"><?= e($dg['ho_ten']) ?></span>
                        <?php if (!empty($nguoi_da_mua[(int) $dg['nguoi_dung_id']])): ?>
                            <span class="dg-badge-mua">✓ Đã mua hàng</span>
                        <?php endif; ?>
                        <?php if ($la_danh_gia_cua_toi): ?>
                            <span class="dng-cua-toi-badge">Đánh giá của bạn</span>
                        <?php endif; ?>
                        <span class="dg-ngay"><?= e(date('d/m/Y H:i', strtotime((string) $dg['ngay_tao']))) ?></span>
                    </div>
                    <div class="dg-sao-hien">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <span class="<?= $i <= (int) $dg['so_sao'] ? '' : 'dg-sao-rong' ?>">★</span>
                        <?php endfor; ?>
                    </div>
                    <?php if (trim((string) $dg['binh_luan']) !== ''): ?>
                        <p class="dg-binh-luan"><?= e($dg['binh_luan']) ?></p>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<script>
// Stepper số lượng −/+
function ct_qty_step(btn, dir) {
    var input = document.getElementById('so_luong');
    if (!input) return;
    var v = parseInt(input.value || '1', 10) + dir;
    var min = parseInt(input.min || '1', 10);
    var max = parseInt(input.max || '99', 10);
    if (isNaN(v)) v = min;
    if (v < min) v = min;
    if (v > max) v = max;
    input.value = v;
}
</script>

<script>
/* ===== THƯ VIỆN ẢNH: chuyển ảnh mượt khi bấm ảnh nhỏ / nút ‹ › =====
   Hiệu ứng: ảnh cũ mờ dần + trượt ra theo hướng bấm, ảnh mới trượt vào từ
   phía ngược lại (như các shop thời trang). Khóa chuyển giữa chừng để bấm
   nhanh nhiều lần không bị nhảy ảnh. */
(function () {
    var img = document.getElementById('ct-main-img');
    var railList = document.getElementById('ct-rail-list');
    var thumbs = Array.prototype.slice.call(document.querySelectorAll('#ct-rail-list .ct-rail-thumb'));
    var btnTruoc = document.getElementById('ct-anh-truoc');
    var btnSau = document.getElementById('ct-anh-sau');
    if (!img || thumbs.length === 0) return; // chỉ có 1 ảnh hoặc placeholder → không cần thư viện

    var vi_tri = 0;
    thumbs.forEach(function (t, i) {
        if (t.classList.contains('active')) vi_tri = i;
    });
    var dangChuyen = false;

    // highlight ảnh nhỏ đang xem + cuộn rail cho ảnh đó nằm gọn trong khung
    function ganActive(i) {
        thumbs[vi_tri].classList.remove('active');
        vi_tri = (i + thumbs.length) % thumbs.length;
        var el = thumbs[vi_tri];
        el.classList.add('active');
        if (railList && railList.scrollTo) {
            var r = el.getBoundingClientRect();
            var rl = railList.getBoundingClientRect();
            railList.scrollTo({
                top: railList.scrollTop + (r.top - rl.top) - rl.height / 2 + r.height / 2,
                left: railList.scrollLeft + (r.left - rl.left) - rl.width / 2 + r.width / 2,
                behavior: 'smooth'
            });
        }
    }

    function chuyenAnh(i, huong) { // huong 1 = xem tiếp (ảnh mới vào từ phải), -1 = lùi
        if (dangChuyen) return;
        var moi = (i + thumbs.length) % thumbs.length;
        if (moi === vi_tri) return;
        dangChuyen = true;

        // 1) ảnh cũ mờ dần + trượt ra
        img.style.setProperty('--ct-x', huong < 0 ? '18px' : '-18px');
        img.classList.add('ct-dang-chuyen');
        ganActive(moi);

        // 2) đổi src khi ảnh đã mờ, rồi cho trượt vào từ phía ngược lại
        setTimeout(function () {
            var anhNho = thumbs[vi_tri].querySelector('img');
            img.src = thumbs[vi_tri].getAttribute('data-anh');
            img.alt = anhNho ? anhNho.alt : img.alt;
            img.style.setProperty('--ct-x', huong < 0 ? '-18px' : '18px');

            var choVao = function () {
                requestAnimationFrame(function () {
                    img.classList.remove('ct-dang-chuyen');
                    setTimeout(function () { dangChuyen = false; }, 260);
                });
            };
            if (img.complete) choVao();
            else {
                img.onload = function () { img.onload = null; choVao(); };
                img.onerror = function () { img.onerror = null; choVao(); };
            }
        }, 240);
    }

    thumbs.forEach(function (t, i) {
        t.addEventListener('click', function () {
            chuyenAnh(i, i > vi_tri ? 1 : -1);
        });
    });
    if (btnTruoc) btnTruoc.addEventListener('click', function () { chuyenAnh(vi_tri - 1, -1); });
    if (btnSau) btnSau.addEventListener('click', function () { chuyenAnh(vi_tri + 1, 1); });

    // nút lên/xuống của cột ảnh nhỏ (dọc trên desktop, ngang trên mobile thì ẩn)
    var len = document.getElementById('ct-rail-len');
    var xuong = document.getElementById('ct-rail-xuong');
    if (len) len.addEventListener('click', function () { railList.scrollBy({ top: -170, behavior: 'smooth' }); });
    if (xuong) xuong.addEventListener('click', function () { railList.scrollBy({ top: 170, behavior: 'smooth' }); });
})();
</script>

<script>
(function () {
    var bienThe = <?= json_encode(
        array_map(function ($bt) {
            return [
                'id'     => (int) $bt['bien_the_id'],
                'sid'    => $bt['kich_thuoc_id'] !== null ? (int) $bt['kich_thuoc_id'] : 0,
                'mid'    => $bt['mau_sac_id']    !== null ? (int) $bt['mau_sac_id']    : 0,
                'so_luong' => (int) $bt['so_luong'],
            ];
        }, $bien_the)
    ) ?>;
    // map "sid:mid" -> { id, so_luong }
    var map = {};
    bienThe.forEach(function (v) { map[v.sid + ':' + v.mid] = v; });

    var sizeInputs = Array.prototype.slice.call(document.querySelectorAll('input[name="ct_size"]'));
    var mauInputs  = Array.prototype.slice.call(document.querySelectorAll('input[name="ct_mau"]'));
    var stockBadge = document.getElementById('ct-stock-badge');
    var stockText  = document.getElementById('ct-stock-text');
    var bienTheInput = document.getElementById('ct-bien-the-id');
    var qtyInput   = document.getElementById('so_luong');
    var themBtn    = document.getElementById('ct-them-btn');
    var muaNgayBtn = document.getElementById('ct-mua-ngay-btn');

    function curSid() {
        var el = sizeInputs.find(function (e) { return e.checked; });
        return el ? parseInt(el.value, 10) : 0;
    }
    function curMid() {
        var el = mauInputs.find(function (e) { return e.checked; });
        return el ? parseInt(el.value, 10) : 0;
    }
    function update() {
        // badge tồn kho đã được ẩn theo yêu cầu — các dòng cập nhật badge
        // đều có null-guard nên phần còn lại (bien_the_id, số lượng, nút
        // bấm) vẫn hoạt động bình thường.
        var sid = curSid();
        var mid = curMid();
        var v = map[sid + ':' + mid];
        if (!v) {
            if (stockBadge) stockBadge.className = 'ct-ton-kho-badge het';
            if (stockText) stockText.textContent = 'Không có tổ hợp này';
            if (bienTheInput) bienTheInput.value = '';
            if (qtyInput) qtyInput.max = 1;
            if (themBtn) themBtn.disabled = true;
            return;
        }
        if (v.so_luong > 0) {
            if (stockBadge) stockBadge.className = 'ct-ton-kho-badge con';
            if (stockText) stockText.textContent = 'Còn hàng (' + v.so_luong + ')';
            if (bienTheInput) bienTheInput.value = v.id;
            if (qtyInput) {
                qtyInput.max = v.so_luong;
                if (parseInt(qtyInput.value, 10) > v.so_luong) qtyInput.value = v.so_luong;
            }
            if (themBtn) themBtn.disabled = false;
        } else {
            if (stockBadge) stockBadge.className = 'ct-ton-kho-badge het';
            if (stockText) stockText.textContent = 'Hết hàng';
            if (bienTheInput) bienTheInput.value = '';
            if (themBtn) themBtn.disabled = true;
        }
        if (muaNgayBtn) muaNgayBtn.disabled = themBtn ? themBtn.disabled : true;
    }
    sizeInputs.forEach(function (el) { el.addEventListener('change', update); });
    mauInputs.forEach(function (el) { el.addEventListener('change', update); });
    update();
})();
</script>

<script>
// Chọn sao trong form đánh giá: tô màu các sao từ trái tới sao được chọn
(function () {
    var hop = document.getElementById('dg-chon-sao');
    if (!hop) return;
    var nhan = Array.prototype.slice.call(hop.querySelectorAll('label'));
    var nutGui = document.querySelector('#dg-form button[type="submit"]');
    var goiY = document.getElementById('dg-goi-y-sao');
    var chuGoiY = {
        1: 'Rất không hài lòng',
        2: 'Không hài lòng',
        3: 'Tạm được',
        4: 'Hài lòng',
        5: 'Rất hài lòng — tuyệt vời!'
    };

    function to_mau(so) {
        nhan.forEach(function (el) {
            el.classList.toggle('dg-on', parseInt(el.getAttribute('data-sao'), 10) <= so);
        });
        if (goiY) {
            goiY.textContent = so > 0
                ? chuGoiY[so] + ' (' + so + '/5 sao)'
                : 'Chọn số sao (1 = không hài lòng, 5 = rất hài lòng)';
        }
        if (nutGui) nutGui.disabled = so < 1;
    }

    nhan.forEach(function (el) {
        el.addEventListener('mouseenter', function () {
            to_mau(parseInt(el.getAttribute('data-sao'), 10));
        });
        el.addEventListener('mouseleave', function () {
            var daChon = hop.querySelector('input[name="so_sao"]:checked');
            to_mau(daChon ? parseInt(daChon.value, 10) : 0);
        });
        el.addEventListener('click', function () {
            to_mau(parseInt(el.getAttribute('data-sao'), 10));
        });
    });

    // Khởi tạo theo đánh giá đã lưu (nếu có)
    var daChon = hop.querySelector('input[name="so_sao"]:checked');
    to_mau(daChon ? parseInt(daChon.value, 10) : 0);
})();
</script>

<script>
// ===== THƯ VIỆN NHIỀU ẢNH: bấm ảnh nhỏ -> đổi ảnh lớn =====
(function () {
    var mainImg = document.getElementById('ct-main-img');
    var row = document.getElementById('ct-thumb-row');
    if (!mainImg || !row) return;

    var thumbs = Array.prototype.slice.call(row.querySelectorAll('.ct-thumb'));

    thumbs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            var src = btn.getAttribute('data-anh');
            if (!src) return;
            mainImg.src = src;
            // Đánh dấu ảnh đang xem
            thumbs.forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
        });
    });

    // Mũi tên trái/phải để đổi ảnh nhanh
    document.addEventListener('keydown', function (ev) {
        if (!thumbs.length) return;
        var vi_tri_hien_tai = thumbs.findIndex(function (b) { return b.classList.contains('active'); });
        if (ev.key === 'ArrowRight' && vi_tri_hien_tai < thumbs.length - 1) {
            thumbs[vi_tri_hien_tai + 1].click();
        } else if (ev.key === 'ArrowLeft' && vi_tri_hien_tai > 0) {
            thumbs[vi_tri_hien_tai - 1].click();
        }
    });
})();
</script>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>