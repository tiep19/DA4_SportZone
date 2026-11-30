<?php
/** Phân trang dùng chung cho admin. Cần: $page, $pages, $base (đường dẫn), $query (mảng tham số lọc hiện có, không gồm page). */
if ($pages <= 1) { return; }
$href = fn(int $p) => url($base) . '?' . http_build_query(array_filter($query + ['page' => $p], fn($v) => $v !== '' && $v !== null));
$from = max(1, $page - 2); $to = min($pages, $page + 2);
?>
<nav class="adm-pager" aria-label="Phân trang">
  <?php if ($page > 1): ?><a href="<?= e($href($page - 1)) ?>" rel="prev">‹ Trước</a><?php endif; ?>
  <?php if ($from > 1): ?><a href="<?= e($href(1)) ?>">1</a><?php if ($from > 2): ?><span>…</span><?php endif; endif; ?>
  <?php for ($i = $from; $i <= $to; $i++): ?><a href="<?= e($href($i)) ?>" <?= $i === $page ? 'class="on" aria-current="page"' : '' ?>><?= $i ?></a><?php endfor; ?>
  <?php if ($to < $pages): ?><?php if ($to < $pages - 1): ?><span>…</span><?php endif; ?><a href="<?= e($href($pages)) ?>"><?= $pages ?></a><?php endif; ?>
  <?php if ($page < $pages): ?><a href="<?= e($href($page + 1)) ?>" rel="next">Sau ›</a><?php endif; ?>
</nav>
