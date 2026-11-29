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
            $token = $request->post('_csrf') ?? $request->header('X-CSRF-TOKEN');
            if (!Csrf::verify(is_string($token) ? $token : null)) {
                Logger::security('CSRF token không hợp lệ', ['path' => $request->path(), 'ip' => $request->ip()]);
                throw new HttpException(403, 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.', 'errors/419');
            }
        }
        return $next($request);
    }
}
