<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Lỗi nghiệp vụ khi thiết kế / gửi yêu cầu in áo. $errors: lỗi theo từng ô (nếu có) để form hiển thị. */
final class PrintingException extends RuntimeException
{
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
