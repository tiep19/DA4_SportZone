<?php $q = ['from' => $range['from'], 'to' => $range['to']]; ?>
<section class="adm-card">
  <form method="get" action="<?= e(url('/admin/reports')) ?>" class="adm-inline">
    <label>Từ ngày <input class="sz-input" type="date" name="from" value="<?= e($range['from']) ?>" required></label>
    <label>Đến ngày <input class="sz-input" type="date" name="to" value="<?= e($range['to']) ?>" required></label>
    <button class="sz-btn sz-btn-dark" type="submit">Xem báo cáo</button>
  </form>
</section>

<section class="adm-card">
  <h2>Tổng quan</h2>
  <ul>
    <li>Doanh thu (đơn đã giao): <strong><?= e(money($o['revenue'])) ?></strong></li>
    <li>Số đơn trong kỳ: <strong><?= number_format($o['orders']) ?></strong> (đã giao <?= number_format($o['delivered']) ?>, đã hủy <?= number_format($o['cancelled']) ?>)</li>
    <li>Số khách có đơn: <strong><?= number_format($o['buyers']) ?></strong></li>
    <li>Giá trị trung bình mỗi đơn đã giao: <strong><?= e(money($o['avg_order'])) ?></strong></li>
    <li>Đã thanh toán: <strong><?= e(money($o['paid_amount'])) ?></strong></li>
  </ul>
  <p>
    <a class="adm-link" href="<?= e(url('/admin/reports/orders.csv') . '?' . http_build_query($q)) ?>">Xuất CSV đơn hàng trong kỳ</a> ·
    <a class="adm-link" href="<?= e(url('/admin/reports/stock.csv')) ?>">Xuất CSV tồn kho hiện tại</a>
  </p>
</section>

<section class="adm-card">
  <h2>Đơn theo trạng thái</h2>
  <?php if ($o['statuses']): ?>
  <table class="adm-table"><thead><tr><th>Trạng thái</th><th class="num">Số đơn</th></tr></thead><tbody>
    <?php foreach ($o['statuses'] as $st => $n): ?><tr><td><?= e($st) ?></td><td class="num"><?= number_format((int) $n) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <?php else: ?><p class="text-muted mb-0">Không có đơn nào trong kỳ.</p><?php endif; ?>
</section>

<section class="adm-card">
  <h2>Sản phẩm bán chạy (không tính đơn đã hủy)</h2>
  <?php if ($o['top']): ?>
  <table class="adm-table"><thead><tr><th>Sản phẩm</th><th>SKU</th><th class="num">SL bán</th><th class="num">Doanh thu</th></tr></thead><tbody>
    <?php foreach ($o['top'] as $t): ?>
    <tr><td><?= e($t['product_name']) ?></td><td><?= e($t['sku']) ?></td><td class="num"><?= number_format((int) $t['qty']) ?></td><td class="num"><?= e(money($t['amount'])) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <?php else: ?><p class="text-muted mb-0">Chưa có sản phẩm bán ra trong kỳ.</p><?php endif; ?>
</section>
