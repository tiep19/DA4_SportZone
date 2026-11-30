/* Admin Bước 4: tiện ích cho form danh mục / sản phẩm (không dùng inline handler vì CSP). Mọi kiểm tra ở đây chỉ để tiện dùng, backend vẫn validate lại. */
(function () {
  'use strict';
  const $ = (s, r) => (r || document).querySelector(s);
  const $$ = (s, r) => [...(r || document).querySelectorAll(s)];
  const note = (type, msg) => { const h = $('#toastHost'); if (!h || !window.bootstrap) return alert(msg);
    const el = document.createElement('div'); el.className = 'toast sz-toast t-' + type; el.setAttribute('role', 'alert');
    el.innerHTML = '<div class="toast-body"><span></span></div>'; el.querySelector('span').textContent = msg; h.appendChild(el);
    el.addEventListener('hidden.bs.toast', () => el.remove()); new bootstrap.Toast(el, { delay: 6000 }).show(); };

  // ---- Slug tự sinh từ tên (chỉ khi tạo mới và người dùng chưa tự gõ slug) ----
  const slugify = t => t.toLowerCase().replace(/đ/g, 'd').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  $$('[data-slug-source]').forEach(src => {
    const tgt = $(src.dataset.slugSource); if (!tgt || tgt.dataset.slugTarget !== 'auto') return;
    let touched = tgt.value !== '';
    tgt.addEventListener('input', () => { touched = tgt.value !== ''; });
    src.addEventListener('input', () => { if (!touched) tgt.value = slugify(src.value); });
  });

  // ---- Ô tiền: tự thêm dấu chấm ngăn cách hàng nghìn ----
  $$('[data-money]').forEach(inp => {
    const fmt = () => { const d = inp.value.replace(/\D+/g, ''); inp.value = d ? d.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : ''; };
    inp.addEventListener('input', fmt);
  });
  // ---- Gợi ý % giảm giá ----
  $$('[data-discount-base]').forEach(sale => {
    const base = $(sale.dataset.discountBase), out = $(sale.dataset.discountOut); if (!base || !out) return;
    const num = e => parseInt(e.value.replace(/\D+/g, ''), 10) || 0;
    const upd = () => { const b = num(base), s = num(sale);
      out.textContent = !s ? '' : (s >= b ? 'Giá khuyến mãi phải nhỏ hơn giá gốc.' : 'Giảm ' + Math.round((1 - s / b) * 100) + '% so với giá gốc.'); };
    sale.addEventListener('input', upd); base.addEventListener('input', upd); upd();
  });

  // ---- Chọn màu: đồng bộ ô color và ô hex ----
  $$('[data-color-sync]').forEach(pick => {
    const hex = $(pick.dataset.colorSync); if (!hex) return;
    pick.addEventListener('input', () => { hex.value = pick.value.toUpperCase(); });
    hex.addEventListener('input', () => { if (/^#[0-9a-fA-F]{6}$/.test(hex.value)) pick.value = hex.value; });
  });

  // ---- Tạo biến thể hàng loạt: chọn tất cả + đếm số biến thể sẽ tạo ----
  $$('[data-check-all]').forEach(b => b.addEventListener('click', () => {
    const boxes = $$('input[data-group="' + b.dataset.checkAll + '"]'); const all = boxes.every(x => x.checked);
    boxes.forEach(x => { x.checked = !all; }); b.closest('form').dispatchEvent(new Event('change'));
  }));
  $$('[data-variant-gen]').forEach(f => {
    const out = $('#genCount');
    f.addEventListener('change', () => { const s = $$('[data-gen="size"]:checked', f).length, c = $$('[data-gen="color"]:checked', f).length;
      out.textContent = s && c ? 'Sẽ tạo tối đa ' + s * c + ' biến thể (' + s + ' size × ' + c + ' màu); tổ hợp đã có sẽ bị bỏ qua.' : 'Chọn size và màu để xem số biến thể sẽ tạo.'; });
    f.addEventListener('submit', e => { if (!$$('[data-gen="size"]:checked', f).length || !$$('[data-gen="color"]:checked', f).length) { e.preventDefault(); e.stopImmediatePropagation(); note('danger', 'Hãy chọn ít nhất 1 size và 1 màu.'); } }, true);
  });

  // ---- Upload ảnh: kiểm tra dung lượng, xem trước, kéo thả ----
  const MAX_TOTAL = 10 * 1024 * 1024;   // post_max_size khuyến nghị 12M; chừa dư cho phần còn lại của form
  const okType = f => /^image\/(jpeg|png|webp|avif)$/.test(f.type);
  $$('input[type=file][data-max-mb]').forEach(inp => {
    const form = inp.closest('form'), prev = $('#upPreview'), msg = $('#upMsg');
    const maxB = parseFloat(inp.dataset.maxMb) * 1048576, maxN = parseInt(inp.dataset.maxFiles || '1', 10);
    const validate = () => {
      const files = [...inp.files]; let err = '';
      if (files.length > maxN) err = 'Mỗi lượt tối đa ' + maxN + ' ảnh.';
      else if (files.some(f => !okType(f))) err = 'Chỉ nhận ảnh JPG, PNG, WEBP hoặc AVIF.';
      else if (files.some(f => f.size > maxB)) err = 'Có ảnh nặng hơn ' + inp.dataset.maxMb + ' MB.';
      else if (files.reduce((a, f) => a + f.size, 0) > MAX_TOTAL) err = 'Tổng dung lượng vượt 10 MB, hãy chia thành nhiều lượt.';
      if (msg) msg.textContent = err || (files.length ? 'Đã chọn ' + files.length + ' ảnh.' : '');
      if (msg) msg.classList.toggle('is-err', !!err);
      if (prev) { prev.innerHTML = ''; files.slice(0, 12).forEach(f => { if (!okType(f)) return; const i = document.createElement('img'); i.alt = ''; i.src = URL.createObjectURL(f); i.onload = () => URL.revokeObjectURL(i.src); prev.appendChild(i); }); }
      return !err;
    };
    inp.addEventListener('change', validate);
    form && form.addEventListener('submit', e => { if (inp.files.length && !validate()) { e.preventDefault(); e.stopImmediatePropagation(); } }, true);
    const drop = inp.closest('[data-drop]');
    if (drop) {
      ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('is-over'); }));
      ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('is-over'); }));
      drop.addEventListener('drop', e => { if (e.dataTransfer && e.dataTransfer.files.length) { inp.files = e.dataTransfer.files; validate(); } });
    }
  });

  // ---- Thông số kỹ thuật: thêm / xóa dòng ----
  const rows = $('#specRows');
  if (rows) {
    $('#specAdd')?.addEventListener('click', () => {
      if ($$('.adm-specrow', rows).length >= 30) return note('danger', 'Tối đa 30 dòng thông số.');
      const tpl = rows.firstElementChild.cloneNode(true); $$('input', tpl).forEach(i => { i.value = ''; }); rows.appendChild(tpl); $('input', tpl).focus();
    });
    rows.addEventListener('click', e => { const b = e.target.closest('[data-spec-remove]'); if (!b) return;
      const r = b.closest('.adm-specrow'); if ($$('.adm-specrow', rows).length > 1) r.remove(); else $$('input', r).forEach(i => { i.value = ''; }); });
  }
})();
/* Xem trước ảnh chọn từ input có data-preview (banner) */
(function () {
  document.querySelectorAll('input[type=file][data-preview]').forEach(inp => {
    const box = document.querySelector(inp.dataset.preview); if (!box) return;
    inp.addEventListener('change', () => { box.innerHTML = ''; const f = inp.files[0]; if (!f || !/^image\/(jpeg|png|webp)$/.test(f.type)) return;
      const i = document.createElement('img'); i.alt = 'Xem trước'; i.style.cssText = 'width:100%;max-width:480px;height:auto;aspect-ratio:2/1;object-fit:cover'; i.src = URL.createObjectURL(f); i.onload = () => URL.revokeObjectURL(i.src); box.appendChild(i); });
  });
})();
