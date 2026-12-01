<section class="adm-card">
  <h2>Thông tin cửa hàng</h2>
  <p class="text-muted">Các thông tin này hiển thị ở đầu trang và chân trang website.</p>
  <form method="post" action="<?= e(url('/admin/settings')) ?>" novalidate data-loading>
    <?= csrf_field() ?>
    <?php foreach ($fields as $key => [$label, $max]): ?>
    <div class="sz-field">
      <label for="f-<?= e($key) ?>"><?= e($label) ?></label>
      <input class="sz-input" id="f-<?= e($key) ?>" name="<?= e($key) ?>" maxlength="<?= (int) $max ?>" value="<?= e((string) ($values[$key] ?? '')) ?>">
    </div>
    <?php endforeach; ?>
    <button class="sz-btn sz-btn-dark" type="submit">Lưu cài đặt</button>
  </form>
</section>
