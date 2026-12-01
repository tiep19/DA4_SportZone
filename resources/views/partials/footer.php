<?php use App\Repositories\SettingRepository as S; $u = auth()->user(); ?>
<footer class="sz-footer">
  <div class="sz-wrap">
    <div class="grid">
      <div>
        <a class="sz-logo" href="<?= e(url('/')) ?>">SPORT<b><span>ZONE</span></b></a>
        <p class="tag"><?= e(S::get('store_tagline')) ?></p>
      </div>
      <div>
        <h3>CỬA HÀNG</h3>
        <ul>
          <li><svg class="i" aria-hidden="true"><use href="#i-map-pin"/></svg><span><?= e(S::get('store_address')) ?></span></li>
          <li><svg class="i" aria-hidden="true"><use href="#i-clock"/></svg><span><?= e(S::get('store_hours')) ?></span></li>
        </ul>
      </div>
      <div>
        <h3>LIÊN HỆ</h3>
        <ul>
          <li><svg class="i" aria-hidden="true"><use href="#i-phone"/></svg><span><?= e(S::get('store_phone')) ?></span></li>
          <li><svg class="i" aria-hidden="true"><use href="#i-mail"/></svg><span><?= e(S::get('store_email')) ?></span></li>
        </ul>
      </div>
      <div>
        <h3>TÀI KHOẢN</h3>
        <ul>
          <?php if ($u): ?>
            <li><a href="<?= e(url('/account')) ?>">Tài khoản của tôi</a></li>
            <li><a href="<?= e(url('/account/orders')) ?>">Đơn hàng của tôi</a></li>
            <li><a href="<?= e(url('/account/wishlist')) ?>">Sản phẩm yêu thích</a></li>
          <?php else: ?>
            <li><a href="<?= e(url('/login')) ?>">Đăng nhập</a></li>
            <li><a href="<?= e(url('/register')) ?>">Tạo tài khoản</a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
    <div class="copy"><span>© <?= date('Y') ?> SPORTZONE. Đồ án 4 – Công nghệ thông tin.</span><span>Dữ liệu sản phẩm là dữ liệu mẫu phục vụ trình diễn.</span></div>
  </div>
</footer>
