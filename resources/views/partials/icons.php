<?php
/**
 * Bộ icon SVG dùng chung (nét mảnh, đầu vuông). Chèn 1 lần ở đầu <body> của mỗi layout.
 * Dùng: <svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg>
 * Thêm icon mới: thêm một <symbol id="i-ten-icon"> bên dưới, không cần thư viện ngoài.
 */
$sym = [
  'arrow-right'  => '<path d="M4 12h16"/><path d="m14 6 6 6-6 6"/>',
  'arrow-left'   => '<path d="M20 12H4"/><path d="m10 6-6 6 6 6"/>',
  'arrow-up-right' => '<path d="M7 17 17 7"/><path d="M8 7h9v9"/>',
  'bag'          => '<path d="M5 8h14l-1 12H6L5 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
  'search'       => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 5 5"/>',
  'sliders'      => '<path d="M4 7h9"/><path d="M17 7h3"/><circle cx="15" cy="7" r="2"/><path d="M4 17h3"/><path d="M11 17h9"/><circle cx="9" cy="17" r="2"/>',
  'menu'         => '<path d="M3 7h18"/><path d="M3 12h18"/><path d="M3 17h12"/>',
  'close'        => '<path d="m6 6 12 12"/><path d="M18 6 6 18"/>',
  'user'         => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
  'id-card'      => '<rect x="3" y="5" width="18" height="14"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.5 1.7-2 3-2s2.5.5 3 2"/><path d="M14 10h4"/><path d="M14 14h3"/>',
  'logout'       => '<path d="M10 21H4V3h6"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
  'dashboard'    => '<rect x="3" y="3" width="8" height="8"/><rect x="13" y="3" width="8" height="5"/><rect x="13" y="10" width="8" height="11"/><rect x="3" y="13" width="8" height="8"/>',
  'map-pin'      => '<path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
  'clock'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  'phone'        => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
  'mail'         => '<rect x="3" y="5" width="18" height="14"/><path d="m3 7 9 6 9-6"/>',
  'eye'          => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
  'eye-off'      => '<path d="m3 3 18 18"/><path d="M10.6 5.1A9.7 9.7 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.3 4.3"/><path d="M6.6 6.6A16.6 16.6 0 0 0 2 12s3.6 7 10 7a9.6 9.6 0 0 0 4.4-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
  'check'        => '<path d="m4 12 5 5L20 6"/>',
  'alert-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6"/><path d="M12 16.5v.01"/>',
  'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
  'info'         => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 7.5v.01"/>',
  'alert-triangle' => '<path d="M12 3 2 20h20L12 3z"/><path d="M12 10v4"/><path d="M12 17v.01"/>',
  'star'         => '<path d="m12 3 2.7 5.8 6.3.7-4.7 4.3 1.3 6.2L12 17l-5.6 3 1.3-6.2L3 9.5l6.3-.7L12 3z" fill="currentColor" stroke="none"/>',
];
?>
<svg class="sz-sprite" aria-hidden="true" focusable="false"><defs>
<?php foreach ($sym as $id => $paths): ?><symbol id="i-<?= $id ?>" viewBox="0 0 24 24"><?= $paths ?></symbol>
<?php endforeach; ?></defs></svg>
