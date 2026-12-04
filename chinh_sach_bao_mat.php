<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

$duong_dan_goc = '/website_ban_quan_ao';
$tieu_de = 'Chính sách bảo mật';

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<section class="trang-thong-tin">
    <p class="tt-eyebrow">CHÍNH SÁCH</p>
    <h1>Chính sách bảo mật thông tin</h1>
    <p class="tt-lead">
        FASHION SHOP tôn trọng quyền riêng tư của khách hàng. Chính sách này giải thích
        những thông tin nào được thu thập, được dùng để làm gì và cách chúng được bảo vệ.
    </p>

    <div class="tt-noi-dung">
        <h2>1. Thông tin chúng tôi thu thập</h2>
        <ul>
            <li><b>Thông tin tài khoản:</b> họ tên, email, mật khẩu (được mã hóa) khi bạn đăng ký.</li>
            <li><b>Thông tin đơn hàng:</b> họ tên, số điện thoại, địa chỉ nhận hàng để giao hàng.</li>
            <li><b>Thông tin mua sắm:</b> lịch sử đơn hàng, giỏ hàng, đánh giá sản phẩm bạn gửi.</li>
            <li>Chúng tôi <b>không</b> thu thập và lưu trữ số thẻ tín dụng / mật khẩu ngân hàng của bạn —
                thanh toán qua cổng MoMo, VNPay hoặc ngân hàng được xử lý hoàn toàn bên ngoài hệ thống.</li>
        </ul>

        <h2>2. Mục đích sử dụng</h2>
        <ul>
            <li>Xử lý đơn hàng, giao hàng và hỗ trợ đổi trả.</li>
            <li>Liên hệ xác nhận đơn hàng hoặc hỗ trợ khi có vấn đề.</li>
            <li>Hiển thị tên bạn gắn với đánh giá sản phẩm (chỉ họ tên, không hiển thị email, SĐT).</li>
            <li>Thông báo khuyến mãi — chỉ khi bạn đồng ý nhận thông tin.</li>
        </ul>

        <h2>3. Cam kết không chia sẻ</h2>
        <p>
            FASHION SHOP <b>không bán, không trao đổi</b> thông tin cá nhân của bạn cho bên thứ ba
            vì mục đích thương mại. Thông tin chỉ được chia sẻ ở mức tối thiểu cần thiết cho đơn vị
            vận chuyển (tên, SĐT, địa chỉ) nhằm giao hàng cho bạn.
        </p>

        <h2>4. Bảo vệ thông tin</h2>
        <ul>
            <li>Mật khẩu được mã hóa, không ai (kể cả nhân viên) có thể đọc được.</li>
            <li>Mọi phiên đăng nhập và form đều được bảo vệ bằng mã CSRF, chống giả mạo yêu cầu.</li>
            <li>Dữ liệu chỉ truy cập bởi hệ thống website, không công khai cho bên ngoài.</li>
        </ul>

        <h2>5. Quyền của bạn</h2>
        <ul>
            <li>Xem, cập nhật thông tin tài khoản bất kỳ lúc nào tại trang <a href="<?= e($duong_dan_goc) ?>/tai_khoan.php">Tài khoản</a>.</li>
            <li>Sửa hoặc xóa đánh giá sản phẩm của chính mình trên trang sản phẩm tương ứng.</li>
            <li>Yêu cầu xóa tài khoản và toàn bộ dữ liệu cá nhân bằng cách liên hệ
                <a href="<?= e($duong_dan_goc) ?>/lien_he.php">hotline hoặc email</a> — xử lý trong 7 ngày làm việc.</li>
        </ul>

        <h2>6. Liên hệ về bảo mật</h2>
        <p>
            Nếu bạn phát hiện vấn đề bảo mật hoặc có câu hỏi về dữ liệu của mình, hãy báo ngay về
            email <b>hotro@fashionshop.vn</b> — chúng tôi ưu tiên xử lý các báo cáo liên quan đến bảo mật.
        </p>
    </div>

    <div class="tt-thao-tac">
        <a class="btn" href="<?= e($duong_dan_goc) ?>/tai_khoan.php">Quản lý tài khoản</a>
        <a class="btn secondary" href="<?= e($duong_dan_goc) ?>/lien_he.php">Liên hệ hỗ trợ</a>
    </div>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>