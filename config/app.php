<?php
return [
    'name'     => env('APP_NAME', 'SPORTZONE'),
    'env'      => env('APP_ENV', 'local'),
    'debug'    => filter_var(env('APP_DEBUG', 'true'), FILTER_VALIDATE_BOOLEAN),
    'url'      => rtrim((string) env('APP_URL', 'http://localhost/sportzone'), '/'),
    'timezone' => env('APP_TIMEZONE', 'Asia/Ho_Chi_Minh'),
    'session'  => [
        'name'     => 'szsid',
        'lifetime' => 7200,          // giây không hoạt động trước khi hết phiên
    ],
    'auth' => [
        'max_failed_logins' => 5,    // sai quá số lần này sẽ khóa tạm
        'lock_minutes'      => 15,
        'reset_ttl_minutes' => 60,
        'min_password'      => 8,
    ],
    // Tiến độ tính năng: chỉ bật khi module đã hoàn thiện và kiểm thử
    'features' => [
        'catalog'        => true,    // Bước 5: danh mục, lọc, tìm kiếm
        'product_detail' => true,    // Bước 6: trang chi tiết sản phẩm
        'cart'           => true,    // Bước 7: giỏ hàng và đặt hàng
        'custom_design'  => false,   // Bước 9: thiết kế áo
    ],
    'cart' => [
        'max_line_qty' => 20,        // tối đa mỗi biến thể (size + màu) trong một đơn
    ],
    'per_page' => 12,
    'currency' => '₫',
];
