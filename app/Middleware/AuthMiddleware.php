<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\HttpException;

/** Yêu cầu đã đăng nhập. Chưa đăng nhập -> chuyển tới trang đăng nhập và nhớ trang định vào. */
final class AuthMiddleware
{
    public function __construct(?string $arg = null) {}

    public function handle(Request $request, callable $next): Response
    {
        if (auth()->guest()) {
            if ($request->wantsJson()) { throw new HttpException(401, 'Bạn cần đăng nhập.'); }
            if ($request->method() === 'GET') { Session::put('intended', $request->path()); }
            toast('warning', 'Vui lòng đăng nhập để tiếp tục.');
            return redirect('/login');
        }
        return $next($request);
    }
}
