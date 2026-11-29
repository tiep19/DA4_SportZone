<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Integrations\Mail\MailerFactory;
use App\Repositories\UserRepository;

final class AuthService
{
    // Hash giả để thời gian phản hồi giống nhau dù email có tồn tại hay không (chống dò tài khoản).
    private const DUMMY_HASH = '$2y$10$usesomesillystringforsaleuoJEdgDeXBRmsHFiVTVF5Nq1GvJ1uS';

    public function __construct(private UserRepository $users = new UserRepository()) {}

    /** @return array{ok:bool,message?:string,user?:array} */
    public function attempt(string $email, string $password, string $ip): array
    {
        $cfg = config('app.auth');
        $user = $this->users->findByEmail(trim($email));
        if (!$user) {
            password_verify($password, self::DUMMY_HASH);
            Logger::security('Đăng nhập sai (email không tồn tại)', ['ip' => $ip]);
            return ['ok' => false, 'message' => 'Email hoặc mật khẩu không đúng.'];
        }
        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            return ['ok' => false, 'message' => 'Tài khoản tạm khóa do nhập sai nhiều lần. Vui lòng thử lại sau ' . date('H:i', strtotime($user['locked_until'])) . '.'];
        }
        if ($user['status'] !== 'active') {
            return ['ok' => false, 'message' => 'Tài khoản đang bị khóa. Vui lòng liên hệ cửa hàng để được hỗ trợ.'];
        }
        if (!password_verify($password, $user['password_hash'])) {
            $locked = $this->users->recordFailedLogin((int) $user['id'], (int) $cfg['max_failed_logins'], (int) $cfg['lock_minutes']);
            Logger::security('Đăng nhập sai mật khẩu', ['user' => $user['id'], 'ip' => $ip, 'locked' => $locked]);
            return ['ok' => false, 'message' => $locked
                ? 'Bạn đã nhập sai quá ' . $cfg['max_failed_logins'] . ' lần. Tài khoản bị khóa ' . $cfg['lock_minutes'] . ' phút.'
                : 'Email hoặc mật khẩu không đúng.'];
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) { $this->users->updatePassword((int) $user['id'], $password); }
        $this->users->recordLogin((int) $user['id'], $ip);
        Auth::instance()->login($user);
        ActivityLogger::log('auth.login', 'user', (int) $user['id'], 'Đăng nhập', (int) $user['id']);
        return ['ok' => true, 'user' => $user];
    }

    public function register(array $data): int
    {
        $id = $this->users->createCustomer($data);
        $user = $this->users->findById($id);
        Auth::instance()->login($user);
        ActivityLogger::log('auth.register', 'user', $id, 'Đăng ký tài khoản mới', $id);
        return $id;
    }

    public function logout(): void
    {
        ActivityLogger::log('auth.logout', 'user', auth()->id());
        Auth::instance()->logout();
    }

    /** Luôn trả về như nhau dù email có tồn tại hay không. Giới hạn 5 yêu cầu / 15 phút / IP. */
    public function sendResetLink(string $email, string $ip): bool
    {
        $recent = (int) Database::value('SELECT COUNT(*) FROM password_resets WHERE ip_address = ? AND created_at > ?', [$ip, date('Y-m-d H:i:s', time() - 900)]);
        if ($recent >= 5) { return false; }
        $user = $this->users->findByEmail(trim($email));
        if (!$user || $user['status'] !== 'active') { return true; }   // không tiết lộ email có tồn tại hay không
        Database::execute('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [now(), $user['id']]);
        $token = bin2hex(random_bytes(32));
        $ttl = (int) config('app.auth.reset_ttl_minutes', 60);
        Database::insert('password_resets', [
            'user_id' => $user['id'], 'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() + $ttl * 60), 'ip_address' => $ip,
        ]);
        $link = url('/reset-password/' . $token);
        $html = '<p>Xin chào ' . e($user['full_name']) . ',</p><p>Bạn vừa yêu cầu đặt lại mật khẩu tại SPORTZONE. '
            . 'Nhấn vào liên kết bên dưới (hiệu lực ' . $ttl . ' phút):</p><p><a href="' . e($link) . '">' . e($link) . '</a></p>'
            . '<p>Nếu không phải bạn, hãy bỏ qua email này.</p>';
        MailerFactory::make()->send($user['email'], 'Đặt lại mật khẩu SPORTZONE', $html);
        ActivityLogger::log('auth.reset_requested', 'user', (int) $user['id'], 'Yêu cầu đặt lại mật khẩu', (int) $user['id']);
        return true;
    }

    public function findValidReset(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) { return null; }
        return Database::first('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?', [hash('sha256', $token), now()]);
    }

    public function resetPassword(string $token, string $newPassword): bool
    {
        $row = $this->findValidReset($token);
        if (!$row) { return false; }
        Database::transaction(function () use ($row, $newPassword) {
            $this->users->updatePassword((int) $row['user_id'], $newPassword);
            Database::update('password_resets', ['used_at' => now()], 'id = ?', [$row['id']]);
        });
        ActivityLogger::log('auth.password_reset', 'user', (int) $row['user_id'], 'Đặt lại mật khẩu qua email', (int) $row['user_id']);
        return true;
    }
}
