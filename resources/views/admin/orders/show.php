<?php
use App\Services\OrderService;
$PAY = ['unpaid' => ['Chưa thanh toán', 'is-warn'], 'paid' => ['Đã thanh toán', 'is-ok'], 'failed' => ['Thất bại', 'is-bad'], 'refunded' => ['Đã hoàn tiền', 'is-bad']];
$next = OrderService::next($o['status']);
$canCancel = OrderService::canCancel($o['status']);
$addr = implode(', ', array_filter([$o['ship_address_line'], $o['ship_ward_name'], $o['ship_province_name']]));
$stepLabels = ['confirmed' => 'Xác nhận đơn', 'processing' => 'Bắt đầu xử lý / đóng gói', 'shipping' => 'Giao cho đơn vị vận chuyển', 'delivered' => 'Xác nhận đã giao & đã thu tiền'];
?>
<p class="adm-back"><a class="adm-link" href="<?= e(url('/admin/orders')) ?>">‹ Danh sách đơn hàng</a></p>
<div class="adm-head">
  <div><h2 class="adm-h"><?= e($o['order_code']) ?></h2><p class="text-muted mb-0">Đặt lúc <?= e(format_datetime($o['placed_at'])) ?></p></div>
  <div class="badges"><?= order_status_badge($o['status']) ?><span class="sz-badge <?= e($PAY[$o['payment_status']][1] ?? '') ?>"><?= e($PAY[$o['payment_status']][0] ?? $o['payment_status']) ?></span></div>
</div>

<div class="adm-grid2">
  <div class="adm-stack">
    <section class="adm-card"><h2>Sản phẩm</h2>
      <div class="adm-scroll"><table class="adm-table">
        <thead><tr><th>Sản phẩm</th><th>SKU</th><th class="num">Đơn giá</th><th class="num">SL</th><th class="num">Thành tiền</th></tr></thead>
        <tbody>
        <?php foreach ($items as $i): ?>
          <tr><td><?= e($i['product_name']) ?><br><small class="text-muted"><?= e(trim(($i['color_name'] ?? '') . ' · Size ' . ($i['size_name'] ?? ''), ' ·')) ?></small></td>
              <td><?= e($i['sku']) ?></td><td class="num"><?= e(money($i['unit_price'])) ?></td><td class="num"><?= (int) $i['quantity'] ?></td><td class="num"><?= e(money($i['line_total'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <dl class="adm-sum">
        <div><dt>Tạm tính</dt><dd><?= e(money($o['subtotal'])) ?></dd></div>
        <div><dt>Phí giao hàng</dt><dd><?= e(money($o['shipping_fee'])) ?></dd></div>
        <?php if ((float) $o['discount_amount'] > 0): ?><div><dt>Giảm giá<?= $o['coupon_code'] ? ' (' . e($o['coupon_code']) . ')' : '' ?></dt><dd>– <?= e(money($o['discount_amount'])) ?></dd></div><?php endif; ?>
        <div class="grand"><dt>Tổng cộng</dt><dd><?= e(money($o['total'])) ?></dd></div>
      </dl>
    </section>

    <section class="adm-card"><h2>Lịch sử trạng thái</h2>
      <ol class="adm-timeline">
        <?php foreach (array_reverse($history) as $h): ?>
        <li>
          <div><?= $h['from_status'] ? order_status_badge($h['from_status']) . ' → ' : '' ?><?= order_status_badge($h['to_status']) ?></div>
          <small class="text-muted"><?= e(format_datetime($h['created_at'], 'd/m/Y H:i')) ?> · <?= e($h['full_name'] ?? 'Khách hàng / hệ thống') ?></small>
          <?php if ($h['note']): ?><p><?= e($h['note']) ?></p><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ol>
    </section>
  </div>

  <div class="adm-stack">
    <section class="adm-card"><h2>Xử lý đơn</h2>
      <?php if ($o['status'] === 'cancelled'): ?>
        <p class="mb-1"><b>Đơn đã hủy.</b></p><p class="text-muted mb-0">Lý do: <?= e($o['cancel_reason'] ?? '—') ?></p>
      <?php elseif (!$next && !$canCancel): ?>
        <p class="text-muted mb-0">Đơn ở trạng thái cuối, không còn thao tác. Yêu cầu đổi trả/bảo hành được xử lý ở mục riêng.</p>
      <?php else: ?>
        <?php if ($next && can('orders.update')): ?>
        <form method="post" action="<?= e(url('/admin/orders/' . (int) $o['id'] . '/status')) ?>" class="adm-form" data-loading
              <?= $next === 'delivered' ? 'data-confirm="Xác nhận đơn đã giao thành công và đã thu tiền COD?" data-confirm-title="Hoàn tất đơn"' : '' ?>>
          <?= csrf_field() ?><input type="hidden" name="from" value="<?= e($o['status']) ?>"><input type="hidden" name="to" value="<?= e($next) ?>">
          <label for="stNote">Ghi chú (không bắt buộc)</label>
          <input class="sz-input" id="stNote" name="note" maxlength="255" placeholder="Ví dụ: đã gọi xác nhận với khách">
          <button class="sz-btn sz-btn-primary" type="submit"><?= e($stepLabels[$next] ?? order_status_label($next)) ?></button>
        </form>
        <?php elseif ($next): ?><p class="text-muted">Bạn chỉ có quyền xem đơn này. Chuyển trạng thái do nhân viên bán hàng thực hiện.</p><?php endif; ?>

        <?php if ($canCancel && can('orders.cancel')): ?>
        <details class="adm-cancel">
          <summary>Hủy đơn hàng</summary>
          <form method="post" action="<?= e(url('/admin/orders/' . (int) $o['id'] . '/cancel')) ?>" class="adm-form" data-loading
                data-confirm="Hủy đơn <?= e($o['order_code']) ?>? Hàng sẽ được hoàn lại kho, thao tác này không hoàn tác được." data-confirm-title="Hủy đơn hàng">
            <?= csrf_field() ?><input type="hidden" name="from" value="<?= e($o['status']) ?>">
            <label for="cReason">Lý do hủy</label>
            <select class="sz-input" id="cReason" name="reason" required>
              <?php foreach (OrderService::CANCEL_REASONS as $rs): ?><option><?= e($rs) ?></option><?php endforeach; ?>
            </select>
            <label for="cDetail">Chi tiết <span class="text-muted">(bắt buộc nếu chọn "Lý do khác")</span></label>
            <input class="sz-input" id="cDetail" name="detail" maxlength="200">
            <button class="sz-btn sz-btn-ghost adm-danger" type="submit">Hủy đơn và hoàn kho</button>
          </form>
        </details>
        <?php endif; ?>
      <?php endif; ?>
    </section>

    <section class="adm-card"><h2>Khách hàng</h2>
      <dl class="adm-facts">
        <div><dt>Họ tên</dt><dd><?= e($o['customer_name']) ?><?= $o['account_name'] ? ' <small class="text-muted">(thành viên)</small>' : ' <small class="text-muted">(khách vãng lai)</small>' ?></dd></div>
        <div><dt>Điện thoại</dt><dd><?= e($o['customer_phone']) ?></dd></div>
        <?php if ($o['customer_email']): ?><div><dt>Email</dt><dd><?= e($o['customer_email']) ?></dd></div><?php endif; ?>
        <div><dt><?= $o['ship_province_name'] === 'Nhận tại cửa hàng' ? 'Nhận tại' : 'Giao đến' ?></dt><dd><?= e($addr) ?></dd></div>
        <?php if ($o['note']): ?><div><dt>Ghi chú</dt><dd><?= e($o['note']) ?></dd></div><?php endif; ?>
        <div><dt>Giao hàng</dt><dd><?= e($o['ship_name'] ?? '—') ?></dd></div>
        <div><dt>Thanh toán</dt><dd><?= e($o['pay_name'] ?? '—') ?></dd></div>
      </dl>
    </section>

    <?php if ($payments): ?>
    <section class="adm-card"><h2>Giao dịch thanh toán</h2>
      <dl class="adm-facts">
        <?php foreach ($payments as $p): ?>
        <div><dt><?= e(strtoupper($p['provider'])) ?></dt><dd><?= e(money($p['amount'])) ?> · <?= e(['pending' => 'Chờ thanh toán', 'success' => 'Thành công', 'failed' => 'Thất bại', 'refunded' => 'Đã hoàn'][$p['status']] ?? $p['status']) ?><?= $p['paid_at'] ? '<br><small class="text-muted">Thu lúc ' . e(format_datetime($p['paid_at'])) . '</small>' : '' ?></dd></div>
        <?php endforeach; ?>
      </dl>
    </section>
    <?php endif; ?>
  </div>
</div>
