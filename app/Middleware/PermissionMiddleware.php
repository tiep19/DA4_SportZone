<?php
declare(strict_types=1);
namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;

/** 'perm:orders.view' – kiểm tra quyền ở backend trên từng request, không dựa vào việc ẩn nút. */
final class PermissionMiddleware
{
    public function __construct(private ?string $permission = null) {}

    public function handle(Request $request, callable $next): Response
    {
        $needed = array_filter(explode(',', (string) $this->permission));   // perm:a,b = cần một trong các quyền
        $ok = false;
        foreach ($needed as $p) { if (can($p)) { $ok = true; break; } }
        if (!$ok) {
            Logger::security('Bị từ chối do thiếu quyền', ['need' => $this->permission, 'user' => auth()->id(), 'path' => $request->path()]);
            throw new HttpException(403, 'Bạn không có quyền thực hiện thao tác này.');
        }
        return $next($request);
    }
}
