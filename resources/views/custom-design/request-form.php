<?php
$old = old('players', null);
$rows = is_array($old) && $old ? array_values($old) : [['name' => $prefill['name'], 'number' => $prefill['number'], 'size_id' => '', 'qty' => 1]];
$f = fn(string $k) => e(old($k, $prefill[$k] ?? ''));
$inv = fn(string $k) => has_error($k) ? ' is-invalid' : '';
$err = fn(string $k) => has_error($k) ? '<div class="sz-error" role="alert">' . e(error_for($k)) . '</div>' : '';
$rowErrors = []; foreach (\App\Core\Session::allErrors() as $k => $v) { if (str_starts_with((string) $k, 'players.')) { $rowErrors[] = is_array($v) ? ($v[0] ?? '') : $v; } }
?>
<div class="sz-page"><div class="sz-wrap-wide">
  <p class="eyebrow"><b>Gửi yêu cầu in áo</b></p>
  <h1>Danh sách áo cần in</h1>
  <form method="post" action="<?= e(url('/custom-design/designs/' . (int) $d['id'] . '/request')) ?>" id="rqForm" class="rq" novalidate data-loading data-min="<?= (int) $min ?>" data-estimate="<?= (int) ($estimate ?? 0) ?>">
    <?= csrf_field() ?>
    <div class="rq-main">
      <section class="sz-panel">
        <h2>Cầu thủ và số lượng</h2>
        <p class="dz-hint">Mỗi dòng là một kiểu in: tên, số áo, size và số lượng. Để trống tên/số nếu muốn áo trơn. Tên sẽ được in IN HOA.</p>
        <div class="adm-scroll"><table class="rq-table" id="rqTable">
          <thead><tr><th>Tên in lưng</th><th>Số áo</th><th>Size</th><th>Số lượng</th><th><span class="sr-only">Xóa dòng</span></th></tr></thead>
          <tbody id="rqRows">
          <?php foreach ($rows as $i => $p): ?>
            <tr>
              <td><input class="sz-input" name="players[<?= $i ?>][name]" value="<?= e($p['name'] ?? '') ?>" maxlength="40" aria-label="Tên cầu thủ dòng <?= $i + 1 ?>"></td>
              <td><input class="sz-input" name="players[<?= $i ?>][number]" value="<?= e($p['number'] ?? '') ?>" maxlength="3" inputmode="numeric" aria-label="Số áo dòng <?= $i + 1 ?>"></td>
              <td><select class="sz-input" name="players[<?= $i ?>][size_id]" aria-label="Size dòng <?= $i + 1 ?>"><option value="">Size</option><?php foreach ($sizes as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (string) ($p['size_id'] ?? '') === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></td>
              <td><input class="sz-input" name="players[<?= $i ?>][qty]" value="<?= e($p['qty'] ?? 1) ?>" maxlength="3" inputmode="numeric" aria-label="Số lượng dòng <?= $i + 1 ?>"></td>
              <td><button type="button" class="rq-del" data-del aria-label="Xóa dòng">Xóa</button></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
        <button class="sz-btn sz-btn-ghost is-sm" type="button" id="rqAdd">Thêm dòng</button>
        <?= $err('players') ?>
        <?php foreach ($rowErrors as $m): ?><div class="sz-error" role="alert"><?= e($m) ?></div><?php endforeach; ?>
        <p class="rq-total">Tổng số áo: <b id="rqTotal">0</b><?php if ($min > 1): ?> <small>(mẫu này nhận từ <?= (int) $min ?> áo)</small><?php endif; ?></p>
      </section>

      <section class="sz-panel">
        <h2>Thông tin liên hệ</h2>
        <div class="sz-row2">
          <div class="sz-field"><label for="contact_name">Họ và tên</label><input class="sz-input<?= $inv('contact_name') ?>" id="contact_name" name="contact_name" value="<?= $f('contact_name') ?>" maxlength="120" required><?= $err('contact_name') ?></div>
          <div class="sz-field"><label for="contact_phone">Số điện thoại</label><input class="sz-input<?= $inv('contact_phone') ?>" id="contact_phone" name="contact_phone" type="tel" value="<?= $f('contact_phone') ?>" maxlength="20" required><?= $err('contact_phone') ?></div>
        </div>
        <div class="sz-field"><label for="contact_email">Email <span class="opt">(để nhận báo giá)</span></label><input class="sz-input<?= $inv('contact_email') ?>" id="contact_email" name="contact_email" type="email" value="<?= $f('contact_email') ?>" maxlength="150"><?= $err('contact_email') ?></div>
        <div class="sz-field mb-0"><label for="customer_note">Ghi chú <span class="opt">(thời gian cần nhận áo, yêu cầu đặc biệt…)</span></label><textarea class="sz-input<?= $inv('customer_note') ?>" id="customer_note" name="customer_note" rows="3" maxlength="1000" style="height:auto;padding:12px 14px"><?= e(old('customer_note')) ?></textarea><?= $err('customer_note') ?></div>
      </section>
    </div>

    <aside class="sz-panel rq-side">
      <h2>Thiết kế</h2>
      <span class="frame cd-prev"><img src="<?= e(upload_url($d['preview_image'])) ?>" alt="Xem trước <?= e($d['name']) ?>" width="360" height="210"></span>
      <p><b><?= e($d['name']) ?></b><br><small class="text-muted"><?= e($d['template_name'] ?? '') ?></small></p>
      <?php if ($estimate): ?><dl class="cart-sum"><div><dt>Giá tham khảo / áo</dt><dd><?= e(money($estimate)) ?></dd></div><div><dt>Tạm tính (<span id="rqCount">0</span> áo)</dt><dd id="rqEst">—</dd></div></dl>
      <p class="cart-note">Đây là ước tính. Báo giá chính thức sẽ do cửa hàng gửi sau khi xem thiết kế và danh sách của bạn; bạn chỉ phải trả tiền sau khi đồng ý báo giá.</p><?php endif; ?>
      <button class="sz-btn sz-btn-primary co-go" type="submit">Gửi yêu cầu báo giá<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></button>
      <p class="cart-note"><a class="sz-link" href="<?= e(url('/custom-design/designs/' . (int) $d['id'])) ?>">Quay lại trình thiết kế</a></p>
    </aside>
  </form>
</div></div>
<?php \App\Core\View::push('scripts'); ?><script src="<?= e(asset('js/printing-request.js')) ?>"></script><?php \App\Core\View::end(); ?>
