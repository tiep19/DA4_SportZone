<div class="sz-page"><div class="sz-wrap-wide">
  <p class="eyebrow"><b>In áo theo yêu cầu</b></p>
  <h1>Thiết kế của tôi</h1>
  <div class="cd-cta mb-4"><a class="sz-btn sz-btn-primary" href="<?= e(url('/custom-design')) ?>">Tạo thiết kế mới</a><a class="sz-btn sz-btn-ghost" href="<?= e(url('/custom-design/requests')) ?>">Yêu cầu đã gửi</a></div>
  <?php if (!$designs): ?>
    <div class="cart-empty"><h2>Chưa có thiết kế nào</h2><p>Chọn một mẫu áo, phối màu, thêm tên – số – logo rồi lưu lại.</p><a class="sz-btn sz-btn-primary" href="<?= e(url('/custom-design')) ?>">Bắt đầu thiết kế</a></div>
  <?php else: ?>
  <ul class="cd-mine">
    <?php foreach ($designs as $d): ?>
    <li class="cd-mine-item">
      <a class="frame cd-prev" href="<?= e(url('/custom-design/designs/' . (int) $d['id'])) ?>"><img src="<?= e(upload_url($d['preview_image'])) ?>" alt="Xem trước <?= e($d['name']) ?>" width="360" height="210" loading="lazy"></a>
      <div class="cd-mine-body">
        <h2><?= e($d['name']) ?></h2>
        <p class="text-muted"><?= e($d['template_name'] ?? '') ?> · cập nhật <?= e(format_datetime($d['updated_at'], 'd/m/Y')) ?></p>
        <?php if ($d['last_request_status']): ?><p>Yêu cầu gần nhất: <?= \App\Services\PrintingService::badge($d['last_request_status']) ?> <a class="sz-link" href="<?= e(url('/custom-design/requests/' . (int) $d['last_request_id'])) ?>">Xem</a></p><?php endif; ?>
        <div class="cd-actions">
          <a class="sz-btn sz-btn-ghost is-sm" href="<?= e(url('/custom-design/designs/' . (int) $d['id'])) ?>"><?= (int) $d['request_count'] > 0 ? 'Xem' : 'Chỉnh sửa' ?></a>
          <?php if (!$d['last_request_status'] || !in_array($d['last_request_status'], \App\Services\PrintingService::OPEN, true)): ?><a class="sz-btn sz-btn-dark is-sm" href="<?= e(url('/custom-design/designs/' . (int) $d['id'] . '/request')) ?>">Gửi yêu cầu in</a><?php endif; ?>
          <?php if ((int) $d['request_count'] === 0): ?>
          <form method="post" action="<?= e(url('/custom-design/designs/' . (int) $d['id'] . '/delete')) ?>" data-confirm="Xóa thiết kế “<?= e(str_limit($d['name'], 60)) ?>”? Thao tác này không hoàn tác được." data-confirm-title="Xóa thiết kế"><?= csrf_field() ?><button class="cart-remove-btn" type="submit">Xóa</button></form>
          <?php endif; ?>
        </div>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div></div>
