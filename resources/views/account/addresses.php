<?php
$isEdit = !empty($edit);
$v = fn(string $k, string $d = '') => e((string) ($edit[$k] ?? $d));
?>
<div class="sz-page"><div class="sz-wrap">
  <p class="eyebrow"><b>Tài khoản</b></p>
  <h1>Sổ địa chỉ</h1>
  <p class="text-muted"><?= count($items) ?> / <?= (int) $max ?> địa chỉ đã lưu. Địa chỉ mặc định sẽ được điền sẵn khi thanh toán.</p>

  <?php if ($items): ?>
  <div class="addr-grid">
    <?php foreach ($items as $a): ?>
    <article class="addr-card<?= (int) $a['is_default'] === 1 ? ' is-default' : '' ?>">
      <header>
        <strong><?= e($a['receiver_name']) ?></strong>
        <?php if ((int) $a['is_default'] === 1): ?><span class="sz-badge is-ok">Mặc định</span><?php endif; ?>
      </header>
      <p class="addr-phone"><?= e($a['phone']) ?></p>
      <p class="addr-text"><?= e($a['address_line']) ?>, <?= e($a['ward_text']) ?>, <?= e($a['province_name']) ?></p>
      <div class="addr-actions">
        <a class="sz-btn" href="<?= e(url('/account/addresses?edit=' . (int) $a['id'])) ?>#addrForm">Sửa</a>
        <?php if ((int) $a['is_default'] !== 1): ?>
        <form method="post" action="<?= e(url('/account/addresses/' . (int) $a['id'] . '/default')) ?>"><?= csrf_field() ?><button class="sz-btn" type="submit">Đặt mặc định</button></form>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/account/addresses/' . (int) $a['id'] . '/delete')) ?>" data-confirm="Xóa địa chỉ này khỏi sổ địa chỉ?"><?= csrf_field() ?><button class="sz-btn wish-remove" type="submit">Xóa</button></form>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <p class="addr-empty">Bạn chưa lưu địa chỉ nào. Điền form bên dưới để thêm địa chỉ đầu tiên.</p>
  <?php endif; ?>

  <section class="addr-form" id="addrForm">
    <h2><?= $isEdit ? 'Sửa địa chỉ' : 'Thêm địa chỉ mới' ?></h2>
    <form method="post" action="<?= e(url('/account/addresses')) ?>" novalidate data-loading>
      <?= csrf_field() ?>
      <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
      <div class="sz-row2">
        <div class="sz-field"><label for="ad-name">Người nhận</label>
          <input class="sz-input" id="ad-name" name="receiver_name" required maxlength="120" value="<?= $v('receiver_name') ?>"></div>
        <div class="sz-field"><label for="ad-phone">Số điện thoại</label>
          <input class="sz-input" id="ad-phone" name="phone" type="tel" required maxlength="20" value="<?= $v('phone') ?>" placeholder="0912345678"></div>
      </div>
      <div class="sz-row2">
        <div class="sz-field"><label for="ad-prov">Tỉnh / Thành phố</label>
          <select class="sz-input" id="ad-prov" name="province_id" required>
            <option value="">— Chọn —</option>
            <?php foreach ($provinces as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (int) ($edit['province_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="sz-field"><label for="ad-ward">Phường / Xã</label>
          <input class="sz-input" id="ad-ward" name="ward_text" required maxlength="120" value="<?= $v('ward_text') ?>"></div>
      </div>
      <div class="sz-field"><label for="ad-line">Số nhà, tên đường</label>
        <input class="sz-input" id="ad-line" name="address_line" required maxlength="255" value="<?= $v('address_line') ?>"></div>
      <?php if (!$isEdit || (int) ($edit['is_default'] ?? 0) !== 1): ?>
      <label class="addr-check"><input type="checkbox" name="is_default" value="1"> Đặt làm địa chỉ mặc định</label>
      <?php endif; ?>
      <p class="addr-submit">
        <button class="sz-btn sz-btn-dark" type="submit"><?= $isEdit ? 'Lưu thay đổi' : 'Lưu địa chỉ' ?></button>
        <?php if ($isEdit): ?><a class="sz-btn" href="<?= e(url('/account/addresses')) ?>">Hủy sửa</a><?php endif; ?>
      </p>
    </form>
  </section>
</div></div>
