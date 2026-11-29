<?php [$price, $old, $pct] = price_info($p); $out = (int) $p['stock'] <= 0; $linked = feature('product_detail'); ?>
<<?= $linked ? 'a href="' . e(url('/products/' . $p['slug'])) . '"' : 'div' ?> class="sz-card">
  <div class="frame media skeleton">
    <img src="<?= e(upload_url($p['image'])) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="400" height="400">
    <?php if ($pct > 0): ?><span class="badge-sale">-<?= $pct ?>%</span><?php endif; ?>
    <?php if ($out): ?><span class="sold-out">Hết hàng</span><?php endif; ?>
  </div>
  <div class="brand"><?= e($p['brand_name'] ?? '') ?></div>
  <div class="name"><?= e($p['name']) ?></div>
  <div class="sz-price<?= $old ? ' is-sale' : '' ?>"><strong><?= e(money($price)) ?></strong><?php if ($old): ?><s><?= e(money($old)) ?></s><?php endif; ?></div>
  <?php if ((int) $p['rating_count'] > 0): ?><div class="sz-rate"><?= stars((float) $p['rating_avg']) ?><span>(<?= (int) $p['rating_count'] ?>)</span></div><?php endif; ?>
</<?= $linked ? 'a' : 'div' ?>>
