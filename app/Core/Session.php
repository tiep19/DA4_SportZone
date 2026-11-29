<?php
declare(strict_types=1);
namespace App\Core;

/** Quản lý session an toàn, flash message, toast, old input. */
final class Session
{
    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || PHP_SAPI === 'cli') { return; }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        session_name((string) config('app.session.name', 'szsid'));
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        session_start();
        self::$started = true;

        $idle = (int) config('app.session.lifetime', 7200);
        if (isset($_SESSION['_last']) && time() - (int) $_SESSION['_last'] > $idle) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['_last'] = time();

        // Dữ liệu flash sống đúng 1 request kế tiếp
        $_SESSION['_old_prev']    = $_SESSION['_old_next'] ?? [];
        $_SESSION['_errors_prev'] = $_SESSION['_errors_next'] ?? [];
        $_SESSION['_old_next'] = [];
        $_SESSION['_errors_next'] = [];
    }

    public static function get(string $key, mixed $default = null): mixed { return $_SESSION[$key] ?? $default; }
    public static function put(string $key, mixed $value): void { $_SESSION[$key] = $value; }
    public static function forget(string $key): void { unset($_SESSION[$key]); }
    public static function has(string $key): bool { return isset($_SESSION[$key]); }

    public static function pull(string $key, mixed $default = null): mixed
    {
        $v = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);
        return $v;
    }

    public static function regenerate(): void { if (self::$started) { session_regenerate_id(true); } }

    public static function destroy(): void
    {
        if (!self::$started) { return; }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool) $p['secure'], (bool) $p['httponly']);
        }
        session_destroy();
        self::$started = false;
    }

    // ---- Toast (hiển thị bằng Bootstrap Toast ở layout) ----
    public static function toast(string $type, string $message): void
    {
        $_SESSION['_toasts'][] = ['type' => $type, 'message' => $message];
    }
    public static function pullToasts(): array { return self::pull('_toasts', []); }

    // ---- Old input & lỗi validate ----
    public static function flashInput(array $input, array $errors): void
    {
        unset($input['password'], $input['password_confirmation'], $input['current_password'], $input['_csrf']);
        $_SESSION['_old_next'] = $input;
        $_SESSION['_errors_next'] = $errors;
    }
    public static function old(string $key, mixed $default = ''): mixed { return $_SESSION['_old_prev'][$key] ?? $default; }
    public static function error(string $key): ?string
    {
        $e = $_SESSION['_errors_prev'][$key] ?? null;
        return is_array($e) ? ($e[0] ?? null) : $e;
    }
    public static function allErrors(): array { return $_SESSION['_errors_prev'] ?? []; }
}
