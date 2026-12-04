<?php
/**
 * Modal chọn biến thể (kích thước / màu sắc / số lượng) trước khi thêm vào giỏ hoặc mua ngay.
 * Được require bởi các trang có thẻ sản phẩm (san_pham.php, index.php, ...).
 *
 * Mỗi thẻ sản phẩm (<article>) cần mang các data attribute sau:
 *   data-ten        = tên sản phẩm
 *   data-gia        = chuỗi giá đã định dạng (vd "250.000đ")
 *   data-anh        = URL ảnh (hoặc rỗng)
 *   data-bien-the   = JSON mảng biến thể: [{id,sid,ten_size,mid,ten_mau,ma_mau,so_luong}, ...]
 *
 * Nút trên thẻ gọi: mnMoModal(this.closest('[data-bien-the]'), 'them' | 'mua_ngay')
 */
?>
<style>
.mn-overlay{position:fixed;inset:0;background:rgba(41,41,41,.45);display:none;align-items:center;justify-content:center;z-index:1000;padding:16px;}
.mn-overlay.mn-open{display:flex;}
.mn-card{background:#fff;border-radius:16px;width:100%;max-width:440px;max-height:92vh;overflow:auto;box-shadow:0 24px 60px rgba(0,0,0,.25);animation:mn-pop .18s ease-out;}
@keyframes mn-pop{from{transform:translateY(16px) scale(.98);opacity:0}to{transform:none;opacity:1}}
.mn-head{display:flex;gap:12px;padding:16px;border-bottom:1px solid #eee;align-items:flex-start;}
.mn-head .mn-anh{width:84px;height:84px;border-radius:10px;object-fit:cover;flex:0 0 auto;background:#f7f3ef;}
.mn-head .mn-ph{width:84px;height:84px;border-radius:10px;flex:0 0 auto;background:#f7f3ef;display:grid;place-items:center;color:#b08b7e;font-size:10px;letter-spacing:1px;}
.mn-head .mn-tt{min-width:0;flex:1;}
.mn-head .mn-ten{font-size:15px;font-weight:700;line-height:1.35;margin:0 0 6px;color:#292929;word-break:break-word;}
.mn-head .mn-gia{font-size:18px;font-weight:800;color:#a35d4e;margin:0;}
.mn-close{border:none;background:#f7f3ef;color:#666;width:32px;height:32px;border-radius:50%;cursor:pointer;font-size:20px;line-height:1;display:grid;place-items:center;flex:0 0 auto;}
.mn-close:hover{background:#efe7e1;color:#292929;}
.mn-body{padding:16px;}
.mn-nhan{font-size:13px;font-weight:700;color:#292929;margin:0 0 8px;display:flex;align-items:center;gap:6px;}
.mn-nhan .mn-req{color:#a35d4e;}
.mn-size-list{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;}
.mn-size-pill{min-width:42px;padding:8px 12px;border:1px solid #d8d0ca;border-radius:8px;background:#fff;font-size:13px;font-weight:600;cursor:pointer;text-align:center;transition:border-color .15s,background .15s,color .15s;}
.mn-size-pill:hover{border-color:#b9a89c;}
.mn-size-pill.mn-act{background:#292929;border-color:#292929;color:#fff;}
.mn-size-pill.mn-out{opacity:.4;text-decoration:line-through;cursor:not-allowed;}
.mn-size-pill:disabled{cursor:not-allowed;}
.mn-mau-list{display:flex;flex-wrap:wrap;gap:12px;margin-bottom:14px;}
.mn-mau-swatch{display:inline-flex;flex-direction:column;align-items:center;gap:4px;cursor:pointer;font-size:11px;color:#666;background:none;border:none;padding:0;font-family:inherit;}
.mn-mau-vong{width:32px;height:32px;border-radius:50%;border:2px solid #e8e2dc;transition:border-color .15s,transform .15s,box-shadow .15s;}
.mn-mau-swatch:hover .mn-mau-vong{border-color:#c9b8ab;}
.mn-mau-swatch.mn-act .mn-mau-vong{border-color:#a35d4e;transform:scale(1.08);box-shadow:0 0 0 2px #fff,0 0 0 4px #a35d4e;}
.mn-mau-swatch.mn-act{color:#292929;font-weight:700;}
.mn-mau-swatch.mn-out{opacity:.4;cursor:not-allowed;}
.mn-ton{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;margin:6px 0 14px;padding:5px 10px;border-radius:20px;}
.mn-ton.con{background:#e6f4ea;color:#1e7e34;}
.mn-ton.het{background:#f3efea;color:#9a8b7e;}
.mn-ton .mn-dot{width:7px;height:7px;border-radius:50%;background:currentColor;}
.mn-qty-row{display:flex;align-items:center;gap:12px;margin-bottom:6px;}
.mn-qty-row .mn-nhan{margin:0;}
.mn-stepper{display:inline-flex;align-items:center;border:1px solid #d8d0ca;border-radius:8px;overflow:hidden;}
.mn-stepper button{width:36px;height:38px;background:#fff;border:none;cursor:pointer;color:#292929;font-size:18px;display:grid;place-items:center;}
.mn-stepper button:first-child{border-right:1px solid #d8d0ca;}
.mn-stepper button:last-child{border-left:1px solid #d8d0ca;}
.mn-stepper button:hover{background:#f7f3ef;color:#a35d4e;}
.mn-stepper input{width:48px;height:38px;text-align:center;border:none;padding:0;font:inherit;background:#fff;}
.mn-foot{display:flex;gap:10px;padding:14px 16px;border-top:1px solid #eee;position:sticky;bottom:0;background:#fff;}
.mn-btn{flex:1;display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:13px;border-radius:9px;font-size:14px;font-weight:700;cursor:pointer;border:1px solid transparent;transition:background .15s,transform .15s;}
.mn-btn svg{width:17px;height:17px;}
.mn-btn-them{background:#fff;color:#a35d4e;border-color:#d8d0ca;}
.mn-btn-them:hover{background:#f7f3ef;border-color:#b9a89c;transform:translateY(-1px);}
.mn-btn-mua{background:#a35d4e;color:#fff;border-color:#a35d4e;}
.mn-btn-mua:hover{background:#292929;border-color:#292929;transform:translateY(-1px);}
.mn-btn:disabled{background:#c9bcb4;color:#fff;border-color:#c9bcb4;cursor:not-allowed;transform:none;}
.mn-no-variant{font-size:13px;color:#666;background:#f7f3ef;border:1px solid #e8e2dc;border-radius:8px;padding:10px 12px;margin-bottom:8px;}
@media (max-width:480px){.mn-card{max-width:100%;}}
</style>

<div class="mn-overlay" id="mn-overlay" aria-hidden="true">
  <div class="mn-card" role="dialog" aria-modal="true" aria-labelledby="mn-ten">
    <div class="mn-head">
      <img class="mn-anh" id="mn-anh" src="" alt="" hidden>
      <div class="mn-ph" id="mn-ph" hidden>FASHION</div>
      <div class="mn-tt">
        <h3 class="mn-ten" id="mn-ten"></h3>
        <p class="mn-gia" id="mn-gia"></p>
      </div>
      <button class="mn-close" type="button" onclick="mnDong()" aria-label="Đóng">×</button>
    </div>
    <div class="mn-body">
      <div id="mn-size-wrap" hidden>
        <p class="mn-nhan">Kích thước <span class="mn-req">*</span></p>
        <div class="mn-size-list" id="mn-size-list"></div>
      </div>
      <div id="mn-mau-wrap" hidden>
        <p class="mn-nhan">Màu sắc <span class="mn-req">*</span></p>
        <div class="mn-mau-list" id="mn-mau-list"></div>
      </div>
      <div id="mn-no-variant" class="mn-no-variant" hidden></div>
      <div class="mn-ton" id="mn-ton" hidden><span class="mn-dot"></span><span id="mn-ton-text"></span></div>
      <div class="mn-qty-row">
        <span class="mn-nhan">Số lượng</span>
        <div class="mn-stepper">
          <button type="button" onclick="mnStep(-1)" aria-label="Giảm số lượng">−</button>
          <input id="mn-qty" type="number" value="1" min="1" max="1">
          <button type="button" onclick="mnStep(1)" aria-label="Tăng số lượng">+</button>
        </div>
      </div>
    </div>
    <div class="mn-foot">
      <button class="mn-btn mn-btn-them" id="mn-btn-them" type="button" onclick="mnXacNhan('them')" aria-label="Thêm vào giỏ hàng">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
        Thêm vào giỏ
      </button>
      <button class="mn-btn mn-btn-mua" id="mn-btn-mua" type="button" onclick="mnXacNhan('mua_ngay')" aria-label="Mua ngay">
        <svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        Mua ngay
      </button>
    </div>
  </div>
</div>

<form id="mn-form" method="post" action="<?= e($duong_dan_goc ?? '') ?>/gio_hang.php" style="display:none">
  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="hanh_dong" value="them">
  <input type="hidden" name="bien_the_id" id="mn-bt-id" value="">
  <input type="hidden" name="so_luong" id="mn-sl" value="1">
  <input type="hidden" name="mua_ngay" id="mn-mn" value="">
  <!-- Thêm giỏ xong quay lại đúng trang đang xem -->
  <input type="hidden" name="quay_lai" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
</form>

<script>
(function () {
  var overlay = document.getElementById('mn-overlay');
  if (!overlay) return;
  var btData = [], map = {};
  var curSid = 0, curMid = 0, curBt = null;
  var sizeWrap = document.getElementById('mn-size-wrap');
  var mauWrap  = document.getElementById('mn-mau-wrap');
  var sizeList = document.getElementById('mn-size-list');
  var mauList  = document.getElementById('mn-mau-list');
  var noVar    = document.getElementById('mn-no-variant');
  var tonEl    = document.getElementById('mn-ton');
  var tonText  = document.getElementById('mn-ton-text');
  var qtyInput = document.getElementById('mn-qty');
  var btnThem  = document.getElementById('mn-btn-them');
  var btnMua   = document.getElementById('mn-btn-mua');

  overlay.addEventListener('click', function (e) { if (e.target === overlay) mnDong(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && overlay.classList.contains('mn-open')) mnDong(); });

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function hasSize() { return btData.some(function (v) { return v.sid; }); }
  function hasMau()  { return btData.some(function (v) { return v.mid; }); }
  function uniqSizes() {
    var seen = {}, out = [];
    btData.forEach(function (v) {
      if (v.sid && !seen[v.sid]) { seen[v.sid] = 1; out.push({ sid: v.sid, ten: v.ten_size || ('' + v.sid) }); }
    });
    return out;
  }
  function uniqMaus() {
    var seen = {}, out = [];
    btData.forEach(function (v) {
      if (v.mid && !seen[v.mid]) { seen[v.mid] = 1; out.push({ mid: v.mid, ten: v.ten_mau || ('' + v.mid), ma: v.ma_mau || '#ccc' }); }
    });
    return out;
  }

  window.mnMoModal = function (card, mode) {
    var ten = card.getAttribute('data-ten') || '';
    var gia = card.getAttribute('data-gia') || '';
    var anh = card.getAttribute('data-anh') || '';
    try { btData = JSON.parse(card.getAttribute('data-bien-the') || '[]'); } catch (e) { btData = []; }
    map = {}; btData.forEach(function (v) { map[(v.sid || 0) + ':' + (v.mid || 0)] = v; });
    curSid = 0; curMid = 0; curBt = null;

    document.getElementById('mn-ten').textContent = ten;
    document.getElementById('mn-gia').textContent = gia;
    var imgEl = document.getElementById('mn-anh'), phEl = document.getElementById('mn-ph');
    if (anh) { imgEl.src = anh; imgEl.alt = ten; imgEl.hidden = false; phEl.hidden = true; }
    else { imgEl.hidden = true; imgEl.src = ''; phEl.hidden = false; }

    renderSelectors();
    overlay.classList.add('mn-open');
    overlay.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    if (mode === 'mua_ngay') btnMua.focus(); else btnThem.focus();
  };
  window.mnDong = function () {
    overlay.classList.remove('mn-open');
    overlay.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
  };
  window.mnStep = function (dir) {
    var v = parseInt(qtyInput.value || '1', 10) + dir;
    var min = parseInt(qtyInput.min || '1', 10), max = parseInt(qtyInput.max || '99', 10);
    if (isNaN(v)) v = min;
    if (v < min) v = min;
    if (v > max) v = max;
    qtyInput.value = v;
  };
  window.mnXacNhan = function (mode) {
    if (!curBt || (curBt.so_luong || 0) <= 0) {
      tonEl.hidden = false; tonEl.className = 'mn-ton het';
      tonText.textContent = curBt ? 'Sản phẩm đã hết hàng.' : 'Vui lòng chọn kích thước/màu sắc.';
      return;
    }
    document.getElementById('mn-bt-id').value = curBt.id;
    document.getElementById('mn-sl').value = parseInt(qtyInput.value || '1', 10) || 1;
    document.getElementById('mn-mn').value = (mode === 'mua_ngay') ? '1' : '';
    const f = document.getElementById('mn-form');
    if (window.themGioAjax) {
      // Thêm giỏ bằng AJAX: hiện toast, không chuyển trang
      // (mua_ngay vẫn được chuyển sang thanh_toan.php bởi themGioAjax)
      window.themGioAjax(f, null);
    } else {
      f.submit(); // dự phòng nếu script.js chưa nạp
    }
  };

  function renderSelectors() {
    sizeList.innerHTML = ''; mauList.innerHTML = '';
    curSid = 0; curMid = 0;

    if (hasSize()) {
      sizeWrap.hidden = false;
      uniqSizes().forEach(function (s) {
        var con = btData.some(function (v) { return v.sid === s.sid && v.so_luong > 0; });
        var el = document.createElement('button');
        el.type = 'button';
        el.className = 'mn-size-pill' + (con ? '' : ' mn-out');
        el.textContent = s.ten;
        el.dataset.sid = s.sid;
        el.disabled = !con;
        el.onclick = function () { curSid = s.sid; refreshAct(); update(); };
        if (!curSid && con) curSid = s.sid;
        sizeList.appendChild(el);
      });
    } else sizeWrap.hidden = true;

    if (hasMau()) {
      mauWrap.hidden = false;
      uniqMaus().forEach(function (m) {
        var con = btData.some(function (v) { return v.mid === m.mid && v.so_luong > 0; });
        var el = document.createElement('button');
        el.type = 'button';
        el.className = 'mn-mau-swatch' + (con ? '' : ' mn-out');
        el.innerHTML = '<span class="mn-mau-vong" style="background:' + m.ma + '"></span>' + escapeHtml(m.ten);
        el.dataset.mid = m.mid;
        el.disabled = !con;
        el.onclick = function () { if (!con) return; curMid = m.mid; refreshAct(); update(); };
        if (!curMid && con) curMid = m.mid;
        mauList.appendChild(el);
      });
    } else mauWrap.hidden = true;

    if (!hasSize() && !hasMau()) {
      noVar.hidden = btData.length > 0;
      if (!noVar.hidden) noVar.textContent = 'Sản phẩm chưa có biến thể.';
      curBt = btData.length ? (btData.find(function (v) { return v.so_luong > 0; }) || btData[0]) : null;
    } else {
      noVar.hidden = true;
      curBt = null;
    }
    refreshAct();
    update();
  }

  function refreshAct() {
    Array.prototype.forEach.call(sizeList.querySelectorAll('.mn-size-pill'), function (el) {
      el.classList.toggle('mn-act', !el.disabled && parseInt(el.dataset.sid, 10) === curSid);
    });
    Array.prototype.forEach.call(mauList.querySelectorAll('.mn-mau-swatch'), function (el) {
      el.classList.toggle('mn-act', !el.disabled && parseInt(el.dataset.mid, 10) === curMid);
    });
  }

  function update() {
    var v = map[(curSid || 0) + ':' + (curMid || 0)];
    curBt = v || null;
    if (!v) {
      tonEl.hidden = false; tonEl.className = 'mn-ton het';
      tonText.textContent = (curSid || curMid) ? 'Không có tổ hợp này' : 'Vui lòng chọn kích thước/màu sắc';
      qtyInput.max = 1; qtyInput.value = 1;
      btnThem.disabled = true; btnMua.disabled = true;
      return;
    }
    if (v.so_luong > 0) {
      tonEl.hidden = false; tonEl.className = 'mn-ton con';
      tonText.textContent = 'Còn hàng (' + v.so_luong + ')';
      qtyInput.max = v.so_luong;
      if (parseInt(qtyInput.value, 10) > v.so_luong) qtyInput.value = v.so_luong;
      if (parseInt(qtyInput.value, 10) < 1) qtyInput.value = 1;
      btnThem.disabled = false; btnMua.disabled = false;
    } else {
      tonEl.hidden = false; tonEl.className = 'mn-ton het';
      tonText.textContent = 'Hết hàng';
      qtyInput.max = 1; qtyInput.value = 1;
      btnThem.disabled = true; btnMua.disabled = true;
    }
  }
})();
</script>