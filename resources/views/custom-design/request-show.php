<?php
use App\Services\PrintingService as P;
$expired = $q['quote_valid_until'] !== null && $q['quote_valid_until'] < date('Y-m-d');
$canCancel = in_array($q['status'], ['submitted', 'reviewing', 'quoted'], true);
$steps = ['submitted' => 'Đã gửi', 'reviewing' => 'Xem xét', 'quoted' => 'Báo giá', 'customer_approved' => 'Bạn đồng ý', 'in_production' => 'Sản xuất', 'completed' => 'Hoàn thành'];
$order = array_keys($steps); $cur = array_search($q['status'], $order, true);
?>
<div class="sz-page"><div class="sz-wrap-wide">
  <p class="eyebrow"><b>Yêu cầu in áo</b></p>
  <h1><?= e($q['request_code']) ?></h1>
  <p class="mb-4"><?= P::badge($q['status']) ?> <span class="text-muted">gửi lúc <?= e(format_datetime($q['created_at'])) ?></span></p>

  <?php if ($cur !== false): ?>
  <ol class="rq-steps" aria-label="Tiến độ"><?php foreach ($order as $i => $k): ?><li class="<?= $i < $cur ? 'done' : ($i === $cur ? 'now' : '') ?>"><?= e($steps[$k]) ?></li><?php endforeach; ?></ol>
  <?php endif; ?>

  <div class="rq">
    <div class="rq-main">
      <?php if ($q['quoted_total'] !== null && !in_array($q['status'], ['rejected', 'cancelled'], true)): ?>
      <section class="sz-panel rq-quote">
        <h2>Báo giá</h2>
        <dl class="cart-sum">
          <div><dt>Đơn giá</dt><dd><?= e(money($q['quoted_unit_price'])) ?> / áo</dd></div>
          <div><dt>Số lượng</dt><dd><?= (int) $q['quantity'] ?> áo</dd></div>
          <div class="grand"><dt>Tổng</dt><dd><?= e(money($q['quoted_total'])) ?></dd></div>
        </dl>
        <?php if ($q['quote_note']): ?><p><?= e($q['quote_note']) ?></p><?php endif; ?>
        <?php if ($q['quote_valid_until']): ?><p class="<?= $expired ? 'cart-warn' : 'text-muted' ?>">Hiệu lực đến <?= e(format_datetime($q['quote_valid_until'], 'd/m/Y')) ?><?= $expired ? ' (đã hết hạn)' : '' ?></p><?php endif; ?>
        <?php if ($q['status'] === 'quoted' && !$expired): ?>
        <form method="post" action="<?= e(url('/custom-design/requests/' . (int) $q['id'] . '/approve')) ?>" data-confirm="Đồng ý báo giá <?= e(money($q['quoted_total'])) ?>? Cửa hàng sẽ bắt đầu sản xuất theo thiết kế này." data-confirm-title="Đồng ý báo giá"><?= csrf_field() ?><button class="sz-btn sz-btn-primary" type="submit">Đồng ý báo giá</button></form>
        <?php endif; ?>
      </section>
      <?php endif; ?>
      <?php if ($q['status'] === 'rejected'): ?><section class="sz-panel"><h2>Yêu cầu bị từ chối</h2><p><?= e($q['admin_note'] ?? '') ?></p></section><?php endif; ?>

      <section class="sz-panel"><h2>Danh sách áo (<?= (int) $q['quantity'] ?>)</h2>
        <div class="adm-scroll"><table class="rq-table ro"><thead><tr><th>Tên</th><th>Số</th><th>Size</th><th>SL</th></tr></thead><tbody>
          <?php foreach ($items as $i): ?><tr><td><?= e($i['player_name'] ?? '—') ?></td><td><?= e($i['player_number'] ?? '—') ?></td><td><?= e($i['size_name']) ?></td><td><?= (int) $i['quantity'] ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      </section>

      <section class="sz-panel"><h2>Lịch sử</h2>
        <ol class="adm-timeline cd-timeline">
          <?php foreach (array_reverse($history) as $h): ?><li><div><?= $h['from_status'] ? P::badge($h['from_status']) . ' → ' : '' ?><?= P::badge($h['to_status']) ?></div><small class="text-muted"><?= e(format_datetime($h['created_at'])) ?></small><?php if ($h['note']): ?><p><?= e($h['note']) ?></p><?php endif; ?></li><?php endforeach; ?>
        </ol>
      </section>
    </div>
    <aside class="sz-panel rq-side">
      <h2>Thiết kế</h2>
      <span class="frame cd-prev"><img src="<?= e(upload_url($q['preview_image'])) ?>" alt="Xem trước <?= e($q['design_name']) ?>" width="360" height="210"></span>
      <p><b><?= e($q['design_name']) ?></b></p>
      <dl class="adm-facts cd-facts">
        <div><dt>Mẫu</dt><dd><?= e($q['template_name'] ?? '—') ?></dd></div>
        <div><dt>Chất liệu</dt><dd><?= e($q['material_name'] ?? '—') ?></dd></div>
        <div><dt>Cổ áo</dt><dd><?= e($q['collar_name'] ?? '—') ?></dd></div>
        <div><dt>Màu</dt><dd><span class="cd-dot" style="background:<?= e($q['primary_color']) ?>"></span> <?= e($q['primary_color']) ?> · <span class="cd-dot" style="background:<?= e($q['secondary_color']) ?>"></span> <?= e($q['secondary_color']) ?></dd></div>
        <?php if ($q['team_name']): ?><div><dt>Tên đội</dt><dd><?= e($q['team_name']) ?></dd></div><?php endif; ?>
        <?php if ($asset): ?><div><dt>Logo</dt><dd><?= e(\App\Services\DesignService::POSITIONS[$asset['position']] ?? $asset['position']) ?></dd></div><?php endif; ?>
        <div><dt>Liên hệ</dt><dd><?= e($q['contact_name']) ?> · <?= e($q['contact_phone']) ?></dd></div>
      </dl>
      <?php if ($q['customer_note']): ?><p class="text-muted"><b>Ghi chú:</b> <?= e($q['customer_note']) ?></p><?php endif; ?>
      <?php if ($canCancel): ?>
      <form method="post" action="<?= e(url('/custom-design/requests/' . (int) $q['id'] . '/cancel')) ?>" data-confirm="Hủy yêu cầu in áo <?= e($q['request_code']) ?>?" data-confirm-title="Hủy yêu cầu"><?= csrf_field() ?><button class="sz-btn sz-btn-ghost" type="submit">Hủy yêu cầu</button></form>
      <?php endif; ?>
      <p class="cart-note"><a class="sz-link" href="<?= e(url('/custom-design/requests')) ?>">Tất cả yêu cầu</a></p>
    </aside>
  </div>
</div></div>
