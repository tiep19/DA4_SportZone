<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Lỗi nghiệp vụ khi đặt hàng, có thể hiển thị nguyên văn cho khách. $redirect: trang nên quay lại. */
final class CheckoutException extends RuntimeException
{
    public function __construct(string $message, public readonly string $redirect = '/checkout')
    {
        parent::__construct($message);
    }
}
