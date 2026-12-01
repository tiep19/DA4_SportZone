<?php
$isEdit = $c !== null;
$action = $isEdit ? url('/admin/coupons/' . (int) $c['id'] . '/edit') : url('/admin/coupons');
$v = fn(string $k, string $d = '') => e((string) ($c[$k] ?? $d));
$dt = fn(?string $s) => $s ? e(str_replace(' ', 'T', substr($s, 0, 16))) : '';
?>
<section class="adm-card">
  <form method="post" action="<?= e($isEdit ? url('/admin/coupons/' . (int) $c['id']) : url('/admin/coupons')) ?>" novalidate data-loading>
    <?= csrf_field() ?>
    <div class="sz-field"><label for="code">Mã (viết hoa, không dấu)</label>
      <input class="sz-input" id="code" name="code" maxlength="40" required value="<?= $v('code') ?>"></div>
    <div class="sz-field"><label for="description">Mô tả</label>
      <input class="sz-input" id="description" name="description" maxlength="255" value="<?= $v('description') ?>"></div>
    <div class="sz-field"><label for="discount_type">Loại giảm</label>
      <select class="sz-input" id="discount_type" name="discount_type">
        <option value="percent" <?= ($c['discount_type'] ?? 'percent') === 'percent' ? 'selected' : '' ?>>Theo phần trăm</option>
        <option value="fixed" <?= ($c['discount_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Số tiền cố định</option>
      </select></div>
    <div class="sz-field"><label for="discount_value">Giá trị (% hoặc đồng)</label>
      <input class="sz-input" id="discount_value" name="discount_value" type="number" min="1" required value="<?= $v('discount_value') ?>"></div>
    <div class="sz-field"><label for="max_discount">Mức giảm tối đa (chỉ với %, để trống nếu không giới hạn)</label>
      <input class="sz-input" id="max_discount" name="max_discount" type="number" min="1" value="<?= $v('max_discount') ?>"></div>
    <div class="sz-field"><label for="min_order_amount">Đơn tối thiểu (đồng)</label>
      <input class="sz-input" id="min_order_amount" name="min_order_amount" type="number" min="0" value="<?= $v('min_order_amount', '0') ?>"></div>
    <div class="sz-field"><label for="usage_limit">Tổng số lần dùng (để trống nếu không giới hạn)</label>
      <input class="sz-input" id="usage_limit" name="usage_limit" type="number" min="1" value="<?= $v('usage_limit') ?>"></div>
    <div class="sz-field"><label for="per_user_limit">Số lần dùng mỗi khách (để trống nếu không giới hạn)</label>
      <input class="sz-input" id="per_user_limit" name="per_user_limit" type="number" min="1" value="<?= $v('per_user_limit') ?>"></div>
    <div class="sz-field"><label for="starts_at">Bắt đầu</label>
      <input class="sz-input" id="starts_at" name="starts_at" type="datetime-local" required value="<?= $dt($c['starts_at'] ?? null) ?>"></div>
    <div class="sz-field"><label for="ends_at">Kết thúc</label>
      <input class="sz-input" id="ends_at" name="ends_at" type="datetime-local" required value="<?= $dt($c['ends_at'] ?? null) ?>"></div>
    <label><input type="checkbox" name="is_active" value="1" <?= !$isEdit || (int) $c['is_active'] === 1 ? 'checked' : '' ?>> Đang bật</label>
    <p><button class="sz-btn sz-btn-dark" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Tạo mã' ?></button>
      <a class="adm-link" href="<?= e(url('/admin/coupons')) ?>">Quay lại danh sách</a></p>
  </form>
</section>
