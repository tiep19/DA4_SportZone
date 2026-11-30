<?php
$PAY = ['unpaid' => ['Chưa thanh toán', 'is-warn'], 'paid' => ['Đã thanh toán', 'is-ok'], 'failed' => ['Thất bại', 'is-bad'], 'refunded' => ['Đã hoàn tiền', 'is-bad']];
$q = array_filter($f, fn($v) => $v !== '');
$tab = fn(string $s) => url('/admin/orders') . ($s !== '' ? '?' . http_build_query(['status' => $s] + array_diff_key($q, ['status' => 1])) : ($q ? '?' . http_build_query(array_diff_key($q, ['status' => 1])) : ''));
$all = array_sum($counts);
?>
<nav class="adm-tabs" aria-label="Lọc theo trạng thái">
  <a href="<?= e($tab('')) ?>" class="<?= $f['status'] === '' ? 'on' : '' ?>">Tất cả <em><?= number_format($all) ?></em></a>
  <?php foreach (ORDER_STATUSES as $s => [$label]): ?>
  <a href="<?= e($tab($s)) ?>" class="<?= $f['status'] === $s ? 'on' : '' ?>"><?= e($label) ?> <em><?= number_format($counts[$s] ?? 0) ?></em></a>
  <?php endforeach; ?>
</nav>

<section class="adm-card">
  <form class="adm-filters" method="get" action="<?= e(url('/admin/orders')) ?>">
    <?php if ($f['status'] !== ''): ?><input type="hidden" name="status" value="<?= e($f['status']) ?>"><?php endif; ?>
    <div><label for="fq">Tìm kiếm</label><input class="sz-input" id="fq" name="q" value="<?= e($f['q']) ?>" placeholder="Mã đơn, tên, SĐT, email" maxlength="80"></div>
    <div><label for="fpay">Thanh toán</label><select class="sz-input" id="fpay" name="pay"><option value="">Tất cả</option><?php foreach ($PAY as $k => [$l]): ?><option value="<?= $k ?>" <?= $f['pay'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div><label for="ffrom">Từ ngày</label><input class="sz-input" id="ffrom" name="from" type="date" value="<?= e($f['from']) ?>"></div>
    <div><label for="fto">Đến ngày</label><input class="sz-input" id="fto" name="to" type="date" value="<?= e($f['to']) ?>"></div>
    <div class="go"><button class="sz-btn sz-btn-dark" type="submit">Lọc</button><?php if ($q): ?><a class="sz-btn sz-btn-ghost" href="<?= e(url('/admin/orders')) ?>">Xóa lọc</a><?php endif; ?></div>
  </form>

  <?php if ($res['items']): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th>Mã đơn</th><th>Thời gian đặt</th><th>Khách hàng</th><th class="num">SL</th><th class="num">Tổng tiền</th><th>Thanh toán</th><th>Trạng thái</th></tr></thead>
    <tbody>
    <?php foreach ($res['items'] as $o): ?>
      <tr>
        <td><a class="adm-link" href="<?= e(url('/admin/orders/' . (int) $o['id'])) ?>"><?= e($o['order_code']) ?></a></td>
        <td><?= e(format_datetime($o['placed_at'])) ?></td>
        <td><?= e($o['customer_name']) ?><br><small class="text-muted"><?= e($o['customer_phone']) ?></small></td>
        <td class="num"><?= (int) $o['qty'] ?></td>
        <td class="num"><?= e(money($o['total'])) ?></td>
        <td><span class="sz-badge <?= e($PAY[$o['payment_status']][1] ?? '') ?>"><?= e($PAY[$o['payment_status']][0] ?? $o['payment_status']) ?></span></td>
        <td><?= order_status_badge($o['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="adm-count"><?= number_format($res['total']) ?> đơn hàng · trang <?= $res['page'] ?>/<?= $res['pages'] ?></p>
  <?= partial('admin/_pager', ['page' => $res['page'], 'pages' => $res['pages'], 'base' => '/admin/orders', 'query' => $q]) ?>
  <?php else: ?><p class="empty">Không có đơn hàng nào khớp bộ lọc.</p><?php endif; ?>
</section>
