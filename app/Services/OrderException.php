<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Lỗi nghiệp vụ khi xử lý đơn hàng / kho; thông báo hiển thị nguyên văn cho nhân viên. */
final class OrderException extends RuntimeException {}
