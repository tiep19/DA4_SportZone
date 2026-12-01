<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Lỗi nghiệp vụ đánh giá; thông báo hiển thị nguyên văn cho người dùng. */
final class ReviewException extends RuntimeException {}
