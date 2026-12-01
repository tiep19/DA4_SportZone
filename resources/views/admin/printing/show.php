<?php
use App\Services\PrintingService as P;
use App\Services\DesignService;
$st = $q['status']; $manage = can('printing.manage');
$expired = $q['quote_valid_until'] !== null && $q['quote_valid_until'] < date('Y-m-d');
$j = json_decode((string) $q['design_json'], true) ?: [];
?>
<p class="adm-back"><a class="adm-link" href="<?= e(url('/admin/printing')) ?>">‹ Danh sách yêu cầu in</a></p>
<div class="adm-head">
  <div><h2 class="adm-h"><?= e($q['request_code']) ?></h2><p class="text-muted mb-0">Gửi lúc <?= e(format_datetime($q['created_at'])) ?><?= $q['handler_name'] ? ' · phụ trách: ' . e($q['handler_name']) : '' ?></p></div>
  <div class="badges"><?= P::badge($st) ?></div>
</div>

<div class="adm-grid2">
  <div class="adm-stack">
    <section class="adm-card"><h2>Thiết kế: <?= e($q['design_name']) ?></h2>
      <img class="adm-prev" src="<?= e(upload_url($q['preview_image'])) ?>" alt="Xem trước thiết kế (mặt trước và mặt sau)" width="520" height="303">
      <dl class="adm-facts mt-3">
        <div><dt>Mẫu</dt><dd><?= e($q['template_name'] ?? '—') ?><?= $q['sport_name'] ? ' · ' . e($q['sport_name']) : '' ?></dd></div>
        <div><dt>Chất liệu</dt><dd><?= e($q['material_name'] ?? '—') ?></dd></div>
        <div><dt>Cổ áo</dt><dd><?= e($q['collar_name'] ?? '—') ?></dd></div>
        <div><dt>Màu</dt><dd><span class="adm-dot" style="background:<?= e($q['primary_color']) ?>"></span> <?= e($q['primary_color']) ?> (chính) · <span class="adm-dot" style="background:<?= e($q['secondary_color']) ?>"></span> <?= e($q['secondary_color']) ?> (phụ)</dd></div>
        <?php if ($q['team_name']): ?><div><dt>Tên đội</dt><dd><?= e($q['team_name']) ?></dd></div><?php endif; ?>
        <?php if (!empty($j['text']['front_number'])): ?><div><dt>Số mặt trước</dt><dd>Có in số áo ở mặt trước</dd></div><?php endif; ?>
        <?php if ($asset): ?><div><dt>Logo</dt><dd><?= e(DesignService::POSITIONS[$asset['position']] ?? $asset['position']) ?> · <?= e($asset['original_name']) ?> (<?= number_format($asset['size_bytes'] / 1024, 0) ?> KB)
          <a href="<?= e(upload_url($asset['stored_path'])) ?>" target="_blank" rel="noopener"><img class="adm-logo" src="<?= e(upload_url($asset['stored_path'])) ?>" alt="Logo khách tải lên" loading="lazy"></a></dd></div><?php endif; ?>
      </dl>
    </section>

    <section class="adm-card"><h2>Danh sách áo (<?= (int) $q['quantity'] ?>)</h2>
      <div class="adm-scroll"><table class="adm-table"><thead><tr><th>Tên in lưng</th><th>Số áo</th><th>Size</th><th class="num">Số lượng</th></tr></thead><tbody>
        <?php foreach ($items as $i): ?><tr><td><?= e($i['player_name'] ?? '—') ?></td><td><?= e($i['player_number'] ?? '—') ?></td><td><?= e($i['size_name']) ?></td><td class="num"><?= (int) $i['quantity'] ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    </section>

    <section class="adm-card"><h2>Lịch sử</h2>
      <ol class="adm-timeline">
        <?php foreach (array_reverse($history) as $h): ?><li><div><?= $h['from_status'] ? P::badge($h['from_status']) . ' → ' : '' ?><?= P::badge($h['to_status']) ?></div><small class="text-muted"><?= e(format_datetime($h['created_at'])) ?> · <?= e($h['full_name'] ?? 'Hệ thống') ?></small><?php if ($h['note']): ?><p><?= e($h['note']) ?></p><?php endif; ?></li><?php endforeach; ?>
      </ol>
    </section>
  </div>

  <div class="adm-stack">
    <section class="adm-card"><h2>Xử lý</h2>
      <?php if (!$manage): ?><p class="text-muted mb-0">Bạn chỉ có quyền xem yêu cầu này.</p>
      <?php elseif (in_array($st, ['completed', 'rejected', 'cancelled'], true)): ?><p class="text-muted mb-0">Yêu cầu đã kết thúc (<?= e(P::label($st)) ?>).<?= $q['admin_note'] && $st === 'rejected' ? ' Lý do: ' . e($q['admin_note']) : '' ?></p>
      <?php else: $act = fn(string $a) => url('/admin/printing/' . (int) $q['id'] . '/' . $a); ?>
      <div class="adm-actions-row">
        <?php if ($st === 'submitted'): ?>
          <form method="post" action="<?= e($act('review')) ?>" class="adm-form" data-loading><?= csrf_field() ?><input type="hidden" name="from" value="<?= e($st) ?>"><button class="sz-btn sz-btn-primary" type="submit">Bắt đầu xem xét thiết kế</button></form>
        <?php endif; ?>
        <?php if (in_array($st, ['reviewing', 'quoted'], true)): ?>
          <form method="post" action="<?= e($act('quote')) ?>" class="adm-form" data-loading><?= csrf_field() ?><input type="hidden" name="from" value="<?= e($st) ?>">
            <label for="qUnit">Đơn giá mỗi áo (₫)</label><input class="sz-input" id="qUnit" name="unit_price" type="number" min="1000" max="10000000" step="1000" value="<?= (int) ($q['quoted_unit_price'] ?? 0) ?: '' ?>" required>
            <label for="qValid">Báo giá có hiệu lực đến</label><input class="sz-input" id="qValid" name="valid_until" type="date" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+90 days')) ?>" value="<?= e($q['quote_valid_until'] && $q['quote_valid_until'] >= date('Y-m-d') ? $q['quote_valid_until'] : date('Y-m-d', strtotime('+14 days'))) ?>" required>
            <label for="qNote">Ghi chú báo giá</label><input class="sz-input" id="qNote" name="quote_note" maxlength="500" value="<?= e($q['quote_note'] ?? '') ?>" placeholder="Ví dụ: đã gồm in tên, số và logo ngực">
            <p class="text-muted small mb-2">Tổng tiền = đơn giá × <?= (int) $q['quantity'] ?> áo, hệ thống tự tính.</p>
            <button class="sz-btn sz-btn-primary" type="submit"><?= $st === 'quoted' ? 'Gửi lại báo giá' : 'Gửi báo giá' ?></button></form>
        <?php endif; ?>
        <?php if ($st === 'customer_approved'): ?>
          <form method="post" action="<?= e($act('produce')) ?>" class="adm-form" data-loading><?= csrf_field() ?><input type="hidden" name="from" value="<?= e($st) ?>"><p class="mb-2">Khách đã đồng ý báo giá <b><?= e(money($q['quoted_total'])) ?></b>.</p><button class="sz-btn sz-btn-primary" type="submit">Bắt đầu sản xuất</button></form>
        <?php endif; ?>
        <?php if ($st === 'in_production'): ?>
          <form method="post" action="<?= e($act('complete')) ?>" class="adm-form" data-loading data-confirm="Xác nhận đã sản xuất xong và sẵn sàng giao khách?" data-confirm-title="Hoàn thành"><?= csrf_field() ?><input type="hidden" name="from" value="<?= e($st) ?>"><button class="sz-btn sz-btn-primary" type="submit">Đánh dấu hoàn thành</button></form>
        <?php endif; ?>
        <?php if (in_array($st, ['submitted', 'reviewing', 'quoted'], true)): ?>
          <details class="adm-cancel"><summary>Từ chối yêu cầu</summary>
            <form method="post" action="<?= e($act('reject')) ?>" class="adm-form" data-loading data-confirm="Từ chối yêu cầu <?= e($q['request_code']) ?>? Khách sẽ được thông báo." data-confirm-title="Từ chối yêu cầu"><?= csrf_field() ?><input type="hidden" name="from" value="<?= e($st) ?>">
              <label for="rReason">Lý do</label><input class="sz-input" id="rReason" name="reason" maxlength="255" required placeholder="Ví dụ: logo không đủ độ phân giải để in">
              <button class="sz-btn sz-btn-ghost adm-danger" type="submit">Từ chối</button></form>
          </details>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </section>

    <?php if ($q['quoted_total'] !== null): ?>
    <section class="adm-card"><h2>Báo giá hiện tại</h2>
      <dl class="adm-sum"><div><dt>Đơn giá</dt><dd><?= e(money($q['quoted_unit_price'])) ?></dd></div><div><dt>Số lượng</dt><dd><?= (int) $q['quantity'] ?></dd></div><div class="grand"><dt>Tổng</dt><dd><?= e(money($q['quoted_total'])) ?></dd></div></dl>
      <?php if ($q['quote_note']): ?><p class="mt-2 mb-1"><?= e($q['quote_note']) ?></p><?php endif; ?>
      <?php if ($q['quote_valid_until']): ?><p class="mb-0 <?= $expired ? 'text-danger' : 'text-muted' ?>">Hiệu lực đến <?= e(format_datetime($q['quote_valid_until'], 'd/m/Y')) ?><?= $expired ? ' (đã hết hạn)' : '' ?></p><?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="adm-card"><h2>Khách hàng</h2>
      <dl class="adm-facts">
        <div><dt>Họ tên</dt><dd><?= e($q['contact_name']) ?></dd></div>
        <div><dt>Điện thoại</dt><dd><?= e($q['contact_phone']) ?></dd></div>
        <?php if ($q['contact_email']): ?><div><dt>Email</dt><dd><?= e($q['contact_email']) ?></dd></div><?php endif; ?>
        <?php if ($q['customer_note']): ?><div><dt>Ghi chú</dt><dd><?= e($q['customer_note']) ?></dd></div><?php endif; ?>
      </dl>
    </section>
  </div>
</div>
