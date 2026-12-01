<div class="sz-page"><div class="sz-wrap">
  <p class="eyebrow"><b>Tài khoản</b></p>
  <h1>Sản phẩm yêu thích</h1>
  <?php if ($items): ?>
  <p class="text-muted"><?= count($items) ?> sản phẩm đã lưu</p>
  <div class="wish-grid">
    <?php foreach ($items as $it): $price = $it['sale_price'] ?? $it['base_price']; $href = url('/products/' . $it['slug']); ?>
    <article class="wish-card">
      <a class="wish-img" href="<?= e($href) ?>" aria-label="Xem <?= e($it['name']) ?>">
        <?php if ($it['image']): ?><img src="<?= e(upload_url($it['image'])) ?>" alt="<?= e($it['name']) ?>" loading="lazy"><?php endif; ?>
      </a>
      <div class="wish-body">
        <a class="wish-name" href="<?= e($href) ?>"><?= e($it['name']) ?></a>
        <div class="wish-price">
          <strong><?= e(money($price)) ?></strong>
          <?php if ($it['sale_price']): ?><s><?= e(money($it['base_price'])) ?></s><?php endif; ?>
        </div>
        <div class="wish-actions">
          <a class="sz-btn sz-btn-dark" href="<?= e($href) ?>">Xem sản phẩm</a>
          <form method="post" action="<?= e(url('/products/' . $it['slug'] . '/wishlist')) ?>" data-confirm="Xóa sản phẩm này khỏi danh sách yêu thích?">
            <?= csrf_field() ?>
            <button class="sz-btn wish-remove" type="submit" aria-label="Xóa <?= e($it['name']) ?> khỏi yêu thích">✕ Xóa</button>
          </form>
        </div>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="wish-empty">
    <p>Bạn chưa lưu sản phẩm nào.</p>
    <p class="text-muted">Nhấn ♡ trên thẻ sản phẩm để lưu lại và xem sau.</p>
    <a class="sz-btn sz-btn-dark" href="<?= e(url('/products')) ?>">Khám phá sản phẩm</a>
  </div>
  <?php endif; ?>
</div></div>
