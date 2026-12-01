<?php
use App\Services\ProductAdminService as S;
/** Form thông tin sản phẩm dùng chung cho Thêm mới ($p = null) và Sửa. Cần: $opts, $editing, $canEdit, $nextCode (khi thêm). */
$val = static fn(string $k, mixed $def = '') => old($k, $p[$k] ?? $def);
$hasOld = old('name', null) !== null;
$chk = static fn(string $k, bool $def) => $hasOld ? !empty(old($k)) : (bool) ($p[$k] ?? $def);
$err = static fn(string $k): string => has_error($k) ? '<div class="adm-err">' . e((string) error_for($k)) . '</div>' : '';
$cls = static fn(string $k): string => 'sz-input' . (has_error($k) ? ' is-invalid' : '');
$money = static fn(mixed $v): string => is_string($v) && !ctype_digit($v) ? $v : (($v === '' || $v === null) ? '' : number_format((float) $v, 0, ',', '.'));
$action = $editing ? '/admin/products/' . (int) $p['id'] : '/admin/products';
$sel = static fn(mixed $cur, mixed $id): string => (string) $cur === (string) $id ? 'selected' : '';
?>
<form method="post" action="<?= e(url($action)) ?>" class="adm-form adm-prodform" data-loading novalidate>
  <?= csrf_field() ?>
  <fieldset <?= $canEdit ? '' : 'disabled' ?> class="adm-fieldset">
  <div class="adm-grid2">
    <div class="adm-stack">
      <section class="adm-card"><h2>Thông tin chung</h2>
        <div class="adm-row2">
          <div><label for="p-code">Mã sản phẩm</label>
            <input class="<?= $cls('code') ?>" id="p-code" name="code" value="<?= e($val('code', $nextCode ?? '')) ?>" maxlength="40" required style="text-transform:uppercase"><?= $err('code') ?></div>
          <div><label for="p-name">Tên sản phẩm</label>
            <input class="<?= $cls('name') ?>" id="p-name" name="name" value="<?= e($val('name')) ?>" maxlength="200" required data-slug-source="#p-slug" placeholder="VD: Giày bóng đá Nike Striker Pro TF"><?= $err('name') ?></div>
        </div>
        <label for="p-slug">Đường dẫn (slug) <span class="text-muted">– để trống để tự tạo từ tên<?= $editing ? '. Đổi slug làm đường dẫn cũ ngừng hoạt động' : '' ?></span></label>
        <input class="<?= $cls('slug') ?>" id="p-slug" name="slug" value="<?= e($val('slug')) ?>" maxlength="220" data-slug-target="<?= $editing ? 'locked' : 'auto' ?>" placeholder="tu-dong-tao"><?= $err('slug') ?>
        <label for="p-short">Mô tả ngắn <span class="text-muted">(hiện dưới tên sản phẩm, tối đa 500 ký tự)</span></label>
        <textarea class="<?= $cls('short_description') ?>" id="p-short" name="short_description" rows="2" maxlength="500"><?= e($val('short_description')) ?></textarea><?= $err('short_description') ?>
        <label for="p-desc">Mô tả chi tiết <span class="text-muted">(mỗi dòng là một đoạn, không dùng HTML)</span></label>
        <textarea class="<?= $cls('description') ?>" id="p-desc" name="description" rows="7" maxlength="20000"><?= e($val('description')) ?></textarea><?= $err('description') ?>
        <label for="p-warranty">Bảo hành và đổi trả <span class="text-muted">(mỗi dòng là một ý)</span></label>
        <textarea class="<?= $cls('warranty_policy') ?>" id="p-warranty" name="warranty_policy" rows="4" maxlength="5000"><?= e($val('warranty_policy')) ?></textarea><?= $err('warranty_policy') ?>
      </section>
    </div>

    <div class="adm-stack">
      <section class="adm-card"><h2>Phân loại</h2>
        <label for="p-cat">Danh mục <span class="adm-req">*</span></label>
        <select class="<?= $cls('category_id') ?>" id="p-cat" name="category_id"><option value="">— Chọn danh mục —</option>
          <?php foreach ($opts['categories'] as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $sel($val('category_id'), $c['id']) ?>><?= $c['depth'] ? '— ' : '' ?><?= e($c['name']) ?><?= (int) $c['is_active'] ? '' : ' (đang ẩn)' ?></option><?php endforeach; ?></select><?= $err('category_id') ?>
        <label for="p-brand">Thương hiệu</label>
        <select class="<?= $cls('brand_id') ?>" id="p-brand" name="brand_id"><option value="">— Không có —</option>
          <?php foreach ($opts['brands'] as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $sel($val('brand_id'), $b['id']) ?>><?= e($b['name']) ?><?= (int) $b['is_active'] ? '' : ' (đang ẩn)' ?></option><?php endforeach; ?></select><?= $err('brand_id') ?>
        <label for="p-sport">Môn thể thao</label>
        <select class="<?= $cls('sport_id') ?>" id="p-sport" name="sport_id"><option value="">— Không có —</option>
          <?php foreach ($opts['sports'] as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $sel($val('sport_id'), $s['id']) ?>><?= e($s['name']) ?><?= (int) $s['is_active'] ? '' : ' (đang ẩn)' ?></option><?php endforeach; ?></select><?= $err('sport_id') ?>
        <label for="p-gender">Đối tượng (bộ lọc Giới tính)</label>
        <select class="<?= $cls('target_gender') ?>" id="p-gender" name="target_gender"><option value="">— Chưa xác định —</option>
          <?php foreach (['men' => 'Nam', 'women' => 'Nữ', 'kids' => 'Trẻ em', 'unisex' => 'Unisex'] as $gk => $gl): ?><option value="<?= $gk ?>" <?= $sel($val('target_gender'), $gk) ?>><?= $gl ?></option><?php endforeach; ?></select><?= $err('target_gender') ?>
        <label for="p-guide">Bảng size tham khảo</label>
        <select class="<?= $cls('size_guide_id') ?>" id="p-guide" name="size_guide_id"><option value="">— Không có —</option>
          <?php foreach ($opts['guides'] as $g): ?><option value="<?= (int) $g['id'] ?>" <?= $sel($val('size_guide_id'), $g['id']) ?>><?= e($g['name']) ?></option><?php endforeach; ?></select><?= $err('size_guide_id') ?>
      </section>

      <section class="adm-card"><h2>Giá bán</h2>
        <label for="p-base">Giá gốc (₫) <span class="adm-req">*</span></label>
        <input class="<?= $cls('base_price') ?>" id="p-base" name="base_price" inputmode="numeric" value="<?= e($money($val('base_price'))) ?>" data-money placeholder="VD: 2.350.000" required><?= $err('base_price') ?>
        <label for="p-sale">Giá khuyến mãi (₫) <span class="text-muted">– để trống nếu không giảm</span></label>
        <input class="<?= $cls('sale_price') ?>" id="p-sale" name="sale_price" inputmode="numeric" value="<?= e($money($val('sale_price'))) ?>" data-money data-discount-base="#p-base" data-discount-out="#p-disc" placeholder="Phải nhỏ hơn giá gốc"><?= $err('sale_price') ?>
        <div class="adm-help" id="p-disc" aria-live="polite"></div>
        <div class="adm-help">Biến thể có thể đặt giá riêng ở tab "Biến thể" (ví dụ size lớn đắt hơn).</div>
      </section>

      <section class="adm-card"><h2>Hiển thị</h2>
        <?php if ($editing): ?>
          <label for="p-status">Trạng thái</label>
          <select class="<?= $cls('status') ?>" id="p-status" name="status"><?php foreach (S::STATUSES as $k => $l): ?><option value="<?= e($k) ?>" <?= $sel($val('status'), $k) ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $err('status') ?>
          <div class="adm-help"><b>Đang bán</b>: khách thấy và mua được. <b>Đang ẩn</b>: tạm dừng bán. <b>Nháp</b>: đang soạn. Đăng bán cần ít nhất 1 biến thể đang bật.</div>
        <?php else: ?><div class="adm-help">Sản phẩm mới được tạo ở trạng thái <b>Nháp</b>. Sau khi thêm biến thể và ảnh, bạn mới đăng bán.</div><?php endif; ?>
        <label class="adm-check"><input type="checkbox" name="is_featured" value="1" <?= $chk('is_featured', false) ? 'checked' : '' ?>><span>Sản phẩm nổi bật (hiện ở trang chủ)</span></label>
      </section>
    </div>
  </div>
  <?php if ($canEdit): ?>
  <div class="adm-formfoot adm-sticky"><button class="sz-btn sz-btn-primary" type="submit"><?= $editing ? 'Lưu thông tin' : 'Tạo sản phẩm và tiếp tục' ?></button>
    <a class="sz-btn sz-btn-ghost" href="<?= e(url('/admin/products' . ($editing ? '' : ''))) ?>">Hủy</a></div>
  <?php endif; ?>
  </fieldset>
</form>
