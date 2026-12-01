<?php
/** Thanh toán: thông tin nhận hàng, giao hàng, thanh toán COD. Tổng tiền hiển thị chỉ để xem; server tính lại hoàn toàn khi đặt hàng. */
$selShip = (int) old('shipping_method_id', $methods[0]['id'] ?? 0);
if (!in_array($selShip, array_column($methods, 'id'), true)) { $selShip = (int) ($methods[0]['id'] ?? 0); }
$selPay = (int) old('payment_method_id', $payments[0]['id'] ?? 0);
$selProv = (string) old('province_id', $prefill['province_id']);
$cur = null; foreach ($methods as $m) { if ((int) $m['id'] === $selShip) { $cur = $m; } }
$fee = $cur['fee'] ?? 0;
$afterDiscount = max(0, $s['subtotal'] - $s['discount']);
$val = fn(string $k) => e(old($k, $prefill[$k] ?? ''));
$field = function (string $k): string { return has_error($k) ? '<div class="sz-error" role="alert">' . e(error_for($k)) . '</div>' : ''; };
$inv = fn(string $k) => has_error($k) ? ' is-invalid' : '';
?>
<div class="sz-page"><div class="sz-wrap-wide">
  <p class="eyebrow"><b>Bước cuối</b></p>
  <h1>Thanh toán</h1>

  <form method="post" action="<?= e(url('/checkout')) ?>" id="coForm" class="co-layout" novalidate data-loading data-wards="<?= e(url('/api/locations/wards')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="checkout_token" value="<?= e($token) ?>">

    <div class="co-main">
      <?php if (!empty($savedAddrs)): ?>
      <div class="co-saved">
        <p class="co-saved-title">Dùng địa chỉ đã lưu</p>
        <div class="co-saved-list">
          <?php foreach ($savedAddrs as $sa): ?>
          <a class="co-saved-item<?= (int) $sa['id'] === $currentAddrId ? ' is-current' : '' ?>" href="<?= e(url('/checkout?address=' . (int) $sa['id'])) ?>">
            <strong><?= e($sa['receiver_name']) ?></strong> · <?= e($sa['phone']) ?><?= (int) $sa['is_default'] === 1 ? ' · <span class="sz-badge is-ok">Mặc định</span>' : '' ?><br>
            <small><?= e($sa['address_line']) ?>, <?= e($sa['ward_text']) ?>, <?= e($sa['province_name']) ?></small>
          </a>
          <?php endforeach; ?>
        </div>
        <p class="text-muted" style="margin:10px 0 0">Quản lý địa chỉ tại <a href="<?= e(url('/account/addresses')) ?>">Sổ địa chỉ</a>.</p>
      </div>
      <?php endif; ?>
      <?php if (auth()->guest()): ?>
      <p class="co-guest">Bạn đang đặt hàng không cần tài khoản. <a class="sz-link" href="<?= e(url('/login')) ?>">Đăng nhập</a> để dùng mã dành riêng cho thành viên.</p>
      <?php endif; ?>

      <section class="sz-panel co-sec" aria-labelledby="coH1">
        <h2 id="coH1">1. Thông tin nhận hàng</h2>
        <div class="sz-row2">
          <div class="sz-field"><label for="customer_name">Họ và tên</label>
            <input class="sz-input<?= $inv('customer_name') ?>" id="customer_name" name="customer_name" value="<?= $val('customer_name') ?>" autocomplete="name" maxlength="120" required><?= $field('customer_name') ?></div>
          <div class="sz-field"><label for="customer_phone">Số điện thoại</label>
            <input class="sz-input<?= $inv('customer_phone') ?>" id="customer_phone" name="customer_phone" type="tel" value="<?= $val('customer_phone') ?>" autocomplete="tel" maxlength="20" required><?= $field('customer_phone') ?></div>
        </div>
        <div class="sz-field"><label for="customer_email">Email <span class="opt">(không bắt buộc, dùng để nhận xác nhận đơn)</span></label>
          <input class="sz-input<?= $inv('customer_email') ?>" id="customer_email" name="customer_email" type="email" value="<?= $val('customer_email') ?>" autocomplete="email" maxlength="150"><?= $field('customer_email') ?></div>

        <fieldset class="co-addr" id="coAddress">
          <legend class="sr-only">Địa chỉ giao hàng</legend>
          <div class="sz-row2">
            <div class="sz-field"><label for="province_id">Tỉnh / Thành phố</label>
              <select class="sz-input<?= $inv('province_id') ?>" id="province_id" name="province_id" autocomplete="address-level1">
                <option value="">Chọn tỉnh/thành phố</option>
                <?php foreach ($provinces as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $selProv === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
              </select><?= $field('province_id') ?></div>
            <div class="sz-field"><label for="ward_name">Phường / Xã</label>
              <input class="sz-input<?= $inv('ward_name') ?>" id="ward_name" name="ward_name" value="<?= $val('ward_name') ?>" list="wardList" maxlength="120" autocomplete="address-level2"><datalist id="wardList"></datalist><?= $field('ward_name') ?></div>
          </div>
          <div class="sz-field"><label for="address_line">Số nhà, tên đường</label>
            <input class="sz-input<?= $inv('address_line') ?>" id="address_line" name="address_line" value="<?= $val('address_line') ?>" maxlength="255" autocomplete="street-address"><?= $field('address_line') ?></div>
        </fieldset>

        <div class="sz-field mb-0"><label for="note">Ghi chú cho người giao hàng <span class="opt">(không bắt buộc)</span></label>
          <textarea class="sz-input<?= $inv('note') ?>" id="note" name="note" rows="2" maxlength="500" style="height:auto;padding:12px 14px"><?= e(old('note')) ?></textarea><?= $field('note') ?></div>
      </section>

      <section class="sz-panel co-sec" aria-labelledby="coH2">
        <h2 id="coH2">2. Phương thức giao hàng</h2>
        <div class="co-opts" role="radiogroup" aria-labelledby="coH2">
          <?php foreach ($methods as $m): ?>
          <label class="co-opt">
            <input type="radio" name="shipping_method_id" value="<?= (int) $m['id'] ?>" data-fee="<?= (int) $m['fee'] ?>" data-code="<?= e($m['code']) ?>" <?= (int) $m['id'] === $selShip ? 'checked' : '' ?>>
            <span class="body"><b><?= e($m['name']) ?></b><small><?= e($m['description']) ?><?php if ($m['code'] !== 'pickup' && $m['free_threshold'] !== null && !$m['is_free']): ?> · Miễn phí từ <?= e(money($m['free_threshold'])) ?><?php endif; ?></small></span>
            <span class="fee<?= $m['fee'] == 0 ? ' is-free' : '' ?>"><?= $m['fee'] == 0 ? 'Miễn phí' : e(money($m['fee'])) ?></span>
          </label>
          <?php endforeach; ?>
        </div>
        <?= $field('shipping_method_id') ?>
      </section>

      <section class="sz-panel co-sec" aria-labelledby="coH3">
        <h2 id="coH3">3. Thanh toán</h2>
        <div class="co-opts" role="radiogroup" aria-labelledby="coH3">
          <?php foreach ($payments as $pm): ?>
          <label class="co-opt">
            <input type="radio" name="payment_method_id" value="<?= (int) $pm['id'] ?>" <?= (int) $pm['id'] === $selPay ? 'checked' : '' ?>>
            <span class="body"><b><?= e($pm['name']) ?></b><small><?= e($pm['description']) ?></small></span>
          </label>
          <?php endforeach; ?>
        </div>
        <?= $field('payment_method_id') ?>
      </section>
    </div>

    <aside class="co-side sz-panel" aria-label="Đơn hàng của bạn">
      <h2>Đơn hàng</h2>
      <ul class="co-items">
        <?php foreach ($s['lines'] as $l): ?>
        <li>
          <span class="frame th"><img src="<?= e($l['image']) ?>" alt="" width="64" height="64" loading="lazy"><em><?= (int) $l['qty'] ?></em></span>
          <span class="tx"><b><?= e($l['name']) ?></b><small><?= e($l['color']) ?> · Size <?= e($l['size']) ?></small></span>
          <span class="pr"><?= e(money($l['line'])) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <dl class="cart-sum" id="coSum" data-after="<?= (int) $afterDiscount ?>">
        <div><dt>Tạm tính</dt><dd><?= e(money($s['subtotal'])) ?></dd></div>
        <?php if ($s['discount'] > 0): ?><div class="disc"><dt>Giảm giá (<?= e($s['coupon']['code']) ?>)</dt><dd>– <?= e(money($s['discount'])) ?></dd></div><?php endif; ?>
        <div><dt>Phí giao hàng</dt><dd id="coFee"><?= $fee == 0 ? 'Miễn phí' : e(money($fee)) ?></dd></div>
        <div class="grand"><dt>Tổng cộng</dt><dd id="coTotal"><?= e(money($afterDiscount + $fee)) ?></dd></div>
      </dl>
      <button class="sz-btn sz-btn-primary co-go" type="submit">Đặt hàng<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></button>
      <p class="cart-note">Bằng việc đặt hàng, bạn đồng ý thanh toán khi nhận hàng. <a class="sz-link" href="<?= e(url('/cart')) ?>">Quay lại giỏ hàng</a></p>
    </aside>
  </form>
</div></div>
<?php \App\Core\View::push('scripts'); ?><script src="<?= e(asset('js/cart.js')) ?>"></script><?php \App\Core\View::end(); ?>
