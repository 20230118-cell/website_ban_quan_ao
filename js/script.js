
document.addEventListener('DOMContentLoaded', function () {

    // Xác nhận trước khi thực hiện thao tác
    document.querySelectorAll('[data-xac-nhan]').forEach(function (nut) {
        nut.addEventListener('click', function (event) {
            const thongBao = nut.getAttribute('data-xac-nhan')
                || 'Bạn có chắc chắn muốn thực hiện thao tác này?';

            if (!confirm(thongBao)) {
                event.preventDefault();
            }
        });
    });

    // Hiện / ẩn mật khẩu
    document.querySelectorAll('[data-toggle-password]').forEach(function (nut) {

        nut.addEventListener('click', function () {

            const inputId = nut.getAttribute('data-toggle-password');
            const input = document.getElementById(inputId);

            if (!input) return;

            if (input.type === 'password') {
                input.type = 'text';
                nut.textContent = 'Ẩn';
            } else {
                input.type = 'password';
                nut.textContent = 'Hiện';
            }
        });

    });

});

/* ============================================================
 | THÊM VÀO GIỎ HÀNG KHÔNG CHUYỂN TRANG (AJAX + toast)
 | - Form gửi tới gio_hang.php có input hanh_dong=them sẽ bị
 |   chặn submit thường, đổi thành fetch → nhận JSON.
 | - gio_hang.php trả về: ok, thong_diep, so_gio, mua_ngay, chuyen_den
 | - Toast nổi góc phải + cập nhật "Giỏ hàng (n)" trên menu.
 | - "Mua ngay" vẫn chuyển sang trang thanh_toan.php như cũ.
 | - Nếu fetch lỗi (mạng, trình duyệt cũ) → submit thường như trước.
 ============================================================ */
(function () {

    // ---- Toast thông báo nổi ----
    function toastWrap() {
        let wrap = document.getElementById('toast-gio-wrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'toast-gio-wrap';
            wrap.style.cssText =
                'position:fixed;top:18px;right:18px;z-index:99999;' +
                'display:flex;flex-direction:column;gap:10px;' +
                'max-width:min(360px,calc(100vw - 36px));';
            document.body.appendChild(wrap);
        }
        return wrap;
    }

    window.toastGioHang = function (thongDiep, thanhCong) {
        const wrap = toastWrap();
        const toast = document.createElement('div');
        toast.setAttribute('role', 'status');
        toast.style.cssText =
            'display:flex;align-items:flex-start;gap:10px;' +
            'padding:13px 16px;border-radius:12px;' +
            'box-shadow:0 10px 30px rgba(23,32,68,.22);' +
            'font:600 14px/1.45 system-ui,-apple-system,sans-serif;color:#fff;' +
            'background:' + (thanhCong
                ? 'linear-gradient(135deg,#2e7d5b,#1f8a70)'
                : 'linear-gradient(135deg,#c0392b,#e74c3c)') + ';' +
            'opacity:0;transform:translateY(-8px);transition:.25s;';
        toast.innerHTML =
            '<span style="font-size:18px;line-height:1.2">' +
            (thanhCong ? '🛒' : '⚠️') + '</span><span style="flex:1"></span>';
        toast.lastElementChild.textContent = thongDiep;
        wrap.appendChild(toast);
        requestAnimationFrame(function () {
            toast.style.opacity = '1';
            toast.style.transform = 'none';
        });
        setTimeout(function () {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(-8px)';
            setTimeout(function () { toast.remove(); }, 300);
        }, 2800);
    };

    // ---- Cập nhật số giỏ hàng trên menu ----
    function capNhatBadge(soGio) {
        const el = document.getElementById('so-luong-gio');
        if (el && typeof soGio === 'number') {
            el.textContent = soGio;
        }
    }

    // ---- Gửi form thêm giỏ bằng fetch ----
    window.themGioAjax = function (form, nutBam) {
        const duLieu = new FormData(form);
        if (nutBam && nutBam.name) {
            duLieu.append(nutBam.name, nutBam.value); // nút "Mua ngay"
        }
        duLieu.append('ajax', '1');

        return fetch(form.action, {
            method: 'POST',
            body: duLieu,
            headers: { 'X-Requested-With': 'fetch' },
            credentials: 'same-origin'
        })
            .then(function (res) {
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function (d) {
                if (d.chuyen_den) {           // Mua ngay → trang thanh toán
                    window.location.href = d.chuyen_den;
                    return;
                }
                window.toastGioHang(
                    d.thong_diep || (d.ok ? 'Đã thêm vào giỏ hàng!' : 'Có lỗi xảy ra.'),
                    !!d.ok
                );
                capNhatBadge(d.so_gio);
            })
            .catch(function () {
                // Lỗi mạng / JSON / trình duyệt cũ → submit thường (fallback).
                // form.submit() gọi trực tiếp nên không kích hoạt lại sự kiện submit.
                form.submit();
            });
    };

    // ---- Chặn submit của các form thêm giỏ trên toàn trang ----
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || !form.matches || !form.matches('form')) return;
        if (!form.action || form.action.indexOf('gio_hang.php') === -1) return;
        if (!form.querySelector('input[name="hanh_dong"][value="them"]')) return;

        e.preventDefault();

        const nutBam = e.submitter
            || (document.activeElement
                && document.activeElement.type === 'submit'
                ? document.activeElement : null);

        window.themGioAjax(form, nutBam);
    });

})();