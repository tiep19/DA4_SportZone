<?php
/** Tab Biến thể. Cần: $p, $variants, $opts, $canVariants, $canInventory. Tồn kho chỉ xem ở đây, sửa ở trang Kho (có sổ kho). */
$pid = (int) $p['id']; $ro = !$canVariants;
$sizeGroups = []; foreach ($opts['sizes'] as $s) { $sizeGroups[$s['size_type']][] = $s; }
$typeLabel = \App\Services\CatalogAdminService::SIZE_TYPES;
?>
<section class="adm-card">
  <div class="adm-cardhead"><h2>Biến thể (size + màu)</h2><span class="text-muted"><?= count($variants) ?> biến thể</span></div>
  <p class="adm-note">Mỗi biến thể có SKU và tồn kho riêng. <b>Tồn kho không sửa ở đây</b>: dùng trang Kho để nhập hàng hoặc kiểm kê, nhờ đó mọi thay đổi đều có sổ kho. Giá riêng để trống nghĩa là dùng giá của sản phẩm (<?= e(money($p['base_price'])) ?>).</p>
  <?php if ($variants): ?>
  <div class="adm-scroll"><table class="adm-table adm-vtable">
    <thead><tr><th>Màu / Size</th><th>SKU</th><th class="num">Giá riêng (₫)</th><th class="num">Giá KM (₫)</th><th class="num">Tồn kho</th><th class="num">Ngưỡng</th><th>Bật</th><?php if (!$ro): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($variants as $v):
      $vid = (int) $v['id']; $st = (int) $v['stock_qty']; $th = (int) $v['low_stock_threshold'];
      $stBadge = $st === 0 ? '<span class="sz-badge is-bad">Hết</span>' : ($st <= $th ? '<span class="sz-badge is-warn">Sắp hết</span>' : ''); ?>
      <tr class="<?= (int) $v['is_active'] ? '' : 'is-off' ?>">
        <td><i class="adm-sw" style="--c:<?= e($v['hex_code']) ?>"></i> <?= e($v['color_name']) ?> · <b><?= e($v['size_name']) ?></b></td>
        <td><input class="sz-input adm-cell" form="vf<?= $vid ?>" name="sku" value="<?= e($v['sku']) ?>" maxlength="60" aria-label="SKU" <?= $ro ? 'disabled' : '' ?>></td>
        <td class="num"><input class="sz-input adm-cell num" form="vf<?= $vid ?>" name="price" inputmode="numeric" data-money value="<?= $v['price'] !== null ? e(number_format((float) $v['price'], 0, ',', '.')) : '' ?>" placeholder="= giá SP" aria-label="Giá riêng" <?= $ro ? 'disabled' : '' ?>></td>
        <td class="num"><input class="sz-input adm-cell num" form="vf<?= $vid ?>" name="sale_price" inputmode="numeric" data-money value="<?= $v['sale_price'] !== null ? e(number_format((float) $v['sale_price'], 0, ',', '.')) : '' ?>" placeholder="—" aria-label="Giá khuyến mãi" <?= $ro ? 'disabled' : '' ?>></td>
        <td class="num"><b><?= number_format($st) ?></b> <?= $stBadge ?><br><?php if ($canInventory): ?><a class="adm-link small" href="<?= e(url('/admin/inventory/' . $vid)) ?>">Nhập/kiểm kê</a><?php endif; ?></td>
        <td class="num"><input class="sz-input adm-cell num narrow" form="vf<?= $vid ?>" name="low_stock_threshold" type="number" min="0" max="10000" value="<?= $th ?>" aria-label="Ngưỡng cảnh báo" <?= $ro ? 'disabled' : '' ?>></td>
        <td><label class="adm-switch"><input type="checkbox" form="vf<?= $vid ?>" name="is_active" value="1" <?= (int) $v['is_active'] ? 'checked' : '' ?> <?= $ro ? 'disabled' : '' ?> aria-label="Đang bán"><span></span></label></td>
        <?php if (!$ro): ?><td class="num adm-actions">
          <button class="sz-btn sz-btn-dark is-sm" type="submit" form="vf<?= $vid ?>">Lưu</button>
          <?php if ((int) $v['sold_lines'] === 0 && $st === 0): ?><button class="adm-linkbtn is-danger" type="submit" form="vd<?= $vid ?>">Xóa</button><?php endif; ?>
        </td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if (!$ro): foreach ($variants as $v): $vid = (int) $v['id']; ?>
    <form id="vf<?= $vid ?>" method="post" action="<?= e(url('/admin/products/' . $pid . '/variants/' . $vid)) ?>" data-loading><?= csrf_field() ?></form>
    <form id="vd<?= $vid ?>" method="post" action="<?= e(url('/admin/products/' . $pid . '/variants/' . $vid . '/delete')) ?>" data-confirm="Xóa biến thể <?= e($v['sku']) ?>? Chỉ xóa được biến thể chưa từng bán và hết hàng." data-confirm-title="Xóa biến thể"><?= csrf_field() ?></form>
  <?php endforeach; endif; ?>
  <p class="adm-help">Biến thể đã có trong đơn hàng hoặc còn tồn kho không xóa được: hãy tắt công tắc "Bật" rồi lưu.</p>
  <?php else: ?><p class="empty">Chưa có biến thể nào. Hãy thêm size và màu ở bên dưới để có thể đăng bán.</p><?php endif; ?>
</section>

<?php if (!$ro): ?>
<section class="adm-card adm-gen" style="margin-top:20px">
  <h2>Thêm biến thể hàng loạt</h2>
  <form method="post" action="<?= e(url('/admin/products/' . $pid . '/variants')) ?>" class="adm-form" data-loading data-variant-gen>
    <?= csrf_field() ?>
    <label>1. Chọn size</label>
    <?php foreach ($sizeGroups as $type => $list): ?>
      <div class="adm-chips" role="group" aria-label="Size <?= e($typeLabel[$type] ?? $type) ?>">
        <span class="adm-chips-h"><?= e($typeLabel[$type] ?? $type) ?> <button type="button" class="adm-linkbtn" data-check-all="size-<?= e($type) ?>">chọn tất cả</button></span>
        <?php foreach ($list as $s): ?><label class="adm-chip"><input type="checkbox" name="size_ids[]" value="<?= (int) $s['id'] ?>" data-group="size-<?= e($type) ?>" data-gen="size"><span><?= e($s['name']) ?></span></label><?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <label>2. Chọn màu</label>
    <div class="adm-chips" role="group" aria-label="Màu sắc">
      <span class="adm-chips-h">Màu <button type="button" class="adm-linkbtn" data-check-all="color">chọn tất cả</button></span>
      <?php foreach ($opts['colors'] as $c): ?><label class="adm-chip is-color"><input type="checkbox" name="color_ids[]" value="<?= (int) $c['id'] ?>" data-group="color" data-gen="color"><i class="adm-sw" style="--c:<?= e($c['hex_code']) ?>"></i><span><?= e($c['name']) ?></span></label><?php endforeach; ?>
    </div>
    <label>3. Giá và tồn kho ban đầu <span class="text-muted">(áp dụng cho mọi biến thể mới)</span></label>
    <div class="adm-row4">
      <div><label for="g-price">Giá riêng (₫)</label><input class="sz-input" id="g-price" name="price" inputmode="numeric" data-money placeholder="= giá sản phẩm"></div>
      <div><label for="g-sale">Giá khuyến mãi (₫)</label><input class="sz-input" id="g-sale" name="sale_price" inputmode="numeric" data-money placeholder="Không"></div>
      <div><label for="g-stock">Tồn kho ban đầu</label><input class="sz-input" id="g-stock" name="stock" type="number" min="0" max="100000" value="0"></div>
      <div><label for="g-th">Ngưỡng báo sắp hết</label><input class="sz-input" id="g-th" name="threshold" type="number" min="0" max="10000" value="5"></div>
    </div>
    <div class="adm-formfoot"><button class="sz-btn sz-btn-primary" type="submit">Tạo biến thể</button><span class="adm-help" id="genCount" aria-live="polite">Chọn size và màu để xem số biến thể sẽ tạo.</span></div>
    <div class="adm-help">SKU tự sinh theo mẫu <code><?= e($p['code']) ?>-MÀU-SIZE</code>. Tổ hợp đã có sẽ được bỏ qua. Tồn kho ban đầu lớn hơn 0 được ghi vào sổ kho là "Nhập kho".</div>
  </form>
</section>
<?php endif; ?>
