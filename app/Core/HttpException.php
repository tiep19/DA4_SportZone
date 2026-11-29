<?php
declare(strict_types=1);
namespace App\Core;

use RuntimeException;

/** Ném ra để dừng request với mã HTTP chuẩn (403, 404...). $page: view lỗi riêng (vd errors/419 cho CSRF).
 *  Lưu ý: không dùng mã không chuẩn như 419 – Apache sẽ đổi thành 500. */
final class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '', public readonly ?string $page = null)
    {
        parent::__construct($message, $status);
    }
}
