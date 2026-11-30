<?php
use App\Services\ProductAdminService as S;
$pid = (int) $p['id'];
$tabLink = static fn(string $t): string => url('/admin/products/' . $pid . '?tab=' . $t);
$activeVariants = count(array_filter($variants, static fn($v) => (int) $v['is_active'] === 1));
$statusBadge = ['active' => ['Đang bán', 'is-ok'], 'draft' => ['Nháp', ''], 'hidden' => ['Đang ẩn', 'is-warn']];
$missing = [];
if ($activeVariants === 0) { $missing[] = 'ít nhất 1 biến thể đang bật'; }
if (!$images) { $missing[] = 'ít nhất 1 ảnh sản phẩm'; }
?>
<p class="adm-back"><a class="adm-link" href="<?= e(url('/admin/products' . ($trashed ? '?status=trash' : ''))) ?>">‹ Danh sách sản phẩm</a></p>
<div class="adm-head">
  <div><h2 class="adm-h"><?= e($p['name']) ?></h2><p class="text-muted mb-0"><?= e($p['code']) ?> · <?= e($p['category_name'] ?? 'Chưa phân loại') ?><?= $p['brand_name'] ? ' · ' . e($p['brand_name']) : '' ?> · tạo <?= e(format_datetime($p['created_at'], 'd/m/Y')) ?></p></div>
  <div class="badges">
    <?php if ($trashed): ?><span class="sz-badge is-bad">Trong thùng rác</span>
    <?php else: ?><span class="sz-badge <?= e($statusBadge[$p['status']][1] ?? '') ?>"><?= e($statusBadge[$p['status']][0] ?? $p['status']) ?></span><?php endif; ?>
    <?php if ((int) $p['is_featured']): ?><span class="sz-badge is-ok">Nổi bật</span><?php endif; ?>
    <?php if ($p['status'] === 'active' && !$trashed): ?><a class="sz-btn sz-btn-ghost is-sm" href="<?= e(url('/products/' . $p['slug'])) ?>" target="_blank" rel="noopener">Xem trên website</a><?php endif; ?>
  </div>
</div>

<?php if ($trashed): ?>
<div class="adm-alert is-bad"><div><b>Sản phẩm đang ở thùng rác</b> nên không hiện trên website và không thể chỉnh sửa. Đơn hàng cũ vẫn giữ nguyên thông tin.</div>
  <?php if (can('products.manage')): ?><form method="post" action="<?= e(url('/admin/products/' . $pid . '/restore')) ?>" data-loading><?= csrf_field() ?><button class="sz-btn sz-btn-dark is-sm" type="submit">Khôi phục (về Nháp)</button></form><?php endif; ?></div>
<?php elseif ($p['status'] !== 'active' && $missing): ?>
<div class="adm-alert"><div><b>Chưa thể đăng bán.</b> Sản phẩm còn thiếu: <?= e(implode(' và ', $missing)) ?>.</div></div>
<?php endif; ?>

<nav class="adm-tabs" aria-label="Phần của sản phẩm">
  <a href="<?= e($tabLink('info')) ?>" class="<?= $tab === 'info' ? 'on' : '' ?>">Thông tin chung</a>
  <a href="<?= e($tabLink('variants')) ?>" class="<?= $tab === 'variants' ? 'on' : '' ?>">Biến thể<em><?= count($variants) ?></em></a>
  <a href="<?= e($tabLink('images')) ?>" class="<?= $tab === 'images' ? 'on' : '' ?>">Hình ảnh<em><?= count($images) ?></em></a>
  <a href="<?= e($tabLink('specs')) ?>" class="<?= $tab === 'specs' ? 'on' : '' ?>">Thông số<em><?= count($specs) ?></em></a>
</nav>

<?php if ($tab === 'info'): ?>
  <?= partial('admin/products/_form', ['p' => $p, 'editing' => true, 'canEdit' => $canEdit, 'opts' => $opts]) ?>
  <?php if ($canEdit): ?>
  <section class="adm-card adm-danger-zone"><h2>Thao tác khác</h2>
    <div class="adm-zone-row">
      <form method="post" action="<?= e(url('/admin/products/' . $pid . '/feature')) ?>" data-loading><?= csrf_field() ?>
        <button class="sz-btn sz-btn-ghost is-sm" type="submit"><?= (int) $p['is_featured'] ? 'Bỏ nổi bật' : 'Đặt nổi bật ở trang chủ' ?></button></form>
      <form method="post" action="<?= e(url('/admin/products/' . $pid . '/delete')) ?>" data-confirm="Chuyển &quot;<?= e($p['name']) ?>&quot; vào thùng rác? Sản phẩm sẽ biến mất khỏi website, đơn hàng cũ không bị ảnh hưởng và bạn có thể khôi phục sau." data-confirm-title="Chuyển vào thùng rác"><?= csrf_field() ?>
        <button class="sz-btn sz-btn-ghost is-sm adm-danger" type="submit">Chuyển vào thùng rác</button></form>
    </div>
  </section>
  <?php endif; ?>
<?php elseif ($tab === 'variants'): ?>
  <?= partial('admin/products/_variants', ['p' => $p, 'variants' => $variants, 'opts' => $opts, 'canVariants' => $canVariants, 'canInventory' => $canInventory]) ?>
<?php elseif ($tab === 'images'): ?>
  <?= partial('admin/products/_images', ['p' => $p, 'images' => $images, 'opts' => $opts, 'variants' => $variants, 'canEdit' => $canEdit]) ?>
<?php else: ?>
  <?= partial('admin/products/_specs', ['p' => $p, 'specs' => $specs, 'canEdit' => $canEdit]) ?>
<?php endif; ?>
