<?php
use App\Services\CatalogAdminService as C;
$hasImg = (bool) $cfg['image'];
$icon = static fn(string $path, string $alt = ''): string => '<span class="adm-thumb"><img src="' . e(upload_url($path)) . '" alt="' . e($alt) . '" loading="lazy" width="44" height="44"></span>';
?>
<nav class="adm-tabs" aria-label="Loại dữ liệu">
  <?php foreach ($tabs as $k => $t): ?><a href="<?= e(url('/admin/catalog/' . $k)) ?>" class="<?= $k === $type ? 'on' : '' ?>"><?= e($t['label']) ?><em><?= (int) $t['count'] ?></em></a><?php endforeach; ?>
</nav>

<section class="adm-card">
  <div class="adm-cardhead">
    <h2><?= e($cfg['label']) ?></h2>
    <a class="sz-btn sz-btn-primary is-sm" href="<?= e(url('/admin/catalog/' . $type . '/create')) ?>">+ Thêm <?= e($cfg['one']) ?></a>
  </div>
  <?php if ($type === 'categories'): ?><p class="adm-note">Tối đa 2 cấp. Danh mục bị ẩn sẽ không còn xuất hiện trong bộ lọc ở trang sản phẩm của khách (sản phẩm bên trong vẫn bán bình thường).</p>
  <?php elseif ($type === 'colors'): ?><p class="adm-note">Màu dùng cho biến thể và ảnh sản phẩm. Mã màu (viết hoa) dùng để sinh SKU và liên kết lọc nên không đổi được sau khi tạo.</p>
  <?php elseif ($type === 'sizes'): ?><p class="adm-note">Mã size dùng để sinh SKU nên không đổi được sau khi tạo. Thứ tự quyết định cách sắp xếp trong ô chọn size của khách.</p><?php endif; ?>

  <?php if ($rows): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr>
      <?php if ($type === 'colors'): ?><th>Màu</th><th>Mã</th><th>Tên</th><th>Mã hex</th><th class="num">Đang dùng</th>
      <?php elseif ($type === 'sizes'): ?><th>Mã</th><th>Tên hiển thị</th><th>Loại</th><th class="num">Thứ tự</th><th class="num">Đang dùng</th>
      <?php else: ?><?php if ($hasImg): ?><th></th><?php endif; ?><th><?= e($cfg['label']) ?></th><th>Đường dẫn</th>
        <?php if ($type === 'categories'): ?><th class="num">Sản phẩm</th><?php elseif ($type === 'brands'): ?><th>Nổi bật</th><th class="num">Sản phẩm</th><?php else: ?><th class="num">Thứ tự</th><th class="num">Sản phẩm</th><?php endif; ?><th>Trạng thái</th>
      <?php endif; ?>
      <th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row):
      $id = (int) $row['id'];
      $inUse = (int) ($row['product_count'] ?? $row['used_count'] ?? 0) > 0 || (int) ($row['child_count'] ?? 0) > 0; ?>
      <tr>
        <?php if ($type === 'colors'): ?>
          <td><i class="adm-sw" style="--c:<?= e($row['hex_code']) ?>"></i></td><td><b><?= e($row['code']) ?></b></td><td><?= e($row['name']) ?></td><td><?= e($row['hex_code']) ?></td><td class="num"><?= (int) $row['used_count'] ?></td>
        <?php elseif ($type === 'sizes'): ?>
          <td><b><?= e($row['code']) ?></b></td><td><?= e($row['name']) ?></td><td><?= e(C::SIZE_TYPES[$row['size_type']] ?? $row['size_type']) ?></td><td class="num"><?= (int) $row['sort_order'] ?></td><td class="num"><?= (int) $row['used_count'] ?></td>
        <?php else: ?>
          <?php if ($hasImg): ?><td><?= $icon((string) ($row[$cfg['image']] ?? ''), (string) $row['name']) ?></td><?php endif; ?>
          <td><?= $type === 'categories' && (int) $row['depth'] === 1 ? '<span class="adm-indent">└</span>' : '' ?><b><?= e($row['name']) ?></b><?= $type === 'brands' && $row['description'] ? '<br><small class="text-muted">' . e(str_limit((string) $row['description'], 70)) . '</small>' : '' ?></td>
          <td><small class="text-muted"><?= e($row['slug']) ?></small></td>
          <?php if ($type === 'categories'): ?><td class="num"><?= (int) $row['product_count'] ?></td>
          <?php elseif ($type === 'brands'): ?><td><?= (int) $row['is_featured'] ? '<span class="sz-badge is-ok">Nổi bật</span>' : '<span class="text-muted">—</span>' ?></td><td class="num"><?= (int) $row['product_count'] ?></td>
          <?php else: ?><td class="num"><?= (int) $row['sort_order'] ?></td><td class="num"><?= (int) $row['product_count'] ?></td><?php endif; ?>
          <td><?= (int) $row['is_active'] ? '<span class="sz-badge is-ok">Hiện</span>' : '<span class="sz-badge is-warn">Đang ẩn</span>' ?></td>
        <?php endif; ?>
        <td class="num adm-actions">
          <a class="adm-link" href="<?= e(url('/admin/catalog/' . $type . '/' . $id . '/edit')) ?>">Sửa</a>
          <?php if ($cfg['active']): ?>
          <form method="post" action="<?= e(url('/admin/catalog/' . $type . '/' . $id . '/toggle')) ?>" class="adm-inline" data-loading><?= csrf_field() ?><button class="adm-linkbtn" type="submit"><?= (int) $row['is_active'] ? 'Ẩn' : 'Hiện' ?></button></form>
          <?php endif; ?>
          <?php if (!$inUse): ?>
          <form method="post" action="<?= e(url('/admin/catalog/' . $type . '/' . $id . '/delete')) ?>" class="adm-inline" data-confirm="Xóa <?= e($cfg['one']) ?> &quot;<?= e($row['name']) ?>&quot;? Thao tác này không hoàn tác được." data-confirm-title="Xóa <?= e($cfg['one']) ?>"><?= csrf_field() ?><button class="adm-linkbtn is-danger" type="submit">Xóa</button></form>
          <?php else: ?><span class="text-muted" title="Đang được sử dụng nên không thể xóa<?= $cfg['active'] ? ', hãy ẩn' : '' ?>">Đang dùng</span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="adm-count"><?= count($rows) ?> <?= e($cfg['one']) ?></p>
  <?php else: ?><p class="empty">Chưa có <?= e($cfg['one']) ?> nào. Bấm "Thêm <?= e($cfg['one']) ?>" để tạo.</p><?php endif; ?>
</section>
