/* SPORTZONE – Bước 9: trình thiết kế áo bằng Canvas 2D (tự vẽ, không dùng thư viện).
   Hình áo dùng chính các đường vẽ SVG của mẫu áo trong hệ thống (Path2D). Dữ liệu gửi lên server chỉ là các lựa chọn + ảnh PNG xem trước;
   server kiểm tra lại toàn bộ (màu, kiểu, chữ, vị trí, định dạng ảnh) nên trình duyệt không thể ép dữ liệu sai vào DB. */
(function () {
  'use strict';
  const root = document.getElementById('dz');
  if (!root) return;
  const cfg = JSON.parse(root.dataset.cfg);
  const locked = root.dataset.locked === '1';
  const SZ = window.SZ || {};
  const $ = id => document.getElementById(id);
  const form = $('dzForm'), canvas = $('dzCanvas'), ctx = canvas.getContext('2d');
  const BODY = 'M215 40 L120 80 L20 210 L110 275 L150 235 L150 640 L450 640 L450 235 L490 275 L580 210 L480 80 L385 40';
  const NECK = { round: ' Q300 118 215 40 Z', vneck: ' L300 120 L215 40 Z', polo: ' Q300 78 215 40 Z', back: ' Q300 70 215 40 Z' };
  const FONT = '"Arial Narrow", Arial, Helvetica, sans-serif';
  const money = n => new Intl.NumberFormat('vi-VN').format(n) + ' ₫';

  // ---------- trạng thái ----------
  const S = Object.assign({}, cfg.state);
  S.style = (cfg.templates.find(t => t.id === S.template_id) || { style: 'classic' }).style;
  S.collar = (cfg.collars.find(c => c.id === S.collar_id) || { code: 'round' }).code;
  S.view = 'front';
  let logoImg = null, logoFile = null, logoRemoved = false;
  const setLogo = (url, cb) => { const im = new Image(); im.onload = () => { logoImg = im; cb && cb(); draw(); }; im.onerror = () => { logoImg = null; draw(); }; im.src = url; };

  // ---------- màu ----------
  const rgb = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16));
  const isLight = h => { const [r, g, b] = rgb(h); return 0.299 * r + 0.587 * g + 0.114 * b > 170; };
  const shade = (h, f) => { const mix = f < 0 ? 0 : 255, a = Math.abs(f); return '#' + rgb(h).map(c => Math.round(c + (mix - c) * a).toString(16).padStart(2, '0')).join(''); };

  // ---------- vẽ ----------
  function fitText(c, text, x, y, size, weight, spacing, maxW, fill, alpha, outline) {
    let px = size; c.font = weight + ' ' + px + 'px ' + FONT; if ('letterSpacing' in c) c.letterSpacing = spacing + 'px';
    while (px > 14 && c.measureText(text).width > maxW) { px -= 2; c.font = weight + ' ' + px + 'px ' + FONT; }
    c.globalAlpha = alpha || 1; c.textAlign = 'center';
    if (outline) { c.lineJoin = 'round'; c.lineWidth = Math.max(4, px / 14); c.strokeStyle = outline; c.strokeText(text, x, y); }   // viền giúp chữ đọc được trên cả sọc cùng màu
    c.fillStyle = fill; c.fillText(text, x, y); c.globalAlpha = 1;
    if ('letterSpacing' in c) c.letterSpacing = '0px';
  }
  const SLEEVE_L = new Path2D('M20 210 L110 275 L90 300 L0 235 Z'), SLEEVE_R = new Path2D('M580 210 L490 275 L510 300 L600 235 Z');
  const POS = {   // [x, y, góc xoay (độ), cạnh tối đa của khung logo]
    front: { chest_left: [395, 185, 0, 84], chest_center: [300, 250, 0, 120], sleeve_left: [522, 192, 40, 62], sleeve_right: [78, 192, -40, 62] },
    back:  { back_top: [300, 112, 0, 62], back_center: [300, 530, 0, 120], sleeve_left: [78, 192, -40, 62], sleeve_right: [522, 192, 40, 62] },
  };

  function drawJersey(c, side) {
    const prim = S.primary, sec = S.secondary, trim = isLight(prim) ? shade(prim, -0.45) : shade(prim, 0.55), ink = isLight(prim) ? '#101B35' : '#FFFFFF', edge = isLight(prim) ? '#FFFFFF' : shade(prim, -0.55);
    const neck = side === 'back' ? NECK.back : (NECK[S.collar] || NECK.round);
    const path = new Path2D(BODY + neck);
    c.fillStyle = prim; c.fill(path);
    c.save(); c.clip(path); c.fillStyle = sec;
    if (S.style === 'stripe') { for (let i = 0; i < 5; i++) c.fillRect(150 + i * 60, 0, 30, 700); }
    else if (S.style === 'sash') c.fill(new Path2D('M110 120 L560 520 L560 600 L110 200 Z'));
    else if (S.style === 'split') c.fillRect(300, 0, 300, 700);
    else c.fillRect(150, 470, 300, 34);
    c.fill(SLEEVE_L); c.fill(SLEEVE_R); c.restore();
    c.strokeStyle = trim; c.globalAlpha = .6; c.lineWidth = 3; c.stroke(path); c.globalAlpha = 1;
    // cổ áo
    c.strokeStyle = sec; c.lineWidth = 16; c.lineJoin = 'miter';
    if (side === 'back') c.stroke(new Path2D('M215 40 Q300 70 385 40'));
    else if (S.collar === 'vneck') { c.lineJoin = 'round'; c.stroke(new Path2D('M215 40 L300 120 L385 40')); c.lineJoin = 'miter'; }
    else if (S.collar === 'polo') {
      const p = new Path2D('M215 40 L255 92 L300 78 L345 92 L385 40'); c.fillStyle = sec; c.fill(p);
      c.strokeStyle = trim; c.lineWidth = 4; c.stroke(p); c.lineWidth = 5; c.stroke(new Path2D('M300 78 L300 150'));
    } else c.stroke(new Path2D('M215 40 Q300 118 385 40'));
    // chữ
    const team = (S.team || '').trim().toUpperCase(), name = (S.back_name || '').trim().toUpperCase(), num = (S.number || '').trim();
    if (side === 'back') {
      if (name) fitText(c, name, 300, 190, 44, 800, 3, 270, ink, 1, edge);
      if (num) fitText(c, num, 300, 430, 230, 800, 0, 250, ink, 1, edge);
    } else {
      if (team) fitText(c, team, 300, 360, 40, 800, 2, 270, ink, 1, edge);
      if (S.front_number && num) fitText(c, num, 300, 560, 120, 800, 0, 200, ink, .95, edge);
    }
    // logo
    const pos = (POS[side] || {})[S.logo_position];
    if (logoImg && pos) {
      const box = pos[3] * (S.logo_scale / 100), k = Math.min(box / logoImg.width, box / logoImg.height), w = logoImg.width * k, h = logoImg.height * k;
      c.save(); c.translate(pos[0], pos[1]); c.rotate(pos[2] * Math.PI / 180); c.drawImage(logoImg, -w / 2, -h / 2, w, h); c.restore();
    }
  }
  function drawBg(c, w, h) { c.fillStyle = '#F4F6FA'; c.fillRect(0, 0, w, h); }

  function draw() {
    ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, 600, 700); drawBg(ctx, 600, 700);
    ctx.save();
    if (S.view === 'sleeves') { const z = 1.6; ctx.translate(300 - 300 * z, 350 - 215 * z); ctx.scale(z, z); }
    drawJersey(ctx, S.view === 'back' ? 'back' : 'front');
    ctx.restore();
    updatePrice();
  }
  function previewPng() {   // trước + sau cạnh nhau, 1200x700
    const c = document.createElement('canvas'); c.width = 1200; c.height = 700; const x = c.getContext('2d');
    drawBg(x, 1200, 700); x.save(); drawJersey(x, 'front'); x.restore(); x.save(); x.translate(600, 0); drawJersey(x, 'back'); x.restore();
    return c.toDataURL('image/png');
  }

  // ---------- giá tham khảo ----------
  function updatePrice() {
    const t = cfg.templates.find(x => x.id === S.template_id), m = cfg.materials.find(x => x.id === S.material_id), c = cfg.collars.find(x => x.id === S.collar_id);
    $('dzPrice').textContent = money((t ? t.price : 0) + (m ? m.adjust : 0) + (c ? c.adjust : 0));
  }

  // ---------- điều khiển ----------
  const tabs = [...root.querySelectorAll('.dz-tabs button')];
  tabs.forEach(b => b.addEventListener('click', () => { S.view = b.dataset.view; tabs.forEach(x => x.setAttribute('aria-selected', String(x === b))); draw(); }));
  const bind = (id, key, fn) => $(id).addEventListener('input', e => { S[key] = fn ? fn(e.target) : e.target.value; draw(); });
  bind('dzPrimary', 'primary'); bind('dzSecondary', 'secondary'); bind('dzTeam', 'team'); bind('dzBack', 'back_name');
  bind('dzNumber', 'number', el => { el.value = el.value.replace(/\D/g, '').slice(0, 2); return el.value; });
  bind('dzLogoScale', 'logo_scale', el => Number(el.value));
  $('dzFrontNum').addEventListener('change', e => { S.front_number = e.target.checked; draw(); });
  $('dzLogoPos').addEventListener('change', e => { S.logo_position = e.target.value; const side = e.target.value.startsWith('back') ? 'back' : 'front'; if (S.view !== side && !e.target.value.startsWith('sleeve')) { tabs.find(b => b.dataset.view === side).click(); } draw(); });
  $('dzMaterial').addEventListener('change', e => { S.material_id = Number(e.target.value); draw(); });
  form.querySelectorAll('input[name="template_id"]').forEach(r => r.addEventListener('change', () => { S.template_id = Number(r.value); S.style = r.dataset.style; draw(); }));
  form.querySelectorAll('input[name="collar_id"]').forEach(r => r.addEventListener('change', () => { S.collar_id = Number(r.value); S.collar = r.dataset.code; draw(); }));
  $('dzSwatches').addEventListener('click', e => {
    const b = e.target.closest('button[data-p]'); if (!b) return;
    S.primary = b.dataset.p; S.secondary = b.dataset.s; $('dzPrimary').value = S.primary; $('dzSecondary').value = S.secondary; draw();
  });
  const rmBtn = $('dzLogoRemove');
  const showRm = () => { rmBtn.hidden = !logoImg; };
  $('dzLogo').addEventListener('change', e => {
    const f = e.target.files[0]; if (!f) return;
    if (!/^image\/(png|jpeg|webp)$/.test(f.type)) { SZ.toast && SZ.toast('danger', 'Logo phải là ảnh PNG, JPG hoặc WEBP.'); e.target.value = ''; return; }
    if (f.size > 2 * 1024 * 1024) { SZ.toast && SZ.toast('danger', 'Logo quá lớn (tối đa 2 MB).'); e.target.value = ''; return; }
    logoFile = f; logoRemoved = false; setLogo(URL.createObjectURL(f), showRm);
  });
  rmBtn.addEventListener('click', () => { logoImg = null; logoFile = null; logoRemoved = true; $('dzLogo').value = ''; showRm(); draw(); });

  // ---------- lưu ----------
  const errBox = $('dzErr');
  const showErr = (msg, errors) => {
    errBox.hidden = false; errBox.replaceChildren();
    const p = document.createElement('p'); p.textContent = msg; errBox.appendChild(p);
    if (errors) { const ul = document.createElement('ul'); Object.values(errors).forEach(m => { const li = document.createElement('li'); li.textContent = m; ul.appendChild(li); }); errBox.appendChild(ul); }
  };
  form.addEventListener('submit', async e => {
    e.preventDefault(); if (locked) return;
    const btn = $('dzSave'); errBox.hidden = true;
    const fd = new FormData(form);
    fd.set('_csrf', document.querySelector('meta[name="csrf-token"]').content);
    fd.set('front_number', S.front_number ? '1' : '0');
    fd.set('preview', previewPng());
    if (logoFile) fd.set('logo', logoFile, logoFile.name); else fd.delete('logo');
    if (logoRemoved) fd.set('remove_logo', '1');
    btn.disabled = true; btn.classList.add('is-loading');
    try {
      const res = await fetch(cfg.saveUrl, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) { showErr(data.message || 'Không lưu được thiết kế, vui lòng thử lại.', data.errors); SZ.toast && SZ.toast('danger', data.message || 'Không lưu được thiết kế.'); return; }
      form.elements.design_id.value = data.id; cfg.designId = data.id; logoFile = null; logoRemoved = false; $('dzLogo').value = '';
      history.replaceState(null, '', data.edit_url);
      const rq = $('dzRequest'); rq.href = data.request_url; rq.hidden = false;
      SZ.toast && SZ.toast('success', 'Đã lưu thiết kế. Bạn có thể gửi yêu cầu in áo.');
    } catch (err) {
      showErr('Mất kết nối, vui lòng thử lại.');
    } finally { btn.disabled = false; btn.classList.remove('is-loading'); }
  });

  if (locked) { form.querySelectorAll('input,select,button').forEach(el => { if (el.id !== 'dzRequest') el.disabled = true; }); }
  if (S.logo_url) setLogo(S.logo_url, showRm); else draw();
})();
