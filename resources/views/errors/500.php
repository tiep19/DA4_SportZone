<section class="sz-error-page"><div class="sz-wrap"><div class="grid">
  <div><div class="code" aria-hidden="true">500</div></div>
  <div><p class="eyebrow"><b>Lỗi 500</b></p><h1>Hệ thống đang gặp sự cố.</h1><p>Chúng tôi đã ghi nhận lỗi. Vui lòng thử lại sau ít phút.</p>
    <a class="sz-btn sz-btn-primary" href="<?= e(url('/')) ?>">Về trang chủ<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
    <?php if (!empty($debug)): ?><pre class="sz-debug"><?= e($debug->getMessage()) ?>\n<?= e($debug->getFile()) ?>:<?= (int) $debug->getLine() ?>\n\n<?= e($debug->getTraceAsString()) ?></pre><?php endif; ?>
  </div></div></div></section>
