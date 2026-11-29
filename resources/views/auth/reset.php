<div class="sz-auth">
  <?= partial('auth/_aside', ['headline' => 'Mật khẩu mới, bắt đầu lại.', 'text' => 'Chọn mật khẩu mạnh mà bạn chưa dùng ở nơi khác.']) ?>
  <section class="pane">
    <div class="box">
      <h1>Mật khẩu mới</h1>
      <p class="sub">Liên kết này chỉ dùng được một lần.</p>
      <form method="post" action="<?= e(url('/reset-password/' . $token)) ?>" novalidate data-loading>
        <?= csrf_field() ?>
        <div class="sz-field">
          <label for="password">Mật khẩu mới</label>
          <div class="sz-pw"><input class="sz-input<?= has_error('password') ? ' is-invalid' : '' ?>" type="password" id="password" name="password" autocomplete="new-password" required autofocus>
            <button type="button" data-toggle-password="#password" aria-label="Hiện mật khẩu"><svg class="i" aria-hidden="true"><use href="#i-eye"/></svg></button></div>
          <div class="sz-hint">Ít nhất <?= (int) config('app.auth.min_password') ?> ký tự, gồm cả chữ và số.</div>
          <?php if (has_error('password')): ?><div class="sz-error"><?= e(error_for('password')) ?></div><?php endif; ?>
        </div>
        <div class="sz-field"><label for="password_confirmation">Nhập lại mật khẩu mới</label>
          <input class="sz-input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required></div>
        <button class="sz-btn sz-btn-primary w-100" type="submit">Lưu mật khẩu mới</button>
      </form>
    </div>
  </section>
</div>
