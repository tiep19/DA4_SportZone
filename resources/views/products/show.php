<?php
/** Trang chi tiết sản phẩm – gallery bên trái, thông tin + chọn biến thể bên phải (kiểu Nike). Logic chọn màu/size nằm ở app.js (module "pd"). */
[$price, $old, $pct] = price_info($p);
$cartOn   = feature('cart');
$arrow    = '<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg>';
$colorIdByCode = array_column($colors, 'id', 'code');
$startColor = $colorIdByCode[$defaultColor] ?? null;
$startImages = array_values(array_filter($images, fn($i) => $startColor === null || $i['color'] === $startColor || $i['color'] === null)) ?: $images;
$inStock = $totalStock > 0;
$rc = (int) $p['rating_count']; $ra = (float) $p['rating_avg'];
$lines = fn(?string $t): array => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $t) ?: [])));
?>
<div class="pd-page">
<div class="sz-wrap-wide">
  <nav class="crumbs" aria-label="Đường dẫn">
    <a href="<?= e(url('/')) ?>">Trang chủ</a><span aria-hidden="true">/</span>
    <a href="<?= e(url('/products')) ?>">Sản phẩm</a><span aria-hidden="true">/</span>
    <?php if ($p['parent_category']): ?><a href="<?= e(url('/products?category=' . $p['parent_category']['slug'])) ?>"><?= e($p['parent_category']['name']) ?></a><span aria-hidden="true">/</span><?php endif; ?>
    <?php if ($p['category_slug']): ?><a href="<?= e(url('/products?category=' . $p['category_slug'])) ?>"><?= e($p['category_name']) ?></a><span aria-hidden="true">/</span><?php endif; ?>
    <span aria-current="page"><?= e(str_limit($p['name'], 48)) ?></span>
  </nav>

  <div class="pd-grid">
    <!-- GALLERY: ảnh đổi theo màu đang chọn (app.js dựng lại danh sách từ data-images) -->
    <div class="pd-gallery" id="pdGallery" data-images="<?= e(json_encode($images, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
      <ul class="pd-thumbs" id="pdThumbs" aria-label="Ảnh sản phẩm">
        <?php foreach ($startImages as $n => $im): ?>
        <li><button type="button" class="<?= $n === 0 ? 'is-on' : '' ?>" data-i="<?= $n ?>" aria-label="Xem ảnh <?= $n + 1 ?>"><img src="<?= e($im['src']) ?>" alt="" loading="lazy" width="72" height="72"></button></li>
        <?php endforeach; ?>
      </ul>
      <div class="pd-main frame">
        <button type="button" class="pd-zoom" id="pdZoom" aria-label="Phóng to ảnh"><img id="pdMainImg" src="<?= e($startImages[0]['src'] ?? upload_url(null)) ?>" alt="<?= e($startImages[0]['alt'] ?? $p['name']) ?>" width="900" height="900" fetchpriority="high"></button>
        <?php if ($pct > 0): ?><span class="badge-sale">-<?= $pct ?>%</span><?php endif; ?>
        <button type="button" class="pd-arrow prev" id="pdPrev" aria-label="Ảnh trước"><svg class="i" aria-hidden="true"><use href="#i-arrow-left"/></svg></button>
        <button type="button" class="pd-arrow next" id="pdNext" aria-label="Ảnh sau"><svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></button>
      </div>
    </div>

    <!-- THÔNG TIN + MUA -->
    <div class="pd-info" id="pdInfo" data-variants="<?= e(json_encode($variants, JSON_UNESCAPED_UNICODE)) ?>" data-start-color="<?= e($defaultColor) ?>" data-cart="<?= $cartOn ? '1' : '0' ?>">
      <p class="pd-kicker"><?php if ($p['brand_slug']): ?><a href="<?= e(url('/products?brand[]=' . $p['brand_slug'])) ?>"><?= e($p['brand_name']) ?></a><?php endif; ?><?php if ($p['sport_slug']): ?><span aria-hidden="true">·</span><a href="<?= e(url('/products?sport=' . $p['sport_slug'])) ?>"><?= e($p['sport_name']) ?></a><?php endif; ?></p>
      <h1><?= e($p['name']) ?></h1>
      <div class="pd-meta">
        <?php if ($rc > 0): ?><a href="#pdReviews" class="pd-rate" data-open="#pdReviews"><?= stars($ra) ?><span><?= number_format($ra, 1) ?> (<?= $rc ?> đánh giá)</span></a><?php endif; ?>
        <span class="pd-code">Mã: <?= e($p['code']) ?></span>
      </div>

      <div class="sz-price pd-price<?= $old ? ' is-sale' : '' ?>" id="pdPrice" aria-live="polite">
        <strong><?= e(money($price)) ?></strong><s <?= $old ? '' : 'hidden' ?>><?= $old ? e(money($old)) : '' ?></s><span class="pct" <?= $pct ? '' : 'hidden' ?>><?= $pct ? '-' . $pct . '%' : '' ?></span>
      </div>
      <?php if ($p['short_description']): ?><p class="pd-short"><?= e($p['short_description']) ?></p><?php endif; ?>

      <?php if ($variants): ?>
      <form method="post" action="<?= e(url('/products/' . $p['slug'] . '/wishlist')) ?>" class="pd-wish" novalidate>
        <?= csrf_field() ?>
        <?php if (auth()->check()): ?>
        <button class="sz-btn" type="submit" aria-pressed="<?= $wished ? 'true' : 'false' ?>"><?= $wished ? '♥ Đã yêu thích (bỏ)' : '♡ Yêu thích' ?></button>
        <?php else: ?>
        <a class="sz-btn" href="<?= e(url('/login')) ?>">♡ Đăng nhập để yêu thích</a>
        <?php endif; ?>
      </form>
      <form method="post" action="<?= e(url('/cart/add')) ?>" id="pdForm" class="pd-form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="variant_id" id="pdVariant" value="">
        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">

        <fieldset class="pd-opt">
          <legend>Màu sắc: <b id="pdColorName"></b></legend>
          <div class="pd-colors" role="radiogroup" aria-label="Chọn màu">
            <?php foreach ($colors as $c): ?>
            <button type="button" class="pd-color" role="radio" aria-checked="false" data-color="<?= e($c['code']) ?>" data-cid="<?= (int) $c['id'] ?>" data-name="<?= e($c['name']) ?>" title="<?= e($c['name']) ?>"><i style="--c:<?= e($c['hex']) ?>"></i><span class="sr-only"><?= e($c['name']) ?></span></button>
            <?php endforeach; ?>
          </div>
        </fieldset>

        <fieldset class="pd-opt">
          <legend>Kích cỡ <?php if ($p['size_guide']): ?><button type="button" class="pd-guide-btn" id="pdGuideBtn">Bảng size</button><?php endif; ?></legend>
          <div class="pd-sizes" role="radiogroup" aria-label="Chọn size">
            <?php foreach ($sizes as $s): ?><button type="button" class="pd-size" role="radio" aria-checked="false" data-size="<?= e($s['code']) ?>"><?= e($s['name']) ?></button><?php endforeach; ?>
          </div>
          <p class="pd-warn" id="pdWarn" role="alert" hidden>Vui lòng chọn kích cỡ.</p>
        </fieldset>

        <p class="pd-stock" id="pdStock" aria-live="polite"></p>

        <div class="pd-buy">
          <div class="pd-qty" role="group" aria-label="Số lượng">
            <button type="button" id="pdMinus" aria-label="Giảm">–</button>
            <input type="text" inputmode="numeric" name="quantity" id="pdQty" value="1" aria-label="Số lượng" maxlength="2">
            <button type="button" id="pdPlus" aria-label="Tăng">+</button>
          </div>
          <button type="submit" class="sz-btn sz-btn-dark pd-add" id="pdAdd" <?= ($cartOn && $inStock) ? '' : 'disabled' ?>><?= $inStock ? 'Thêm vào giỏ' : 'Hết hàng' ?></button>
        </div>
        <?php if (!$cartOn): ?><p class="pd-note">Chức năng giỏ hàng sẽ mở trong bản cập nhật tới. Bạn vẫn có thể xem đầy đủ màu, size và tồn kho.</p><?php endif; ?>
      </form>
      <?php else: ?>
      <p class="pd-note">Sản phẩm hiện chưa có biến thể để bán.</p>
      <?php endif; ?>

      <!-- Accordion nội dung -->
      <div class="pd-acc">
        <details open><summary>Mô tả sản phẩm</summary><div class="body"><?php foreach ($lines((string) $p['description']) as $ln): ?><p><?= e($ln) ?></p><?php endforeach; ?></div></details>
        <?php if ($p['specs']): ?>
        <details><summary>Thông số</summary><div class="body"><dl class="pd-specs"><?php foreach ($p['specs'] as $sp): ?><div><dt><?= e($sp['spec_key']) ?></dt><dd><?= e($sp['spec_value']) ?></dd></div><?php endforeach; ?></dl></div></details>
        <?php endif; ?>
        <?php if ($lines($p['warranty_policy'])): ?>
        <details><summary>Bảo hành và đổi trả</summary><div class="body"><ul><?php foreach ($lines($p['warranty_policy']) as $ln): ?><li><?= e($ln) ?></li><?php endforeach; ?></ul></div></details>
        <?php endif; ?>
        <details id="pdReviews"><summary>Đánh giá (<?= $rc ?>)</summary>
          <div class="body">
            <?php if ($reviewState['can']): ?>
            <form class="pd-reviewform" method="post" action="<?= e(url('/products/' . $p['slug'] . '/reviews')) ?>" novalidate data-loading>
              <?= csrf_field() ?>
              <h3>Viết đánh giá của bạn</h3>
              <div class="sz-field"><label for="rv-rating">Số sao</label>
                <select class="sz-input" id="rv-rating" name="rating" required><option value="">Chọn số sao</option><?php for ($s = 5; $s >= 1; $s--): ?><option value="<?= $s ?>"><?= $s ?> sao</option><?php endfor; ?></select></div>
              <div class="sz-field"><label for="rv-title">Tiêu đề (không bắt buộc)</label><input class="sz-input" id="rv-title" name="title" maxlength="150"></div>
              <div class="sz-field"><label for="rv-content">Nội dung</label><textarea class="sz-input" id="rv-content" name="content" rows="4" maxlength="2000" required></textarea></div>
              <button class="sz-btn sz-btn-dark" type="submit">Gửi đánh giá</button>
            </form>
            <?php elseif ($reviewState['mine']): ?>
            <p class="text-muted">Bạn đã đánh giá sản phẩm này (<?= ['pending' => 'đang chờ duyệt', 'approved' => 'đang hiển thị', 'rejected' => 'đã bị ẩn'][$reviewState['mine']['status']] ?? '' ?>).</p>
            <?php elseif (!auth()->check()): ?>
            <p class="text-muted"><a href="<?= e(url('/login')) ?>">Đăng nhập</a> để đánh giá sau khi đã nhận sản phẩm.</p>
            <?php endif; ?>
            <?php if ($rc > 0): $max = max($p['rating_dist']) ?: 1; ?>
            <div class="pd-rsum">
              <div class="avg"><strong><?= number_format($ra, 1) ?></strong><?= stars($ra) ?><small><?= $rc ?> đánh giá</small></div>
              <ul class="dist"><?php for ($s = 5; $s >= 1; $s--): ?><li><span><?= $s ?> sao</span><i><b style="width:<?= round($p['rating_dist'][$s] / $max * 100) ?>%"></b></i><em><?= (int) $p['rating_dist'][$s] ?></em></li><?php endfor; ?></ul>
            </div>
            <?php foreach ($p['reviews'] as $rv): ?>
            <article class="pd-review">
              <div class="top"><?= stars((float) $rv['rating']) ?><time datetime="<?= e(substr((string) $rv['created_at'], 0, 10)) ?>"><?= e(format_datetime($rv['created_at'], 'd/m/Y')) ?></time></div>
              <?php if ($rv['title']): ?><h3><?= e($rv['title']) ?></h3><?php endif; ?>
              <?php if ($rv['content']): ?><p><?= e($rv['content']) ?></p><?php endif; ?>
              <p class="by"><?= e($rv['full_name']) ?> · Đã mua hàng</p>
              <?php if ($rv['admin_reply']): ?><div class="reply"><b>SPORTZONE phản hồi</b><p><?= e($rv['admin_reply']) ?></p></div><?php endif; ?>
            </article>
            <?php endforeach; ?>
            <?php else: ?><p class="text-muted mb-0">Chưa có đánh giá nào. Chỉ khách đã mua sản phẩm mới có thể đánh giá.</p><?php endif; ?>
          </div>
        </details>
      </div>
    </div>
  </div>
</div>

<?php if ($cartOn): \App\Core\View::push('scripts'); ?><script src="<?= e(asset('js/cart.js')) ?>"></script><?php \App\Core\View::end(); endif; ?>

<?php if ($related): ?>
<section class="sz-block sz-rail" aria-labelledby="h-related">
  <div class="sz-wrap-wide">
    <div class="rail-head">
      <h2 class="sz-title-sm" id="h-related">Có thể bạn cũng thích</h2>
      <div class="rail-ctrl">
        <button type="button" class="rail-btn" data-rail="prev" data-target="#rail-related" aria-label="Cuộn sang trái"><svg class="i" aria-hidden="true"><use href="#i-arrow-left"/></svg></button>
        <button type="button" class="rail-btn" data-rail="next" data-target="#rail-related" aria-label="Cuộn sang phải"><svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></button>
      </div>
    </div>
    <div class="rail-track" id="rail-related" tabindex="0" role="region" aria-label="Sản phẩm liên quan">
      <?php foreach ($related as $rp): ?><div class="rail-item"><?= partial('partials/product-card', ['p' => $rp]) ?></div><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($p['size_guide']): $g = $p['size_guide']; ?>
<dialog class="pd-dialog" id="pdGuide" aria-labelledby="pdGuideTitle">
  <div class="head"><h2 id="pdGuideTitle"><?= e($g['name']) ?></h2><button type="button" class="x" data-close aria-label="Đóng"><svg class="i" aria-hidden="true"><use href="#i-close"/></svg></button></div>
  <div class="tbl"><table>
    <thead><tr><?php foreach ($g['columns'] as $col): ?><th scope="col"><?= e($col) ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach ($g['rows'] as $row): ?><tr><?php foreach ($row as $k => $cell): ?><<?= $k === 0 ? 'th scope="row"' : 'td' ?>><?= e($cell) ?></<?= $k === 0 ? 'th' : 'td' ?>><?php endforeach; ?></tr><?php endforeach; ?></tbody>
  </table></div>
  <?php if ($g['note']): ?><p class="note"><?= e($g['note']) ?></p><?php endif; ?>
</dialog>
<?php endif; ?>

<dialog class="pd-dialog pd-lightbox" id="pdLight" aria-label="Xem ảnh lớn">
  <button type="button" class="x" data-close aria-label="Đóng"><svg class="i" aria-hidden="true"><use href="#i-close"/></svg></button>
  <img id="pdLightImg" src="" alt="">
</dialog>

<script type="application/ld+json" nonce="<?= e(csp_nonce()) ?>"><?= json_encode(array_filter([
    '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'sku' => $p['code'],
    'image' => array_column($images, 'src') ?: null, 'description' => $p['short_description'] ?: null,
    'brand' => $p['brand_name'] ? ['@type' => 'Brand', 'name' => $p['brand_name']] : null,
    'aggregateRating' => $rc > 0 ? ['@type' => 'AggregateRating', 'ratingValue' => number_format($ra, 1, '.', ''), 'reviewCount' => $rc] : null,
    'offers' => ['@type' => 'Offer', 'priceCurrency' => 'VND', 'price' => (int) $price, 'availability' => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock', 'url' => url('/products/' . $p['slug'])],
]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</div>
