<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

/** Chỉ dành cho người chưa đăng nhập (trang login/register). */
final class GuestMiddleware
{
    public function __construct(?string $arg = null) {}

    public function handle(Request $request, callable $next): Response
    {
        if (auth()->check()) { return redirect(auth()->isStaff() ? '/admin' : '/'); }
        return $next($request);
    }
}
