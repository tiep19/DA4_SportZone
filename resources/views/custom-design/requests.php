<div class="sz-page"><div class="sz-wrap-wide">
  <p class="eyebrow"><b>In áo theo yêu cầu</b></p>
  <h1>Yêu cầu in áo của tôi</h1>
  <div class="cd-cta mb-4"><a class="sz-btn sz-btn-primary" href="<?= e(url('/custom-design')) ?>">Thiết kế mới</a><a class="sz-btn sz-btn-ghost" href="<?= e(url('/custom-design/designs')) ?>">Thiết kế của tôi</a></div>
  <?php if (!$rows): ?><div class="cart-empty"><h2>Bạn chưa gửi yêu cầu nào</h2><p>Thiết kế áo rồi gửi yêu cầu để nhận báo giá.</p></div>
  <?php else: ?>
  <ul class="cd-mine">
    <?php foreach ($rows as $q): ?>
    <li class="cd-mine-item">
      <a class="frame cd-prev" href="<?= e(url('/custom-design/requests/' . (int) $q['id'])) ?>"><img src="<?= e(upload_url($q['preview_image'])) ?>" alt="" width="360" height="210" loading="lazy"></a>
      <div class="cd-mine-body">
        <h2><a href="<?= e(url('/custom-design/requests/' . (int) $q['id'])) ?>"><?= e($q['request_code']) ?></a></h2>
        <p><?= \App\Services\PrintingService::badge($q['status']) ?> <?= e($q['design_name']) ?> · <?= (int) $q['quantity'] ?> áo · gửi <?= e(format_datetime($q['created_at'], 'd/m/Y')) ?></p>
        <?php if ($q['quoted_total'] !== null && in_array($q['status'], ['quoted', 'customer_approved', 'in_production', 'completed'], true)): ?><p>Báo giá: <b><?= e(money($q['quoted_total'])) ?></b> (<?= e(money($q['quoted_unit_price'])) ?> / áo)</p><?php endif; ?>
        <a class="sz-btn sz-btn-ghost is-sm" href="<?= e(url('/custom-design/requests/' . (int) $q['id'])) ?>">Xem chi tiết</a>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div></div>
