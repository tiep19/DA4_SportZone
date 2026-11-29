<?php
declare(strict_types=1);

use App\Controllers\CatalogController;
use App\Controllers\CheckoutController;

/** @var App\Core\Router $router */
// Các endpoint JSON (giỏ hàng, gợi ý tìm kiếm, kiểm tra mã giảm giá...) sẽ được thêm theo từng module.
// Mọi endpoint thay đổi dữ liệu phải đi qua middleware 'csrf' (header X-CSRF-TOKEN).
$router->group(['prefix' => '/api', 'middleware' => ['csrf']], function ($r) {
    $r->get('/search/suggest', [CatalogController::class, 'suggest']);
    $r->get('/locations/wards', [CheckoutController::class, 'wards']);
    $r->get('/health', fn() => ['ok' => true, 'time' => date('c')]);
});
