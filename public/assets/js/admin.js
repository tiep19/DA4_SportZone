/* Admin: dựng biểu đồ từ thuộc tính data-chart (dữ liệu do backend cung cấp) – cùng bảng màu với site, nền tối */
(function () {
  'use strict';
  if (!window.Chart) return;
  const ACCENT = '#FF6A3D', TEXT = '#EDEBE4', MUTED = '#9A968B', GRID = 'rgba(255,255,255,.07)', CARD = '#161614';
  const money = v => new Intl.NumberFormat('vi-VN').format(v) + ' ₫';
  Chart.defaults.color = MUTED;
  Chart.defaults.font.family = '"Be Vietnam Pro", system-ui, sans-serif';
  Chart.defaults.font.size = 11;
  const tip = { backgroundColor: '#0E0E0D', borderColor: '#3A3A36', borderWidth: 1, titleColor: TEXT, bodyColor: TEXT, padding: 10, cornerRadius: 0 };
  document.querySelectorAll('canvas[data-chart]').forEach(cv => {
    let cfg; try { cfg = JSON.parse(cv.dataset.chart); } catch (e) { return; }
    if (cfg.type === 'line') {
      new Chart(cv, { type: 'line', data: { labels: cfg.labels, datasets: [{ label: 'Doanh thu', data: cfg.values, borderColor: ACCENT, backgroundColor: 'rgba(255,106,61,.10)', fill: true, tension: 0, pointRadius: 0, pointHoverRadius: 4, pointHoverBackgroundColor: ACCENT, borderWidth: 2 }] },
        options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
          plugins: { legend: { display: false }, tooltip: Object.assign({ callbacks: { label: c => money(c.parsed.y) } }, tip) },
          scales: { y: { beginAtZero: true, grid: { color: GRID }, border: { display: false }, ticks: { callback: v => v >= 1e6 ? (v / 1e6) + ' tr' : v } }, x: { grid: { display: false }, border: { color: GRID }, ticks: { maxTicksLimit: 8 } } } } });
    } else if (cfg.type === 'doughnut') {
      // Biểu đồ tròn: vòng dày, các đoạn bo tròn, ghi tổng số ở giữa, chú thích dạng chấm tròn
      const total = (cfg.values || []).reduce((a, b) => a + Number(b || 0), 0);
      const centerText = { id: 'szCenter', afterDraw(chart) {
        const { ctx, chartArea } = chart; if (!chartArea) return;
        const x = (chartArea.left + chartArea.right) / 2, y = (chartArea.top + chartArea.bottom) / 2;
        ctx.save(); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillStyle = MUTED; ctx.font = '600 11px Barlow, Arial, sans-serif'; ctx.fillText('TỔNG ĐƠN', x, y - 12);
        ctx.fillStyle = TEXT; ctx.font = '700 26px Barlow Condensed, Arial, sans-serif'; ctx.fillText(String(total), x, y + 12);
        ctx.restore();
      } };
      new Chart(cv, { type: 'doughnut', plugins: [centerText],
        data: { labels: cfg.labels, datasets: [{ data: cfg.values, backgroundColor: cfg.colors, borderWidth: 0, spacing: 3, borderRadius: 6, hoverOffset: 8 }] },
        options: { responsive: true, maintainAspectRatio: false, cutout: '72%', plugins: { tooltip: tip, legend: { position: 'bottom', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, pointStyle: 'circle', padding: 16, color: '#C9D3E6' } } } } });
    }
  });
})();
