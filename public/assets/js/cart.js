/* SPORTZONE – Bước 7: giỏ hàng + thanh toán (không dùng inline handler vì CSP). Chỉ là lớp bổ trợ: mọi thao tác đều có form POST thật làm nền. */
(function () {
  'use strict';
  const SZ = window.SZ;
  if (!SZ) return;
  const fmt = n => new Intl.NumberFormat('vi-VN').format(n) + ' ₫';
  const setCount = n => document.querySelectorAll('[data-cart-count]').forEach(el => {
    el.textContent = n > 99 ? '99+' : String(n); el.hidden = !(n > 0);
  });

  // ---- Trang chi tiết: "Thêm vào giỏ" không tải lại trang (app.js đã chặn trước nếu chưa chọn size) ----
  const pd = document.getElementById('pdForm');
  if (pd) {
    pd.addEventListener('submit', async e => {
      if (e.defaultPrevented) return;
      e.preventDefault();
      const btn = document.getElementById('pdAdd');
      const body = { variant_id: Number(pd.elements.variant_id.value), quantity: Number(pd.elements.quantity.value) };
      if (btn.disabled) return;
      btn.disabled = true; btn.classList.add('is-loading');
      try {
        const data = await SZ.api('/cart/add', { method: 'POST', body });
        setCount(data.count);
        SZ.toast('success', data.message);
        let note = document.getElementById('pdAdded');
        if (!note) {
          note = document.createElement('p'); note.id = 'pdAdded'; note.className = 'pd-added'; note.setAttribute('role', 'status');
          const a = document.createElement('a'); a.className = 'sz-link'; a.textContent = 'Xem giỏ hàng và thanh toán';
          const t = document.createElement('span'); note.append(t, a);
          pd.querySelector('.pd-buy').after(note);
        }
        note.querySelector('span').textContent = 'Đã thêm vào giỏ hàng.';
        note.querySelector('a').href = data.cart_url; note.hidden = false;
      } catch (err) {
        SZ.toast('danger', err.message || 'Không thêm được vào giỏ hàng.');
      } finally {
        btn.disabled = false; btn.classList.remove('is-loading');
      }
    });
  }

  // ---- Trang giỏ hàng: bấm +/– thì tự gửi form sau một nhịp (bấm liên tiếp chỉ gửi một lần) ----
  document.querySelectorAll('form[data-cart-qty]').forEach(f => {
    const input = f.querySelector('input[name="quantity"]');
    const max = Number(input.dataset.max) || 10;
    let timer;
    const clamp = v => { let n = parseInt(String(v).replace(/\D/g, ''), 10); if (!n || n < 1) n = 1; return Math.min(n, max); };
    const queue = () => { clearTimeout(timer); timer = setTimeout(() => f.requestSubmit(), 450); };
    f.addEventListener('click', e => {
      const b = e.target.closest('button[data-step]');
      if (!b) return;
      const before = clamp(input.value), want = before + Number(b.dataset.step), n = clamp(want);
      if (want > max) SZ.toast('warning', 'Chỉ có thể mua tối đa ' + max + ' sản phẩm cho phiên bản này.');
      input.value = n;
      if (n !== before) queue();
    });
    input.addEventListener('change', () => { const before = input.defaultValue; input.value = clamp(input.value); if (input.value !== before) queue(); });
  });

  // ---- Trang thanh toán: cập nhật phí giao hàng/tổng (chỉ để xem; server tính lại khi đặt), ẩn địa chỉ khi nhận tại cửa hàng, gợi ý phường/xã ----
  const co = document.getElementById('coForm');
  if (co) {
    const feeEl = document.getElementById('coFee'), totalEl = document.getElementById('coTotal');
    const after = Number(document.getElementById('coSum').dataset.after) || 0;
    const addr = document.getElementById('coAddress');
    const radios = [...co.querySelectorAll('input[name="shipping_method_id"]')];
    const sync = () => {
      const r = radios.find(x => x.checked);
      const fee = r ? Number(r.dataset.fee) : 0;
      feeEl.textContent = fee === 0 ? 'Miễn phí' : fmt(fee);
      totalEl.textContent = fmt(after + fee);
      const pickup = !!r && r.dataset.code === 'pickup';
      addr.hidden = pickup; addr.disabled = pickup;        // fieldset bị disable thì các ô bên trong không được gửi đi
    };
    radios.forEach(r => r.addEventListener('change', sync));
    sync();

    const prov = document.getElementById('province_id'), list = document.getElementById('wardList');
    let seq = 0;
    const loadWards = async () => {
      const my = ++seq; list.replaceChildren();
      if (!prov.value) return;
      try {
        const d = await SZ.api(co.dataset.wards + '?province_id=' + encodeURIComponent(prov.value));
        if (my !== seq) return;
        d.items.forEach(n => { const o = document.createElement('option'); o.value = n; list.appendChild(o); });
      } catch (e) { /* không có gợi ý thì khách tự nhập */ }
    };
    prov.addEventListener('change', loadWards);
    loadWards();
  }
})();
