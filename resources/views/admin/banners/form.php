<?php
$editing = $row !== null;
$hasOld = old('title', null) !== null;
$val = static fn(string $k, mixed $def = '') => old($k, $row[$k] ?? $def);
$err = static fn(string $k): string => has_error($k) ? '<div class="adm-err">' . e((string) error_for($k)) . '</div>' : '';
$cls = static fn(string $k): string => 'sz-input' . (has_error($k) ? ' is-invalid' : '');
$dtl = static fn(?string $v): string => $v ? str_replace(' ', 'T', substr($v, 0, 16)) : '';
$active = $hasOld ? !empty(old('is_active')) : (bool) ($row['is_active'] ?? true);
?>
<p class="adm-back"><a class="adm-link" href="<?= e(url('/admin/banners')) ?>">‹ Banner trang chủ</a></p>
<div class="adm-grid2">
  <section class="adm-card">
    <h2><?= $editing ? 'Sửa banner' : 'Thêm banner' ?></h2>
    <form method="post" action="<?= e(url($editing ? '/admin/banners/' . (int) $row['id'] : '/admin/banners')) ?>" enctype="multipart/form-data" class="adm-form" data-loading novalidate>
      <?= csrf_field() ?>
      <label for="b-img">Ảnh banner <?= $editing ? '' : '<span class="adm-req">*</span>' ?> <span class="text-muted">(JPG, PNG, WEBP, AVIF · rộng tối thiểu 1200 px · tối đa 5 MB)</span></label>
      <?php if ($editing): ?><div class="adm-curimg"><span class="adm-thumb adm-thumb-wide"><img src="<?= e(upload_url($row['image'])) ?>" alt="Ảnh hiện tại" width="120" height="60"></span><span class="text-muted">Chọn file mới để thay ảnh.</span></div><?php endif; ?>
      <input class="sz-input adm-file" id="b-img" type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/avif" data-max-mb="5" data-preview="#b-prev">
      <div class="adm-previews" id="b-prev"></div>
      <label for="b-title">Tiêu đề <span class="adm-req">*</span></label>
      <input class="<?= $cls('title') ?>" id="b-title" name="title" value="<?= e($val('title')) ?>" maxlength="150" required><?= $err('title') ?>
      <label for="b-sub">Mô tả ngắn</label>
      <input class="<?= $cls('subtitle') ?>" id="b-sub" name="subtitle" value="<?= e($val('subtitle')) ?>" maxlength="255"><?= $err('subtitle') ?>
      <div class="adm-row2" style="grid-template-columns:2fr 1fr">
        <div><label for="b-link">Liên kết của nút <span class="text-muted">– để trống nếu không cần nút</span></label>
          <input class="<?= $cls('link_url') ?>" id="b-link" name="link_url" value="<?= e($val('link_url')) ?>" maxlength="255" placeholder="/products?sport=bong-da"><?= $err('link_url') ?></div>
        <div><label for="b-btn">Chữ trên nút</label><input class="<?= $cls('button_text') ?>" id="b-btn" name="button_text" value="<?= e($val('button_text')) ?>" maxlength="40" placeholder="Xem ngay"><?= $err('button_text') ?></div>
      </div>
      <div class="adm-row2" style="grid-template-columns:1fr 1fr">
        <div><label for="b-from">Bắt đầu hiển thị <span class="text-muted">(không bắt buộc)</span></label><input class="<?= $cls('starts_at') ?>" id="b-from" type="datetime-local" name="starts_at" value="<?= e($hasOld ? old('starts_at') : $dtl($row['starts_at'] ?? null)) ?>"><?= $err('starts_at') ?></div>
        <div><label for="b-to">Ngừng hiển thị <span class="text-muted">(không bắt buộc)</span></label><input class="<?= $cls('ends_at') ?>" id="b-to" type="datetime-local" name="ends_at" value="<?= e($hasOld ? old('ends_at') : $dtl($row['ends_at'] ?? null)) ?>"><?= $err('ends_at') ?></div>
      </div>
      <label class="adm-check"><input type="checkbox" name="is_active" value="1" <?= $active ? 'checked' : '' ?>><span>Hiển thị trên trang chủ</span></label>
      <div class="adm-formfoot"><button class="sz-btn sz-btn-primary" type="submit"><?= $editing ? 'Lưu banner' : 'Thêm banner' ?></button><a class="sz-btn sz-btn-ghost" href="<?= e(url('/admin/banners')) ?>">Hủy</a></div>
    </form>
  </section>
  <div class="adm-stack"><section class="adm-card"><h2>Kích thước đề nghị</h2>
    <ul class="adm-tips"><li><b>1920 × 1000 px</b> (tỉ lệ khoảng 2:1), JPG hoặc WEBP, dưới 500 KB.</li><li>Banner phủ toàn chiều rộng; trên màn hình rộng ảnh bị cắt bớt phía trên/dưới, trên điện thoại bị cắt hai bên và giữ phần bên phải.</li><li>Đặt chủ thể (giày, người mẫu) ở giữa hoặc bên phải, chừa khoảng 35% phía dưới cho tiêu đề và nút.</li><li>Đường dẫn liên kết chỉ nhận trang trong website, bắt đầu bằng <code>/</code>.</li></ul></section></div>
</div>
