<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;

/** Mọi request thay đổi dữ liệu phải mang token CSRF hợp lệ (form: _csrf, AJAX: header X-CSRF-TOKEN). */
final class CsrfMiddleware
{
    public function __construct(?string $arg = null) {}

    public function handle(Request $request, callable $next): Response
    {
        if ($request->isMutating()) {
            // Upload vượt post_max_size: PHP bỏ trống toàn bộ $_POST/$_FILES nên token "biến mất". Báo đúng nguyên nhân thay vì "phiên hết hạn".
            $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($len > 0 && $_POST === [] && $_FILES === [] && $len > self::bytes((string) ini_get('post_max_size'))) {
                throw new HttpException(413, 'Dung lượng tải lên (' . round($len / 1048576, 1) . ' MB) vượt giới hạn post_max_size của PHP (' . ini_get('post_max_size') . '). Hãy chọn ít ảnh hơn/nhỏ hơn hoặc tăng post_max_size, upload_max_filesize trong php.ini rồi khởi động lại Apache.', 'errors/413');
            }
            $token = $request->post('_csrf') ?? $request->header('X-CSRF-TOKEN');
            if (!Csrf::verify(is_string($token) ? $token : null)) {
                Logger::security('CSRF token không hợp lệ', ['path' => $request->path(), 'ip' => $request->ip()]);
                throw new HttpException(403, 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.', 'errors/419');
            }
        }
        return $next($request);
    }

    private static function bytes(string $v): int
    {
        $v = trim($v); if ($v === '') { return PHP_INT_MAX; }
        $n = (int) $v;
        return match (strtolower($v[strlen($v) - 1])) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
    }
}
