<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

$duong_dan_goc = '/website_ban_quan_ao';
$tieu_de = 'Hướng dẫn mua hàng';

require __DIR__ . '/giao_dien/dau_trang.php';
?>

<section class="trang-thong-tin">
    <p class="tt-eyebrow">HỖ TRỢ</p>
    <h1>Hướng dẫn mua hàng tại FASHION SHOP</h1>
    <p class="tt-lead">
        Đặt hàng tại FASHION SHOP chỉ mất vài phút. Làm theo 4 bước bên dưới —
        nếu gặp vấn đề, liên hệ hotline để được hỗ trợ ngay.
    </p>

    <div class="tt-noi-dung">
        <h2>Bước 1 — Chọn sản phẩm</h2>
        <p>
            Duyệt <a href="<?= e($duong_dan_goc) ?>/san_pham.php">danh sách sản phẩm</a> hoặc tìm theo từ khóa,
            lọc theo danh mục và sắp xếp theo giá. Ở trang chi tiết, chọn <b>kích thước</b> và
            <b>màu sắc</b> mong muốn — hệ thống hiển thị tồn kho còn lại của từng tổ hợp để bạn chọn chính xác.
        </p>

        <h2>Bước 2 — Thêm vào giỏ hàng</h2>
        <p>
            Nhấn <b>Thêm vào giỏ</b> để tiếp tục mua sắm, hoặc <b>Mua ngay</b> để thanh toán luôn.
            Bạn có thể kiểm tra, tăng giảm số lượng và xóa sản phẩm tại trang
            <a href="<?= e($duong_dan_goc) ?>/gio_hang.php">Giỏ hàng</a> bất kỳ lúc nào.
        </p>

        <h2>Bước 3 — Điền thông tin và thanh toán</h2>
        <p>
            Tại trang thanh toán, điền họ tên, số điện thoại và địa chỉ nhận hàng chính xác,
            chọn phương thức thanh toán phù hợp, sau đó xác nhận đặt hàng.
        </p>
        <ul>
            <li><b>Thanh toán khi nhận hàng (COD):</b> kiểm tra hàng trước khi trả tiền người giao.</li>
            <li><b>Chuyển khoản ngân hàng:</b> chuyển theo thông tin hiện trên trang, ghi mã đơn hàng vào nội dung.</li>
            <li><b>Ví điện tử (MoMo, VNPay):</b> quét mã và thanh toán — đơn hàng được xác nhận ngay.</li>
        </ul>

        <h2>Bước 4 — Nhận hàng và đánh giá</h2>
        <p>
            Đơn hàng được xử lý trong giờ làm việc và giao trong 2 – 5 ngày tùy khu vực.
            Bạn theo dõi trạng thái tại trang <a href="<?= e($duong_dan_goc) ?>/don_hang.php">Đơn hàng</a>.
            Sau khi nhận hàng, hãy vào trang sản phẩm và để lại <b>đánh giá số sao</b> —
            đóng góp của bạn giúp những khách hàng khác chọn đúng sản phẩm.
        </p>

        <h2>Lưu ý quan trọng</h2>
        <ul>
            <li>Miễn phí giao hàng cho đơn hàng từ <b>500.000đ</b>.</li>
            <li>Kiểm tra hàng trước khi thanh toán (với đơn COD).</li>
            <li>Đổi trả trong <b>7 ngày</b> — xem điều kiện tại <a href="<?= e($duong_dan_goc) ?>/chinh_sach_doi_tra.php">Chính sách đổi trả</a>.</li>
            <li>Cần hỗ trợ nhanh? Gọi hotline <b>0963436534</b> (8:00 – 21:00) hoặc xem trang <a href="<?= e($duong_dan_goc) ?>/lien_he.php">Liên hệ</a>.</li>
        </ul>
    </div>

    <div class="tt-thao-tac">
        <a class="btn" href="<?= e($duong_dan_goc) ?>/san_pham.php">Bắt đầu mua sắm</a>
        <a class="btn secondary" href="<?= e($duong_dan_goc) ?>/gio_hang.php">Xem giỏ hàng</a>
    </div>
</section>

<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>