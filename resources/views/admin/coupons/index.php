<section class="adm-card">
  <p><a class="sz-btn sz-btn-dark" href="<?= e(url('/admin/coupons/create')) ?>">+ Tạo mã mới</a></p>
  <?php if ($res['items']): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th>Mã</th><th>Giảm</th><th>Hiệu lực</th><th class="num">Đã dùng</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
    <tbody>
    <?php foreach ($res['items'] as $c): ?>
      <tr>
        <td><strong><?= e($c['code']) ?></strong><?php if ($c['description']): ?><br><small class="text-muted"><?= e($c['description']) ?></small><?php endif; ?></td>
        <td><?= $c['discount_type'] === 'percent' ? (int) $c['discount_value'] . '%' . ($c['max_discount'] ? ' (tối đa ' . e(money($c['max_discount'])) . ')' : '') : e(money($c['discount_value'])) ?></td>
        <td><?= e(format_datetime($c['starts_at'], 'd/m/Y')) ?> → <?= e(format_datetime($c['ends_at'], 'd/m/Y')) ?></td>
        <td class="num"><?= (int) $c['used_count'] ?><?= $c['usage_limit'] ? ' / ' . (int) $c['usage_limit'] : '' ?></td>
        <td><?= (int) $c['is_active'] === 1 ? 'Đang bật' : 'Đã tắt' ?></td>
        <td class="adm-actions">
          <a class="adm-link" href="<?= e(url('/admin/coupons/' . (int) $c['id'] . '/edit')) ?>">Sửa</a>
          <form class="adm-inline" method="post" action="<?= e(url('/admin/coupons/' . (int) $c['id'] . '/toggle')) ?>"><?= csrf_field() ?>
            <button class="adm-linkbtn" type="submit"><?= (int) $c['is_active'] === 1 ? 'Tắt' : 'Bật' ?></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= partial('admin/_pager', ['page' => $res['page'], 'pages' => $res['pages'], 'base' => '/admin/coupons', 'query' => []]) ?>
  <?php else: ?><p class="text-muted mb-0">Chưa có mã khuyến mãi nào.</p><?php endif; ?>
</section>
