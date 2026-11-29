<?php
$colors = ['pending' => '#D9A441', 'confirmed' => '#8E8B82', 'processing' => '#EDEBE4', 'shipping' => '#FF6A3D', 'delivered' => '#4CB27C', 'cancelled' => '#C94C4C', 'return_requested' => '#B58AD1'];
$labels = []; $vals = []; $cols = [];
foreach ($byStatus as $s => $n) { $labels[] = order_status_label($s); $vals[] = (int) $n; $cols[] = $colors[$s] ?? '#9CA3AF'; }
?>
<div class="kpis">
  <?php if (isset($revenue_total)): ?>
  <div class="kpi"><small>Tổng doanh thu (đơn đã giao)</small><strong><?= e(money($revenue_total)) ?></strong></div>
  <div class="kpi"><small>Doanh thu 30 ngày</small><strong><?= e(money($revenue_30)) ?></strong></div>
  <?php endif; ?>
  <div class="kpi"><small>Tổng đơn hàng</small><strong><?= number_format($totals['orders']) ?></strong></div>
  <div class="kpi"><small>Đang xử lý</small><strong><?= number_format($totals['processing']) ?></strong></div>
  <div class="kpi"><small>Hoàn thành</small><strong><?= number_format($totals['delivered']) ?></strong></div>
  <div class="kpi"><small>Khách hàng</small><strong><?= number_format($totals['customers']) ?></strong></div>
  <div class="kpi"><small>Sản phẩm</small><strong><?= number_format($totals['products']) ?></strong></div>
  <div class="kpi warn"><small>Biến thể sắp hết hàng</small><strong><?= number_format($totals['low_stock']) ?></strong></div>
</div>

<div class="row g-3 mb-3">
  <?php if (isset($chart_revenue)): ?>
  <div class="col-lg-8"><section class="adm-card"><h2>Doanh thu 30 ngày gần nhất</h2>
    <div class="chart-box"><canvas aria-label="Biểu đồ doanh thu theo ngày" role="img" data-chart="<?= e(json_encode(['type' => 'line'] + $chart_revenue)) ?>"></canvas></div></section></div>
  <?php endif; ?>
  <div class="<?= isset($chart_revenue) ? 'col-lg-4' : 'col-12' ?>"><section class="adm-card"><h2>Trạng thái đơn hàng</h2>
    <?php if ($vals): ?><div class="chart-box"><canvas aria-label="Biểu đồ trạng thái đơn hàng" role="img" data-chart="<?= e(json_encode(['type' => 'doughnut', 'labels' => $labels, 'values' => $vals, 'colors' => $cols], JSON_UNESCAPED_UNICODE)) ?>"></canvas></div>
    <?php else: ?><p class="empty">Chưa có đơn hàng nào.</p><?php endif; ?></section></div>
</div>

<div class="row g-3">
  <?php if (isset($latest_orders)): ?>
  <div class="col-lg-6"><section class="adm-card"><h2>Đơn hàng mới nhất</h2>
    <?php if ($latest_orders): ?><table class="adm-table"><thead><tr><th>Mã đơn</th><th>Khách hàng</th><th class="num">Tổng tiền</th><th>Trạng thái</th></tr></thead><tbody>
      <?php foreach ($latest_orders as $o): ?><tr><td><?= e($o['order_code']) ?></td><td><?= e($o['customer_name']) ?></td><td class="num"><?= e(money($o['total'])) ?></td><td><?= order_status_badge($o['status']) ?></td></tr><?php endforeach; ?>
    </tbody></table><?php else: ?><p class="empty">Chưa có đơn hàng.</p><?php endif; ?></section></div>
  <?php endif; ?>
  <?php if (isset($top_products)): ?>
  <div class="col-lg-6"><section class="adm-card"><h2>Sản phẩm bán chạy</h2>
    <table class="adm-table"><thead><tr><th>Mã</th><th>Sản phẩm</th><th class="num">Đã bán</th></tr></thead><tbody>
      <?php foreach ($top_products as $p): ?><tr><td><?= e($p['code']) ?></td><td><?= e($p['name']) ?></td><td class="num"><?= (int) $p['sold_count'] ?></td></tr><?php endforeach; ?>
    </tbody></table></section></div>
  <?php endif; ?>
  <?php if (isset($low_variants)): ?>
  <div class="col-12"><section class="adm-card"><h2>Cảnh báo sắp hết hàng</h2>
    <?php if ($low_variants): ?><table class="adm-table"><thead><tr><th>SKU</th><th>Sản phẩm</th><th class="num">Tồn kho</th></tr></thead><tbody>
      <?php foreach ($low_variants as $v): ?><tr><td><?= e($v['sku']) ?></td><td><?= e($v['name']) ?></td><td class="num"><span class="sz-badge <?= (int) $v['stock_qty'] === 0 ? 'is-bad' : 'is-warn' ?>"><?= (int) $v['stock_qty'] === 0 ? 'Hết hàng' : (int) $v['stock_qty'] ?></span></td></tr><?php endforeach; ?>
    </tbody></table><?php else: ?><p class="empty">Không có biến thể nào sắp hết hàng.</p><?php endif; ?></section></div>
  <?php endif; ?>
</div>
