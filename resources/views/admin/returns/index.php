<?php
$typeTab = fn(string $t) => url('/admin/returns') . '?type=' . $t;
$filterTab = fn(string $s) => url('/admin/returns') . '?type=' . $type . ($s !== '' ? '&status=' . $s : '');
$all = array_sum($counts);
$action = fn(int $id) => url('/admin/' . ($type === 'warranty' ? 'warranty' : 'returns') . '/' . $id . '/status');
?>
<nav class="adm-tabs" aria-label="Loại yêu cầu">
  <a href="<?= e($typeTab('returns')) ?>" class="<?= $type === 'returns' ? 'on' : '' ?>">Đổi trả</a>
  <a href="<?= e($typeTab('warranty')) ?>" class="<?= $type === 'warranty' ? 'on' : '' ?>">Bảo hành</a>
</nav>
<nav class="adm-tabs" aria-label="Lọc theo trạng thái">
  <a href="<?= e($filterTab('')) ?>" class="<?= $status === '' ? 'on' : '' ?>">Tất cả <em><?= number_format($all) ?></em></a>
  <?php foreach ($statuses as $k => $label): ?>
  <a href="<?= e($filterTab($k)) ?>" class="<?= $status === $k ? 'on' : '' ?>"><?= e($label) ?> <em><?= number_format($counts[$k] ?? 0) ?></em></a>
  <?php endforeach; ?>
</nav>

<section class="adm-card">
  <?php if ($res['items']): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th>Đơn</th><th><?= $type === 'warranty' ? 'Sản phẩm' : 'Lý do' ?></th><th>Nội dung</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
    <tbody>
    <?php foreach ($res['items'] as $row): ?>
      <tr>
        <td><?= e($row['order_code']) ?><br><small class="text-muted"><?= e(format_datetime($row['created_at'])) ?></small></td>
        <?php if ($type === 'warranty'): ?>
          <td><?= e($row['product_name']) ?><br><small class="text-muted"><?= e($row['sku']) ?></small></td>
          <td><?= e(str_limit((string) $row['issue'], 160)) ?></td>
        <?php else: ?>
          <td><?= e($row['reason']) ?></td>
          <td><?= e(str_limit((string) ($row['description'] ?? ''), 160)) ?></td>
        <?php endif; ?>
        <td><?= e($statuses[$row['status']] ?? $row['status']) ?><?php if ($row['admin_note']): ?><div class="adm-help">Ghi chú: <?= e($row['admin_note']) ?></div><?php endif; ?></td>
        <td class="adm-actions">
          <form class="adm-inline" method="post" action="<?= e($action((int) $row['id'])) ?>">
            <?= csrf_field() ?>
            <input class="sz-input" name="note" maxlength="500" placeholder="Ghi chú (không bắt buộc)">
            <?php if ($row['status'] === 'requested'): ?>
              <button class="adm-linkbtn" name="action" value="approve" type="submit"><?= $type === 'warranty' ? 'Tiếp nhận' : 'Duyệt' ?></button>
              <button class="adm-linkbtn is-danger" name="action" value="reject" type="submit">Từ chối</button>
            <?php elseif (($type === 'returns' && $row['status'] === 'approved') || ($type === 'warranty' && $row['status'] === 'accepted')): ?>
              <button class="adm-linkbtn" name="action" value="complete" type="submit">Hoàn tất</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= partial('admin/_pager', ['page' => $res['page'], 'pages' => $res['pages'], 'base' => '/admin/returns', 'query' => array_filter(['type' => $type, 'status' => $status])]) ?>
  <?php else: ?>
  <p class="text-muted mb-0">Chưa có yêu cầu nào.</p>
  <?php endif; ?>
</section>
