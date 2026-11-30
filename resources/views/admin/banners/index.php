<section class="adm-card">
  <div class="adm-cardhead"><h2>Banner trang chủ</h2>
    <?php if (count($rows) < $max): ?><a class="sz-btn sz-btn-primary is-sm" href="<?= e(url('/admin/banners/create')) ?>">+ Thêm banner</a><?php else: ?><span class="text-muted">Đã đủ <?= (int) $max ?> banner</span><?php endif; ?></div>
  <p class="adm-note">Banner hiện toàn chiều rộng đầu trang chủ theo thứ tự bên dưới. Ảnh nên rộng <b>1920 × 1000 px</b>, chủ thể ở giữa hoặc bên phải, để trống khoảng 35% phía dưới vì chữ tiêu đề nằm ở đó. Ảnh dưới 500 KB để trang tải nhanh.</p>
  <?php if (!array_filter($rows, fn($r) => $r['live'])): ?><div class="adm-alert"><div><b>Chưa có banner nào đang hiển thị.</b> Trang chủ sẽ không có phần banner cho đến khi bạn bật hoặc thêm banner.</div></div><?php endif; ?>
  <?php if ($rows): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th class="num">#</th><th>Ảnh</th><th>Tiêu đề</th><th>Liên kết</th><th>Thời gian hiển thị</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $b): $id = (int) $b['id']; ?>
      <tr class="<?= (int) $b['is_active'] ? '' : 'is-off' ?>">
        <td class="num"><?= $i + 1 ?></td>
        <td><span class="adm-thumb adm-thumb-wide"><img src="<?= e(upload_url($b['image'])) ?>" alt="" loading="lazy" width="120" height="60"></span></td>
        <td><b><?= e($b['title']) ?></b><?= $b['subtitle'] ? '<br><small class="text-muted">' . e(str_limit((string) $b['subtitle'], 80)) . '</small>' : '' ?></td>
        <td><?= $b['link_url'] ? '<small>' . e($b['link_url']) . '</small><br><small class="text-muted">Nút: ' . e($b['button_text'] ?: 'Xem ngay') . '</small>' : '<span class="text-muted">Không có nút</span>' ?></td>
        <td><small><?= $b['starts_at'] ? 'Từ ' . e(format_datetime($b['starts_at'])) : 'Ngay lập tức' ?><br><?= $b['ends_at'] ? 'Đến ' . e(format_datetime($b['ends_at'])) : 'Không giới hạn' ?></small></td>
        <td><?php if ($b['live']): ?><span class="sz-badge is-ok">Đang hiện</span><?php elseif (!(int) $b['is_active']): ?><span class="sz-badge">Đã tắt</span><?php else: ?><span class="sz-badge is-warn">Ngoài thời gian</span><?php endif; ?></td>
        <td class="num adm-actions">
          <a class="adm-link" href="<?= e(url('/admin/banners/' . $id . '/edit')) ?>">Sửa</a>
          <form method="post" action="<?= e(url('/admin/banners/' . $id . '/move')) ?>" class="adm-inline"><?= csrf_field() ?><input type="hidden" name="dir" value="up"><button class="adm-linkbtn" type="submit" aria-label="Đưa lên trước" title="Đưa lên trước"<?= $i === 0 ? ' disabled' : '' ?>>↑</button></form>
          <form method="post" action="<?= e(url('/admin/banners/' . $id . '/move')) ?>" class="adm-inline"><?= csrf_field() ?><input type="hidden" name="dir" value="down"><button class="adm-linkbtn" type="submit" aria-label="Đưa ra sau" title="Đưa ra sau"<?= $i === count($rows) - 1 ? ' disabled' : '' ?>>↓</button></form>
          <form method="post" action="<?= e(url('/admin/banners/' . $id . '/toggle')) ?>" class="adm-inline" data-loading><?= csrf_field() ?><button class="adm-linkbtn" type="submit"><?= (int) $b['is_active'] ? 'Tắt' : 'Bật' ?></button></form>
          <form method="post" action="<?= e(url('/admin/banners/' . $id . '/delete')) ?>" class="adm-inline" data-confirm="Xóa banner &quot;<?= e($b['title']) ?>&quot;? Ảnh banner cũng bị xóa." data-confirm-title="Xóa banner"><?= csrf_field() ?><button class="adm-linkbtn is-danger" type="submit">Xóa</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?><p class="empty">Chưa có banner nào.</p><?php endif; ?>
</section>
