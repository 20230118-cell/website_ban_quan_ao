<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

$duong_dan_goc = '/website_ban_quan_ao';
$tieu_de = 'Liên hệ';

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<section class="trang-thong-tin">
    <p class="tt-eyebrow">LIÊN HỆ</p>
    <h1>Chúng tôi luôn sẵn sàng hỗ trợ bạn</h1>
    <p class="tt-lead">
        Có thắc mắc về sản phẩm, đơn hàng hay đổi trả? Hãy liên hệ FASHION SHOP
        qua bất kỳ kênh nào bên dưới — chúng tôi phản hồi trong vòng 24 giờ làm việc.
    </p>

    <div class="tt-cards">
        <div class="tt-card">
            <h3>📞 Hotline</h3>
            <p><span class="tt-gia-tri">1900 1234</span><br>
            Thứ hai – Chủ nhật, 8:00 – 21:00.<br>
            Hỗ trợ trực tiếp về đơn hàng, sản phẩm, khiếu nại.</p>
        </div>
        <div class="tt-card">
            <h3>✉️ Email</h3>
            <p><span class="tt-gia-tri">hotro@fashionshop.vn</span><br>
            Gửi câu hỏi kèm mã đơn hàng (nếu có).<br>
            Phản hồi trong vòng 24 giờ làm việc.</p>
        </div>
        <div class="tt-card">
            <h3>📍 Địa chỉ cửa hàng</h3>
            <p>123 Nguyễn Trãi, Quận 1,<br>TP. Hồ Chí Minh.<br>
            Mở cửa 8:00 – 21:00 tất cả các ngày trong tuần.</p>
        </div>
        <div class="tt-card">
            <h3>💬 Mạng xã hội</h3>
            <p>Facebook, Instagram, TikTok, YouTube của FASHION SHOP<br>
            (liên kết ở cuối trang) — cập nhật mẫu mới và ưu đãi mỗi tuần.</p>
        </div>
    </div>

    <div class="tt-noi-dung">
        <h2>Hỗ trợ theo từng nhu cầu</h2>
        <ul>
            <li><b>Về đặt hàng và thanh toán:</b> xem <a href="<?= e($duong_dan_goc) ?>/huong_dan_mua_hang.php">Hướng dẫn mua hàng</a>.</li>
            <li><b>Về trả hàng, hoàn tiền:</b> xem <a href="<?= e($duong_dan_goc) ?>/chinh_sach_doi_tra.php">Chính sách đổi trả</a>.</li>
            <li><b>Về đơn hàng của bạn:</b> đăng nhập và tra cứu tại trang <a href="<?= e($duong_dan_goc) ?>/don_hang.php">Đơn hàng</a>.</li>
            <li><b>Về thông tin cá nhân:</b> xem <a href="<?= e($duong_dan_goc) ?>/chinh_sach_bao_mat.php">Chính sách bảo mật</a>.</li>
        </ul>
        <p>
            Khi liên hệ về một đơn hàng cụ thể, bạn vui lòng cung cấp <b>mã đơn hàng</b>
            (bắt đầu bằng DH) và email đặt hàng để chúng tôi tra cứu nhanh nhất.
        </p>
    </div>

    <div class="tt-thao-tac">
        <a class="btn" href="<?= e($duong_dan_goc) ?>/san_pham.php">Tiếp tục mua sắm</a>
        <a class="btn secondary" href="<?= e($duong_dan_goc) ?>/don_hang.php">Tra cứu đơn hàng</a>
    </div>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>s