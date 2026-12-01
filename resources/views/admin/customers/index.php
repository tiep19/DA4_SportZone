<section class="adm-card">
  <form method="get" action="<?= e(url('/admin/customers')) ?>" class="adm-inline">
    <input class="sz-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm theo tên, email, số điện thoại" maxlength="80">
    <button class="sz-btn sz-btn-dark" type="submit">Tìm</button>
  </form>
  <?php if ($res['items']): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th>Khách hàng</th><th>Liên hệ</th><th>Trạng thái</th><th>Đăng nhập gần nhất</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($res['items'] as $u): ?>
      <tr>
        <td><?= e($u['full_name']) ?></td>
        <td><?= e($u['email']) ?><br><small class="text-muted"><?= e((string) $u['phone']) ?></small></td>
        <td><?= $u['status'] === 'locked' ? 'Đã khóa' : ($u['status'] === 'pending' ? 'Chờ xác nhận' : 'Hoạt động') ?></td>
        <td><?= $u['last_login_at'] ? e(format_datetime($u['last_login_at'])) : '—' ?></td>
        <td><a class="adm-link" href="<?= e(url('/admin/customers/' . (int) $u['id'])) ?>">Chi tiết</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= partial('admin/_pager', ['page' => $res['page'], 'pages' => $res['pages'], 'base' => '/admin/customers', 'query' => $q !== '' ? ['q' => $q] : []]) ?>
  <?php else: ?><p class="text-muted mb-0">Không tìm thấy khách hàng nào.</p><?php endif; ?>
</section>
