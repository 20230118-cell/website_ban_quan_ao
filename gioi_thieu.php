<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

$duong_dan_goc = '/website_ban_quan_ao';
$tieu_de = 'Giới thiệu';

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<section class="trang-thong-tin">
    <p class="tt-eyebrow">VỀ CHÚNG TÔI</p>
    <h1>Giới thiệu FASHION SHOP</h1>
    <p class="tt-lead">
        FASHION SHOP là cửa hàng thời trang trực tuyến chuyên cung cấp trang phục
        chất lượng cho cả nam và nữ — mặc thoải mái mỗi ngày, thanh lịch cho mọi dịp.
    </p>

    <div class="tt-noi-dung">
        <h2>Câu chuyện của chúng tôi</h2>
        <p>
            FASHION SHOP khởi đầu từ một cửa hàng nhỏ với mong muốn đơn giản: mang đến
            những bộ trang phục ưng ý với mức giá hợp lý cho mọi người. Chúng tôi tin rằng
            thời trang không cần phải đắt đỏ — một chiếc áo thun được chọn kỹ về chất liệu
            và đường kim mũi chỉ vẫn có thể giúp bạn tự tin mỗi ngày.
        </p>
        <p>
            Ngày nay, website FASHION SHOP cho phép bạn mua sắm mọi lúc mọi nơi: duyệt sản phẩm
            theo danh mục, xem chi tiết kích thước và màu sắc, đặt hàng trong vài phút và theo dõi
            đơn hàng đến tận tay. Mỗi sản phẩm đều được cửa hàng kiểm tra trước khi đóng gói giao đi.
        </p>

        <h2>Chúng tôi cung cấp gì</h2>
        <ul>
            <li><b>Đa dạng sản phẩm:</b> áo thun, áo sơ mi, quần, áo khoác, váy — cập nhật mẫu mới liên tục.</li>
            <li><b>Kích thước và màu sắc rõ ràng:</b> mỗi mẫu có nhiều biến thể, hiển thị tồn kho theo từng tổ hợp để bạn chọn chính xác.</li>
            <li><b>Miễn phí giao hàng</b> cho đơn hàng từ 500.000đ trên toàn quốc.</li>
            <li><b>Đổi trả trong 7 ngày</b> nếu sản phẩm lỗi, sai kích thước hoặc không đúng mô tả.</li>
            <li><b>Đánh giá thật từ khách hàng:</b> bạn có thể đọc trải nghiệm của người mua trước khi chọn, và chia sẻ đánh giá của chính mình sau khi nhận hàng.</li>
        </ul>

        <h2>Giá trị cốt lõi</h2>
        <div class="tt-cards">
            <div class="tt-card">
                <h3>Chất lượng trước tiên</h3>
                <p>Mỗi sản phẩm được tuyển chọn về chất liệu và kiểm tra kỹ trước khi lên website và trước khi giao đi.</p>
            </div>
            <div class="tt-card">
                <h3>Giá minh bạch</h3>
                <p>Giá hiển thị là giá cuối cùng — không phát sinh phụ phí, không "giết chét" khi thanh toán.</p>
            </div>
            <div class="tt-card">
                <h3>Hỗ trợ tận tâm</h3>
                <p>Đội ngũ hỗ trợ phản hồi mọi thắc mắc về sản phẩm, đơn hàng và đổi trả trong giờ làm việc.</p>
            </div>
            <div class="tt-card">
                <h3>Mua sắm dễ dàng</h3>
                <p>Giao diện rõ ràng, tìm kiếm nhanh, đặt hàng đơn giản — cả trên máy tính lẫn điện thoại.</p>
            </div>
        </div>

        <p>
            Cảm ơn bạn đã ghé thăm FASHION SHOP. Nếu cần hỗ trợ, hãy truy cập trang
            <a href="<?= e($duong_dan_goc) ?>/lien_he.php">Liên hệ</a> — chúng tôi luôn sẵn sàng giúp bạn.
        </p>
    </div>

    <div class="tt-thao-tac">
        <a class="btn" href="<?= e($duong_dan_goc) ?>/san_pham.php">Mua sắm ngay</a>
        <a class="btn secondary" href="<?= e($duong_dan_goc) ?>/lien_he.php">Liên hệ chúng tôi</a>
    </div>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>