<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

$tieu_de = 'Đăng nhập';
$duong_dan_goc = '/website_ban_quan_ao';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();

    $email = trim($_POST['email'] ?? '');
    $mat_khau = $_POST['mat_khau'] ?? '';

    if (
        $email === ''
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || !is_string($mat_khau)
        || $mat_khau === ''
    ) {
        thong_bao('loi', 'Vui lòng nhập email hợp lệ và mật khẩu.');
    } else {
        // Nạp kèm hồ sơ (SĐT, địa chỉ, ngày sinh) nếu CSDL đã có các cột này;
        // CSDL chưa nâng cấp → dùng truy vấn cũ như trước.
        try {
            $stmt = $conn->prepare(
                'SELECT id, ho_ten, email, mat_khau, vai_tro, so_dien_thoai, dia_chi, ngay_sinh
                 FROM nguoi_dung
                 WHERE email = ?
                 LIMIT 1'
            );
            $stmt->execute([$email]);
            $u = $stmt->fetch();
        } catch (Throwable $e) {
            $stmt = $conn->prepare(
                'SELECT id, ho_ten, email, mat_khau, vai_tro
                 FROM nguoi_dung
                 WHERE email = ?
                 LIMIT 1'
            );
            $stmt->execute([$email]);
            $u = $stmt->fetch();
        }

        if ($u && password_verify($mat_khau, $u['mat_khau'])) {
            session_regenerate_id(true);

            unset($u['mat_khau']);
            $_SESSION['nguoi_dung'] = $u;

            if (la_admin()) {
                header('Location: quan_tri/index.php');
            } else {
                header('Location: index.php');
            }

            exit;
        }

        thong_bao('loi', 'Email hoặc mật khẩu không chính xác.');
    }
}

require __DIR__ . '/giao_dien/dau_trang.php';
?>
<style>
/* =====================================================
   FASHION SHOP — GIAO DIỆN ĐĂNG NHẬP (bám sát thương hiệu)
   ===================================================== */
.auth-layout {
    display: grid;
    grid-template-columns: 1.05fr 1fr;
    max-width: 980px;
    margin: 34px auto 50px;
    border: 1px solid var(--mau-vien, #e8e2dc);
    border-radius: 18px;
    overflow: hidden;
    background: #fff;
    box-shadow: 0 18px 50px rgba(41, 41, 41, 0.10);
}

/* ---------- Cột thương hiệu ---------- */
.auth-brand {
    position: relative;
    min-height: 540px;
    padding: 44px 38px;
    color: #fff;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    background:
        linear-gradient(155deg, rgba(122, 70, 57, 0.93), rgba(54, 30, 23, 0.97)),
        url("<?= e($duong_dan_goc) ?>/uploads/san_pham/8178041c977e7ff2fa46b4f9b687f68f.jpg") center / cover no-repeat;
    overflow: hidden;
}
.auth-brand::before,
.auth-brand::after {
    content: "";
    position: absolute;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.06);
}
.auth-brand::before { width: 260px; height: 260px; top: -90px; right: -90px; }
.auth-brand::after  { width: 180px; height: 180px; bottom: -70px; left: -60px; }

.auth-brand > * { position: relative; z-index: 1; }

.auth-brand-logo {
    font-size: 22px;
    font-weight: 800;
    letter-spacing: 3px;
}
.auth-brand-eyebrow {
    color: #f0d9cf;
    font-size: 12px;
    letter-spacing: 3px;
    font-weight: 700;
    margin: 0 0 12px;
}
.auth-brand h2 {
    margin: 0 0 14px;
    font-size: clamp(24px, 3vw, 30px);
    line-height: 1.25;
}
.auth-brand p {
    margin: 0 0 26px;
    color: #f3e2d8;
    line-height: 1.7;
}
.auth-brand-list {
    list-style: none;
    margin: 0;
    padding: 0;
}
.auth-brand-list li {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 9px 0;
    font-size: 14px;
    color: #f7ece4;
}
.auth-brand-list .check {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    flex: 0 0 22px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.18);
    font-size: 12px;
}
.auth-brand-foot {
    font-size: 12px;
    color: #e9d2c4;
}

/* ---------- Cột biểu mẫu ---------- */
.auth-form-wrap {
    padding: 44px 46px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
.auth-form-head { margin-bottom: 24px; }
.auth-form-head h1 {
    margin: 0 0 6px;
    font-size: 26px;
    color: var(--mau-chu, #292929);
}
.auth-form-head p {
    margin: 0;
    color: #777;
    font-size: 14px;
}

.auth-field {
    position: relative;
    margin-bottom: 16px;
}
.auth-field label {
    display: block;
    margin: 0 0 7px;
    font-size: 13px;
    font-weight: 600;
    color: var(--mau-chu, #292929);
}
.auth-field .auth-ico {
    position: absolute;
    left: 13px;
    top: 38px;
    width: 18px;
    height: 18px;
    color: #b08b7e;
    pointer-events: none;
}
.auth-field .auth-ico svg { width: 18px; height: 18px; display: block; }

.auth-field input {
    box-sizing: border-box;
    width: 100%;
    padding: 12px 14px 12px 42px;
    border: 1px solid #d8d0ca;
    border-radius: 8px;
    background: #fff;
    font: inherit;
    font-size: 14px;
    color: var(--mau-chu, #292929);
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}
.auth-field input::placeholder { color: #b6b0a9; }
.auth-field input:focus {
    border-color: var(--mau-chinh, #a35d4e);
    box-shadow: 0 0 0 3px rgba(163, 93, 78, 0.12);
}
.auth-field.has-toggle input { padding-right: 44px; }

.auth-toggle {
    position: absolute;
    right: 6px;
    top: 31px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: #a98779;
    cursor: pointer;
}
.auth-toggle svg { width: 18px; height: 18px; display: block; }
.auth-toggle:hover { color: var(--mau-chinh, #a35d4e); background: #f7f3ef; }

.auth-submit {
    width: 100%;
    margin-top: 6px;
    padding: 13px;
    border: none;
    border-radius: 8px;
    background: linear-gradient(135deg, #b06a5a, #7a4639);
    color: #fff;
    font-size: 15px;
    font-weight: 700;
    letter-spacing: .4px;
    cursor: pointer;
    box-shadow: 0 8px 18px rgba(122, 70, 57, 0.22);
    transition: transform .2s, box-shadow .2s;
}
.auth-submit:hover {
    transform: translateY(-1px);
    box-shadow: 0 11px 22px rgba(122, 70, 57, 0.30);
}

.auth-divider {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 22px 0;
    color: #aaa;
    font-size: 12px;
}
.auth-divider::before,
.auth-divider::after {
    content: "";
    flex: 1;
    height: 1px;
    background: #e8e2dc;
}

.auth-foot {
    margin: 0;
    text-align: center;
    font-size: 14px;
    color: #666;
}
.auth-foot a,
.auth-back {
    color: var(--mau-chinh, #a35d4e);
    font-weight: 600;
}
.auth-foot a:hover,
.auth-back:hover { text-decoration: underline; }

.auth-back {
    display: block;
    margin-top: 16px;
    text-align: center;
    font-size: 13px;
    color: #888;
    text-decoration: none;
}

/* ---------- Responsive ---------- */
@media (max-width: 760px) {
    .auth-layout {
        grid-template-columns: 1fr;
        max-width: 460px;
    }
    .auth-brand {
        min-height: 200px;
        padding: 26px 24px;
    }
    .auth-brand-list,
    .auth-brand p { display: none; }
    .auth-form-wrap { padding: 30px 24px; }
}
@media (max-width: 480px) {
    .auth-form-wrap { padding: 24px 18px; }
}
</style>

<section class="auth-layout">

    <!-- CỘT THƯƠNG HIỆU -->
    <aside class="auth-brand">
        <div class="auth-brand-logo">FASHION SHOP</div>

        <div>
            <p class="auth-brand-eyebrow">BỘ SƯU TẬP MỚI</p>
            <h2>Phong cách của bạn,<br>bắt đầu từ đây.</h2>
            <p>Đăng nhập để theo dõi đơn hàng, lưu sản phẩm yêu thích và nhận ưu đãi sớm nhất từ FASHION SHOP.</p>

            <ul class="auth-brand-list">
                <li><span class="check">✓</span> Theo dõi đơn hàng mọi lúc</li>
                <li><span class="check">✓</span> Thanh toán an toàn, đa phương thức</li>
                <li><span class="check">✓</span> Ưu đãi thành viên độc quyền</li>
            </ul>
        </div>

        <div class="auth-brand-foot">© <?= date('Y') ?> FASHION SHOP · Thời trang cho phong cách của bạn</div>
    </aside>

    <!-- CỘT BIỂU MẪU -->
    <div class="auth-form-wrap">
        <div class="auth-form-head">
            <h1>Đăng nhập</h1>
            <p>Chào mừng bạn quay lại FASHION SHOP!</p>
        </div>

        <form class="auth-form" method="post" autocomplete="on">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <div class="auth-field">
                <label for="email">Email</label>
                <span class="auth-ico">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <path d="m3 7 9 6 9-6"/>
                    </svg>
                </span>
                <input id="email" type="email" name="email" required
                       maxlength="150" autocomplete="email"
                       placeholder="ban@email.com"
                       value="<?= e($_POST['email'] ?? '') ?>">
            </div>

            <div class="auth-field has-toggle">
                <label for="mat_khau">Mật khẩu</label>
                <span class="auth-ico">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="11" width="16" height="9" rx="2"/>
                        <path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                    </svg>
                </span>
                <input id="mat_khau" type="password" name="mat_khau" required
                       autocomplete="current-password"
                       placeholder="••••••••">
                <button type="button" class="auth-toggle" data-toggle="mat_khau"
                        aria-label="Hiện mật khẩu" title="Hiện / ẩn mật khẩu">
                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                    <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                         style="display:none">
                        <path d="M3 3l18 18"/>
                        <path d="M10.6 10.6a3 3 0 0 0 4.2 4.2"/>
                        <path d="M9.4 5.2A10.8 10.8 0 0 1 12 5c6 0 10 7 10 7a18 18 0 0 1-3 3.6"/>
                        <path d="M6.1 6.1A18 18 0 0 0 2 12s4 7 10 7a10.8 10.8 0 0 0 3-.4"/>
                    </svg>
                </button>
            </div>

            <button type="submit" class="auth-submit">Đăng nhập</button>

            <div class="auth-divider">hoặc</div>

            <p class="auth-foot">
                Chưa có tài khoản?
                <a href="<?= e($duong_dan_goc) ?>/dang_ky.php">Đăng ký ngay</a>
            </p>

            <a class="auth-back" href="<?= e($duong_dan_goc) ?>/index.php">← Quay lại trang chủ</a>
        </form>
    </div>
</section>

<script>
(function () {
    document.querySelectorAll('.auth-toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = btn.getAttribute('data-toggle');
            var input = document.getElementById(id);
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('.eye-open').style.display = show ? 'none' : '';
            btn.querySelector('.eye-off').style.display  = show ? '' : 'none';
            btn.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
        });
    });
})();
</script>
<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>