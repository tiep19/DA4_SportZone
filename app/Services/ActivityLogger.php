<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Core\Request;

/** Ghi nhật ký thao tác quan trọng (đăng nhập, đổi quyền, đổi trạng thái đơn...). */
final class ActivityLogger
{
    public static function log(string $action, ?string $entityType = null, ?int $entityId = null, ?string $description = null, ?int $userId = null): void
    {
        $req = Request::current();
        try {
            Database::insert('activity_logs', [
                'user_id' => $userId ?? auth()->id(), 'action' => $action, 'entity_type' => $entityType, 'entity_id' => $entityId,
                'description' => $description !== null ? mb_substr($description, 0, 500) : null,
                'ip_address' => $req?->ip(), 'user_agent' => $req?->userAgent(),
            ]);
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Không ghi được activity log: ' . $e->getMessage());
        }
    }
}
