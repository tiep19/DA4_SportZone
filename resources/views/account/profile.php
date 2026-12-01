<?php $g = old('gender', $u['gender'] ?? ''); ?>
<?php
$words = preg_split('/\s+/u', trim((string) $u['full_name'])) ?: [];
$initial = mb_strtoupper(mb_substr((string) end($words), 0, 1)) ?: 'S';
?>
<div class="sz-page"><div class="sz-wrap">
  <p class="eyebrow"><b>Hồ sơ</b></p>
  <h1>Tài khoản của tôi</h1>
  <p><a href="<?= e(url('/account/orders')) ?>">Đơn hàng của tôi</a> · <a href="<?= e(url('/account/wishlist')) ?>">Sản phẩm yêu thích</a> · <a href="<?= e(url('/account/addresses')) ?>">Sổ địa chỉ</a></p>
  <div class="sz-player">
    <div class="av" aria-hidden="true"><?= e($initial) ?></div>
    <div class="who"><strong><?= e($u['full_name']) ?></strong><span><?= e($u['email']) ?></span></div>
    <span class="sz-badge"><?= e((string) (auth()->user()['role_name'] ?? '')) ?></span>
  </div>
  <div class="sz-account">
    <div>
      <section class="sz-panel">
        <h2>Thông tin cá nhân</h2>
        <form method="post" action="<?= e(url('/account/profile')) ?>" novalidate data-loading>
          <?= csrf_field() ?>
          <div class="sz-field"><label for="email">Email</label><input class="sz-input" id="email" value="<?= e($u['email']) ?>" disabled><div class="sz-hint">Email dùng để đăng nhập, không thể thay đổi.</div></div>
          <div class="sz-field"><label for="full_name">Họ và tên</label>
            <input class="sz-input<?= has_error('full_name') ? ' is-invalid' : '' ?>" id="full_name" name="full_name" value="<?= e(old('full_name', $u['full_name'])) ?>" required>
            <?php if (has_error('full_name')): ?><div class="sz-error"><?= e(error_for('full_name')) ?></div><?php endif; ?></div>
          <div class="sz-row2">
            <div class="sz-field"><label for="phone">Số điện thoại</label>
              <input class="sz-input<?= has_error('phone') ? ' is-invalid' : '' ?>" id="phone" name="phone" type="tel" value="<?= e(old('phone', $u['phone'] ?? '')) ?>">
              <?php if (has_error('phone')): ?><div class="sz-error"><?= e(error_for('phone')) ?></div><?php endif; ?></div>
            <div class="sz-field"><label for="birthday">Ngày sinh</label>
              <input class="sz-input<?= has_error('birthday') ? ' is-invalid' : '' ?>" id="birthday" name="birthday" type="date" max="<?= date('Y-m-d') ?>" value="<?= e(old('birthday', $u['birthday'] ?? '')) ?>">
              <?php if (has_error('birthday')): ?><div class="sz-error"><?= e(error_for('birthday')) ?></div><?php endif; ?></div>
          </div>
          <div class="sz-field"><label for="gender">Giới tính</label>
            <select class="sz-input" id="gender" name="gender">
              <option value="">Không chọn</option>
              <?php foreach (['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'] as $k => $l): ?><option value="<?= $k ?>" <?= $g === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
            </select></div>
          <button class="sz-btn sz-btn-dark" type="submit">Lưu thay đổi</button>
        </form>
      </section>
    </div>
    <div>
      <section class="sz-panel" id="doi-mat-khau">
        <h2>Đổi mật khẩu</h2>
        <form method="post" action="<?= e(url('/account/password')) ?>" novalidate data-loading>
          <?= csrf_field() ?>
          <div class="sz-field"><label for="current_password">Mật khẩu hiện tại</label>
            <input class="sz-input<?= has_error('current_password') ? ' is-invalid' : '' ?>" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
            <?php if (has_error('current_password')): ?><div class="sz-error"><?= e(error_for('current_password')) ?></div><?php endif; ?></div>
          <div class="sz-field"><label for="password">Mật khẩu mới</label>
            <input class="sz-input<?= has_error('password') ? ' is-invalid' : '' ?>" type="password" id="password" name="password" autocomplete="new-password" required>
            <?php if (has_error('password')): ?><div class="sz-error"><?= e(error_for('password')) ?></div><?php endif; ?></div>
          <div class="sz-field"><label for="password_confirmation">Nhập lại mật khẩu mới</label>
            <input class="sz-input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required></div>
          <button class="sz-btn sz-btn-dark" type="submit">Đổi mật khẩu</button>
        </form>
      </section>
    </div>
  </div>
</div></div>
