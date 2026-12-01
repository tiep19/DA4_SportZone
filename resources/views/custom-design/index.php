<div class="sz-page"><div class="sz-wrap-wide">
  <section class="cd-hero">
    <div>
      <p class="eyebrow"><b>In áo theo yêu cầu</b></p>
      <h1>Áo đấu mang tên đội bạn</h1>
      <p class="lead">Chọn mẫu, phối màu, thêm tên – số – logo ngay trên trình thiết kế rồi gửi yêu cầu. Cửa hàng xem thiết kế và báo giá trực tiếp, bạn chỉ xác nhận khi ưng ý.</p>
      <div class="cd-cta">
        <a class="sz-btn sz-btn-primary" href="#mau-ao">Chọn mẫu để thiết kế<svg class="i" aria-hidden="true"><use href="#i-arrow-right"/></svg></a>
        <?php if (auth()->check()): ?><a class="sz-btn sz-btn-ghost" href="<?= e(url('/custom-design/designs')) ?>">Thiết kế của tôi</a><a class="sz-btn sz-btn-ghost" href="<?= e(url('/custom-design/requests')) ?>">Yêu cầu đã gửi</a>
        <?php else: ?><a class="sz-btn sz-btn-ghost" href="<?= e(url('/login')) ?>">Đăng nhập để lưu thiết kế</a><?php endif; ?>
      </div>
    </div>
    <ol class="cd-steps" aria-label="Quy trình">
      <li><b>1</b><span><strong>Chọn mẫu</strong>Kiểu áo trơn, sọc, chéo hoặc chia đôi.</span></li>
      <li><b>2</b><span><strong>Thiết kế</strong>Màu sắc, cổ áo, chất liệu, tên đội, số áo, logo.</span></li>
      <li><b>3</b><span><strong>Gửi yêu cầu</strong>Danh sách cầu thủ: tên, số, size, số lượng.</span></li>
      <li><b>4</b><span><strong>Nhận báo giá</strong>Xác nhận trên website, cửa hàng bắt đầu sản xuất.</span></li>
    </ol>
  </section>

  <section id="mau-ao" class="cd-block">
    <h2>Chọn mẫu áo</h2>
    <?php if ($templates): ?>
    <ul class="cd-grid">
      <?php foreach ($templates as $t): ?>
      <li class="cd-card">
        <a href="<?= e(url('/custom-design/new/' . $t['slug'])) ?>" aria-label="Thiết kế với mẫu <?= e($t['name']) ?>">
          <span class="frame"><img src="<?= e(upload_url($t['preview_image'])) ?>" alt="Mẫu áo <?= e($t['name']) ?>" width="300" height="350" loading="lazy"></span>
          <span class="cd-card-body"><b><?= e($t['name']) ?></b><small><?= e($t['sport_name'] ?? 'Mọi môn') ?><?= (int) $t['min_quantity'] > 1 ? ' · từ ' . (int) $t['min_quantity'] . ' áo' : '' ?></small>
            <small><?= e($t['description'] ?? '') ?></small><span class="cd-price">Từ <?= e(money($t['base_price'])) ?> / áo</span></span>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><p class="empty">Chưa có mẫu áo nào.</p><?php endif; ?>
    <p class="cd-note">Giá hiển thị là giá tham khảo mỗi áo (đã gồm in tên, số, logo cơ bản). Báo giá chính thức theo số lượng và chi tiết thiết kế do cửa hàng gửi sau khi nhận yêu cầu.</p>
  </section>
</div></div>
