<?php
use App\Repositories\ProductAdminRepository as R;
use App\Services\ProductAdminService as S;
$q = array_filter($f, static fn($v) => $v !== '' && $v !== 0 && $v !== 'newest');
$tabLink = static fn(string $st): string => url('/admin/products') . ($st !== '' ? '?status=' . $st : '');
$tabs = ['' => ['Tất cả', $counts['all']], 'active' => ['Đang bán', $counts['active']], 'draft' => ['Nháp', $counts['draft']], 'hidden' => ['Đang ẩn', $counts['hidden']], 'trash' => ['Thùng rác', $counts['trash']]];
$badge = ['active' => ['Đang bán', 'is-ok'], 'draft' => ['Nháp', ''], 'hidden' => ['Đang ẩn', 'is-warn']];
?>
<nav class="adm-tabs" aria-label="Trạng thái sản phẩm">
  <?php foreach ($tabs as $k => [$l, $n]): ?><a href="<?= e($tabLink($k)) ?>" class="<?= $f['status'] === $k ? 'on' : '' ?>"><?= e($l) ?><em><?= (int) $n ?></em></a><?php endforeach; ?>
</nav>

<section class="adm-card">
  <div class="adm-cardhead">
    <h2><?= $f['status'] === 'trash' ? 'Thùng rác' : 'Danh sách sản phẩm' ?></h2>
    <?php if ($canManage): ?><a class="sz-btn sz-btn-primary is-sm" href="<?= e(url('/admin/products/create')) ?>">+ Thêm sản phẩm</a><?php endif; ?>
  </div>
  <form class="adm-filters" method="get" action="<?= e(url('/admin/products')) ?>">
    <?php if ($f['status'] !== ''): ?><input type="hidden" name="status" value="<?= e($f['status']) ?>"><?php endif; ?>
    <div style="flex-basis:240px"><label for="pq">Tìm kiếm</label><input class="sz-input" id="pq" name="q" value="<?= e($f['q']) ?>" placeholder="Tên, mã sản phẩm hoặc SKU" maxlength="80"></div>
    <div><label for="pc">Danh mục</label><select class="sz-input" id="pc" name="category"><option value="">Tất cả</option>
      <?php foreach ($opts['categories'] as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $f['category'] === (int) $c['id'] ? 'selected' : '' ?>><?= $c['depth'] ? '— ' : '' ?><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <div><label for="pb">Thương hiệu</label><select class="sz-input" id="pb" name="brand"><option value="">Tất cả</option>
      <?php foreach ($opts['brands'] as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $f['brand'] === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></div>
    <div><label for="ps">Môn thể thao</label><select class="sz-input" id="ps" name="sport"><option value="">Tất cả</option>
      <?php foreach ($opts['sports'] as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $f['sport'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div><label for="pk">Tồn kho</label><select class="sz-input" id="pk" name="stock"><option value="">Tất cả</option><option value="low" <?= $f['stock'] === 'low' ? 'selected' : '' ?>>Có biến thể sắp hết</option><option value="out" <?= $f['stock'] === 'out' ? 'selected' : '' ?>>Hết hàng</option></select></div>
    <div><label for="po">Sắp xếp</label><select class="sz-input" id="po" name="sort"><?php foreach (R::SORTS as $k => [$l]): ?><option value="<?= e($k) ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="go"><button class="sz-btn sz-btn-dark" type="submit">Lọc</button><?php if (array_diff_key($q, ['status' => 1])): ?><a class="sz-btn sz-btn-ghost" href="<?= e($tabLink($f['status'])) ?>">Xóa lọc</a><?php endif; ?></div>
  </form>

  <?php if ($res['items']): ?>
  <form id="bulkGender" method="post" action="<?= e(url('/admin/products/bulk-gender')) ?>" class="adm-inline" style="margin-bottom:12px">
    <?= csrf_field() ?>
    <strong>Gán nhanh đối tượng:</strong>
    <select class="sz-input" name="target_gender" aria-label="Đối tượng">
      <option value="">— Chưa xác định —</option><option value="men">Nam</option><option value="women">Nữ</option><option value="kids">Trẻ em</option><option value="unisex">Unisex</option>
    </select>
    <button class="sz-btn sz-btn-dark" name="mode" value="selected" type="submit">Áp cho sản phẩm đã tích</button>
    <span class="text-muted">hoặc</span>
    <select class="sz-input" name="category_id" aria-label="Danh mục">
      <option value="">— Chọn danh mục —</option>
      <?php foreach ($opts['categories'] as $c): ?><option value="<?= (int) $c['id'] ?>"><?= $c['depth'] ? '— ' : '' ?><?= e($c['name']) ?></option><?php endforeach; ?>
    </select>
    <button class="sz-btn" name="mode" value="category" type="submit" data-confirm="Áp đối tượng này cho TOÀN BỘ sản phẩm trong danh mục đã chọn?">Áp cho cả danh mục</button>
  </form>
  <div class="adm-scroll"><table class="adm-table adm-products">
    <thead><tr><th></th><th>Sản phẩm</th><th class="num">Giá</th><th class="num">Biến thể</th><th class="num">Tồn kho</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($res['items'] as $p):
      $id = (int) $p['id']; [$sell, $old] = price_info($p);
      $stock = (int) $p['stock']; $trash = $p['deleted_at'] !== null; ?>
      <tr>
        <td><input type="checkbox" name="ids[]" value="<?= $id ?>" form="bulkGender" aria-label="Chọn sản phẩm"></td>
        <td><span class="adm-thumb"><img src="<?= e(upload_url($p['image'])) ?>" alt="" loading="lazy" width="44" height="44"></span></td>
        <td><a class="adm-link" href="<?= e(url('/admin/products/' . $id)) ?>"><?= e($p['name']) ?></a><?= (int) $p['is_featured'] ? ' <span class="sz-badge is-ok" title="Hiện ở trang chủ">Nổi bật</span>' : '' ?>
          <br><small class="text-muted"><?= e($p['code']) ?> · <?= e($p['category_name'] ?? 'Chưa phân loại') ?><?= $p['brand_name'] ? ' · ' . e($p['brand_name']) : '' ?></small></td>
        <td class="num"><?= e(money($sell)) ?><?= $old ? '<br><small class="text-muted"><s>' . e(money($old)) . '</s></small>' : '' ?></td>
        <td class="num"><?= (int) $p['active_variants'] ?><?= (int) $p['variant_count'] !== (int) $p['active_variants'] ? '<small class="text-muted">/' . (int) $p['variant_count'] . '</small>' : '' ?></td>
        <td class="num"><b><?= number_format($stock) ?></b><?= $stock === 0 && (int) $p['active_variants'] > 0 ? '<br><span class="sz-badge is-bad">Hết hàng</span>' : ((int) $p['low_n'] > 0 ? '<br><span class="sz-badge is-warn">' . (int) $p['low_n'] . ' sắp hết</span>' : '') ?></td>
        <td><?php if ($trash): ?><span class="sz-badge is-bad">Đã xóa</span><?php else: ?><span class="sz-badge <?= e($badge[$p['status']][1] ?? '') ?>"><?= e($badge[$p['status']][0] ?? $p['status']) ?></span><?php endif; ?></td>
        <td class="num adm-actions">
          <a class="adm-link" href="<?= e(url('/admin/products/' . $id)) ?>"><?= $canManage && !$trash ? 'Sửa' : 'Xem' ?></a>
          <?php if ($canManage && $trash): ?>
            <form method="post" action="<?= e(url('/admin/products/' . $id . '/restore')) ?>" class="adm-inline" data-loading><?= csrf_field() ?><button class="adm-linkbtn" type="submit">Khôi phục</button></form>
          <?php elseif ($canManage): ?>
            <form method="post" action="<?= e(url('/admin/products/' . $id . '/status')) ?>" class="adm-inline" data-loading><?= csrf_field() ?><input type="hidden" name="back" value="list">
              <input type="hidden" name="status" value="<?= $p['status'] === 'active' ? 'hidden' : 'active' ?>"><button class="adm-linkbtn" type="submit"><?= $p['status'] === 'active' ? 'Ẩn' : 'Đăng bán' ?></button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="adm-count"><?= number_format($res['total']) ?> sản phẩm · trang <?= $res['page'] ?>/<?= $res['pages'] ?></p>
  <?= partial('admin/_pager', ['page' => $res['page'], 'pages' => $res['pages'], 'base' => '/admin/products', 'query' => $q]) ?>
  <?php else: ?><p class="empty"><?= $q ? 'Không có sản phẩm nào khớp bộ lọc.' : ($f['status'] === 'trash' ? 'Thùng rác trống.' : 'Chưa có sản phẩm nào.') ?></p><?php endif; ?>
</section>
