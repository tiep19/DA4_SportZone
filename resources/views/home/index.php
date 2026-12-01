<?php
/* Trang chủ SPORTZONE – bố cục theo nhịp trang chủ Nike (hero tràn màn hình, ô ảnh lớn, hàng icon, dải cuộn ngang).
   Kích thước ảnh nên dùng cho từng khối: xem docs/IMAGE_SIZES.md (hoặc chú thích "ẢNH:" bên dưới). */
$pad   = fn(int $n): string => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
$arrow = '<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg>';
$catalog = feature('catalog');

/* Chia môn thể thao thành các hàng 2 → 3 → 2 → 3 … (hàng cuối còn 1 ô thì trải full chiều ngang) */
$rows = []; $pattern = [2, 3]; $k = 0; $list = array_values($sports);
while ($list) { $n = $pattern[$k % 2]; $rows[] = array_splice($list, 0, $n); $k++; }

/* Dải cuộn ngang: [id, tiêu đề, danh sách, link xem tất cả] */
$rails = [
  ['new',  'Hàng mới',      $new,  '/products'],
  ['sale', 'Đang giảm giá', $sale, '/products'],
];
?>

<?php if ($banners): $many = count($banners) > 1; ?>
<!-- 1. HERO TRÀN MÀN HÌNH. ẢNH: 1920×1000 (tỉ lệ ~2:1), chủ thể nằm giữa/phải, vùng giữa-dưới để trống cho chữ -->
<?php
// Banner tự chuyển sau N giây (cài đặt hero_interval_seconds); 0 = không tự chuyển. Chỉ bật khi có từ 2 banner trở lên.
$heroMs = max(0, (int) \App\Repositories\SettingRepository::get('hero_interval_seconds', '5')) * 1000;
$heroAuto = count($banners) > 1 ? $heroMs : 0;
?>
<section class="sz-hero sz-hero-full" aria-label="Chương trình nổi bật">
  <div id="heroCarousel" class="carousel slide carousel-fade" <?= $heroAuto > 0 ? 'data-bs-ride="carousel" data-bs-interval="' . $heroAuto . '"' : 'data-bs-interval="false"' ?> data-bs-touch="true">
    <div class="carousel-inner">
      <?php foreach ($banners as $i => $b): ?>
      <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
        <div class="hero-slide">
          <img class="hero-bg" src="<?= e(upload_url($b['image'])) ?>" alt="" <?= $i > 0 ? 'loading="lazy"' : '' ?>>
          <div class="hero-copy">
            <p class="hero-no"><b><?= $pad($i + 1) ?></b> / <?= $pad(count($banners)) ?></p>
            <?= $i === 0 ? '<h1>' : '<h2>' ?><?= e($b['title']) ?><?= $i === 0 ? '</h1>' : '</h2>' ?>
            <p class="hero-sub"><?= e($b['subtitle']) ?></p>
            <?php if ($b['link_url']): ?><a class="sz-btn sz-btn-light" href="<?= e(url($b['link_url'])) ?>"><?= e($b['button_text'] ?: 'Xem ngay') ?><?= $arrow ?></a><?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php if ($many): ?>
    <div class="sz-hero-ctrl">
      <div class="nums" role="group" aria-label="Chọn banner">
        <?php foreach ($banners as $i => $b): ?><button type="button" data-bs-target="#heroCarousel" data-bs-slide-to="<?= $i ?>" class="<?= $i === 0 ? 'active' : '' ?>" <?= $i === 0 ? 'aria-current="true"' : '' ?> aria-label="Banner <?= $i + 1 ?>"><?= $pad($i + 1) ?></button><?php endforeach; ?>
      </div>
      <div class="arrows">
        <button type="button" data-bs-target="#heroCarousel" data-bs-slide="prev" aria-label="Banner trước"><svg class="i" aria-hidden="true"><use href="#i-arrow-left"/></svg></button>
        <button type="button" data-bs-target="#heroCarousel" data-bs-slide="next" aria-label="Banner sau"><svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></button>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<!-- 2. DẢI THÔNG BÁO MỎNG -->
<div class="sz-strip">
  <p>Thiết kế áo đấu riêng cho đội bạn.
    <?php if (feature('custom_design')): ?><a href="<?= e(url('/custom-design')) ?>">Thiết kế ngay</a>
    <?php else: ?><span>Sắp ra mắt</span><?php endif; ?>
  </p>
</div>

<!-- 3. MUA THEO MÔN. ẢNH: 1200×1500 (4:5), chủ thể ở giữa, nửa dưới tối/để trống cho chữ -->
<?php if ($sports): ?>
<section class="sz-block" aria-labelledby="h-sports">
  <div class="sz-wrap-wide">
    <h2 class="sz-title-sm" id="h-sports">Mua theo môn</h2>
    <?php foreach ($rows as $r): $cnt = count($r); ?>
    <div class="sz-tiles t<?= $cnt ?>">
      <?php foreach ($r as $s):
        $inner = '<img src="' . e(upload_url($s['image'])) . '" alt="" loading="lazy">'
          . '<span class="cap"><strong>' . e($s['name']) . '</strong>'
          . '<small>' . (int) $s['product_count'] . ' sản phẩm</small>'
          . ($catalog ? '<span class="sz-btn sz-btn-light is-sm">Mua ngay</span>' : '') . '</span>'; ?>
        <?php if ($catalog): ?><a class="sz-tile" href="<?= e(url('/products?sport=' . $s['slug'])) ?>"><?= $inner ?></a>
        <?php else: ?><div class="sz-tile"><?= $inner ?></div><?php endif; ?>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- 4. SẢN PHẨM TIÊU BIỂU (kiểu "Shop our icons"). ẢNH SẢN PHẨM: nền trắng/trong suốt, 600×600 -->
<?php if ($featured): ?>
<section class="sz-block sz-icons" aria-labelledby="h-icons">
  <div class="sz-wrap-wide">
    <h2 class="sz-title-xl" id="h-icons">Sản phẩm tiêu biểu</h2>
    <ul class="sz-icon-grid">
      <?php foreach (array_slice($featured, 0, 8) as $p): $linked = feature('product_detail'); ?>
      <li>
        <<?= $linked ? 'a href="' . e(url('/products/' . $p['slug'])) . '"' : 'div' ?> class="sz-icon">
          <span class="pic"><img src="<?= e(upload_url($p['image'])) ?>" alt="" loading="lazy"></span>
          <span class="nm"><?= e(str_limit($p['name'], 34)) ?></span>
        </<?= $linked ? 'a' : 'div' ?>>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>
<?php endif; ?>

<!-- 5. HÀNG MỚI / GIẢM GIÁ: dải cuộn ngang có mũi tên -->
<?php foreach ($rails as [$rid, $rtitle, $ritems, $rlink]): if (!$ritems) continue; ?>
<section class="sz-block sz-rail" aria-labelledby="h-<?= $rid ?>">
  <div class="sz-wrap-wide">
    <div class="rail-head">
      <h2 class="sz-title-sm" id="h-<?= $rid ?>"><?= e($rtitle) ?></h2>
      <div class="rail-ctrl">
        <?php if ($catalog): ?><a class="sz-link" href="<?= e(url($rlink)) ?>">Xem tất cả</a><?php endif; ?>
        <button type="button" class="rail-btn" data-rail="prev" data-target="#rail-<?= $rid ?>" aria-label="Cuộn sang trái"><svg class="i" aria-hidden="true"><use href="#i-arrow-left"/></svg></button>
        <button type="button" class="rail-btn" data-rail="next" data-target="#rail-<?= $rid ?>" aria-label="Cuộn sang phải"><svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></button>
      </div>
    </div>
    <div class="rail-track" id="rail-<?= $rid ?>" tabindex="0" role="region" aria-label="<?= e($rtitle) ?>">
      <?php foreach (array_slice($ritems, 0, 8) as $p): ?><div class="rail-item"><?= partial('partials/product-card', ['p' => $p]) ?></div><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endforeach; ?>

<!-- 6. IN ÁO THEO YÊU CẦU. ẢNH: 1200×1400 (6:7), áo/mẫu chụp thật càng tốt. Đổi --jersey-fit thành cover khi dùng ảnh chụp -->
<section class="sz-block sz-print-full" aria-labelledby="h-print">
  <div class="print-head">
    <p class="eyebrow"><b>In áo</b> theo yêu cầu</p>
    <h2 id="h-print">Áo đấu mang tên đội của bạn</h2>
    <p class="lede">Chọn mẫu áo, màu sắc, kiểu cổ; thêm tên, số áo và logo. Xem trước rồi gửi yêu cầu để cửa hàng báo giá.</p>
    <?php if (feature('custom_design')): ?><a class="sz-btn sz-btn-light" href="<?= e(url('/custom-design')) ?>">Bắt đầu thiết kế<?= $arrow ?></a>
    <?php else: ?><span class="sz-btn sz-btn-light is-disabled" aria-disabled="true">Công cụ thiết kế sẽ mở trong bản cập nhật tới</span><?php endif; ?>
  </div>
  <div class="print-tiles">
    <?php foreach (array_slice($templates, 0, 2) as $t):
      $inner = '<img src="' . e(upload_url($t['preview_image'])) . '" alt="Mẫu áo ' . e($t['name']) . '" loading="lazy">'
        . '<span class="cap"><strong>' . e($t['name']) . '</strong></span>'; ?>
      <?php if (feature('custom_design')): ?><a class="print-tile" href="<?= e(url('/custom-design')) ?>"><?= $inner ?></a>
      <?php else: ?><div class="print-tile"><?= $inner ?></div><?php endif; ?>
    <?php endforeach; ?>
  </div>
  <ol class="print-steps">
    <li><span>01</span>In tên, số áo ở ngực, lưng và tay áo</li>
    <li><span>02</span>Tải logo câu lạc bộ hoặc doanh nghiệp</li>
    <li><span>03</span>Theo dõi tiến độ từ duyệt mẫu đến hoàn thành</li>
  </ol>
</section>

<!-- 7. THƯƠNG HIỆU + ĐÁNH GIÁ (giữ, gọn lại) -->
<?php if ($brands): ?>
<section class="sz-brandbar" aria-label="Thương hiệu nổi bật">
  <div class="sz-wrap-wide">
    <div class="sz-brands">
      <?php foreach ($brands as $b): ?><div class="sz-brand"><img src="<?= e(upload_url($b['logo'])) ?>" alt="<?= e($b['name']) ?>" loading="lazy"></div><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($reviews): ?>
<section class="sz-block" aria-labelledby="h-reviews">
  <div class="sz-wrap-wide">
    <h2 class="sz-title-sm" id="h-reviews">Khách hàng nói gì</h2>
    <div class="sz-quotes">
      <?php foreach ($reviews as $r): ?><blockquote class="sz-quote">
        <?= stars((float) $r['rating']) ?><p><?= e($r['content']) ?></p>
        <footer><strong><?= e($r['full_name']) ?></strong>Đã mua <?= e(str_limit($r['product_name'], 48)) ?></footer>
      </blockquote><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
