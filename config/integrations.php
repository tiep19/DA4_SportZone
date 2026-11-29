<?php
// Mọi tích hợp bên ngoài đều có chế độ chạy khi chưa có key.
return [
    'mail' => [
        'driver'    => env('MAIL_DRIVER', 'log'),
        'from'      => env('MAIL_FROM', 'no-reply@sportzone.local'),
        'from_name' => env('MAIL_FROM_NAME', 'SPORTZONE'),
    ],
    'maps' => [
        'provider'   => env('MAPS_PROVIDER', 'osm'),
        'google_key' => env('GOOGLE_MAPS_API_KEY', ''),
        // Tâm bản đồ mặc định (Cần Thơ)
        'default_lat' => 10.0452,
        'default_lng' => 105.7469,
    ],
    // Các khóa dưới đây dành cho Đồ án thực tập – chưa được dùng ở Đồ án 4.
    'payment' => [
        'default' => 'cod',
        'vnpay'   => [
            'tmn_code'    => env('VNPAY_TMN_CODE', ''),
            'hash_secret' => env('VNPAY_HASH_SECRET', ''),
        ],
    ],
    'ai'       => ['api_key' => env('AI_API_KEY', '')],
    'shipping' => ['token'   => env('SHIPPING_API_TOKEN', '')],
    'oauth'    => [
        'google_client_id'     => env('GOOGLE_OAUTH_CLIENT_ID', ''),
        'google_client_secret' => env('GOOGLE_OAUTH_CLIENT_SECRET', ''),
    ],
];
