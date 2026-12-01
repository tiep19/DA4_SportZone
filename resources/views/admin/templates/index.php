<section class="adm-card">
  <p class="text-muted">Mỗi mẫu nên có một ảnh áo trắng chụp phẳng, nền sáng, cùng kích thước. Ảnh này hiện cho khách khi chọn mẫu.</p>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th>Ảnh</th><th>Mẫu</th><th class="num">Giá</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
    <tbody>
    <?php foreach ($items as $t): ?>
      <tr>
        <td><?php if ($t['preview_image']): ?><img class="adm-thumb" src="<?= e(upload_url($t['preview_image'])) ?>" alt="" width="72" height="72" loading="lazy"><?php else: ?><span class="text-muted">Chưa có ảnh</span><?php endif; ?></td>
        <td><strong><?= e($t['name']) ?></strong><br><small class="text-muted"><?= e((string) $t['description']) ?></small></td>
        <td class="num"><?= e(money($t['base_price'])) ?></td>
        <td><?= (int) $t['is_active'] === 1 ? 'Đang bán' : 'Đã ẩn' ?></td>
        <td><a class="adm-link" href="<?= e(url('/admin/jersey-templates/' . (int) $t['id'] . '/edit')) ?>">Sửa</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
