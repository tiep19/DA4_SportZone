<?php
/** Tab Thông số kỹ thuật. Cần: $p, $specs, $canEdit. */
$rows = $specs ?: [];
while (count($rows) < 3) { $rows[] = ['spec_key' => '', 'spec_value' => '']; }
?>
<section class="adm-card">
  <div class="adm-cardhead"><h2>Thông số kỹ thuật</h2><span class="text-muted">Tối đa 30 dòng</span></div>
  <p class="adm-note">Hiện thành bảng ở trang chi tiết sản phẩm (ví dụ: Chất liệu, Xuất xứ, Trọng lượng). Dòng để trống hoàn toàn sẽ được bỏ qua.</p>
  <form method="post" action="<?= e(url('/admin/products/' . (int) $p['id'] . '/specs')) ?>" class="adm-form" data-loading data-specs>
    <?= csrf_field() ?>
    <datalist id="specKeys"><?php foreach (['Chất liệu', 'Xuất xứ', 'Trọng lượng', 'Kích thước', 'Công nghệ', 'Màu sắc', 'Đế ngoài', 'Độ ôm', 'Hướng dẫn bảo quản'] as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?></datalist>
    <fieldset <?= $canEdit ? '' : 'disabled' ?> class="adm-fieldset">
      <div id="specRows">
        <?php foreach ($rows as $r): ?>
        <div class="adm-specrow"><input class="sz-input" name="spec_key[]" list="specKeys" value="<?= e($r['spec_key']) ?>" maxlength="80" placeholder="Tên thông số" aria-label="Tên thông số">
          <input class="sz-input" name="spec_value[]" value="<?= e($r['spec_value']) ?>" maxlength="255" placeholder="Giá trị" aria-label="Giá trị">
          <button type="button" class="adm-linkbtn is-danger" data-spec-remove aria-label="Xóa dòng">Xóa</button></div>
        <?php endforeach; ?>
      </div>
      <?php if ($canEdit): ?><div class="adm-formfoot"><button type="button" class="sz-btn sz-btn-ghost is-sm" id="specAdd">+ Thêm dòng</button><button class="sz-btn sz-btn-primary" type="submit">Lưu thông số</button></div><?php endif; ?>
    </fieldset>
  </form>
</section>
