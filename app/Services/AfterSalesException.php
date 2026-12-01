<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Lỗi nghiệp vụ đổi trả / bảo hành; thông báo hiển thị nguyên văn. */
final class AfterSalesException extends RuntimeException {}
