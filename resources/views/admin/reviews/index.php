<?php
$STATUS = ['pending' => ['Chờ duyệt', 'is-warn'], 'approved' => ['Đang hiển thị', 'is-ok'], 'rejected' => ['Đã ẩn', 'is-bad']];
$tab = fn(string $s) => url('/admin/reviews') . ($s !== '' ? '?status=' . $s : '');
$all = array_sum($counts);
?>
<nav class="adm-tabs" aria-label="Lọc theo trạng thái">
  <a href="<?= e($tab('')) ?>" class="<?= $f['status'] === '' ? 'on' : '' ?>">Tất cả <em><?= number_format($all) ?></em></a>
  <?php foreach ($STATUS as $k => [$label]): ?>
  <a href="<?= e($tab($k)) ?>" class="<?= $f['status'] === $k ? 'on' : '' ?>"><?= e($label) ?> <em><?= number_format($counts[$k] ?? 0) ?></em></a>
  <?php endforeach; ?>
</nav>

<section class="adm-card">
  <?php if ($res['items']): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th>Sản phẩm</th><th>Khách hàng</th><th>Sao</th><th>Nội dung</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
    <tbody>
    <?php foreach ($res['items'] as $rv): [$lbl, $cls] = $STATUS[$rv['status']] ?? ['?', 'is-warn']; ?>
      <tr>
        <td><a class="adm-link" href="<?= e(url('/products/' . $rv['product_slug'])) ?>" target="_blank" rel="noopener"><?= e($rv['product_name']) ?></a></td>
        <td><?= e($rv['full_name']) ?><br><small class="text-muted"><?= e(format_datetime($rv['created_at'])) ?></small></td>
        <td><?= (int) $rv['rating'] ?>/5</td>
        <td>
          <?php if ($rv['title']): ?><strong><?= e($rv['title']) ?></strong><br><?php endif; ?>
          <?= e(str_limit((string) $rv['content'], 160)) ?>
          <?php if ($rv['admin_reply']): ?><div class="adm-help">Phản hồi: <?= e($rv['admin_reply']) ?></div><?php endif; ?>
        </td>
        <td><span class="sz-badge <?= e($cls) ?>"><?= e($lbl) ?></span></td>
        <td class="adm-actions">
          <form class="adm-inline" method="post" action="<?= e(url('/admin/reviews/' . (int) $rv['id'] . '/reply')) ?>">
            <?= csrf_field() ?>
            <?php if ($rv['status'] !== 'approved'): ?><button class="adm-linkbtn" name="action" value="approve" type="submit" formaction="<?= e(url('/admin/reviews/' . (int) $rv['id'] . '/moderate')) ?>">Hiển thị</button><?php endif; ?>
            <?php if ($rv['status'] !== 'rejected'): ?><button class="adm-linkbtn is-danger" name="action" value="reject" type="submit" formaction="<?= e(url('/admin/reviews/' . (int) $rv['id'] . '/moderate')) ?>">Ẩn</button><?php endif; ?>
          </form>
          <form class="adm-inline" method="post" action="<?= e(url('/admin/reviews/' . (int) $rv['id'] . '/reply')) ?>">
            <?= csrf_field() ?>
            <details><summary>Phản hồi</summary>
              <textarea class="sz-input" name="reply" rows="2" maxlength="1000" required><?= e((string) $rv['admin_reply']) ?></textarea>
              <button class="sz-btn sz-btn-dark" type="submit">Lưu phản hồi</button>
            </details>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= partial('admin/_pager', ['page' => $res['page'], 'pages' => $res['pages'], 'base' => '/admin/reviews', 'query' => $f['status'] !== '' ? ['status' => $f['status']] : []]) ?>
  <?php else: ?>
  <p class="text-muted mb-0">Chưa có đánh giá nào.</p>
  <?php endif; ?>
</section>
