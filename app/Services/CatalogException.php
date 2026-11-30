<?php
declare(strict_types=1);
namespace App\Services;

/** Lỗi nghiệp vụ của module quản lý danh mục/sản phẩm: message đã là tiếng Việt, hiển thị thẳng cho quản trị viên. */
final class CatalogException extends \RuntimeException {}
