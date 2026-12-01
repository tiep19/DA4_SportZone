<section class="adm-card">
  <p><a class="adm-link" href="<?= e(url('/admin/jersey-templates')) ?>">← Danh sách mẫu áo</a></p>
  <?php if ($t['preview_image']): ?><p><img src="<?= e(upload_url($t['preview_image'])) ?>" alt="Ảnh hiện tại" width="240" height="240" style="object-fit:contain;background:#fff;border:1px solid #ddd"></p><?php endif; ?>
  <form method="post" action="<?= e(url('/admin/jersey-templates/' . (int) $t['id'])) ?>" enctype="multipart/form-data" novalidate data-loading>
    <?= csrf_field() ?>
    <div class="sz-field"><label for="tp-img">Ảnh áo trắng mặt trước (JPG, PNG hoặc WEBP, tối thiểu 600 px). Nên chụp tỷ lệ khoảng 6:7, áo nằm giữa khung và khớp với hình minh họa</label>
      <input class="sz-input" id="tp-img" type="file" name="preview_image" accept="image/png,image/jpeg,image/webp"></div>
    <div class="sz-field"><label for="tp-back">Ảnh áo trắng mặt sau (tùy chọn, cùng tỷ lệ và khung với mặt trước)</label>
      <input class="sz-input" id="tp-back" type="file" name="back_image" accept="image/png,image/jpeg,image/webp">
      <?php if (!empty($t['back_image'])): ?><small class="text-muted">Đã có ảnh mặt sau. Tải ảnh mới để thay thế.</small><?php endif; ?></div>
    <div class="sz-field"><label for="tp-price">Giá cơ bản (đồng)</label>
      <input class="sz-input" id="tp-price" type="number" min="0" name="base_price" required value="<?= (int) $t['base_price'] ?>"></div>
    <div class="sz-field"><label for="tp-desc">Mô tả ngắn</label>
      <input class="sz-input" id="tp-desc" maxlength="255" name="description" value="<?= e((string) $t['description']) ?>"></div>
    <label><input type="checkbox" name="is_active" value="1" <?= (int) $t['is_active'] === 1 ? 'checked' : '' ?>> Đang bán</label>
    <p><button class="sz-btn sz-btn-dark" type="submit">Lưu mẫu áo</button></p>
  </form>
</section>
