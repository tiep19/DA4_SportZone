<?php
declare(strict_types=1);
namespace App\Core;

/** Xác thực + phân quyền. Quyền luôn đọc từ DB theo vai trò hiện tại của người dùng. */
final class Auth
{
    private static ?Auth $inst = null;
    private bool $loaded = false;
    private ?array $user = null;
    private ?array $perms = null;

    public static function instance(): self { return self::$inst ??= new self(); }
    public static function flush(): void { self::$inst = null; }

    public function user(): ?array
    {
        if ($this->loaded) { return $this->user; }
        $this->loaded = true;
        $id = Session::get('auth_id');
        if (!$id) { return null; }
        // Chống đánh cắp phiên cơ bản: dấu vân tay User-Agent phải khớp
        if (Session::get('auth_fp') !== self::fingerprint()) { $this->forget(); return null; }
        $row = Database::first(
            "SELECT u.id, u.full_name, u.email, u.phone, u.avatar, u.status, u.role_id,
                    r.code AS role_code, r.name AS role_name, r.is_staff
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.deleted_at IS NULL", [(int) $id]);
        if (!$row || $row['status'] !== 'active') { $this->forget(); return null; }
        return $this->user = $row;
    }

    private function forget(): void
    {
        Session::forget('auth_id'); Session::forget('auth_fp');
        $this->user = null;
    }

    private static function fingerprint(): string
    {
        return hash('sha256', substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255));
    }

    public function check(): bool { return $this->user() !== null; }
    public function guest(): bool { return !$this->check(); }
    public function id(): ?int { return $this->user()['id'] ?? null; }
    public function roleCode(): ?string { return $this->user()['role_code'] ?? null; }
    public function isStaff(): bool { return (bool) ($this->user()['is_staff'] ?? false); }

    public function login(array $user): void
    {
        Session::regenerate();           // chống session fixation
        Session::put('auth_id', (int) $user['id']);
        Session::put('auth_fp', self::fingerprint());
        $this->loaded = false; $this->user = null; $this->perms = null;
    }

    public function logout(): void
    {
        $this->forget();
        Session::destroy();
        self::flush();
    }

    /** @return string[] */
    public function permissions(): array
    {
        if ($this->perms !== null) { return $this->perms; }
        $u = $this->user();
        if (!$u) { return $this->perms = []; }
        $rows = Database::select(
            'SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?',
            [$u['role_id']]);
        return $this->perms = array_column($rows, 'code');
    }

    public function can(string $permission): bool
    {
        $u = $this->user();
        if (!$u) { return false; }
        if ($u['role_code'] === 'admin') { return true; }   // Admin: toàn quyền
        return in_array($permission, $this->permissions(), true);
    }
}
