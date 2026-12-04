<?php
/*
|--------------------------------------------------------------------------
| FOOTER KHÁCH HÀNG (giao_dien/chan_trang.php)
| Đóng </main> + footer đầy đủ + </body>. Đối xứng với dau_trang.php.
| Gồm 4 cột: thương hiệu (kèm điểm sao trung bình toàn shop), liên kết,
| hỗ trợ khách hàng, liên hệ — và thanh bản quyền + phương thức thanh toán.
| Lưu ý: Hotline / email / địa chỉ / link mạng xã hội bên dưới là thông tin
| MẪU — hãy sửa trực tiếp trong file này cho đúng với cửa hàng của bạn.
|--------------------------------------------------------------------------
*/
// Một số trang đặt $duong_dan_goc = '' (vd tai_khoan.php) → dùng lại giá trị gốc chuẩn
$chan_trang_goc = (isset($duong_dan_goc) && $duong_dan_goc !== '')
    ? $duong_dan_goc
    : '/website_ban_quan_ao';

// Điểm sao trung bình toàn cửa hàng (từ bảng danh_gia; bảng chưa có thì bỏ qua)
$ft_diem_tb = 0.0;
$ft_so_dg   = 0;
if (isset($conn)) {
    try {
        $ft_row = $conn->query(
            "SELECT AVG(so_sao) AS diem_tb, COUNT(*) AS so_dg
             FROM danh_gia
             WHERE trang_thai = 'hien_thi'"
        )->fetch(PDO::FETCH_ASSOC);

        if ($ft_row && (int) $ft_row['so_dg'] > 0) {
            $ft_diem_tb = round((float) $ft_row['diem_tb'], 1);
            $ft_so_dg   = (int) $ft_row['so_dg'];
        }
    } catch (Throwable $e) {
        // Bảng danh_gia chưa tồn tại (chưa chạy SQL nâng cấp) → footer vẫn hiển thị bình thường
    }
}
?>
<style id="footer-css">
/* ===================== FOOTER ĐẦY ĐỦ (CSS nhúng trong chan_trang.php) =====================
   Khối này nằm trong thân trang nên được áp dụng SAU css/style.css,
   tự đè lên rule .footer cũ. Không cần chỉnh style.css nữa. */
.footer {
    margin-top: 56px;
    padding: 0;
    text-align: left;
    background: var(--mau-chu);
    color: #d8d8d8;
}

.footer-main {
    max-width: 1200px;
    margin: 0 auto;
    padding: 46px 15px 36px;
    display: grid;
    grid-template-columns: 1.6fr 1fr 1.15fr 1.25fr;
    gap: 36px;
    text-align: left;
}

.footer-col {
    min-width: 0;
}

.footer-col h4 {
    margin: 4px 0 14px;
    font-size: 14px;
    font-weight: 700;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    color: #fff;
}

.footer-col ul {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.footer-col ul a {
    color: #d8d8d8;
    text-decoration: none;
    font-size: 13.5px;
    transition: color 0.15s;
}

.footer-col ul a:hover {
    color: #fff;
    text-decoration: underline;
}

.footer-logo {
    margin: 0 0 8px;
    font-size: 20px;
    font-weight: 800;
    letter-spacing: 1.5px;
    color: #fff;
}

.footer-slogan {
    margin: 0 0 14px;
    font-size: 14px;
    color: #d8d8d8;
}

.footer-mo-ta {
    margin: 0 0 16px;
    font-size: 13.5px;
    line-height: 1.75;
    color: #a9a9a9;
}

/* Điểm sao trung bình toàn shop */
.footer-diem {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin: 0 0 16px;
    font-size: 13px;
    color: #c9c9c9;
}

.footer-diem .footer-sao {
    color: #f0a500;
    letter-spacing: 2px;
    font-size: 16px;
}

.footer-diem b {
    color: #fff;
    font-size: 14.5px;
}

/* Mạng xã hội */
.footer-social {
    display: flex;
    gap: 10px;
}

.footer-social a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.25);
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
    transition: background 0.2s, transform 0.2s, border-color 0.2s;
}

.footer-social a:hover {
    background: var(--mau-chinh, #a35d4e);
    border-color: var(--mau-chinh, #a35d4e);
    transform: translateY(-2px);
}

.footer-social svg {
    width: 17px;
    height: 17px;
}

/* Liên hệ: icon + nội dung */
.footer-lien-he li {
    display: flex;
    gap: 10px;
    font-size: 13.5px;
    line-height: 1.65;
    color: #d8d8d8;
}

.footer-lien-he li b {
    color: #fff;
}

.footer-lien-he svg {
    width: 16px;
    height: 16px;
    flex: 0 0 16px;
    margin-top: 3px;
    color: #c9a99a;
}

/* Thanh dưới cùng */
.footer-bottom {
    border-top: 1px solid rgba(255, 255, 255, 0.12);
}

.footer-bottom-inner {
    max-width: 1200px;
    margin: 0 auto;
    padding: 16px 15px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}

.footer-copy {
    margin: 0;
    font-size: 12.5px;
    color: #9d9d9d;
}

.footer-copy b {
    color: #e9e9e9;
    letter-spacing: 0.5px;
}

.footer-thanh-toan {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.footer-thanh-toan span {
    padding: 5px 11px;
    border-radius: 6px;
    border: 1px solid rgba(255, 255, 255, 0.18);
    background: rgba(255, 255, 255, 0.08);
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.4px;
    color: #e9e9e9;
}

@media (max-width: 900px) {
    .footer-main {
        grid-template-columns: 1fr 1fr;
        gap: 30px;
    }
}

@media (max-width: 560px) {
    .footer-main {
        grid-template-columns: 1fr;
        gap: 26px;
    }

    .footer-bottom-inner {
        flex-direction: column;
        justify-content: center;
    }
}
</style>
</main>

<footer class="footer">
    <div class="footer-main">

        <!-- Cột 1: thương hiệu -->
        <div class="footer-col footer-brand">
            <p class="footer-logo">FASHION SHOP</p>
            <p class="footer-slogan">Thời trang dành cho phong cách của bạn.</p>
            <p class="footer-mo-ta">
                FASHION SHOP tuyển chọn trang phục chất lượng — từ áo thun, áo sơ mi,
                quần đến váy và áo khoác. Kiểu dáng hiện đại, giá hợp lý, giao hàng
                toàn quốc và hỗ trợ đổi trả trong 7 ngày.
            </p>
            <?php if ($ft_so_dg > 0): ?>
                <p class="footer-diem">
                    <span class="footer-sao"><?= ve_sao_diem($ft_diem_tb) ?></span>
                    <b><?= e(number_format($ft_diem_tb, 1)) ?>/5</b>
                    <span>từ <?= $ft_so_dg ?> đánh giá sản phẩm của khách hàng</span>
                </p>
            <?php endif; ?>
            <div class="footer-social">
                <!-- Link mạng xã hội thật của shop — mở tab mới, rel noopener an toàn -->
                <a href="https://www.facebook.com/share/18g3r1z88h/?mibextid=wwXIfr" target="_blank" rel="noopener" title="Facebook của FASHION SHOP" aria-label="Facebook">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor"><path d="M13.5 22v-8h2.7l.4-3.2h-3.1V8.7c0-.9.3-1.6 1.6-1.6h1.7V4.2c-.3 0-1.3-.1-2.5-.1-2.5 0-4.2 1.5-4.2 4.3v2.4H7.5V14h2.6v8h3.4z"/></svg>
                </a>
                <a href="https://www.instagram.com/nvhoang_0302?fqnt=bjg3Zzkxejh5aWt3&amp;utm_source=qr" target="_blank" rel="noopener" title="Instagram của FASHION SHOP" aria-label="Instagram">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="1.1" fill="currentColor" stroke="none"/></svg>
                </a>
                <a href="https://www.threads.com/@nvhoang_0302?igshid=NTc4MTIwNjQ2YQ==" target="_blank" rel="noopener" title="Threads của FASHION SHOP" aria-label="Threads">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M18.263 11.097c-.03-3.486-1.92-5.586-5.111-5.586-2.13 0-3.922.963-4.863 2.499l2.062 1.438c.535-.843 1.272-1.543 2.628-1.543 1.528 0 2.318.85 2.544 2.431a15 15 0 0 0-2.236-.173c-4.125 0-6.068 1.867-6.068 4.336s1.943 3.99 4.804 3.99c3.139 0 5.013-2.115 5.781-4.735.798.361 1.348 1.204 1.348 2.47 0 3.387-3.907 5.232-7.22 5.232-4.885 0-8.077-3.207-8.077-8.424 0-6.392 4.223-10.487 9.9-10.487 3.808 0 5.69 1.671 6.97 3.914l2.108-1.475C21.44 2.078 18.331 0 13.663 0 6.227 0 1.168 5.277 1.168 12.934c0 7 4.953 11.066 10.856 11.066 4.878 0 9.809-2.846 9.809-7.716 0-2.545-1.46-4.231-3.569-5.187m-6.33 4.855c-1.077 0-2.026-.512-2.026-1.453 0-1.483 1.822-1.934 3.606-1.934.678 0 1.34.045 1.927.173-.422 1.927-1.671 3.215-3.508 3.214Z"/></svg>
                </a>
                <a href="https://www.tiktok.com/@hoang030205?_r=1&amp;_t=ZS-9BoeGPuw3AD" target="_blank" rel="noopener" title="TikTok của FASHION SHOP" aria-label="TikTok">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor"><path d="M16.6 3c.4 2 1.7 3.4 3.9 3.6v2.9c-1.5 0-2.8-.4-3.9-1.2v5.6c0 3.6-2.4 6.1-5.8 6.1-3.2 0-5.6-2.3-5.6-5.4 0-3 2.3-5.3 5.5-5.3.3 0 .7 0 1 .1v3c-.3-.1-.6-.2-1-.2-1.4 0-2.4 1-2.4 2.4 0 1.4 1 2.4 2.5 2.4 1.6 0 2.7-1.1 2.7-2.9V3h3.1z"/></svg>
                </a>
                <a href="#" title="YouTube của FASHION SHOP" aria-label="YouTube">
                    <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor"><path d="M21.6 7.2a2.6 2.6 0 0 0-1.8-1.8C18.2 5 12 5 12 5s-6.2 0-7.8.4A2.6 2.6 0 0 0 2.4 7.2 27 27 0 0 0 2 12a27 27 0 0 0 .4 4.8 2.6 2.6 0 0 0 1.8 1.8C5.8 19 12 19 12 19s6.2 0 7.8-.4a2.6 2.6 0 0 0 1.8-1.8A27 27 0 0 0 22 12a27 27 0 0 0-.4-4.8zM10 15V9l5.2 3L10 15z"/></svg>
                </a>
            </div>
        </div>

        <!-- Cột 2: liên kết -->
        <div class="footer-col">
            <h4>Về chúng tôi</h4>
            <ul>
                <li><a href="<?= e($chan_trang_goc) ?>/index.php">Trang chủ</a></li>
                <li><a href="<?= e($chan_trang_goc) ?>/san_pham.php">Sản phẩm</a></li>
                <li><a href="<?= e($chan_trang_goc) ?>/gioi_thieu.php">Giới thiệu</a></li>
                <li><a href="<?= e($chan_trang_goc) ?>/lien_he.php">Liên hệ</a></li>
            </ul>
        </div>

        <!-- Cột 3: hỗ trợ khách hàng -->
        <div class="footer-col">
            <h4>Hỗ trợ khách hàng</h4>
            <ul>
                <li><a href="<?= e($chan_trang_goc) ?>/gio_hang.php">Giỏ hàng</a></li>
                <li><a href="<?= e($chan_trang_goc) ?>/don_hang.php">Tra cứu đơn hàng</a></li>
                <li><a href="<?= e($chan_trang_goc) ?>/tai_khoan.php">Tài khoản của tôi</a></li>
                <li><a href="<?= e($chan_trang_goc) ?>/huong_dan_mua_hang.php">Hướng dẫn mua hàng</a></li>
                <li><a href="<?= e($chan_trang_goc) ?>/chinh_sach_doi_tra.php">Chính sách đổi trả</a></li>
                <li><a href="<?= e($chan_trang_goc) ?>/chinh_sach_bao_mat.php">Chính sách bảo mật</a></li>
            </ul>
        </div>

        <!-- Cột 4: liên hệ (thông tin mẫu — sửa cho đúng cửa hàng của bạn) -->
        <div class="footer-col">
            <h4>Liên hệ</h4>
            <ul class="footer-lien-he">
                <li>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    <span>123 Nguyễn Trãi, Quận 1,<br>TP. Hồ Chí Minh</span>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.9a2 2 0 0 1-.4 2.1L8.1 10a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.9.6 2.9.7a2 2 0 0 1 1.6 2z"/></svg>
                    <span>Hotline: <b>1900 1234</b><br>(8:00 – 21:00 hằng ngày)</span>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                    <span>hotro@fashionshop.vn</span>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/></svg>
                    <span>Mở cửa 8:00 – 21:00<br>tất cả các ngày trong tuần</span>
                </li>
            </ul>
        </div>
    </div>

    <!-- Thanh bản quyền + phương thức thanh toán -->
    <div class="footer-bottom">
        <div class="footer-bottom-inner">
            <p class="footer-copy">&copy; <?= date('Y') ?> <b>FASHION SHOP</b>. Mọi quyền được bảo lưu.</p>
            <div class="footer-thanh-toan">
                <span>COD</span>
                <span>MoMo</span>
                <span>VNPay</span>
                <span>ATM / Visa</span>
                <span>Chuyển khoản</span>
            </div>
        </div>
    </div>
</footer>

<!-- JS chung: confirm [data-xac-nhan], toggle hiện/ẩn mật khẩu -->
<script src="<?= e($chan_trang_goc) ?>/js/script.js"></script>
</body>
</html>