<div class="sz-auth">
  <?= partial('auth/_aside', ['headline' => 'Vào sân thôi.', 'text' => 'Đăng nhập để theo dõi đơn hàng, lưu sản phẩm yêu thích và quản lý thiết kế áo của bạn.']) ?>
  <section class="pane">
    <div class="box">
      <h1>Đăng nhập</h1>
      <p class="sub">Chưa có tài khoản? <a class="sz-link" href="<?= e(url('/register')) ?>">Tạo tài khoản</a></p>
      <?php if (has_error('form')): ?><div class="sz-alert bad" role="alert"><svg class="i" aria-hidden="true"><use href="#i-alert-circle"/></svg><span><?= e(error_for('form')) ?></span></div><?php endif; ?>
      <form method="post" action="<?= e(url('/login')) ?>" novalidate data-loading>
        <?= csrf_field() ?>
        <div class="sz-field">
          <label for="email">Email</label>
          <input class="sz-input<?= has_error('email') ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required autofocus>
          <?php if (has_error('email')): ?><div class="sz-error"><?= e(error_for('email')) ?></div><?php endif; ?>
        </div>
        <div class="sz-field">
          <label for="password">Mật khẩu</label>
          <div class="sz-pw"><input class="sz-input<?= has_error('password') ? ' is-invalid' : '' ?>" type="password" id="password" name="password" autocomplete="current-password" required>
            <button type="button" data-toggle-password="#password" aria-label="Hiện mật khẩu"><svg class="i" aria-hidden="true"><use href="#i-eye"/></svg></button></div>
          <?php if (has_error('password')): ?><div class="sz-error"><?= e(error_for('password')) ?></div><?php endif; ?>
        </div>
        <div class="d-flex justify-content-end mb-3"><a class="sz-link small" href="<?= e(url('/forgot-password')) ?>">Quên mật khẩu?</a></div>
        <button class="sz-btn sz-btn-primary w-100" type="submit">Đăng nhập</button>
      </form>
    </div>
  </section>
</div>
