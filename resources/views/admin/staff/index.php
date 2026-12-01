<section class="adm-card">
  <h2>Cấp quyền nhân viên</h2>
  <p class="text-muted">Nhập email tài khoản khách đã đăng ký, rồi chọn vai trò.</p>
  <form method="post" action="<?= e(url('/admin/staff')) ?>" class="adm-inline" novalidate data-loading>
    <?= csrf_field() ?>
    <input class="sz-input" type="email" name="email" placeholder="Email tài khoản" required maxlength="150">
    <select class="sz-input" name="role_id" required>
      <option value="">Chọn vai trò</option>
      <?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>"><?= e($role['name']) ?></option><?php endforeach; ?>
    </select>
    <button class="sz-btn sz-btn-dark" type="submit">Cấp quyền</button>
  </form>
</section>

<section class="adm-card">
  <h2>Danh sách nhân viên</h2>
  <?php if ($staff): ?>
  <div class="adm-scroll"><table class="adm-table">
    <thead><tr><th>Họ tên</th><th>Email</th><th>Vai trò</th><th>Thao tác</th></tr></thead>
    <tbody>
    <?php foreach ($staff as $s): ?>
      <tr>
        <td><?= e($s['full_name']) ?><?= (int) $s['id'] === $me ? ' <small class="text-muted">(bạn)</small>' : '' ?></td>
        <td><?= e($s['email']) ?></td>
        <td><?= e($s['role_name']) ?></td>
        <td class="adm-actions">
          <?php if ((int) $s['id'] !== $me): ?>
          <form class="adm-inline" method="post" action="<?= e(url('/admin/staff/' . (int) $s['id'] . '/role')) ?>"><?= csrf_field() ?>
            <select class="sz-input" name="role_id"><?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>" <?= (int) $role['id'] === (int) $s['role_id'] ? 'selected' : '' ?>><?= e($role['name']) ?></option><?php endforeach; ?></select>
            <button class="adm-linkbtn" type="submit">Đổi vai trò</button>
          </form>
          <form class="adm-inline" method="post" action="<?= e(url('/admin/staff/' . (int) $s['id'] . '/remove')) ?>" data-confirm="Gỡ quyền nhân viên của tài khoản này?"><?= csrf_field() ?>
            <button class="adm-linkbtn is-danger" type="submit">Gỡ quyền</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?><p class="text-muted mb-0">Chưa có nhân viên nào.</p><?php endif; ?>
</section>
