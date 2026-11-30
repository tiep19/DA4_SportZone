<?php
/** Tab Hình ảnh. Cần: $p, $images, $opts, $variants, $canEdit. */
use App\Services\ProductAdminService as S;
$pid = (int) $p['id'];
$inVariants = array_unique(array_map(static fn($v) => (int) $v['color_id'], $variants));
?>
<?php if ($canEdit): ?>
<section class="adm-card">
  <div class="adm-cardhead"><h2>Tải ảnh lên</h2><span class="text-muted"><?= count($images) ?>/<?= S::MAX_IMAGES ?> ảnh</span></div>
  <form method="post" action="<?= e(url('/admin/products/' . $pid . '/images')) ?>" enctype="multipart/form-data" class="adm-form" data-loading data-upload>
    <?= csrf_field() ?>
    <label class="adm-drop" for="up-files" data-drop>
      <strong>Kéo thả ảnh vào đây hoặc bấm để chọn</strong>
      <span>JPG, PNG, WEBP, AVIF · tối đa 5 MB mỗi ảnh · tối đa 10 ảnh mỗi lượt · tối thiểu 80×80 px</span>
      <input id="up-files" type="file" name="images[]" accept="image/jpeg,image/png,image/webp,image/avif" multiple data-max-mb="5" data-max-files="10">
    </label>
    <div class="adm-previews" id="upPreview" aria-live="polite"></div>
    <div class="adm-row2">
      <div><label for="up-color">Ảnh thuộc màu</label>
        <select class="sz-input" id="up-color" name="color_id"><option value="">Ảnh chung (hiện với mọi màu)</option>
          <?php foreach ($opts['colors'] as $c): ?><option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?><?= in_array((int) $c['id'], $inVariants, true) ? ' ✓ có biến thể' : '' ?></option><?php endforeach; ?></select></div>
      <div><label for="up-alt">Mô tả ảnh (alt) <span class="text-muted">– để trống để tự tạo</span></label><input class="sz-input" id="up-alt" name="alt" maxlength="200"></div>
    </div>
    <div class="adm-formfoot"><button class="sz-btn sz-btn-primary" type="submit">Tải lên</button><span class="adm-help" id="upMsg" role="status"></span></div>
    <div class="adm-help">Gán ảnh theo màu để trang chi tiết tự đổi bộ ảnh khi khách chọn màu. Ảnh đầu tiên của sản phẩm tự thành ảnh chính (hiện ở thẻ sản phẩm).</div>
  </form>
</section>
<?php endif; ?>

<section class="adm-card" style="margin-top:20px">
  <div class="adm-cardhead"><h2>Thư viện ảnh</h2></div>
  <?php if ($images): ?>
  <div class="adm-gallery">
    <?php foreach ($images as $i): $iid = (int) $i['id']; $u = '/admin/products/' . $pid . '/images/' . $iid; ?>
    <figure class="adm-gi <?= (int) $i['is_primary'] ? 'is-primary' : '' ?>">
      <a href="<?= e(upload_url($i['path'])) ?>" target="_blank" rel="noopener" class="adm-gimg"><img src="<?= e(upload_url($i['path'])) ?>" alt="<?= e($i['alt'] ?? '') ?>" loading="lazy" width="240" height="240"></a>
      <figcaption>
        <div class="adm-gbadges"><?= (int) $i['is_primary'] ? '<span class="sz-badge is-ok">Ảnh chính</span>' : '' ?><span class="sz-badge"><?= $i['color_name'] ? e($i['color_name']) : 'Ảnh chung' ?></span></div>
        <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url($u)) ?>" class="adm-gform" data-loading><?= csrf_field() ?>
          <input class="sz-input adm-cell" name="alt" value="<?= e($i['alt'] ?? '') ?>" maxlength="200" placeholder="Mô tả ảnh" aria-label="Mô tả ảnh">
          <select class="sz-input adm-cell" name="color_id" aria-label="Màu"><option value="">Ảnh chung</option><?php foreach ($opts['colors'] as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $i['color_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
          <button class="sz-btn sz-btn-ghost is-sm" type="submit">Lưu</button>
        </form>
        <div class="adm-gactions">
          <?php if (!(int) $i['is_primary']): ?><form method="post" action="<?= e(url($u . '/primary')) ?>" data-loading><?= csrf_field() ?><button class="adm-linkbtn" type="submit">★ Đặt làm ảnh chính</button></form><?php endif; ?>
          <form method="post" action="<?= e(url($u . '/move')) ?>" class="adm-inline"><?= csrf_field() ?><input type="hidden" name="dir" value="up"><button class="adm-linkbtn" type="submit" title="Đưa lên trước trong nhóm màu" aria-label="Đưa lên trước">←</button></form>
          <form method="post" action="<?= e(url($u . '/move')) ?>" class="adm-inline"><?= csrf_field() ?><input type="hidden" name="dir" value="down"><button class="adm-linkbtn" type="submit" title="Đưa ra sau trong nhóm màu" aria-label="Đưa ra sau">→</button></form>
          <form method="post" action="<?= e(url($u . '/delete')) ?>" class="adm-inline" data-confirm="Xóa ảnh này khỏi sản phẩm?" data-confirm-title="Xóa ảnh"><?= csrf_field() ?><button class="adm-linkbtn is-danger" type="submit">Xóa</button></form>
        </div>
        <?php endif; ?>
      </figcaption>
    </figure>
    <?php endforeach; ?>
  </div>
  <?php else: ?><p class="empty">Chưa có ảnh nào. Website sẽ hiện ảnh tạm cho đến khi bạn tải ảnh lên.</p><?php endif; ?>
</section>
