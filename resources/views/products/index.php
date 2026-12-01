<?php
/** Trang danh mục /products – bố cục kiểu Nike: tiêu đề + số lượng, thanh công cụ (Bộ lọc, Sắp xếp), cột lọc bên trái, lưới 3 cột. */
$total = (int) $res['total'];
$arrow = '<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg>';
$typeLabels = ['apparel' => 'Quần áo', 'shoes' => 'Giày', 'ball' => 'Bóng', 'other' => 'Khác'];
$sizesByType = [];
foreach ($facets['sizes'] as $s) { $sizesByType[$s['size_type']][] = $s; }

/* Chip bộ lọc đang áp dụng: [nhãn, URL khi bấm bỏ] */
$chips = [];
if ($sel['q'] !== '')   { $chips[] = ['Từ khóa: ' . $sel['q'], $build([], ['q'])]; }
if ($rs['category'])    { $chips[] = [$rs['category']['name'], $build([], ['category'])]; }
if ($rs['sport'])       { $chips[] = [$rs['sport']['name'], $build([], ['sport'])]; }
foreach ($rs['genders'] as $g) { $chips[] = [\App\Repositories\ProductRepository::GENDERS[$g], $build(['gender' => array_values(array_diff($sel['gender'], [$g]))])]; }
foreach ($rs['brands'] as $b)  { $chips[] = [$b['name'], $build(['brand' => array_values(array_diff($sel['brand'], [$b['slug']]))])]; }
foreach ($rs['sizes'] as $s)   { $chips[] = ['Size ' . $s['name'], $build(['size' => array_values(array_diff($sel['size'], [$s['code']]))])]; }
foreach ($rs['colors'] as $c)  { $chips[] = [$c['name'], $build(['color' => array_values(array_diff($sel['color'], [$c['code']]))])]; }
if ($sel['min'] !== null || $sel['max'] !== null) {
    $chips[] = [($sel['min'] !== null ? money($sel['min']) : '0') . ' – ' . ($sel['max'] !== null ? money($sel['max']) : 'không giới hạn'), $build([], ['min', 'max'])];
}
if ($sel['sale'])       { $chips[] = ['Đang giảm giá', $build([], ['sale'])]; }
if ($sel['instock'])    { $chips[] = ['Còn hàng', $build([], ['instock'])]; }
$filterChips = count($chips) - ($sel['q'] !== '' ? 1 : 0);
$clearAll = $build([], ['sport', 'category', 'brand', 'gender', 'size', 'color', 'min', 'max', 'sale', 'instock']);

/* Nhóm lọc: <details> mở sẵn nếu có lựa chọn bên trong */
$group = function (string $title, bool $open, string $body): string {
    return '<details class="f-group"' . ($open ? ' open' : '') . '><summary>' . e($title) . '</summary><div class="f-body">' . $body . '</div></details>';
};
$radio = fn(string $name, string $value, string $label, bool $on, ?int $cnt = null, string $cls = '') =>
    '<label class="f-row ' . $cls . '"><input type="radio" name="' . $name . '" value="' . e($value) . '"' . ($on ? ' checked' : '') . '><span>' . e($label) . '</span>' . ($cnt !== null ? '<small>' . $cnt . '</small>' : '') . '</label>';
$check = fn(string $name, string $value, string $label, bool $on, ?int $cnt = null) =>
    '<label class="f-row"><input type="checkbox" name="' . $name . '" value="' . e($value) . '"' . ($on ? ' checked' : '') . '><span>' . e($label) . '</span>' . ($cnt !== null ? '<small>' . $cnt . '</small>' : '') . '</label>';
?>
<div class="cat-page">
  <div class="sz-wrap-wide">
    <nav class="crumbs" aria-label="Đường dẫn">
      <a href="<?= e(url('/')) ?>">Trang chủ</a><span aria-hidden="true">/</span>
      <?php if ($heading !== 'Tất cả sản phẩm'): ?><a href="<?= e(url('/products')) ?>">Sản phẩm</a><span aria-hidden="true">/</span><span aria-current="page"><?= e($heading) ?></span>
      <?php else: ?><span aria-current="page">Sản phẩm</span><?php endif; ?>
    </nav>
    <header class="cat-head">
      <h1><?= e($heading) ?></h1>
      <p class="count"><?= $total ?> sản phẩm</p>
    </header>
  </div>

  <div class="cat-bar">
    <div class="sz-wrap-wide bar">
      <button type="button" class="cat-filter-btn" data-filter-toggle aria-expanded="true" aria-controls="catFilters">
        <svg class="i" aria-hidden="true"><use href="#i-sliders"/></svg><span class="lbl">Bộ lọc</span><?php if ($filterChips > 0): ?><span class="n"><?= $filterChips ?></span><?php endif; ?>
      </button>
      <label class="cat-sort"><span>Sắp xếp theo</span>
        <select name="sort" form="filterForm" class="sz-input" aria-label="Sắp xếp sản phẩm">
          <?php foreach ($sorts as $k => [$label]): ?><option value="<?= e($k) ?>" <?= $k === $sort ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </label>
    </div>
  </div>

  <div class="sz-wrap-wide">
    <?php if ($chips): ?>
    <div class="cat-chips" aria-label="Bộ lọc đang áp dụng">
      <?php foreach ($chips as [$label, $href]): ?><a class="chip" href="<?= e($href) ?>" aria-label="Bỏ lọc: <?= e($label) ?>"><?= e($label) ?><svg class="i" aria-hidden="true"><use href="#i-close"/></svg></a><?php endforeach; ?>
      <?php if ($filterChips > 1): ?><a class="chip-clear" href="<?= e($clearAll) ?>">Xóa tất cả</a><?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="cat-layout" id="catLayout">
      <div class="cat-backdrop" data-filter-close></div>

      <aside class="cat-filters" id="catFilters" aria-label="Bộ lọc sản phẩm">
        <form id="filterForm" method="get" action="<?= e(url('/products')) ?>" data-autosubmit>
          <?php if ($sel['q'] !== ''): ?><input type="hidden" name="q" value="<?= e($sel['q']) ?>"><?php endif; ?>
          <div class="f-head"><strong>Bộ lọc</strong><button type="button" class="f-close" data-filter-close aria-label="Đóng bộ lọc"><svg class="i" aria-hidden="true"><use href="#i-close"/></svg></button></div>

          <?php
          // Nhóm sản phẩm (cha → con)
          $html = $radio('category', '', 'Tất cả', $sel['category'] === '');
          foreach ($facets['categories'] as $top) {
              $html .= $radio('category', $top['slug'], $top['name'], $sel['category'] === $top['slug'], null, 'is-parent');
              foreach ($top['children'] as $c) { $html .= $radio('category', $c['slug'], $c['name'], $sel['category'] === $c['slug'], (int) $c['cnt'], 'is-child'); }
          }
          echo $group('Loại sản phẩm', true, $html);

          $html = '';
          foreach ($facets['genders'] as $g) { $html .= $check('gender[]', $g['slug'], $g['name'], in_array($g['slug'], $sel['gender'], true), (int) $g['cnt']); }
          echo $group('Giới tính', (bool) $sel['gender'], $html);

          $html = $radio('sport', '', 'Tất cả môn', $sel['sport'] === '');
          foreach ($facets['sports'] as $s) { $html .= $radio('sport', $s['slug'], $s['name'], $sel['sport'] === $s['slug'], (int) $s['cnt']); }
          echo $group('Môn thể thao', true, $html);

          $html = '';
          foreach ($facets['brands'] as $b) { $html .= $check('brand[]', $b['slug'], $b['name'], in_array($b['slug'], $sel['brand'], true), (int) $b['cnt']); }
          echo $group('Thương hiệu', true, $html);

          $html = '<div class="f-price"><label><span>Từ (₫)</span><input class="sz-input" type="text" inputmode="numeric" pattern="[0-9]*" name="min" value="' . e($sel['min'] ?? '') . '" placeholder="' . (int) $facets['price']['min'] . '"></label>'
                . '<label><span>Đến (₫)</span><input class="sz-input" type="text" inputmode="numeric" pattern="[0-9]*" name="max" value="' . e($sel['max'] ?? '') . '" placeholder="' . (int) $facets['price']['max'] . '"></label></div>';
          echo $group('Khoảng giá', true, $html);

          $html = '';
          foreach ($sizesByType as $type => $list) {
              $html .= '<p class="f-sub">' . e($typeLabels[$type] ?? $type) . '</p><div class="f-chips">';
              foreach ($list as $s) { $html .= '<label class="f-chip"><input type="checkbox" name="size[]" value="' . e($s['code']) . '"' . (in_array($s['code'], $sel['size'], true) ? ' checked' : '') . '><span>' . e($s['name']) . '</span></label>'; }
              $html .= '</div>';
          }
          echo $group('Kích cỡ', (bool) $sel['size'], $html);

          $html = '<div class="f-colors">';
          foreach ($facets['colors'] as $c) {
              $html .= '<label class="f-color"><input type="checkbox" name="color[]" value="' . e($c['code']) . '"' . (in_array($c['code'], $sel['color'], true) ? ' checked' : '') . '><i class="sw" style="--c:' . e($c['hex_code']) . '"></i><span>' . e($c['name']) . '</span></label>';
          }
          echo $group('Màu sắc', (bool) $sel['color'], $html . '</div>');

          echo $group('Khác', $sel['sale'] || $sel['instock'],
              $check('sale', '1', 'Đang giảm giá', $sel['sale']) . $check('instock', '1', 'Còn hàng', $sel['instock']));
          ?>

          <div class="f-foot">
            <button type="submit" class="sz-btn sz-btn-dark filter-apply">Áp dụng bộ lọc</button>
            <?php if ($filterChips > 0): ?><a class="sz-link" href="<?= e($clearAll) ?>">Xóa bộ lọc</a><?php endif; ?>
          </div>
        </form>
      </aside>

      <section class="cat-results" aria-label="Danh sách sản phẩm">
        <?php if ($res['items']): ?>
          <div class="cat-grid">
            <?php foreach ($res['items'] as $p) { echo partial('partials/product-card', ['p' => $p]); } ?>
          </div>

          <?php if ($res['pages'] > 1):
            $cur = $res['page']; $last = $res['pages'];
            $nums = array_unique(array_filter([1, $cur - 2, $cur - 1, $cur, $cur + 1, $cur + 2, $last], fn($n) => $n >= 1 && $n <= $last));
            sort($nums);
            $href = fn(int $n) => $build(['page' => $n > 1 ? $n : '']); ?>
          <nav class="cat-pages" aria-label="Phân trang">
            <?php if ($cur > 1): ?><a class="pg" href="<?= e($href($cur - 1)) ?>" rel="prev" aria-label="Trang trước"><svg class="i" aria-hidden="true"><use href="#i-arrow-left"/></svg></a><?php endif; ?>
            <?php $prev = 0; foreach ($nums as $n):
              if ($n - $prev > 1): ?><span class="gap" aria-hidden="true">…</span><?php endif; ?>
              <a class="pg <?= $n === $cur ? 'is-cur' : '' ?>" href="<?= e($href($n)) ?>" <?= $n === $cur ? 'aria-current="page"' : '' ?> aria-label="Trang <?= $n ?>"><?= $n ?></a>
            <?php $prev = $n; endforeach; ?>
            <?php if ($cur < $last): ?><a class="pg" href="<?= e($href($cur + 1)) ?>" rel="next" aria-label="Trang sau"><svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></a><?php endif; ?>
          </nav>
          <?php endif; ?>
        <?php else: ?>
          <div class="cat-empty">
            <h2>Không tìm thấy sản phẩm phù hợp</h2>
            <p>Thử bỏ bớt bộ lọc, kiểm tra lại từ khóa hoặc xem tất cả sản phẩm của cửa hàng.</p>
            <div class="d-flex flex-wrap gap-2">
              <?php if ($filterChips > 0): ?><a class="sz-btn sz-btn-dark" href="<?= e($clearAll) ?>">Xóa bộ lọc</a><?php endif; ?>
              <a class="sz-btn sz-btn-ghost" href="<?= e(url('/products')) ?>">Xem tất cả sản phẩm<?= $arrow ?></a>
            </div>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</div>
