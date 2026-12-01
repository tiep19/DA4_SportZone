<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/** Khách hàng (vai trò không phải nhân viên) và nhân viên (vai trò is_staff = 1). */
final class AdminUserService
{
    public const PER_PAGE = 20;

    public function customers(string $q, int $page): array
    {
        $where = 'r.is_staff = 0 AND u.deleted_at IS NULL';
        $p = [];
        if ($q !== '') { $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; $p = ["%$q%", "%$q%", "%$q%"]; }
        $total = (int) Database::value("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE $where", $p);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $items = Database::select(
            "SELECT u.id, u.full_name, u.email, u.phone, u.status, u.last_login_at, u.created_at
             FROM users u JOIN roles r ON r.id = u.role_id WHERE $where
             ORDER BY u.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $p);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function customer(int $id): ?array
    {
        $u = Database::first(
            'SELECT u.id, u.full_name, u.email, u.phone, u.status, u.last_login_at, u.created_at
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.is_staff = 0 AND u.deleted_at IS NULL', [$id]);
        if (!$u) { return null; }
        $u['orders'] = (int) Database::value("SELECT COUNT(*) FROM orders WHERE user_id = ? AND status <> 'cancelled'", [$id]);
        $u['spent'] = (float) Database::value("SELECT COALESCE(SUM(total), 0) FROM orders WHERE user_id = ? AND status = 'delivered'", [$id]);
        $u['recent'] = Database::select('SELECT order_code, placed_at, status, total FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 10', [$id]);
        return $u;
    }

    public function setCustomerStatus(int $id, string $action, int $adminId): void
    {
        if ($id === $adminId) { throw new AdminException('Bạn không thể khóa chính tài khoản của mình.'); }
        if (!$this->customer($id)) { throw new AdminException('Không tìm thấy khách hàng.'); }
        $status = match ($action) { 'lock' => 'locked', 'unlock' => 'active', default => throw new AdminException('Thao tác không hợp lệ.') };
        Database::update('users', ['status' => $status, 'locked_until' => null, 'failed_logins' => 0], 'id = ?', [$id]);
        ActivityLogger::log('customer.' . $status, 'user', $id, ($status === 'locked' ? 'Khóa' : 'Mở khóa') . ' tài khoản khách', $adminId);
    }

    public function staffRoles(): array
    {
        return Database::select('SELECT id, name, code FROM roles WHERE is_staff = 1 ORDER BY id');
    }

    public function staff(): array
    {
        return Database::select(
            'SELECT u.id, u.full_name, u.email, u.status, r.name AS role_name, r.id AS role_id
             FROM users u JOIN roles r ON r.id = u.role_id WHERE r.is_staff = 1 AND u.deleted_at IS NULL ORDER BY u.id');
    }

    /** Nâng một tài khoản khách thành nhân viên theo email. */
    public function addStaffByEmail(string $email, int $roleId, int $adminId): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new AdminException('Email không đúng định dạng.'); }
        $this->assertStaffRole($roleId);
        $u = Database::first('SELECT u.id, r.is_staff FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? AND u.deleted_at IS NULL', [$email]);
        if (!$u) { throw new AdminException('Không tìm thấy tài khoản với email này. Người đó cần đăng ký trước.'); }
        if ((int) $u['is_staff'] === 1) { throw new AdminException('Tài khoản này đã là nhân viên. Dùng chức năng đổi vai trò.'); }
        Database::update('users', ['role_id' => $roleId], 'id = ?', [(int) $u['id']]);
        ActivityLogger::log('staff.added', 'user', (int) $u['id'], 'Cấp quyền nhân viên', $adminId);
    }

    public function changeStaffRole(int $id, int $roleId, int $adminId): void
    {
        if ($id === $adminId) { throw new AdminException('Bạn không thể đổi vai trò của chính mình.'); }
        $this->assertStaffRole($roleId);
        if (!$this->isStaff($id)) { throw new AdminException('Không tìm thấy nhân viên.'); }
        Database::update('users', ['role_id' => $roleId], 'id = ?', [$id]);
        ActivityLogger::log('staff.role_changed', 'user', $id, 'Đổi vai trò nhân viên', $adminId);
    }

    /** Gỡ quyền nhân viên: đưa về vai trò khách hàng đầu tiên. */
    public function removeStaff(int $id, int $adminId): void
    {
        if ($id === $adminId) { throw new AdminException('Bạn không thể gỡ quyền của chính mình.'); }
        if (!$this->isStaff($id)) { throw new AdminException('Không tìm thấy nhân viên.'); }
        $customerRole = (int) Database::value('SELECT id FROM roles WHERE is_staff = 0 ORDER BY id LIMIT 1');
        Database::update('users', ['role_id' => $customerRole], 'id = ?', [$id]);
        ActivityLogger::log('staff.removed', 'user', $id, 'Gỡ quyền nhân viên', $adminId);
    }

    private function isStaff(int $id): bool
    {
        return (bool) Database::value('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.is_staff = 1', [$id]);
    }

    private function assertStaffRole(int $roleId): void
    {
        if (!Database::value('SELECT COUNT(*) FROM roles WHERE id = ? AND is_staff = 1', [$roleId])) {
            throw new AdminException('Vai trò không hợp lệ.');
        }
    }
}
