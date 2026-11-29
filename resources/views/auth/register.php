<div class="sz-auth">
  <?= partial('auth/_aside', ['headline' => 'Thêm một thành viên cho đội.', 'text' => 'Tạo tài khoản miễn phí để mua sắm nhanh hơn và gửi yêu cầu in áo cho đội của bạn.']) ?>
  <section class="pane">
    <div class="box">
      <h1>Tạo tài khoản</h1>
      <p class="sub">Đã có tài khoản? <a class="sz-link" href="<?= e(url('/login')) ?>">Đăng nhập</a></p>
      <form method="post" action="<?= e(url('/register')) ?>" novalidate data-loading>
        <?= csrf_field() ?>
        <?php foreach ([['full_name', 'Họ và tên', 'text', 'name'], ['email', 'Email', 'email', 'email'], ['phone', 'Số điện thoại (không bắt buộc)', 'tel', 'tel']] as [$n, $label, $type, $ac]): ?>
        <div class="sz-field">
          <label for="<?= $n ?>"><?= e($label) ?></label>
          <input class="sz-input<?= has_error($n) ? ' is-invalid' : '' ?>" type="<?= $type ?>" id="<?= $n ?>" name="<?= $n ?>" value="<?= e(old($n)) ?>" autocomplete="<?= $ac ?>" <?= $n === 'phone' ? '' : 'required' ?>>
          <?php if (has_error($n)): ?><div class="sz-error"><?= e(error_for($n)) ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="sz-field">
          <label for="password">Mật khẩu</label>
          <div class="sz-pw"><input class="sz-input<?= has_error('password') ? ' is-invalid' : '' ?>" type="password" id="password" name="password" autocomplete="new-password" required>
            <button type="button" data-toggle-password="#password" aria-label="Hiện mật khẩu"><svg class="i" aria-hidden="true"><use href="#i-eye"/></svg></button></div>
          <div class="sz-hint">Ít nhất <?= (int) config('app.auth.min_password') ?> ký tự, gồm cả chữ và số.</div>
          <?php if (has_error('password')): ?><div class="sz-error"><?= e(error_for('password')) ?></div><?php endif; ?>
        </div>
        <div class="sz-field">
          <label for="password_confirmation">Nhập lại mật khẩu</label>
          <input class="sz-input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>
        </div>
        <button class="sz-btn sz-btn-primary w-100" type="submit">Tạo tài khoản</button>
      </form>
    </div>
  </section>
</div>
