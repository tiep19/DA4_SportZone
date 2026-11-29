<?php
/** Giỏ hàng. Mọi nút gửi form POST thật (có CSRF); cart.js chỉ bổ sung: bấm +/- tự gửi form. */
$lines = $s['lines'];
$coupon = $s['coupon'];
$total = max(0, $s['subtotal'] - $s['discount']);
?>
<div class="sz-page"><div class="sz-wrap-wide">
  <p class="eyebrow"><b>Mua sắm</b></p>
  <h1>Giỏ hàng</h1>

<?php if (!$lines): ?>
  <div class="cart-empty">
    <svg class="i" aria-hidden="true"><use href="#i-bag"/></svg>
    <h2>Giỏ hàng đang trống</h2>
    <p>Hãy chọn vài món đồ thể thao yêu thích, chúng sẽ nằm ở đây cho đến khi bạn đặt hàng.</p>
    <a class="sz-btn sz-btn-primary" href="<?= e(url('/products')) ?>">Khám phá sản phẩm<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
  </div>
<?php else: ?>
  <?php if ($s['blocking']): ?>
  <div class="sz-alert bad" role="alert"><svg class="i" aria-hidden="true"><use href="#i-alert-circle"/></svg>
    <div>Giỏ hàng có mục cần xử lý (đánh dấu màu đỏ bên dưới). Hãy xóa hoặc thay thế chúng để tiếp tục thanh toán.</div></div>
  <?php endif; ?>

  <div class="cart-layout">
    <section aria-label="Sản phẩm trong giỏ hàng">
      <ul class="cart-list">
        <?php foreach ($lines as $l): $href = url('/products/' . $l['slug']); ?>
        <li class="cart-line<?= $l['problem'] ? ' is-bad' : '' ?>">
          <a class="cart-img frame" href="<?= e($href) ?>" tabindex="-1" aria-hidden="true"><img src="<?= e($l['image']) ?>" alt="" width="120" height="120" loading="lazy"></a>
          <div class="cart-info">
            <a class="cart-name" href="<?= e($href) ?>"><?= e($l['name']) ?></a>
            <p class="cart-meta"><?= e($l['color']) ?> · Size <?= e($l['size']) ?> · SKU <?= e($l['sku']) ?></p>
            <div class="sz-price<?= $l['old'] ? ' is-sale' : '' ?>"><strong><?= e(money($l['unit'])) ?></strong><?php if ($l['old']): ?><s><?= e(money($l['old'])) ?></s><?php endif; ?></div>
            <?php if ($l['problem'] === 'unavailable'): ?><p class="cart-warn" role="alert">Sản phẩm này hiện không còn bán.</p>
            <?php elseif ($l['problem'] === 'out'): ?><p class="cart-warn" role="alert">Phiên bản này đã hết hàng.</p>
            <?php elseif ($l['low']): ?><p class="cart-low">Chỉ còn <?= (int) $l['stock'] ?> sản phẩm</p><?php endif; ?>
          </div>
          <?php if (!$l['problem']): ?>
          <form class="cart-qty" method="post" action="<?= e(url('/cart/update')) ?>" data-cart-qty novalidate>
            <?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int) $l['item_id'] ?>">
            <div class="pd-qty" role="group" aria-label="Số lượng <?= e($l['name']) ?>">
              <button type="button" data-step="-1" aria-label="Giảm số lượng">–</button>
              <input type="text" inputmode="numeric" name="quantity" value="<?= (int) $l['qty'] ?>" data-max="<?= (int) $l['max'] ?>" maxlength="2" aria-label="Số lượng">
              <button type="button" data-step="1" aria-label="Tăng số lượng">+</button>
            </div>
            <noscript><button class="sz-btn sz-btn-ghost is-sm" type="submit">Cập nhật</button></noscript>
          </form>
          <?php else: ?><div></div><?php endif; ?>
          <div class="cart-total"><?= $l['problem'] ? '—' : e(money($l['line'])) ?></div>
          <form class="cart-remove" method="post" action="<?= e(url('/cart/remove')) ?>" data-confirm="Xóa “<?= e(str_limit($l['name'], 60)) ?>” khỏi giỏ hàng?" data-confirm-title="Xóa sản phẩm">
            <?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int) $l['item_id'] ?>">
            <button type="submit" aria-label="Xóa <?= e($l['name']) ?> khỏi giỏ hàng">Xóa</button>
          </form>
        </li>
        <?php endforeach; ?>
      </ul>
      <a class="sz-link" href="<?= e(url('/products')) ?>"><svg class="i" aria-hidden="true" style="margin:0 6px 0 0"><use href="#i-arrow-left"/></svg>Tiếp tục mua sắm</a>
    </section>

    <aside class="cart-summary sz-panel" aria-label="Tóm tắt đơn hàng">
      <h2>Tóm tắt</h2>

      <div class="cart-coupon" id="ma-giam-gia">
        <?php if ($coupon): ?>
          <div class="applied<?= $coupon['ok'] ? '' : ' is-bad' ?>">
            <div><b><?= e($coupon['code']) ?></b><span><?= e($coupon['ok'] ? ($coupon['description'] ?: 'Đã áp dụng') : $coupon['message']) ?></span></div>
            <form method="post" action="<?= e(url('/cart/coupon/remove')) ?>"><?= csrf_field() ?><button type="submit" class="sz-link">Bỏ mã</button></form>
          </div>
        <?php else: ?>
          <form method="post" action="<?= e(url('/cart/coupon')) ?>" novalidate data-loading>
            <?= csrf_field() ?>
            <label for="couponCode">Mã giảm giá</label>
            <div class="row">
              <input class="sz-input<?= has_error('coupon_code') ? ' is-invalid' : '' ?>" id="couponCode" name="coupon_code" value="<?= e(old('coupon_code')) ?>" maxlength="40" autocomplete="off" autocapitalize="characters" placeholder="Nhập mã">
              <button class="sz-btn sz-btn-ghost" type="submit">Áp dụng</button>
            </div>
            <?php if (has_error('coupon_code')): ?><div class="sz-error" role="alert"><?= e(error_for('coupon_code')) ?></div><?php endif; ?>
          </form>
        <?php endif; ?>
      </div>

      <dl class="cart-sum">
        <div><dt>Tạm tính (<?= (int) $s['count'] ?> sản phẩm)</dt><dd><?= e(money($s['subtotal'])) ?></dd></div>
        <?php if ($s['discount'] > 0): ?><div class="disc"><dt>Giảm giá</dt><dd>– <?= e(money($s['discount'])) ?></dd></div><?php endif; ?>
        <div><dt>Phí giao hàng</dt><dd class="muted">Tính ở bước thanh toán</dd></div>
        <div class="grand"><dt>Tổng tạm tính</dt><dd><?= e(money($total)) ?></dd></div>
      </dl>

      <?php if ($hint): ?>
      <div class="cart-free">
        <p><?= $hint['reached'] ? 'Đơn hàng của bạn được <b>miễn phí giao hàng tiêu chuẩn</b>.' : 'Mua thêm <b>' . e(money($hint['missing'])) . '</b> để được miễn phí giao hàng tiêu chuẩn.' ?></p>
        <div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $hint['percent'] ?>"><i style="width:<?= (int) $hint['percent'] ?>%"></i></div>
      </div>
      <?php endif; ?>

      <?php if ($s['blocking']): ?>
        <button class="sz-btn sz-btn-dark cart-go" type="button" disabled>Tiến hành đặt hàng</button>
      <?php else: ?>
        <a class="sz-btn sz-btn-primary cart-go" href="<?= e(url('/checkout')) ?>">Tiến hành đặt hàng<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
      <?php endif; ?>
      <p class="cart-note">Thanh toán khi nhận hàng (COD). Bạn có thể xem lại phí giao hàng trước khi xác nhận.</p>
    </aside>
  </div>
<?php endif; ?>
</div></div>
<?php \App\Core\View::push('scripts'); ?><script src="<?= e(asset('js/cart.js')) ?>"></script><?php \App\Core\View::end(); ?>
