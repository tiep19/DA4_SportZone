/* SPORTZONE – Bước 9: form danh sách áo cần in (thêm/xóa dòng, tổng số lượng, tạm tính). Server kiểm tra lại toàn bộ khi gửi. */
(function () {
  'use strict';
  const form = document.getElementById('rqForm');
  if (!form) return;
  const body = document.getElementById('rqRows');
  const min = Number(form.dataset.min) || 1, est = Number(form.dataset.estimate) || 0;
  const fmt = n => new Intl.NumberFormat('vi-VN').format(n) + ' ₫';

  function total() {
    let t = 0; body.querySelectorAll('tr').forEach(tr => { const q = parseInt(tr.querySelector('input[name$="[qty]"]').value, 10); if (q > 0) t += q; });
    document.getElementById('rqTotal').textContent = t;
    const c = document.getElementById('rqCount'); if (c) c.textContent = t;
    const e = document.getElementById('rqEst'); if (e) e.textContent = est ? fmt(est * t) : '—';
    return t;
  }
  function renumber() {
    [...body.querySelectorAll('tr')].forEach((tr, i) => tr.querySelectorAll('input,select').forEach(el => { el.name = el.name.replace(/players\[\d+\]/, 'players[' + i + ']'); }));
    body.querySelectorAll('[data-del]').forEach(b => { b.hidden = body.rows.length <= 1; });
  }
  document.getElementById('rqAdd').addEventListener('click', () => {
    if (body.rows.length >= 60) return;
    const tr = body.rows[body.rows.length - 1].cloneNode(true);
    tr.querySelectorAll('input').forEach(i => { i.value = i.name.endsWith('[qty]') ? '1' : ''; });
    tr.querySelectorAll('select').forEach(s => { s.value = s.value; });
    body.appendChild(tr); renumber(); total(); tr.querySelector('input').focus();
  });
  body.addEventListener('click', e => { if (e.target.closest('[data-del]') && body.rows.length > 1) { e.target.closest('tr').remove(); renumber(); total(); } });
  body.addEventListener('input', e => {
    const el = e.target;
    if (el.name.endsWith('[number]') || el.name.endsWith('[qty]')) el.value = el.value.replace(/\D/g, '');
    total();
  });
  form.addEventListener('submit', e => {
    if (total() < min) { e.preventDefault(); window.SZ && SZ.toast && SZ.toast('warning', 'Mẫu này nhận in từ ' + min + ' áo trở lên.'); }
  });
  renumber(); total();
})();
