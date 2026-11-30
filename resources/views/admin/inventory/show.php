<?php
$TYPE = ['import' => 'Nhập kho', 'sale' => 'Bán hàng', 'cancel_return' => 'Hoàn kho (hủy đơn)', 'return' => 'Khách trả hàng', 'adjust' => 'Điều chỉnh'];
$st = (int) $v['stock_qty']; $th = (int) $v['low_stock_threshold'];
[$lbl, $cls] = $st === 0 ? ['Hết hàng', 'is-bad'] : ($st <= $th ? ['Sắp hết', 'is-warn'] : ['Ổn định', 'is-ok']);
?>
<p class="adm-back"><a class="adm-link" href="<?= e(url('/admin/inventory')) ?>">‹ Danh sách kho</a></p>
<div class="adm-head">
  <div><h2 class="adm-h"><?= e($v['name']) ?></h2><p class="text-muted mb-0"><?= e($v['code']) ?> · SKU <?= e($v['sku']) ?> · <?= e($v['color_name']) ?> · Size <?= e($v['size_name']) ?></p></div>
  <div class="badges"><span class="sz-badge <?= $cls ?>"><?= $lbl ?></span></div>
</div>

<div class="adm-grid2">
  <section class="adm-card"><h2>Sổ kho</h2>
    <?php if ($led['items']): ?>
    <div class="adm-scroll"><table class="adm-table">
      <thead><tr><th>Thời gian</th><th>Loại</th><th class="num">Thay đổi</th><th class="num">Trước → Sau</th><th>Ghi chú</th><th>Người làm</th></tr></thead>
      <tbody>
      <?php foreach ($led['items'] as $t): $d = (int) $t['quantity_change']; ?>
        <tr>
          <td><?= e(format_datetime($t['created_at'])) ?></td>
          <td><?= e($TYPE[$t['type']] ?? $t['type']) ?></td>
          <td class="num <?= $d > 0 ? 'up' : 'down' ?>"><?= $d > 0 ? '+' : '' ?><?= $d ?></td>
          <td class="num"><?= (int) $t['stock_before'] ?> → <?= (int) $t['stock_after'] ?></td>
          <td><?php if ($t['order_code'] && can('orders.view')): ?><a class="adm-link" href="<?= e(url('/admin/orders/' . (int) $t['reference_id'])) ?>"><?= e($t['order_code']) ?></a> <?php endif; ?><?= e($t['note'] ?? '') ?></td>
          <td><?= e($t['full_name'] ?? 'Hệ thống') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="adm-count"><?= number_format($led['total']) ?> dòng · trang <?= $led['page'] ?>/<?= $led['pages'] ?></p>
    <?= partial('admin/_pager', ['page' => $led['page'], 'pages' => $led['pages'], 'base' => '/admin/inventory/' . (int) $v['id'], 'query' => []]) ?>
    <?php else: ?><p class="empty">Chưa có biến động nào.</p><?php endif; ?>
  </section>

  <div class="adm-stack">
    <section class="adm-card"><h2>Tồn kho hiện tại</h2>
      <p class="adm-big"><?= number_format($st) ?></p>
      <p class="text-muted mb-0">Cảnh báo khi tồn từ <?= $th ?> trở xuống.</p>
    </section>
    <?php if (can('inventory.adjust')): ?>
    <section class="adm-card"><h2>Nhập kho</h2>
      <form method="post" action="<?= e(url('/admin/inventory/' . (int) $v['id'] . '/receive')) ?>" class="adm-form" data-loading>
        <?= csrf_field() ?>
        <label for="rQty">Số lượng nhập thêm</label><input class="sz-input" id="rQty" name="quantity" type="number" min="1" max="100000" required>
        <label for="rNote">Ghi chú</label><input class="sz-input" id="rNote" name="note" maxlength="200" placeholder="Ví dụ: nhập từ nhà cung cấp, phiếu PN-001">
        <button class="sz-btn sz-btn-primary" type="submit">Nhập kho</button>
      </form>
    </section>
    <section class="adm-card"><h2>Điều chỉnh (kiểm kê)</h2>
      <form method="post" action="<?= e(url('/admin/inventory/' . (int) $v['id'] . '/adjust')) ?>" class="adm-form" data-loading
            data-confirm="Đặt lại số lượng tồn kho của biến thể này? Thao tác được ghi vào sổ kho." data-confirm-title="Điều chỉnh tồn kho">
        <?= csrf_field() ?>
        <label for="aQty">Số lượng tồn thực tế</label><input class="sz-input" id="aQty" name="new_quantity" type="number" min="0" max="100000" required>
        <label for="aReason">Lý do (bắt buộc)</label><input class="sz-input" id="aReason" name="reason" maxlength="200" required placeholder="Ví dụ: kiểm kê cuối tháng, hàng lỗi, thất thoát">
        <button class="sz-btn sz-btn-ghost" type="submit">Điều chỉnh</button>
      </form>
    </section>
    <?php else: ?><section class="adm-card"><p class="text-muted mb-0">Bạn chỉ có quyền xem kho.</p></section><?php endif; ?>
  </div>
</div>
