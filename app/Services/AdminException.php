<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Lỗi nghiệp vụ trong các màn quản trị (khuyến mãi, khách hàng, nhân viên, cài đặt). */
final class AdminException extends RuntimeException {}
