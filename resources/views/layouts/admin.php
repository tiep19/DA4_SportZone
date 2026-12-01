<?php
use App\Repositories\SettingRepository as S;
$u = auth()->user();
// Bộ icon nét mảnh (kiểu Lucide), vẽ bằng SVG nội tuyến nên không phụ thuộc Font Awesome
$ICONS = [
  'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
  'orders'    => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/>',
  'customers' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
  'coupons'   => '<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/>',
  'reviews'   => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
  'printing'  => '<path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/>',
  'products'  => '<path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
  'catalog'   => '<path d="M9 5H2v7l6.29 6.29c.94.94 2.48.94 3.42 0l3.58-3.58c.94-.94.94-2.48 0-3.42L9 5Z"/><path d="M6 9.01V9"/><path d="m15 5 6.3 6.3a2.4 2.4 0 0 1 0 3.4L17 19"/>',
  'inventory' => '<path d="M22 8.35V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8.35A2 2 0 0 1 3.26 6.5l8-3.2a2 2 0 0 1 1.48 0l8 3.2A2 2 0 0 1 22 8.35Z"/><path d="M6 18h12"/><path d="M6 14h12"/><rect width="12" height="12" x="6" y="10"/>',
  'reports'   => '<path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="m19 9-5 5-4-4-3 3"/>',
  'staff'     => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
  'settings'  => '<line x1="21" x2="14" y1="4" y2="4"/><line x1="10" x2="3" y1="4" y2="4"/><line x1="21" x2="12" y1="12" y2="12"/><line x1="8" x2="3" y1="12" y2="12"/><line x1="21" x2="16" y1="20" y2="20"/><line x1="12" x2="3" y1="20" y2="20"/><line x1="14" x2="14" y1="2" y2="6"/><line x1="8" x2="8" y1="10" y2="14"/><line x1="16" x2="16" y1="18" y2="22"/>',
  'website'   => '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
];
$ico = fn(string $n): string => '<svg class="adm-ico" viewBox="0 0 24 24" aria-hidden="true">' . ($ICONS[$n] ?? '') . '</svg>';
$menu = [
  ['Tổng quan', [['/admin', 'dashboard', 'Dashboard', 'dashboard.view', true]]],
  ['Bán hàng', [['/admin/orders', 'orders', 'Đơn hàng', 'orders.view', true], ['/admin/customers', 'customers', 'Khách hàng', 'customers.view', true],
                ['/admin/coupons', 'coupons', 'Khuyến mãi', 'coupons.manage', true], ['/admin/reviews', 'reviews', 'Đánh giá', 'reviews.moderate', true],
                ['/admin/printing', 'printing', 'Dịch vụ in áo', 'printing.view', true], ['/admin/jersey-templates', 'templates', 'Mẫu áo in', 'printing.manage', true], ['/admin/returns', 'returns', 'Đổi trả & bảo hành', 'returns.manage', true]]],
  ['Sản phẩm và kho', [['/admin/products', 'products', 'Sản phẩm', 'products.view', true], ['/admin/catalog', 'catalog', 'Danh mục & phân loại', 'catalog.manage', true],
                       ['/admin/inventory', 'inventory', 'Kho', 'inventory.view', true]]],
  ['Hệ thống', [['/admin/reports', 'reports', 'Báo cáo & xuất CSV', 'reports.view', true], ['/admin/staff', 'staff', 'Nhân viên', 'staff.manage', true],
                ['/admin/banners', 'catalog', 'Banner trang chủ', 'settings.manage', true], ['/admin/settings', 'settings', 'Cài đặt website', 'settings.manage', true]]],
];
?>
<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? 'Quản trị') ?> | SPORTZONE Admin</title>
  <meta name="robots" content="noindex,nofollow">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="sz-admin" data-base="<?= e(config('app.url')) ?>" data-toasts="<?= e(json_encode(\App\Core\Session::pullToasts(), JSON_UNESCAPED_UNICODE)) ?>">
<?= partial('partials/icons') ?>
<div class="adm">
  <nav class="adm-side" aria-label="Menu quản trị">
    <a class="adm-brand" href="<?= e(url('/admin')) ?>"><div class="adm-brand-row"><span>SPORT<b>ZONE</b></span><em>Admin</em></div><small>Quản trị cửa hàng</small></a>
    <?php foreach ($menu as [$group, $items]):
      $visible = array_filter($items, fn($i) => can($i[3]));
      if (!$visible) continue; ?>
      <h3><?= e($group) ?></h3>
      <?php foreach ($visible as [$href, $icon, $label, $perm, $live]): ?>
        <?php if ($live): ?><a href="<?= e(url($href)) ?>" class="<?= ($href === '/admin' ? (\App\Core\Request::current()?->path() === '/admin') : is_path($href)) ? 'active' : '' ?>"><?= $ico($icon) ?><?= e($label) ?></a>
        <?php else: ?><span class="off" title="Sắp có ở bước phát triển tiếp theo"><?= $ico($icon) ?><?= e($label) ?><em>–</em></span><?php endif; ?>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <h3>Cửa hàng</h3>
    <a href="<?= e(url('/')) ?>"><?= $ico('website') ?>Xem website</a>
  </nav>
  <div class="adm-main">
    <?php if (S::get('demo_mode') === '1'): ?><div class="demo-banner"><svg class="i" aria-hidden="true"><use href="#i-alert-triangle"/></svg>Đang dùng dữ liệu và tài khoản demo. Hãy đổi mật khẩu và xóa dữ liệu mẫu trước khi triển khai thật.</div><?php endif; ?>
    <header class="adm-top">
      <h1><?= e($title ?? '') ?></h1>
      <div class="dropdown">
        <button class="sz-user-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu tài khoản"><svg class="i" aria-hidden="true"><use href="#i-user"/></svg><span class="sz-user-name"><?= e($u['full_name']) ?></span></button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li class="px-3 py-2 small text-muted"><?= e($u['email']) ?><br><span class="sz-badge"><?= e($u['role_name']) ?></span></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item" href="<?= e(url('/account')) ?>"><svg class="i" aria-hidden="true"><use href="#i-id-card"/></svg>Tài khoản của tôi</a></li>
          <li><form method="post" action="<?= e(url('/logout')) ?>" data-confirm="Bạn muốn đăng xuất khỏi trang quản trị?" data-confirm-title="Đăng xuất">
            <?= csrf_field() ?><button class="dropdown-item w-100" type="submit"><svg class="i" aria-hidden="true"><use href="#i-logout"/></svg>Đăng xuất</button></form></li>
        </ul>
      </div>
    </header>
    <main class="adm-body"><?= $content ?></main>
  </div>
</div>
<div class="toast-container position-fixed top-0 end-0 p-3" id="toastHost" aria-live="polite" aria-atomic="true"></div>
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header border-0 pb-0"><h2 class="modal-title" id="confirmTitle">Xác nhận</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
  <div class="modal-body" id="confirmBody"></div>
  <div class="modal-footer border-0 pt-0"><button type="button" class="sz-btn sz-btn-ghost" data-bs-dismiss="modal">Hủy</button><button type="button" class="sz-btn sz-btn-primary" id="confirmOk">Đồng ý</button></div>
</div></div></div>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/chartjs/chart.umd.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script src="<?= e(asset('js/admin.js')) ?>"></script>
<script src="<?= e(asset('js/admin-catalog.js')) ?>"></script>
</body></html>