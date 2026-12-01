<section class="adm-card">
  <p><a class="adm-link" href="<?= e(url('/admin/customers')) ?>">← Danh sách khách hàng</a></p>
  <h2><?= e($c['full_name']) ?></h2>
  <ul>
    <li>Email: <?= e($c['email']) ?></li>
    <li>Điện thoại: <?= e((string) $c['phone']) ?: '—' ?></li>
    <li>Trạng thái: <strong><?= $c['status'] === 'locked' ? 'Đã khóa' : 'Hoạt động' ?></strong></li>
    <li>Tham gia: <?= e(format_datetime($c['created_at'], 'd/m/Y')) ?></li>
    <li>Số đơn (không tính đã hủy): <strong><?= (int) $c['orders'] ?></strong> · Đã mua (đơn đã giao): <strong><?= e(money($c['spent'])) ?></strong></li>
  </ul>
  <form method="post" action="<?= e(url('/admin/customers/' . (int) $c['id'] . '/status')) ?>" data-confirm="Xác nhận thay đổi trạng thái tài khoản này?">
    <?= csrf_field() ?>
    <?php if ($c['status'] === 'locked'): ?>
      <button class="sz-btn sz-btn-dark" name="action" value="unlock" type="submit">Mở khóa tài khoản</button>
    <?php else: ?>
      <button class="sz-btn" name="action" value="lock" type="submit">Khóa tài khoản</button>
    <?php endif; ?>
  </form>
  <h3>Đơn gần đây</h3>
  <?php if ($c['recent']): ?>
  <table class="adm-table"><thead><tr><th>Mã đơn</th><th>Ngày đặt</th><th>Trạng thái</th><th class="num">Tổng</th></tr></thead><tbody>
    <?php foreach ($c['recent'] as $o): ?>
    <tr><td><?= e($o['order_code']) ?></td><td><?= e(format_datetime($o['placed_at'], 'd/m/Y')) ?></td><td><?= e($o['status']) ?></td><td class="num"><?= e(money($o['total'])) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <?php else: ?><p class="text-muted mb-0">Khách chưa có đơn nào.</p><?php endif; ?>
</section>
