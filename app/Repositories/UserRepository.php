<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

final class UserRepository
{
    public function findByEmail(string $email): ?array
    {
        return Database::first('SELECT u.*, r.code AS role_code, r.is_staff FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ? AND u.deleted_at IS NULL', [mb_strtolower($email)]);
    }

    public function findById(int $id): ?array
    {
        return Database::first('SELECT u.*, r.code AS role_code, r.is_staff FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND u.deleted_at IS NULL', [$id]);
    }

    public function createCustomer(array $data): int
    {
        $roleId = (int) Database::value("SELECT id FROM roles WHERE code = 'customer'");
        return Database::insert('users', [
            'role_id' => $roleId, 'full_name' => $data['full_name'], 'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null, 'password_hash' => password_hash($data['password'], PASSWORD_DEFAULT), 'status' => 'active',
        ]);
    }

    public function recordFailedLogin(int $id, int $max, int $lockMinutes): bool
    {
        $failed = (int) Database::value('SELECT failed_logins FROM users WHERE id = ?', [$id]) + 1;
        if ($failed >= $max) {
            Database::update('users', ['failed_logins' => 0, 'locked_until' => date('Y-m-d H:i:s', time() + $lockMinutes * 60)], 'id = ?', [$id]);
            return true;
        }
        Database::update('users', ['failed_logins' => $failed], 'id = ?', [$id]);
        return false;
    }

    public function recordLogin(int $id, string $ip): void
    {
        Database::update('users', ['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => now(), 'last_login_ip' => $ip], 'id = ?', [$id]);
    }

    public function updatePassword(int $id, string $password): void
    {
        Database::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'failed_logins' => 0, 'locked_until' => null], 'id = ?', [$id]);
    }

    public function updateProfile(int $id, array $data): void
    {
        Database::update('users', [
            'full_name' => $data['full_name'], 'phone' => $data['phone'] ?? null,
            'gender' => $data['gender'] ?? null, 'birthday' => $data['birthday'] ?? null,
        ], 'id = ?', [$id]);
    }
}
