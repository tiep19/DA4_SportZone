<?php
$ST = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'processing' => 'Đang xử lý', 'shipping' => 'Đang giao', 'delivered' => 'Đã giao', 'cancelled' => 'Đã hủy'];
$RF = $returnStatuses; $WF = $warrantyStatuses;
?>
<div class="sz-page"><div class="sz-wrap">
  <p class="eyebrow"><b><a href="<?= e(url('/account/orders')) ?>">Đơn hàng</a></b></p>
  <h1>Đơn <?= e($o['order_code']) ?></h1>
  <p><?= e($ST[$o['status']] ?? $o['status']) ?><?= $e['delivered_at'] ? ' · Nhận hàng ngày ' . e(format_datetime($e['delivered_at'], 'd/m/Y')) : '' ?></p>

  <section class="sz-panel">
    <h2>Sản phẩm</h2>
    <table class="adm-table">
      <thead><tr><th>Sản phẩm</th><th class="num">SL</th><th class="num">Thành tiền</th><th>Bảo hành</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['product_name']) ?><br><small class="text-muted"><?= e(trim(($it['size_name'] ?? '') . ' · ' . ($it['color_name'] ?? ''), ' ·')) ?></small></td>
          <td class="num"><?= (int) $it['quantity'] ?></td>
          <td class="num"><?= e(money($it['line_total'])) ?></td>
          <td>
            <?php if (isset($e['warranty_items'][(int) $it['id']])): ?>
            <details><summary>Yêu cầu bảo hành</summary>
              <form method="post" action="<?= e(url('/account/orders/' . (int) $o['id'] . '/items/' . (int) $it['id'] . '/warranty')) ?>" novalidate data-loading>
                <?= csrf_field() ?>
                <div class="sz-field"><label for="w<?= (int) $it['id'] ?>">Tình trạng sản phẩm</label>
                  <textarea class="sz-input" id="w<?= (int) $it['id'] ?>" name="issue" rows="3" minlength="10" maxlength="1000" required></textarea></div>
                <button class="sz-btn sz-btn-dark" type="submit">Gửi yêu cầu</button>
              </form>
            </details>
            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ($warranties): ?>
    <h3>Yêu cầu bảo hành</h3>
    <ul>
      <?php foreach ($warranties as $w): ?>
      <li><?= e($w['product_name']) ?> · <?= e($WF[$w['status']] ?? $w['status']) ?> · <?= e(format_datetime($w['created_at'], 'd/m/Y')) ?><?php if ($w['admin_note']): ?><br><small>Ghi chú của cửa hàng: <?= e($w['admin_note']) ?></small><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>

  <section class="sz-panel">
    <h2>Đổi trả</h2>
    <?php if ($returns): ?>
    <ul>
      <?php foreach ($returns as $r): ?>
      <li><?= e($r['reason']) ?> · <?= e($RF[$r['status']] ?? $r['status']) ?> · <?= e(format_datetime($r['created_at'], 'd/m/Y')) ?><?php if ($r['admin_note']): ?><br><small>Ghi chú của cửa hàng: <?= e($r['admin_note']) ?></small><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if ($e['can_return']): ?>
    <p class="text-muted">Có thể đổi trả đến <?= e(format_datetime($e['return_until'], 'd/m/Y H:i')) ?>.</p>
    <form method="post" action="<?= e(url('/account/orders/' . (int) $o['id'] . '/returns')) ?>" novalidate data-loading>
      <?= csrf_field() ?>
      <div class="sz-field"><label for="reason">Lý do</label>
        <select class="sz-input" id="reason" name="reason" required><?php foreach ($returnReasons as $rs): ?><option value="<?= e($rs) ?>"><?= e($rs) ?></option><?php endforeach; ?></select></div>
      <div class="sz-field"><label for="desc">Mô tả thêm</label>
        <textarea class="sz-input" id="desc" name="description" rows="3" maxlength="1000"></textarea></div>
      <button class="sz-btn sz-btn-dark" type="submit">Gửi yêu cầu đổi trả</button>
    </form>
    <?php elseif ($e['open_return']): ?>
    <p class="text-muted">Đơn này đang có yêu cầu đổi trả chờ xử lý.</p>
    <?php elseif ($e['delivered']): ?>
    <p class="text-muted">Đã quá thời hạn đổi trả kể từ khi nhận hàng.</p>
    <?php else: ?>
    <p class="text-muted">Chỉ đơn đã giao mới có thể đổi trả.</p>
    <?php endif; ?>
  </section>
</div></div>
