<?php $s = $cfg['state']; ?>
<div class="sz-page"><div class="sz-wrap-wide">
  <p class="eyebrow"><b>Trình thiết kế áo</b></p>
  <h1><?= $designId ? 'Chỉnh sửa thiết kế' : 'Thiết kế áo mới' ?></h1>
  <?php if ($locked): ?>
  <div class="sz-alert" role="status"><svg class="i" aria-hidden="true"><use href="#i-alert-circle"/></svg><div>Thiết kế này đã được gửi yêu cầu in nên chỉ để xem, không thể chỉnh sửa. Hãy <a class="sz-link" href="<?= e(url('/custom-design')) ?>">tạo thiết kế mới</a> nếu muốn thay đổi.</div></div>
  <?php endif; ?>
  <noscript><div class="sz-alert bad"><div>Trình thiết kế cần bật JavaScript để hoạt động.</div></div></noscript>

  <div class="dz" id="dz" data-cfg="<?= e(json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-locked="<?= $locked ? '1' : '0' ?>">
    <section class="dz-stage" aria-label="Xem trước">
      <div class="dz-tabs" role="tablist" aria-label="Mặt áo">
        <button type="button" role="tab" aria-selected="true" data-view="front">Mặt trước</button>
        <button type="button" role="tab" aria-selected="false" data-view="back">Mặt sau</button>
        <button type="button" role="tab" aria-selected="false" data-view="sleeves">Tay áo</button>
      </div>
      <div class="dz-canvas"><canvas id="dzCanvas" width="600" height="700" role="img" aria-label="Xem trước áo thiết kế"></canvas></div>
      <ul class="dz-warn" id="dzWarn" role="status" hidden></ul>
      <p class="dz-hint">Màu trên màn hình có thể lệch so với áo thật. Vui lòng xem bảng màu mẫu trước khi chọn.</p>
      <p class="dz-price">Giá tham khảo <b id="dzPrice">—</b> / áo <small>(báo giá chính thức do cửa hàng gửi)</small></p>
    </section>

    <form class="dz-panel" id="dzForm" novalidate autocomplete="off">
      <input type="hidden" name="design_id" value="<?= (int) $designId ?>">
      <fieldset class="dz-sec"><legend>Tên thiết kế</legend>
        <input class="sz-input" id="dzName" name="name" value="<?= e($s['name']) ?>" maxlength="120" aria-label="Tên thiết kế" required>
      </fieldset>

      <fieldset class="dz-sec"><legend>Mẫu áo</legend>
        <div class="dz-chips" id="dzTemplates">
          <?php foreach ($cfg['templates'] as $t): ?>
          <label class="dz-chip"><?php if (!empty($t['preview_image'])): ?><img class="dz-chip-img" src="<?= e(upload_url($t['preview_image'])) ?>" alt="" width="56" height="56" loading="lazy"><?php endif; ?><input type="radio" name="template_id" value="<?= (int) $t['id'] ?>" data-style="<?= e($t['style']) ?>" <?= !empty($t['preview_image']) ? 'data-photo="' . e(upload_url($t['preview_image'])) . '"' : '' ?> <?= !empty($t['back_image']) ? 'data-back="' . e(upload_url($t['back_image'])) . '"' : '' ?> <?= (int) $t['id'] === (int) $s['template_id'] ? 'checked' : '' ?>><span><?= e($t['name']) ?></span></label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <fieldset class="dz-sec"><legend>Màu sắc</legend>
        <div class="dz-colors">
          <div><label for="dzPrimary">Màu chính</label><input type="color" id="dzPrimary" name="primary_color" value="<?= e($s['primary']) ?>"></div>
          <div><label for="dzSecondary">Màu phụ</label><input type="color" id="dzSecondary" name="secondary_color" value="<?= e($s['secondary']) ?>"></div>
        </div>
        <div class="dz-swatches" id="dzSwatches" aria-label="Gợi ý phối màu">
          <?php foreach ([['#2563EB', '#FFFFFF'], ['#101B35', '#FF6B35'], ['#DC2626', '#FFFFFF'], ['#16A34A', '#FFFFFF'], ['#FACC15', '#101B35'], ['#FFFFFF', '#2563EB'], ['#111111', '#FFFFFF'], ['#7C3AED', '#FACC15']] as [$a, $b]): ?>
          <button type="button" data-p="<?= $a ?>" data-s="<?= $b ?>" aria-label="Phối màu <?= $a ?> và <?= $b ?>" style="background:linear-gradient(135deg,<?= $a ?> 50%,<?= $b ?> 50%)"></button>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <fieldset class="dz-sec"><legend>Cổ áo và chất liệu</legend>
        <div class="dz-chips">
          <?php foreach ($cfg['collars'] as $c): ?>
          <label class="dz-chip"><input type="radio" name="collar_id" value="<?= (int) $c['id'] ?>" data-code="<?= e($c['code']) ?>" <?= (int) $c['id'] === (int) $s['collar_id'] ? 'checked' : '' ?>><span><?= e($c['name']) ?><?= $c['adjust'] > 0 ? ' (+' . e(money($c['adjust'])) . ')' : '' ?></span></label>
          <?php endforeach; ?>
        </div>
        <label class="dz-lab" for="dzMaterial">Chất liệu vải</label>
        <select class="sz-input" id="dzMaterial" name="material_id">
          <?php foreach ($cfg['materials'] as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) $m['id'] === (int) $s['material_id'] ? 'selected' : '' ?>><?= e($m['name']) ?><?= $m['adjust'] > 0 ? ' (+' . e(money($m['adjust'])) . ')' : '' ?></option><?php endforeach; ?>
        </select>
      </fieldset>

      <fieldset class="dz-sec"><legend>Chữ và số</legend>
        <label class="dz-lab" for="dzTeam">Tên đội (in mặt trước)</label>
        <input class="sz-input" id="dzTeam" name="team_name" value="<?= e($s['team']) ?>" maxlength="30" placeholder="Ví dụ: CTUT FC">
        <div class="sz-row2">
          <div><label class="dz-lab" for="dzBack">Tên in lưng (xem thử)</label><input class="sz-input" id="dzBack" name="back_name" value="<?= e($s['back_name']) ?>" maxlength="20" placeholder="Ví dụ: NAM"></div>
          <div><label class="dz-lab" for="dzNumber">Số áo (xem thử)</label><input class="sz-input" id="dzNumber" name="number" value="<?= e($s['number']) ?>" maxlength="2" inputmode="numeric" placeholder="10"></div>
        </div>
        <label class="dz-check"><input type="checkbox" id="dzFrontNum" name="front_number" value="1" <?= $s['front_number'] ? 'checked' : '' ?>> In số áo ở mặt trước</label>
        <p class="dz-hint">Tên và số của từng cầu thủ sẽ nhập ở bước gửi yêu cầu; ở đây chỉ để xem thử kiểu chữ.</p>
      </fieldset>

      <fieldset class="dz-sec"><legend>Logo</legend>
        <input class="sz-input" type="file" id="dzLogo" name="logo" accept="image/png,image/jpeg,image/webp" aria-label="Tải logo lên">
        <p class="dz-hint">PNG, JPG hoặc WEBP, tối đa 2 MB. Nên dùng ảnh nền trong suốt.</p>
        <div class="sz-row2">
          <div><label class="dz-lab" for="dzLogoPos">Vị trí</label>
            <select class="sz-input" id="dzLogoPos" name="logo_position"><?php foreach ($cfg['positions'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $s['logo_position'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
          <div><label class="dz-lab" for="dzLogoScale">Kích thước</label><input type="range" id="dzLogoScale" name="logo_scale" min="40" max="160" step="5" value="<?= (int) $s['logo_scale'] ?>"></div>
        </div>
        <button class="sz-btn sz-btn-ghost is-sm" type="button" id="dzLogoRemove" hidden>Xóa logo</button>
      </fieldset>

      <div class="dz-errors" id="dzErr" role="alert" hidden></div>
      <div class="dz-actions">
        <?php if (!$locked): ?><button class="sz-btn sz-btn-primary" type="submit" id="dzSave">Lưu thiết kế</button><?php endif; ?>
        <a class="sz-btn sz-btn-dark" id="dzRequest" href="<?= e($cfg['requestUrl'] ?? '#') ?>" <?= $designId ? '' : 'hidden' ?>>Gửi yêu cầu in áo<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
        <a class="sz-btn sz-btn-ghost" href="<?= e(url('/custom-design/designs')) ?>">Thiết kế của tôi</a>
      </div>
    </form>
  </div>
</div></div>
<?php \App\Core\View::push('scripts'); ?><script src="<?= e(asset('js/designer.js')) ?>"></script><?php \App\Core\View::end(); ?>
