/* SPORTZONE – JS dùng chung (không dùng inline handler vì CSP) */
(function () {
  'use strict';
  document.documentElement.classList.add('js-ready');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

  // ---- Toast ----
  const icons = { success: 'i-check-circle', danger: 'i-alert-circle', warning: 'i-alert-triangle', info: 'i-info' };
  function toast(type, message) {
    const host = document.getElementById('toastHost');
    if (!host || !window.bootstrap) return;
    const el = document.createElement('div');
    el.className = 'toast sz-toast t-' + (icons[type] ? type : 'info');
    el.setAttribute('role', type === 'danger' ? 'alert' : 'status');
    el.innerHTML = '<div class="toast-body"><svg class="i" aria-hidden="true"><use href="#' + (icons[type] || icons.info) + '"/></svg><span></span></div>';
    el.querySelector('span').textContent = message;      // textContent: chống XSS
    host.appendChild(el);
    const t = new bootstrap.Toast(el, { delay: type === 'danger' ? 7000 : 4500 });
    el.addEventListener('hidden.bs.toast', () => el.remove());
    t.show();
  }
  try { JSON.parse(document.body.dataset.toasts || '[]').forEach(t => toast(t.type, t.message)); } catch (e) {}

  // ---- Hộp thoại xác nhận cho <form data-confirm="..."> ----
  const modalEl = document.getElementById('confirmModal');
  if (modalEl && window.bootstrap) {
    const modal = new bootstrap.Modal(modalEl);
    let pending = null;
    document.addEventListener('submit', function (e) {
      const f = e.target;
      if (!(f instanceof HTMLFormElement) || !f.dataset.confirm || f.dataset.confirmed === '1') return;
      e.preventDefault();
      pending = f;
      document.getElementById('confirmBody').textContent = f.dataset.confirm;
      document.getElementById('confirmTitle').textContent = f.dataset.confirmTitle || 'Xác nhận';
      modal.show();
    }, true);
    document.getElementById('confirmOk').addEventListener('click', function () {
      if (!pending) return;
      pending.dataset.confirmed = '1';
      modal.hide();
      pending.requestSubmit ? pending.requestSubmit() : pending.submit();
    });
    modalEl.addEventListener('hidden.bs.modal', () => { if (pending && pending.dataset.confirmed !== '1') pending = null; });
  }

  // ---- Chặn gửi form 2 lần + chỉ báo đang xử lý ----
  document.addEventListener('submit', function (e) {
    const f = e.target;
    if (e.defaultPrevented || !(f instanceof HTMLFormElement) || f.dataset.loading === undefined) return;
    const btn = f.querySelector('button[type="submit"]');
    if (btn && !btn.classList.contains('is-loading')) {
      btn.classList.add('is-loading');
      btn.insertAdjacentHTML('afterbegin', '<span class="spin" aria-hidden="true"></span>');
      setTimeout(() => { btn.classList.remove('is-loading'); btn.querySelector('.spin')?.remove(); }, 8000);  // phòng khi quay lại bằng nút Back
    }
  });

  // ---- Hiện/ẩn mật khẩu ----
  document.querySelectorAll('[data-toggle-password]').forEach(b => b.addEventListener('click', () => {
    const input = document.querySelector(b.dataset.togglePassword);
    if (!input) return;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    b.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
    b.querySelector('use')?.setAttribute('href', show ? '#i-eye-off' : '#i-eye');
  }));

  // ---- Tab sản phẩm ở trang chủ (chuột + phím mũi tên) ----
  document.querySelectorAll('.sz-tabs').forEach(tabs => {
    const select = btn => tabs.querySelectorAll('button').forEach(b => {
      const on = b === btn;
      b.setAttribute('aria-selected', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
      document.getElementById(b.getAttribute('aria-controls')).hidden = !on;
    });
    tabs.addEventListener('click', e => {
      const btn = e.target.closest('button[data-tab]');
      if (btn) select(btn);
    });
    tabs.addEventListener('keydown', e => {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      const list = [...tabs.querySelectorAll('button')];
      const next = list[(list.indexOf(document.activeElement) + (e.key === 'ArrowRight' ? 1 : -1) + list.length) % list.length];
      next.focus(); select(next); e.preventDefault();
    });
  });

  // ---- Menu di động (ngăn kéo) ----
  const header = document.getElementById('szHeader');
  const burger = document.querySelector('[data-nav-toggle]');
  if (header && burger) {
    const setNav = open => {
      header.classList.toggle('is-open', open);
      document.body.classList.toggle('nav-open', open);
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
      burger.setAttribute('aria-label', open ? 'Đóng menu' : 'Mở menu');
    };
    burger.addEventListener('click', () => setNav(!header.classList.contains('is-open')));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') setNav(false); });
    window.matchMedia('(min-width: 768px)').addEventListener('change', e => { if (e.matches) setNav(false); });
  }

  // ---- Mega menu: rê chuột để mở (chuột), bấm để mở (cảm ứng / bàn phím), Esc để đóng ----
  const megaItems = [...document.querySelectorAll('.sz-nav li.has-mega')];
  if (megaItems.length) {
    const canHover = window.matchMedia('(hover: hover) and (pointer: fine)');
    let timer;
    const setOpen = (li, on) => {
      li.classList.toggle('is-open', on);
      li.querySelector('.nav-link').setAttribute('aria-expanded', on ? 'true' : 'false');
    };
    const closeAll = except => megaItems.forEach(li => { if (li !== except) setOpen(li, false); });
    megaItems.forEach(li => {
      const btn = li.querySelector('.nav-link');
      li.addEventListener('mouseenter', () => {
        if (!canHover.matches) return;
        clearTimeout(timer);
        // đang có bảng khác mở thì chuyển ngay, chưa có thì chờ một nhịp để tránh mở nhầm khi lướt qua
        timer = setTimeout(() => { closeAll(li); setOpen(li, true); }, megaItems.some(x => x.classList.contains('is-open')) ? 0 : 90);
      });
      li.addEventListener('mouseleave', () => {
        if (!canHover.matches) return;
        clearTimeout(timer);
        timer = setTimeout(() => setOpen(li, false), 160);
      });
      btn.addEventListener('click', e => {
        if (canHover.matches && e.detail > 0) return;          // chuột thật: đã mở bằng rê chuột
        const on = !li.classList.contains('is-open');
        closeAll(li); setOpen(li, on);
      });
      li.addEventListener('focusout', e => { if (!li.contains(e.relatedTarget)) setOpen(li, false); });
    });
    document.addEventListener('click', e => { if (!e.target.closest('.sz-nav')) closeAll(null); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeAll(null); });
  }

  // ---- Hero: đồng bộ nút số 01/02/03 với slide hiện tại ----
  const hero = document.getElementById('heroCarousel');
  if (hero) hero.addEventListener('slid.bs.carousel', e => {
    hero.querySelectorAll('.nums button').forEach((b, i) => {
      const on = i === e.to;
      b.classList.toggle('active', on);
      on ? b.setAttribute('aria-current', 'true') : b.removeAttribute('aria-current');
    });
  });

  // ---- Dải cuộn ngang (Hàng mới / Giảm giá): mũi tên + trạng thái đầu/cuối ----
  document.querySelectorAll('.rail-track').forEach(track => {
    const prev = document.querySelector('[data-rail="prev"][data-target="#' + track.id + '"]');
    const next = document.querySelector('[data-rail="next"][data-target="#' + track.id + '"]');
    const sync = () => {
      if (prev) prev.disabled = track.scrollLeft <= 4;
      if (next) next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
    };
    const go = dir => track.scrollBy({ left: dir * track.clientWidth * 0.85, behavior: 'smooth' });
    prev?.addEventListener('click', () => go(-1));
    next?.addEventListener('click', () => go(1));
    track.addEventListener('scroll', sync, { passive: true });
    window.addEventListener('resize', sync);
    track.addEventListener('keydown', e => {
      if (e.key === 'ArrowRight') { go(1); e.preventDefault(); }
      if (e.key === 'ArrowLeft') { go(-1); e.preventDefault(); }
    });
    sync();
  });

  // ---- Ô tìm kiếm ở header: gợi ý sản phẩm khi gõ (dựng DOM bằng textContent, không innerHTML → chống XSS) ----
  const searchForm = document.getElementById('szSearch');
  if (searchForm) {
    const input = searchForm.querySelector('input[name="q"]');
    const box = document.getElementById('szSuggest');
    let timer, seq = 0, active = -1;
    const close = () => { box.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; };
    const rows = () => [...box.querySelectorAll('a')];
    const mark = i => { rows().forEach((a, n) => a.classList.toggle('is-active', n === i)); active = i; };
    const render = data => {
      box.replaceChildren();
      if (!data.items.length) {
        const p = document.createElement('p'); p.className = 'none'; p.textContent = 'Không có gợi ý phù hợp'; box.appendChild(p);
      } else {
        data.items.forEach(it => {
          const a = document.createElement('a'); a.href = it.url; a.setAttribute('role', 'option');
          const img = document.createElement('img'); img.src = it.image; img.alt = ''; img.width = 48; img.height = 48;
          const t = document.createElement('span'); t.className = 'tx';
          const n = document.createElement('b'); n.textContent = it.name;
          const pr = document.createElement('small'); pr.textContent = it.price + (it.old ? ' · ' + it.old : '');
          t.append(n, pr); a.append(img, t); box.appendChild(a);
        });
        const all = document.createElement('a'); all.className = 'all'; all.href = data.url;
        all.textContent = 'Xem tất cả ' + data.total + ' kết quả'; box.appendChild(all);
      }
      box.hidden = false; input.setAttribute('aria-expanded', 'true'); active = -1;
    };
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { close(); return; }
      timer = setTimeout(async () => {
        const my = ++seq;                                   // bỏ qua kết quả cũ về muộn
        try {
          const data = await SZ.api(searchForm.dataset.suggest + '?q=' + encodeURIComponent(q));
          if (my === seq && input.value.trim() === q) render(data);
        } catch (e) { close(); }
      }, 220);
    });
    input.addEventListener('keydown', e => {
      const list = rows();
      if (e.key === 'Escape') { close(); }
      else if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !box.hidden && list.length) {
        e.preventDefault();
        mark((active + (e.key === 'ArrowDown' ? 1 : -1) + list.length) % list.length);
      } else if (e.key === 'Enter' && active >= 0 && list[active]) { e.preventDefault(); location.href = list[active].href; }
    });
    document.addEventListener('click', e => { if (!searchForm.contains(e.target)) close(); });
  }

  // ---- Trang danh mục: bộ lọc tự áp dụng (desktop), ngăn kéo (mobile), ẩn/hiện cột lọc ----
  const filterForm = document.getElementById('filterForm');
  if (filterForm) {
    const layout = document.getElementById('catLayout');
    const toggle = document.querySelector('[data-filter-toggle]');
    const mobile = window.matchMedia('(max-width: 991px)');
    const setOpen = open => {
      if (mobile.matches) { layout.classList.toggle('is-drawer', open); document.body.classList.toggle('nav-open', open); }
      else { layout.classList.toggle('is-collapsed', !open); }
      toggle?.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    const isOpen = () => mobile.matches ? layout.classList.contains('is-drawer') : !layout.classList.contains('is-collapsed');
    if (mobile.matches) toggle?.setAttribute('aria-expanded', 'false');
    toggle?.addEventListener('click', () => setOpen(!isOpen()));
    document.querySelectorAll('[data-filter-close]').forEach(b => b.addEventListener('click', () => setOpen(false)));
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && mobile.matches && isOpen()) setOpen(false); });
    mobile.addEventListener('change', () => { layout.classList.remove('is-drawer', 'is-collapsed'); document.body.classList.remove('nav-open'); toggle?.setAttribute('aria-expanded', mobile.matches ? 'false' : 'true'); });

    // Desktop: đổi lựa chọn là lọc ngay (chờ một nhịp để bấm nhiều ô liên tiếp). Mobile: bấm "Áp dụng bộ lọc".
    let t;
    document.addEventListener('change', e => {
      if (e.target.form !== filterForm) return;
      if (mobile.matches && e.target.name !== 'sort') return;
      clearTimeout(t);
      t = setTimeout(() => filterForm.requestSubmit(), e.target.type === 'text' ? 600 : 250);
    });
  }

  // ---- Skeleton cho ảnh ----
  document.querySelectorAll('.skeleton img').forEach(img => {
    const done = () => img.closest('.skeleton')?.classList.add('loaded');
    img.complete ? done() : (img.addEventListener('load', done), img.addEventListener('error', done));
  });

  // ---- Hiệu ứng khi cuộn (một lần, tôn trọng prefers-reduced-motion) ----
  const reveal = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window && reveal.length) {
    const io = new IntersectionObserver(es => es.forEach(en => { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } }), { threshold: .08 });
    reveal.forEach(el => io.observe(el));
  } else { reveal.forEach(el => el.classList.add('in')); }

  // ---- Helper gọi API có CSRF ----
  window.SZ = {
    toast,
    async api(path, { method = 'GET', body = null } = {}) {
      const base = document.body.dataset.base || '';
      const res = await fetch(/^https?:/.test(path) ? path : base + path, {
        method, credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf, ...(body ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? JSON.stringify(body) : null,
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw Object.assign(new Error(data.message || 'Có lỗi xảy ra'), { status: res.status, data });
      return data;
    },
  };
})();