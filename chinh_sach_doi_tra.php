<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

$duong_dan_goc = '/website_ban_quan_ao';
$tieu_de = 'Chính sách đổi trả';

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<section class="trang-thong-tin">
    <p class="tt-eyebrow">CHÍNH SÁCH</p>
    <h1>Chính sách đổi trả — 7 ngày</h1>
    <p class="tt-lead">
        FASHION SHOP cam kết đổi trả sản phẩm trong vòng <b>7 ngày</b> kể từ khi bạn
        nhận hàng, theo điều kiện bên dưới. Quy trình đơn giản, hoàn tiền minh bạch.
    </p>

    <div class="tt-noi-dung">
        <h2>1. Điều kiện áp dụng</h2>
        <p>Sản phẩm được đổi trả khi thỏa mãn tất cả các điều kiện sau:</p>
        <ul>
            <li>Trong thời hạn <b>7 ngày</b> kể từ thời điểm nhận hàng thành công.</li>
            <li>Còn nguyên tình trạng: chưa qua giặt, chưa qua sử dụng, còn tag/nhãn mác gốc.</li>
            <li>Có mã đơn hàng và các chứng cứ kèm theo (ảnh chụp sản phẩm, bao bì).</li>
            <li>Sản phẩm thuộc một trong các trường hợp: lỗi sản xuất, hư hỏng khi vận chuyển,
                sai kích thước/màu sắc so với đặt hàng, hoặc không đúng mô tả trên website.</li>
        </ul>

        <h2>2. Các trường hợp không được đổi trả</h2>
        <ul>
            <li>Sản phẩm bị lỗi do người dùng: giặt sai cách, vết bẩn do sử dụng, rách khi mặc.</li>
            <li>Đã quá 7 ngày kể từ khi nhận hàng.</li>
            <li>Sản phẩm khuyến mãi Clearance / hàng giảm giá sâu (thông báo rõ tại thời điểm bán).</li>
            <li>Sản phẩm đã có dấu hiệu đã qua sử dụng hoặc không còn nhãn mác gốc.</li>
        </ul>

        <h2>3. Quy trình đổi trả</h2>
        <ol>
            <li><b>Bước 1:</b> Liên hệ hotline <b>1900 1234</b> hoặc email <b>hotro@fashionshop.vn</b>,
                cung cấp mã đơn hàng (DH…) và mô tả lý do, kèm ảnh chụp sản phẩm.</li>
            <li><b>Bước 2:</b> FASHION SHOP xác nhận trong vòng 24 giờ làm việc và hướng dẫn cách gửi trả hàng.</li>
            <li><b>Bước 3:</b> Gửi sản phẩm về địa chỉ cửa hàng (miễn phí vận chuyển nếu lỗi thuộc về shop).</li>
            <li><b>Bước 4:</b> Sau khi nhận và kiểm tra hàng, shop thực hiện đổi sản phẩm mới hoặc hoàn tiền
                trong vòng 3 – 5 ngày làm việc.</li>
        </ol>

        <h2>4. Hình thức hoàn tiền</h2>
        <ul>
            <li><b>Đơn thanh toán chuyển khoản / ví điện tử:</b> hoàn về chính tài khoản đã thanh toán.</li>
            <li><b>Đơn COD:</b> hoàn qua chuyển khoản ngân hàng mà bạn cung cấp khi yêu cầu đổi trả.</li>
            <li>Phí vận chuyển ban đầu được hoàn lại nếu trường hợp đổi trả do lỗi của FASHION SHOP.</li>
        </ul>

        <p>
            Nếu bạn có câu hỏi về chính sách này, xem trang
            <a href="<?= e($duong_dan_goc) ?>/lien_he.php">Liên hệ</a> hoặc gọi hotline để được giải đáp.
        </p>
    </div>

    <div class="tt-thao-tac">
        <a class="btn" href="<?= e($duong_dan_goc) ?>/don_hang.php">Tra cứu đơn hàng</a>
        <a class="btn secondary" href="<?= e($duong_dan_goc) ?>/lien_he.php">Gửi yêu cầu hỗ trợ</a>
    </div>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>