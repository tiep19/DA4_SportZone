<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Lỗi nghiệp vụ sổ địa chỉ; thông báo hiển thị nguyên văn. */
final class AddressException extends RuntimeException {}
