<?php
use App\Services\PrintingService as P;
$q = array_filter($f, fn($v) => $v !== '');
$tab = fn(string $s) => url('/admin/printing') . ($s !== '' ? '?' . http_build_query(['status' => $s] + array_diff_key($q, ['status' => 1])) : ($q ? '?' . http_build_query(array_diff_key($q, ['status' => 1])) : ''));
?>
<nav class="adm-tabs" aria-label="Lọc theo trạng thái">
  <a href="<?= e($tab('')) ?>" class="<?= $f['status'] === '' ? 'on' : '' ?>">Tất cả <em><?= number_format(array_sum($counts)) ?></em></a>
  <?php foreach (P::STATUS as $s => [$label]): ?><a href="<?= e($tab($s)) ?>" class="<?= $f['status'] === $s ? 'on' : '' ?>"><?= e($label) ?> <em><?= number_format($counts[$s] ?? 0) ?></em></a><?php endforeach; ?>
</nav>
<section class="adm-card">
  <form class="adm-filters" method="get" action="<?= e(url('/admin/printing')) ?>">
    <?php if ($f['status'] !== ''): ?><input type="hidden" name="status" value="<?= e($f['status']) ?>"><?php endif; ?>
    <div><label for="pq">Tìm kiếm</label><input class="sz-input" id="pq" name="q" value="<?= e($f['q']) ?>" placeholder="Mã yêu cầu, tên, SĐT, tên thiết kế, tên đội" maxlength="80"></div>
    <div class="go"><button class="sz-btn sz-btn-dark" type="submit">Lọc</button><?php if ($q): ?><a class="sz-btn sz-btn-ghost" href="<?= e(url('/admin/printing')) ?>">Xóa lọc</a><?php endif; ?></div>
  </form>
  <?php if ($res['items']): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th></th><th>Mã yêu cầu</th><th>Thiết kế</th><th>Khách hàng</th><th class="num">SL áo</th><th class="num">Báo giá</th><th>Trạng thái</th><th>Ngày gửi</th></tr></thead>
    <tbody>
    <?php foreach ($res['items'] as $r): ?>
      <tr>
        <td><img class="adm-thumb" src="<?= e(upload_url($r['preview_image'])) ?>" alt="" width="72" height="42" loading="lazy"></td>
        <td><a class="adm-link" href="<?= e(url('/admin/printing/' . (int) $r['id'])) ?>"><?= e($r['request_code']) ?></a></td>
        <td><?= e($r['design_name']) ?><?= $r['team_name'] ? '<br><small class="text-muted">' . e($r['team_name']) . '</small>' : '' ?></td>
        <td><?= e($r['contact_name']) ?><br><small class="text-muted"><?= e($r['contact_phone']) ?></small></td>
        <td class="num"><?= (int) $r['quantity'] ?></td>
        <td class="num"><?= $r['quoted_total'] !== null ? e(money($r['quoted_total'])) : '—' ?></td>
        <td><?= P::badge($r['status']) ?></td>
        <td><?= e(format_datetime($r['created_at'], 'd/m/Y H:i')) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="adm-count"><?= number_format($res['total']) ?> yêu cầu · trang <?= $res['page'] ?>/<?= $res['pages'] ?></p>
  <?= partial('admin/_pager', ['page' => $res['page'], 'pages' => $res['pages'], 'base' => '/admin/printing', 'query' => $q]) ?>
  <?php else: ?><p class="empty">Không có yêu cầu in áo nào khớp bộ lọc.</p><?php endif; ?>
</section>
