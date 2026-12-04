<?php
require_once __DIR__ . '/cau_hinh/ket_noi.php';

$tieu_de = 'Đăng ký';
$duong_dan_goc = '/website_ban_quan_ao';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_kiem_tra();

    $ho_ten = trim($_POST['ho_ten'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $so_dien_thoai = trim($_POST['so_dien_thoai'] ?? '');
    $mat_khau = $_POST['mat_khau'] ?? '';

    // Kiểm tra dữ liệu đầu vào
    if (
        $ho_ten === ''
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($mat_khau) < 8
        || !preg_match('/^[0-9]{10,11}$/', $so_dien_thoai)
    ) {
        thong_bao(
            'loi',
            'Vui lòng nhập đầy đủ họ tên, email hợp lệ, '
            . 'số điện thoại gồm 10–11 chữ số và mật khẩu ít nhất 8 ký tự.'
        );
    } else {
        try {
            $stmt = $conn->prepare(
                'INSERT INTO nguoi_dung
                    (ho_ten, email, so_dien_thoai, mat_khau)
                 VALUES (?, ?, ?, ?)'
            );

            $stmt->execute([
                $ho_ten,
                $email,
                $so_dien_thoai,
                password_hash($mat_khau, PASSWORD_DEFAULT)
            ]);

            thong_bao('ok', 'Đăng ký thành công. Hãy đăng nhập.');
            header('Location: ' . $duong_dan_goc . '/dang_nhap.php');
            exit;

        } catch (PDOException $e) {
            thong_bao(
                'loi',
                'Email đã được sử dụng hoặc có lỗi dữ liệu.'
            );
        }
    }
}

require __DIR__ . '/giao_dien/dau_trang.php';
?>
<style>
/* =====================================================
   FASHION SHOP — GIAO DIỆN ĐĂNG KÝ (bám sát thương hiệu)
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
    min-height: 620px;
    padding: 44px 38px;
    color: #fff;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    background:
        linear-gradient(155deg, rgba(122, 70, 57, 0.93), rgba(54, 30, 23, 0.97)),
        url("<?= e($duong_dan_goc) ?>/uploads/san_pham/b4fd94972b2984b250eb0ee158722aa7.jpg") center / cover no-repeat;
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
    padding: 40px 46px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
.auth-form-head { margin-bottom: 22px; }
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
    margin-bottom: 15px;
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

/* Gợi ý / chỉ báo độ mạnh mật khẩu (chỉ tham khảo, không thay đổi xác thực) */
.auth-hint {
    margin: -6px 0 12px;
    font-size: 12px;
    color: #999;
}
.auth-hint .min { color: #999; }
.auth-hint .min.ok { color: #2f7d44; }

.auth-strength {
    display: flex;
    gap: 6px;
    margin: -4px 0 14px;
}
.auth-strength span {
    flex: 1;
    height: 5px;
    border-radius: 4px;
    background: #ece6e0;
    transition: background .25s;
}
.auth-strength.yeu span:nth-child(1) { background: #d6334c; }
.auth-strength.trung-binh span:nth-child(1),
.auth-strength.trung-binh span:nth-child(2) { background: #e0a32e; }
.auth-strength.manh span:nth-child(1),
.auth-strength.manh span:nth-child(2),
.auth-strength.manh span:nth-child(3) { background: #2f7d44; }
.auth-strength-rabel {
    font-size: 12px;
    font-weight: 600;
    margin: -8px 0 12px;
    color: #999;
    min-height: 16px;
}
.auth-strength-rabel.yeu { color: #d6334c; }
.auth-strength-rabel.trung-binh { color: #b98216; }
.auth-strength-rabel.manh { color: #2f7d44; }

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
    margin: 20px 0;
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
    margin-top: 14px;
    text-align: center;
    font-size: 13px;
    color: #888;
    text-decoration: none;
}

/* ---------- Responsive ---------- */
@media (max-width: 760px) {
    .auth-layout {
        grid-template-columns: 1fr;
        max-width: 480px;
    }
    .auth-brand {
        min-height: 210px;
        padding: 26px 24px;
    }
    .auth-brand-list,
    .auth-brand p { display: none; }
    .auth-form-wrap { padding: 28px 22px; }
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
            <p class="auth-brand-eyebrow">THAM GIA NGAY</p>
            <h2>Mua sắm thông minh,<br>phong cách riêng biệt.</h2>
            <p>Tạo tài khoản FASHION SHOP để trải nghiệm mua sắm trọn vẹn: theo dõi đơn hàng, lưu sản phẩm yêu thích và nhận ưu đãi dành riêng cho thành viên.</p>

            <ul class="auth-brand-list">
                <li><span class="check">✓</span> Đăng ký miễn phí, chỉ 30 giây</li>
                <li><span class="check">✓</span> Quản lý đơn hàng và địa chỉ giao hàng</li>
                <li><span class="check">✓</span> Ưu đãi và thông báo sớm nhất</li>
            </ul>
        </div>

        <div class="auth-brand-foot">© <?= date('Y') ?> FASHION SHOP · Thời trang cho phong cách của bạn</div>
    </aside>

    <!-- CỘT BIỂU MẪU -->
    <div class="auth-form-wrap">
        <div class="auth-form-head">
            <h1>Tạo tài khoản</h1>
            <p>Bắt đầu hành trình phong cách cùng FASHION SHOP.</p>
        </div>

        <form class="auth-form" method="post" autocomplete="on">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

            <div class="auth-field">
                <label for="ho_ten">Họ và tên</label>
                <span class="auth-ico">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M4 20c0-4 4-6 8-6s8 2 8 6"/>
                    </svg>
                </span>
                <input id="ho_ten" type="text" name="ho_ten" required
                       maxlength="100" autocomplete="name"
                       placeholder="Nguyễn Văn A"
                       value="<?= e($_POST['ho_ten'] ?? '') ?>">
            </div>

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

            <div class="auth-field">
                <label for="so_dien_thoai">Số điện thoại</label>
                <span class="auth-ico">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M5 4h4l2 5-3 2a14 14 0 0 0 6 6l2-3 5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>
                    </svg>
                </span>
                <input id="so_dien_thoai" type="tel" name="so_dien_thoai" required
                       minlength="10" maxlength="11"
                       pattern="[0-9]{10,11}" inputmode="numeric"
                       autocomplete="tel" placeholder="0912345678"
                       value="<?= e($_POST['so_dien_thoai'] ?? '') ?>">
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
                       minlength="8" autocomplete="new-password"
                       placeholder="Ít nhất 8 ký tự">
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

            <div class="auth-strength" id="auth-strength">
                <span></span><span></span><span></span>
            </div>
            <div class="auth-strength-rabel" id="auth-strength-rabel">&nbsp;</div>

            <button type="submit" class="auth-submit">Đăng ký</button>

            <div class="auth-divider">hoặc</div>

            <p class="auth-foot">
                Đã có tài khoản?
                <a href="<?= e($duong_dan_goc) ?>/dang_nhap.php">Đăng nhập</a>
            </p>

            <a class="auth-back" href="<?= e($duong_dan_goc) ?>/index.php">← Quay lại trang chủ</a>
        </form>
    </div>
</section>

<script>
(function () {
    // Toggle hiện/ẩn mật khẩu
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

    // Chỉ báo độ mạnh mật khẩu (chỉ tham khảo, không thay đổi xác thực phía máy chủ)
    var mk = document.getElementById('mat_khau');
    var bar = document.getElementById('auth-strength');
    var rabel = document.getElementById('auth-strength-rabel');
    if (mk && bar && rabel) {
        mk.addEventListener('input', function () {
            var v = mk.value;
            var diem = 0;
            if (v.length >= 8) diem++;
            if (/[A-Z]/.test(v) && /[a-z]/.test(v)) diem++;
            if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) diem++;

            bar.className = 'auth-strength';
            rabel.className = 'auth-strength-rabel';
            rabel.textContent = '\u00a0';

            if (v.length === 0) {
                // chưa nhập
            } else if (diem <= 1) {
                bar.classList.add('yeu');
                rabel.classList.add('yeu');
                rabel.textContent = 'Mật khẩu yếu';
            } else if (diem === 2) {
                bar.classList.add('trung-binh');
                rabel.classList.add('trung-binh');
                rabel.textContent = 'Mật khẩu trung bình';
            } else {
                bar.classList.add('manh');
                rabel.classList.add('manh');
                rabel.textContent = 'Mật khẩu mạnh';
            }
        });
    }
})();
</script>
<?php require __DIR__ . '/giao_dien/chan_trang.php'; ?>