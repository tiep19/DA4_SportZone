<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;

/** Khu vực quản trị: chỉ tài khoản có vai trò nhân viên/admin. Khách hàng nhận 403 dù gõ URL trực tiếp. */
final class StaffMiddleware
{
    public function __construct(?string $arg = null) {}

    public function handle(Request $request, callable $next): Response
    {
        if (!auth()->isStaff()) {
            Logger::security('Truy cập khu vực quản trị trái phép', ['user' => auth()->id(), 'path' => $request->path(), 'ip' => $request->ip()]);
            throw new HttpException(403, 'Khu vực này chỉ dành cho nhân viên.');
        }
        return $next($request);
    }
}
