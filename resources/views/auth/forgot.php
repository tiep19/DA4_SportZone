<div class="sz-auth">
  <?= partial('auth/_aside', ['headline' => 'Quên mật khẩu? Không sao.', 'text' => 'Nhập email đã đăng ký, chúng tôi sẽ gửi liên kết để bạn đặt mật khẩu mới.']) ?>
  <section class="pane">
    <div class="box">
      <h1>Đặt lại mật khẩu</h1>
      <p class="sub">Nhớ ra rồi? <a class="sz-link" href="<?= e(url('/login')) ?>">Quay lại đăng nhập</a></p>
      <form method="post" action="<?= e(url('/forgot-password')) ?>" novalidate data-loading>
        <?= csrf_field() ?>
        <div class="sz-field">
          <label for="email">Email</label>
          <input class="sz-input<?= has_error('email') ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required autofocus>
          <?php if (has_error('email')): ?><div class="sz-error"><?= e(error_for('email')) ?></div><?php endif; ?>
        </div>
        <button class="sz-btn sz-btn-primary w-100" type="submit">Gửi liên kết đặt lại</button>
      </form>
    </div>
  </section>
</div>
