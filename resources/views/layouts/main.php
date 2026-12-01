<!doctype html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? 'SPORTZONE') ?><?= str_contains($title ?? '', 'SPORTZONE') ? '' : ' | SPORTZONE' ?></title>
  <meta name="description" content="SPORTZONE – dụng cụ thể thao Nike, Adidas, Puma, Mizuno và dịch vụ thiết kế, in áo thể thao theo yêu cầu.">
  <meta name="theme-color" content="#F4F2EC">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <?php if (feature('cart')): ?><link rel="stylesheet" href="<?= e(asset('css/cart.css')) ?>"><?php endif; ?>
  <?php if (feature('custom_design')): ?><link rel="stylesheet" href="<?= e(asset('css/custom-design.css')) ?>"><?php endif; ?>
</head>
<body data-base="<?= e(config('app.url')) ?>" data-toasts="<?= e(json_encode(\App\Core\Session::pullToasts(), JSON_UNESCAPED_UNICODE)) ?>">
  <?= partial('partials/icons') ?>
  <a class="skip-link" href="#main">Bỏ qua điều hướng</a>
  <?= partial('partials/header') ?>
  <main id="main"><?= $content ?></main>
  <?= partial('partials/footer') ?>

  <div class="toast-container position-fixed top-0 end-0 p-3" id="toastHost" aria-live="polite" aria-atomic="true"></div>

  <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
      <div class="modal-header border-0 pb-0"><h2 class="modal-title" id="confirmTitle">Xác nhận</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
      <div class="modal-body" id="confirmBody">Bạn có chắc chắn muốn thực hiện thao tác này?</div>
      <div class="modal-footer border-0 pt-0"><button type="button" class="sz-btn sz-btn-ghost" data-bs-dismiss="modal">Hủy</button><button type="button" class="sz-btn sz-btn-primary" id="confirmOk">Đồng ý</button></div>
    </div></div>
  </div>

  <script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
  <script src="<?= e(asset('js/app.js')) ?>"></script>
  <?= \App\Core\View::stack('scripts') ?>
</body>
</html>
