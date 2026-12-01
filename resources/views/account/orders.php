<?php
$count = count($orders);
$totalSpent = array_sum(array_map(fn($o) => $o['status'] === 'delivered' ? (float) $o['total'] : 0, $orders));
?>
<div class="sz-page"><div class="sz-wrap">
  <p class="eyebrow"><b>Tài khoản</b></p>
  <h1>Đơn hàng của tôi</h1>

  <?php if ($orders): ?>
  <div class="od-summary">
    <div><span>Tổng số đơn</span><strong><?= $count ?></strong></div>
    <div><span>Đã nhận hàng</span><strong><?= count(array_filter($orders, fn($o) => $o['status'] === 'delivered')) ?></strong></div>
    <div><span>Tổng đã mua</span><strong><?= e(money($totalSpent)) ?></strong></div>
  </div>

  <div class="od-list">
    <?php foreach ($orders as $o):
      [$label, $tone] = ORDER_STATUSES[$o['status']] ?? [$o['status'], 'info'];
    ?>
    <a class="od-row" href="<?= e(url('/account/orders/' . (int) $o['id'])) ?>">
      <div class="od-main">
        <div class="od-code"><?= e($o['order_code']) ?></div>
        <div class="od-date">Đặt ngày <?= e(format_datetime($o['placed_at'], 'd/m/Y')) ?></div>
      </div>
      <span class="od-status is-<?= e($tone) ?>"><?= e($label) ?></span>
      <div class="od-total"><?= e(money($o['total'])) ?></div>
      <span class="od-go" aria-hidden="true">Chi tiết →</span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="od-empty">
    <p>Bạn chưa có đơn hàng nào.</p>
    <a class="sz-btn sz-btn-dark" href="<?= e(url('/products')) ?>">Mua sắm ngay</a>
  </div>
  <?php endif; ?>
</div></div>
