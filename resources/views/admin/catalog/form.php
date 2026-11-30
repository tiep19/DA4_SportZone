<?php
use App\Services\CatalogAdminService as C;
$editing = $row !== null;
$hasOld = old('name', null) !== null || old('code', null) !== null;
$val = static fn(string $k, mixed $def = '') => old($k, $row[$k] ?? $def);
$chk = static fn(string $k, bool $def) => $hasOld ? !empty(old($k)) : (bool) ($row[$k] ?? $def);
$err = static fn(string $k): string => has_error($k) ? '<div class="adm-err">' . e((string) error_for($k)) . '</div>' : '';
$cls = static fn(string $k): string => 'sz-input' . (has_error($k) ? ' is-invalid' : '');
$action = $editing ? '/admin/catalog/' . $type . '/' . (int) $row['id'] : '/admin/catalog/' . $type;
$img = $cfg['image'] ? ($row[$cfg['image']] ?? null) : null;
?>
<p class="adm-back"><a class="adm-link" href="<?= e(url('/admin/catalog/' . $type)) ?>">‹ <?= e($cfg['label']) ?></a></p>
<div class="adm-grid2">
  <section class="adm-card">
    <h2><?= $editing ? 'Sửa ' : 'Thêm ' ?><?= e($cfg['one']) ?></h2>
    <form method="post" action="<?= e(url($action)) ?>" class="adm-form" <?= $cfg['image'] ? 'enctype="multipart/form-data"' : '' ?> data-loading novalidate>
      <?= csrf_field() ?>
      <?php if (in_array($type, ['colors', 'sizes'], true)): ?>
        <label for="f-code">Mã <?= $type === 'colors' ? 'màu' : 'size' ?> <span class="text-muted">(viết hoa, không dấu, không đổi được sau khi tạo)</span></label>
        <input class="<?= $cls('code') ?>" id="f-code" name="code" value="<?= e($val('code')) ?>" maxlength="<?= $type === 'colors' ? 10 : 20 ?>" <?= $editing ? 'readonly' : 'required' ?> placeholder="<?= $type === 'colors' ? 'VD: PNK' : 'VD: XXXL' ?>" style="text-transform:uppercase"><?= $err('code') ?>
      <?php endif; ?>

      <label for="f-name"><?= $type === 'sizes' ? 'Tên hiển thị' : 'Tên ' . e($cfg['one']) ?></label>
      <input class="<?= $cls('name') ?>" id="f-name" name="name" value="<?= e($val('name')) ?>" maxlength="<?= $type === 'sizes' ? 40 : ($type === 'colors' ? 50 : 80) ?>" required <?= $cfg['slug'] ? 'data-slug-source="#f-slug"' : '' ?> autofocus><?= $err('name') ?>

      <?php if ($cfg['slug']): ?>
        <label for="f-slug">Đường dẫn (slug) <span class="text-muted">– để trống để tự tạo từ tên</span></label>
        <input class="<?= $cls('slug') ?>" id="f-slug" name="slug" value="<?= e($val('slug')) ?>" maxlength="100" placeholder="tu-dong-tao" data-slug-target="<?= $editing ? 'locked' : 'auto' ?>"><?= $err('slug') ?>
      <?php endif; ?>

      <?php if ($type === 'categories'): ?>
        <label for="f-parent">Danh mục cha</label>
        <select class="<?= $cls('parent_id') ?>" id="f-parent" name="parent_id"><option value="">— Không có (danh mục cấp 1) —</option>
          <?php foreach ($parents as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (string) $val('parent_id') === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
        </select><?= $err('parent_id') ?>
      <?php endif; ?>

      <?php if ($type === 'colors'): ?>
        <label for="f-hex">Mã màu hex</label>
        <div class="adm-colorpick"><input type="color" id="f-hexpick" value="<?= e($val('hex_code', '#2563EB')) ?>" aria-label="Chọn màu" data-color-sync="#f-hex">
          <input class="<?= $cls('hex_code') ?>" id="f-hex" name="hex_code" value="<?= e($val('hex_code', '#2563EB')) ?>" maxlength="7" required placeholder="#2563EB" style="text-transform:uppercase"></div><?= $err('hex_code') ?>
      <?php endif; ?>

      <?php if ($type === 'sizes'): ?>
        <label for="f-stype">Loại size</label>
        <select class="<?= $cls('size_type') ?>" id="f-stype" name="size_type"><?php foreach (C::SIZE_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) $val('size_type', 'apparel') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $err('size_type') ?>
      <?php endif; ?>

      <?php if (in_array($type, ['brands', 'sports'], true)): ?>
        <label for="f-desc">Mô tả ngắn <span class="text-muted">(không bắt buộc)</span></label>
        <input class="<?= $cls('description') ?>" id="f-desc" name="description" value="<?= e($val('description')) ?>" maxlength="255"><?= $err('description') ?>
      <?php endif; ?>

      <?php if (in_array($type, ['categories', 'sports', 'sizes'], true)): ?>
        <label for="f-sort">Thứ tự hiển thị <span class="text-muted">(số nhỏ hiện trước)</span></label>
        <input class="<?= $cls('sort_order') ?>" id="f-sort" name="sort_order" type="number" min="0" max="<?= $type === 'sizes' ? 1000 : 32000 ?>" value="<?= e($val('sort_order', 0)) ?>"><?= $err('sort_order') ?>
      <?php endif; ?>

      <?php if ($cfg['image']): ?>
        <label for="f-img"><?= $type === 'brands' ? 'Logo' : 'Ảnh' ?> <span class="text-muted">(JPG, PNG, WEBP, AVIF · tối đa 5 MB)</span></label>
        <?php if ($img): ?>
          <div class="adm-curimg"><span class="adm-thumb is-lg"><img src="<?= e(upload_url($img)) ?>" alt="Ảnh hiện tại" width="72" height="72"></span>
            <label class="adm-check"><input type="checkbox" name="remove_image" value="1"><span>Xóa ảnh hiện tại</span></label></div>
        <?php endif; ?>
        <input class="sz-input adm-file" id="f-img" type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/avif" data-max-mb="5">
        <div class="adm-help"><?= $img ? 'Chọn file mới để thay ảnh hiện tại.' : 'Chưa có ảnh: website sẽ dùng ảnh tạm.' ?></div>
      <?php endif; ?>

      <?php if ($type === 'brands'): ?>
        <label class="adm-check"><input type="checkbox" name="is_featured" value="1" <?= $chk('is_featured', false) ? 'checked' : '' ?>><span>Thương hiệu nổi bật (hiện ở trang chủ)</span></label>
      <?php endif; ?>
      <?php if ($cfg['active']): ?>
        <label class="adm-check"><input type="checkbox" name="is_active" value="1" <?= $chk('is_active', true) ? 'checked' : '' ?>><span>Đang hiện trên website</span></label>
      <?php endif; ?>

      <div class="adm-formfoot"><button class="sz-btn sz-btn-primary" type="submit"><?= $editing ? 'Lưu thay đổi' : 'Thêm ' . e($cfg['one']) ?></button>
        <a class="sz-btn sz-btn-ghost" href="<?= e(url('/admin/catalog/' . $type)) ?>">Hủy</a></div>
    </form>
  </section>

  <div class="adm-stack">
    <?php if ($editing): ?>
    <section class="adm-card"><h2>Đang được dùng</h2>
      <?php if (!empty($usage)): ?>
        <dl class="adm-facts"><?php foreach ($usage as $l => $n): ?><div><dt><?= e(ucfirst($l)) ?></dt><dd><?= (int) $n ?></dd></div><?php endforeach; ?></dl>
        <p class="text-muted mb-0">Vì đang được dùng nên không thể xóa<?= $cfg['active'] ? '; hãy bỏ chọn "Đang hiện" nếu muốn ẩn' : '' ?>.</p>
      <?php else: ?><p class="text-muted mb-0">Chưa có dữ liệu nào dùng <?= e($cfg['one']) ?> này, có thể xóa ở trang danh sách.</p><?php endif; ?>
    </section>
    <?php endif; ?>
    <section class="adm-card"><h2>Lưu ý</h2>
      <ul class="adm-tips">
        <?php if ($cfg['slug']): ?><li>Đường dẫn (slug) xuất hiện trong địa chỉ trang. Đổi slug sẽ làm đường dẫn cũ ngừng hoạt động.</li><?php endif; ?>
        <?php if ($cfg['image']): ?><li>Ảnh được xử lý lại trên máy chủ (loại bỏ dữ liệu ẩn, thu nhỏ nếu quá lớn). Không nhận SVG.</li><?php endif; ?>
        <?php if ($type === 'categories'): ?><li>Danh mục cấp 1 có danh mục con thì không thể chuyển thành danh mục con.</li><?php endif; ?>
        <?php if (in_array($type, ['colors', 'sizes'], true)): ?><li>Mã được dùng để sinh SKU, ví dụ <code>SZ045-<?= $type === 'colors' ? 'MÃ-MÀU' : 'BLK' ?>-<?= $type === 'sizes' ? 'MÃ-SIZE' : 'M' ?></code>.</li><?php endif; ?>
        <li>Mọi thay đổi được ghi vào nhật ký hoạt động.</li>
      </ul>
    </section>
  </div>
</div>
