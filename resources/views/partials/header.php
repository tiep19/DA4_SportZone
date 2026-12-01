<?php
use App\Core\Database;
use App\Repositories\SettingRepository as S;

$u = auth()->user();
$linked = feature('catalog');
$cartOn = feature('cart');
$cartCount = 0;
if ($cartOn) { try { $cartCount = (new \App\Services\CartService())->count(); } catch (\Throwable $e) { /* trang lỗi 500 khi DB tắt vẫn hiển thị được */ } }

/* Dữ liệu mega menu lấy từ DB thật. Có lỗi (ví dụ DB tắt trên trang 500) thì menu rỗng, trang vẫn hiển thị. */
$navSports = $navBrands = $navCats = [];
try {
    $navSports = Database::select('SELECT name, slug, image FROM sports WHERE is_active = 1 ORDER BY sort_order');
    $navBrands = Database::select('SELECT name, slug, logo FROM brands WHERE is_active = 1 ORDER BY name');
    $byParent = [];
    foreach (Database::select('SELECT id, parent_id, name, slug FROM categories WHERE is_active = 1 ORDER BY sort_order, id') as $c) {
        $byParent[(int) ($c['parent_id'] ?? 0)][] = $c;
    }
    foreach ($byParent[0] ?? [] as $top) { $navCats[] = ['top' => $top, 'children' => $byParent[(int) $top['id']] ?? []]; }
} catch (\Throwable $e) { /* bỏ qua */ }

/* Mục menu: có liên kết khi trang danh mục đã bật, chưa bật thì hiện chữ thường (không bấm được). */
$mi = fn(string $qs, string $label, string $inner = '') => $linked
    ? '<a href="' . e(url('/products?' . $qs)) . '">' . $inner . '<span>' . e($label) . '</span></a>'
    : '<span class="soon">' . $inner . '<span>' . e($label) . '</span></span>';
$allLink = $linked ? '<a class="sz-link" href="' . e(url('/products')) . '">Xem tất cả<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></a>'
                   : '<p class="mega-note">Danh mục đầy đủ sẽ mở trong bản cập nhật tới.</p>';
$caret = '<svg class="i caret" aria-hidden="true"><use href="#i-arrow-right"/></svg>';
?>
<header class="sz-header" id="szHeader">
  <div class="sz-wrap bar">
    <a class="sz-logo" href="<?= e(url('/')) ?>" aria-label="SPORTZONE – Trang chủ">SPORT<b><span>ZONE</span></b></a>
    <ul class="sz-nav">
      <li><a class="nav-link <?= is_path('/') ? 'active' : '' ?>" href="<?= e(url('/')) ?>">Trang chủ</a></li>

      <?php if ($navCats): ?>
      <li class="has-mega">
        <button type="button" class="nav-link" aria-expanded="false" aria-controls="mega-products">Sản phẩm</button>
        <div class="sz-mega" id="mega-products">
          <div class="sz-wrap sz-mega-in">
            <div class="lead"><p class="eyebrow"><b>Cửa hàng</b></p><strong>Sản phẩm</strong><?= $allLink ?></div>
            <div class="cols cols-<?= min(4, count($navCats)) ?>">
              <?php foreach ($navCats as $g): ?>
                <div>
                  <h3><?= e($g['top']['name']) ?></h3>
                  <ul><?php foreach ($g['children'] as $c): ?><li><?= $mi('category=' . $c['slug'], $c['name']) ?></li><?php endforeach; ?></ul>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </li>
      <?php endif; ?>

      <?php if ($navSports): ?>
      <li class="has-mega">
        <button type="button" class="nav-link" aria-expanded="false" aria-controls="mega-sports">Môn thể thao</button>
        <div class="sz-mega" id="mega-sports">
          <div class="sz-wrap sz-mega-in">
            <div class="lead"><p class="eyebrow"><b>Chọn theo môn</b></p><strong>Môn thể thao</strong><?= $allLink ?></div>
            <div class="cols cols-sports">
              <ul class="sports-list">
                <?php foreach ($navSports as $s): ?><li><?= $mi('sport=' . $s['slug'], $s['name'], '<span class="frame thumb"><img src="' . e(upload_url($s['image'])) . '" alt="" loading="lazy"></span>') ?></li><?php endforeach; ?>
              </ul>
            </div>
          </div>
        </div>
      </li>
      <?php endif; ?>

      <?php if ($navBrands): ?>
      <li class="has-mega">
        <button type="button" class="nav-link" aria-expanded="false" aria-controls="mega-brands">Thương hiệu</button>
        <div class="sz-mega" id="mega-brands">
          <div class="sz-wrap sz-mega-in">
            <div class="lead"><p class="eyebrow"><b>Hãng</b></p><strong>Thương hiệu</strong><?= $allLink ?></div>
            <div class="cols cols-brands">
              <?php foreach ($navBrands as $b):
                $logo = '<img src="' . e(upload_url($b['logo'])) . '" alt="' . e($b['name']) . '" loading="lazy">';
                echo $linked ? '<a class="mega-brand" href="' . e(url('/products?brand=' . $b['slug'])) . '">' . $logo . '</a>' : '<span class="mega-brand">' . $logo . '</span>';
              endforeach; ?>
            </div>
          </div>
        </div>
      </li>
      <?php endif; ?>

      <?php if (feature('custom_design')): ?><li><a class="nav-link <?= is_path('/custom-design') ? 'active' : '' ?>" href="<?= e(url('/custom-design')) ?>">Thiết kế áo</a></li><?php endif; ?>
    </ul>

    <div class="sz-actions">
      <?php if ($linked): ?>
      <form class="sz-search" id="szSearch" role="search" method="get" action="<?= e(url('/products')) ?>" data-suggest="<?= e(url('/api/search/suggest')) ?>">
        <label class="sr-only" for="szSearchInput">Tìm sản phẩm</label>
        <svg class="i" aria-hidden="true"><use href="#i-search"/></svg>
        <input id="szSearchInput" name="q" type="search" placeholder="Tìm kiếm" autocomplete="off" maxlength="80" value="<?= e(is_path('/products') && is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>" role="combobox" aria-expanded="false" aria-controls="szSuggest" aria-autocomplete="list">
        <div class="sz-suggest" id="szSuggest" role="listbox" hidden></div>
      </form>
      <?php endif; ?>
      <?php if ($cartOn): ?>
      <a class="sz-cart-btn" href="<?= e(url('/cart')) ?>" aria-label="Giỏ hàng"><svg class="i" aria-hidden="true"><use href="#i-bag"/></svg><span class="n" data-cart-count <?= $cartCount > 0 ? '' : 'hidden' ?>><?= $cartCount > 99 ? '99+' : $cartCount ?></span></a>
      <?php endif; ?>
      <?php if ($u): ?>
      <a class="sz-cart-btn" href="<?= e(url('/account/wishlist')) ?>" aria-label="Sản phẩm yêu thích" title="Sản phẩm yêu thích"><span aria-hidden="true" style="font-size:20px;line-height:1">♥</span></a>
      <?php endif; ?>
      <?php if ($u): ?>
        <div class="dropdown">
          <button class="sz-user-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu tài khoản">
            <svg class="i" aria-hidden="true"><use href="#i-user"/></svg><span class="sz-user-name d-none d-sm-inline"><?= e($u['full_name']) ?></span>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li class="px-3 py-2 small text-muted"><?= e($u['email']) ?><br><span class="sz-badge mt-1"><?= e($u['role_name']) ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="<?= e(url('/account')) ?>"><svg class="i" aria-hidden="true"><use href="#i-id-card"/></svg>Tài khoản của tôi</a></li>
            <li><a class="dropdown-item" href="<?= e(url('/account/orders')) ?>"><svg class="i" aria-hidden="true"><use href="#i-id-card"/></svg>Đơn hàng của tôi</a></li>
            <li><a class="dropdown-item" href="<?= e(url('/account/addresses')) ?>"><svg class="i" aria-hidden="true"><use href="#i-id-card"/></svg>Sổ địa chỉ</a></li>
            <li><a class="dropdown-item" href="<?= e(url('/account/wishlist')) ?>"><svg class="i" aria-hidden="true"><use href="#i-id-card"/></svg>Sản phẩm yêu thích</a></li>
            <?php if (feature('custom_design')): ?><li><a class="dropdown-item" href="<?= e(url('/custom-design/designs')) ?>"><svg class="i" aria-hidden="true"><use href="#i-id-card"/></svg>Thiết kế áo của tôi</a></li><?php endif; ?>
            <?php if ($u['is_staff']): ?><li><a class="dropdown-item" href="<?= e(url('/admin')) ?>"><svg class="i" aria-hidden="true"><use href="#i-dashboard"/></svg>Trang quản trị</a></li><?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li>
              <form method="post" action="<?= e(url('/logout')) ?>" data-confirm="Bạn muốn đăng xuất khỏi SPORTZONE?" data-confirm-title="Đăng xuất">
                <?= csrf_field() ?><button class="dropdown-item w-100" type="submit"><svg class="i" aria-hidden="true"><use href="#i-logout"/></svg>Đăng xuất</button>
              </form>
            </li>
          </ul>
        </div>
      <?php else: ?>
        <a class="sz-btn sz-btn-ghost is-sm d-none d-sm-inline-flex" href="<?= e(url('/login')) ?>">Đăng nhập</a>
        <a class="sz-btn sz-btn-primary is-sm" href="<?= e(url('/register')) ?>">Đăng ký</a>
      <?php endif; ?>
      <button class="sz-burger" type="button" data-nav-toggle aria-expanded="false" aria-controls="szDrawer" aria-label="Mở menu">
        <svg class="i i-menu" aria-hidden="true"><use href="#i-menu"/></svg><svg class="i i-close" aria-hidden="true"><use href="#i-close"/></svg>
      </button>
    </div>
  </div>

  <nav class="sz-drawer" id="szDrawer" aria-label="Menu chính">
    <?php if ($linked): ?>
    <form class="sz-drawer-search" role="search" method="get" action="<?= e(url('/products')) ?>">
      <label class="sr-only" for="szDrawerSearch">Tìm sản phẩm</label>
      <svg class="i" aria-hidden="true"><use href="#i-search"/></svg><input id="szDrawerSearch" name="q" type="search" placeholder="Tìm kiếm sản phẩm" maxlength="80">
    </form>
    <?php endif; ?>
    <a class="big" href="<?= e(url('/')) ?>">Trang chủ<?= $caret ?></a>
    <?php if ($navCats): ?>
    <details class="acc"><summary class="big">Sản phẩm<?= $caret ?></summary>
      <?php foreach ($navCats as $g): ?><h3><?= e($g['top']['name']) ?></h3><ul><?php foreach ($g['children'] as $c): ?><li><?= $mi('category=' . $c['slug'], $c['name']) ?></li><?php endforeach; ?></ul><?php endforeach; ?>
    </details>
    <?php endif; ?>
    <?php if ($navSports): ?>
    <details class="acc"><summary class="big">Môn thể thao<?= $caret ?></summary>
      <ul><?php foreach ($navSports as $s): ?><li><?= $mi('sport=' . $s['slug'], $s['name']) ?></li><?php endforeach; ?></ul>
    </details>
    <?php endif; ?>
    <?php if ($navBrands): ?>
    <details class="acc"><summary class="big">Thương hiệu<?= $caret ?></summary>
      <ul><?php foreach ($navBrands as $b): ?><li><?= $mi('brand=' . $b['slug'], $b['name']) ?></li><?php endforeach; ?></ul>
    </details>
    <?php endif; ?>
    <?php if (feature('custom_design')): ?><a class="big" href="<?= e(url('/custom-design')) ?>">Thiết kế áo<?= $caret ?></a><?php endif; ?>
    <?php if ($cartOn): ?><a class="big" href="<?= e(url('/cart')) ?>">Giỏ hàng<?= $caret ?></a><?php endif; ?>
    <?php if ($u): ?><a class="big" href="<?= e(url('/account/wishlist')) ?>" aria-label="Sản phẩm yêu thích" title="Sản phẩm yêu thích">♥</a><?php endif; ?>
    <?php if ($u): ?><a class="big" href="<?= e(url('/account')) ?>">Tài khoản<?= $caret ?></a><?php endif; ?>
    <div class="tail">
      <?php if (!$u): ?>
        <a class="sz-btn sz-btn-light" href="<?= e(url('/login')) ?>">Đăng nhập</a>
        <a class="sz-btn sz-btn-primary" href="<?= e(url('/register')) ?>">Tạo tài khoản</a>
      <?php endif; ?>
      <p class="small mb-0" style="color:#8D897D"><?= e(S::get('store_phone')) ?> · <?= e(S::get('store_hours')) ?></p>
    </div>
  </nav>
</header>