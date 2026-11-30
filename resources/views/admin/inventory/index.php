<?php $q = array_filter($f, fn($v) => $v !== ''); $stateLabel = ['' => 'Tất cả', 'low' => 'Sắp hết', 'out' => 'Hết hàng', 'ok' => 'Ổn định']; ?>
<div class="kpis">
  <div class="kpi"><small>Số biến thể (size + màu)</small><strong><?= number_format((int) ($sum['total'] ?? 0)) ?></strong></div>
  <div class="kpi"><small>Tổng số lượng trong kho</small><strong><?= number_format((int) ($sum['units'] ?? 0)) ?></strong></div>
  <div class="kpi warn"><small>Sắp hết hàng</small><strong><?= number_format((int) ($sum['low_n'] ?? 0)) ?></strong></div>
  <div class="kpi warn"><small>Đã hết hàng</small><strong><?= number_format((int) ($sum['out_n'] ?? 0)) ?></strong></div>
</div>

<section class="adm-card">
  <form class="adm-filters" method="get" action="<?= e(url('/admin/inventory')) ?>">
    <div><label for="iq">Tìm kiếm</label><input class="sz-input" id="iq" name="q" value="<?= e($f['q']) ?>" placeholder="Tên, mã sản phẩm hoặc SKU" maxlength="80"></div>
    <div><label for="is">Tình trạng</label><select class="sz-input" id="is" name="state"><?php foreach ($stateLabel as $k => $l): ?><option value="<?= $k ?>" <?= $f['state'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="go"><button class="sz-btn sz-btn-dark" type="submit">Lọc</button><?php if ($q): ?><a class="sz-btn sz-btn-ghost" href="<?= e(url('/admin/inventory')) ?>">Xóa lọc</a><?php endif; ?></div>
  </form>

  <?php if ($res['items']): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th>Sản phẩm</th><th>SKU</th><th>Màu / Size</th><th class="num">Tồn kho</th><th class="num">Ngưỡng</th><th>Tình trạng</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($res['items'] as $v):
      $st = (int) $v['stock_qty']; $th = (int) $v['low_stock_threshold'];
      [$lbl, $cls] = $st === 0 ? ['Hết hàng', 'is-bad'] : ($st <= $th ? ['Sắp hết', 'is-warn'] : ['Ổn định', 'is-ok']); ?>
      <tr>
        <td><?= e($v['name']) ?><br><small class="text-muted"><?= e($v['code']) ?></small></td>
        <td><?= e($v['sku']) ?></td>
        <td><?= e($v['color_name']) ?> · <?= e($v['size_name']) ?></td>
        <td class="num"><b><?= number_format($st) ?></b></td>
        <td class="num"><?= $th ?></td>
        <td><span class="sz-badge <?= $cls ?>"><?= $lbl ?></span><?= (int) $v['is_active'] ? '' : ' <span class="sz-badge">Đang tắt</span>' ?></td>
        <td class="num"><a class="adm-link" href="<?= e(url('/admin/inventory/' . (int) $v['id'])) ?>">Chi tiết</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="adm-count"><?= number_format($res['total']) ?> biến thể · trang <?= $res['page'] ?>/<?= $res['pages'] ?></p>
  <?= partial('admin/_pager', ['page' => $res['page'], 'pages' => $res['pages'], 'base' => '/admin/inventory', 'query' => $q]) ?>
  <?php else: ?><p class="empty">Không có biến thể nào khớp bộ lọc.</p><?php endif; ?>
</section>
