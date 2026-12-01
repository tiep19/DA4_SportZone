<?php [$price, $old, $pct] = price_info($p); $out = (int) $p['stock'] <= 0; $linked = feature('product_detail'); $wished = in_array((int) $p['id'], \App\Services\WishlistService::wishedIds(), true); ?>
<div class="sz-card-wrap">
<?= $linked ? '<a href="' . e(url('/products/' . $p['slug'])) . '" class="sz-card">' : '<div class="sz-card">' ?>
  <div class="frame media skeleton">
    <img src="<?= e(upload_url($p['image'])) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="400" height="400">
    <?php if ($pct > 0): ?><span class="badge-sale">-<?= $pct ?>%</span><?php endif; ?>
    <?php if ($out): ?><span class="sold-out">Hết hàng</span><?php endif; ?>
  </div>
  <div class="brand"><?= e($p['brand_name'] ?? '') ?></div>
  <div class="name"><?= e($p['name']) ?></div>
  <div class="sz-price<?= $old ? ' is-sale' : '' ?>"><strong><?= e(money($price)) ?></strong><?php if ($old): ?><s><?= e(money($old)) ?></s><?php endif; ?></div>
  <?php if ((int) $p['rating_count'] > 0): ?><div class="sz-rate"><?= stars((float) $p['rating_avg']) ?><span>(<?= (int) $p['rating_count'] ?>)</span></div><?php endif; ?>
<?= $linked ? '</a>' : '</div>' ?>
  <?php if (auth()->check()): ?>
  <form class="sz-wish<?= $wished ? ' is-on' : '' ?>" method="post" action="<?= e(url('/products/' . $p['slug'] . '/wishlist')) ?>" aria-label="<?= $wished ? 'Bỏ khỏi yêu thích' : 'Thêm vào yêu thích' ?>">
    <?= csrf_field() ?>
    <button type="submit" aria-pressed="<?= $wished ? 'true' : 'false' ?>" title="<?= $wished ? 'Bỏ khỏi yêu thích' : 'Thêm vào yêu thích' ?>"><?= $wished ? '♥' : '♡' ?></button>
  </form>
  <?php else: ?>
  <a class="sz-wish" href="<?= e(url('/login')) ?>" title="Đăng nhập để yêu thích" aria-label="Đăng nhập để yêu thích">♡</a>
  <?php endif; ?>
</div>
