<?php
$addr = implode(', ', array_filter([$o['ship_address_line'], $o['ship_ward_name'], $o['ship_province_name']]));
?>
<div class="sz-page"><div class="sz-wrap">
  <div class="co-done">
    <div class="mark" aria-hidden="true"><svg class="i"><use href="#i-check"/></svg></div>
    <p class="eyebrow"><b>Đặt hàng thành công</b></p>
    <h1>Cảm ơn bạn, <?= e($o['customer_name']) ?>!</h1>
    <?php if (($o['pay_code'] ?? '') === 'bank_transfer'):
      $bank = \App\Repositories\SettingRepository::get('bank_name', ''); $accName = \App\Repositories\SettingRepository::get('bank_account_name', ''); $accNo = \App\Repositories\SettingRepository::get('bank_account_number', ''); ?>
    <div class="sz-panel" style="margin:18px 0;padding:18px 20px">
      <p style="margin:0 0 8px"><b>Chuyển khoản để hoàn tất đơn hàng</b></p>
      <ul style="margin:0;padding-left:18px;line-height:1.8">
        <li>Ngân hàng: <?= e($bank ?: 'Liên hệ cửa hàng') ?></li>
        <li>Chủ tài khoản: <?= e($accName ?: '—') ?></li>
        <li>Số tài khoản: <b><?= e($accNo ?: '—') ?></b></li>
        <li>Nội dung chuyển khoản: <b><?= e($o['order_code']) ?></b></li>
        <li>Số tiền: <b><?= e(money($o['total'])) ?></b></li>
      </ul>
      <p class="text-muted" style="margin:8px 0 0;font-size:13px">Cửa hàng sẽ xác nhận sau khi nhận được tiền.</p>
    </div>
    <?php endif; ?>
    <p class="lead">Mã đơn hàng của bạn là <strong class="code"><?= e($o['order_code']) ?></strong>. Chúng tôi sẽ sớm liên hệ qua số <?= e($o['customer_phone']) ?> để xác nhận<?= $o['customer_email'] ? ' và gửi email xác nhận tới ' . e($o['customer_email']) : '' ?>.</p>
  </div>

  <div class="co-receipt">
    <section class="sz-panel">
      <h2>Chi tiết đơn hàng</h2>
      <ul class="co-items">
        <?php foreach ($items as $i): ?>
        <li>
          <span class="frame th"><img src="<?= e(upload_url($i['image'])) ?>" alt="" width="64" height="64" loading="lazy"><em><?= (int) $i['quantity'] ?></em></span>
          <span class="tx"><b><?= e($i['product_name']) ?></b><small><?= e(trim(($i['color_name'] ?? '') . ' · Size ' . ($i['size_name'] ?? ''), ' ·')) ?> · <?= e(money($i['unit_price'])) ?></small></span>
          <span class="pr"><?= e(money($i['line_total'])) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <dl class="cart-sum">
        <div><dt>Tạm tính</dt><dd><?= e(money($o['subtotal'])) ?></dd></div>
        <?php if ((float) $o['discount_amount'] > 0): ?><div class="disc"><dt>Giảm giá<?= $o['coupon_code'] ? ' (' . e($o['coupon_code']) . ')' : '' ?></dt><dd>– <?= e(money($o['discount_amount'])) ?></dd></div><?php endif; ?>
        <div><dt>Phí giao hàng</dt><dd><?= (float) $o['shipping_fee'] == 0 ? 'Miễn phí' : e(money($o['shipping_fee'])) ?></dd></div>
        <div class="grand"><dt>Tổng thanh toán</dt><dd><?= e(money($o['total'])) ?></dd></div>
      </dl>
    </section>
    <section class="sz-panel">
      <h2>Thông tin</h2>
      <dl class="co-facts">
        <div><dt>Trạng thái</dt><dd><?= order_status_badge($o['status']) ?></dd></div>
        <div><dt>Thanh toán</dt><dd><?= e($o['pay_name'] ?? 'COD') ?> · <?= $o['payment_status'] === 'paid' ? 'Đã thanh toán' : 'Chưa thanh toán' ?></dd></div>
        <div><dt>Giao hàng</dt><dd><?= e($o['ship_name'] ?? '') ?></dd></div>
        <div><dt>Người nhận</dt><dd><?= e($o['customer_name']) ?> · <?= e($o['customer_phone']) ?></dd></div>
        <div><dt><?= $o['ship_province_name'] === 'Nhận tại cửa hàng' ? 'Nhận tại' : 'Địa chỉ' ?></dt><dd><?= e($addr) ?></dd></div>
        <?php if ($o['note']): ?><div><dt>Ghi chú</dt><dd><?= e($o['note']) ?></dd></div><?php endif; ?>
        <div><dt>Thời gian đặt</dt><dd><?= e(format_datetime($o['placed_at'])) ?></dd></div>
      </dl>
      <div class="co-actions">
        <a class="sz-btn sz-btn-primary" href="<?= e(url('/products')) ?>">Tiếp tục mua sắm<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
        <a class="sz-btn sz-btn-ghost" href="<?= e(url('/')) ?>">Về trang chủ</a>
      </div>
    </section>
  </div>
</div></div>
