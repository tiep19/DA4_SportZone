<?php
declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\InventoryController;
use App\Controllers\Admin\OrderController;
use App\Controllers\Admin\PrintingController;
use App\Controllers\CustomDesignController;
use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CatalogController;
use App\Controllers\CheckoutController;
use App\Controllers\ProductController;
use App\Controllers\HomeController;

/** @var App\Core\Router $router */

$router->group(['middleware' => ['csrf']], function ($r) {
    // ---- Công khai ----
    $r->get('/', [HomeController::class, 'index']);
    $r->get('/products', [CatalogController::class, 'index']);
    $r->get('/products/{slug}', [ProductController::class, 'show']);

    // ---- Bước 7: giỏ hàng + đặt hàng (khách chưa đăng nhập vẫn dùng được; bật/tắt bằng features.cart) ----
    $r->get('/cart', [CartController::class, 'index']);
    $r->post('/cart/add', [CartController::class, 'add']);
    $r->post('/cart/update', [CartController::class, 'update']);
    $r->post('/cart/remove', [CartController::class, 'remove']);
    $r->post('/cart/coupon', [CartController::class, 'applyCoupon']);
    $r->post('/cart/coupon/remove', [CartController::class, 'removeCoupon']);
    $r->get('/checkout', [CheckoutController::class, 'show']);
    $r->post('/checkout', [CheckoutController::class, 'place']);
    $r->get('/checkout/success/{code:[A-Za-z0-9\-]+}', [CheckoutController::class, 'success']);

    // ---- Bước 9: in áo theo yêu cầu (trang giới thiệu công khai; thiết kế và yêu cầu cần đăng nhập) ----
    $r->get('/custom-design', [CustomDesignController::class, 'index']);

    // ---- Khách (chưa đăng nhập) ----
    $r->group(['middleware' => ['guest']], function ($r) {
        $r->get('/login', [AuthController::class, 'showLogin']);
        $r->post('/login', [AuthController::class, 'login']);
        $r->get('/register', [AuthController::class, 'showRegister']);
        $r->post('/register', [AuthController::class, 'register']);
        $r->get('/forgot-password', [AuthController::class, 'showForgot']);
        $r->post('/forgot-password', [AuthController::class, 'forgot']);
        $r->get('/reset-password/{token:[a-f0-9]+}', [AuthController::class, 'showReset']);
        $r->post('/reset-password/{token:[a-f0-9]+}', [AuthController::class, 'reset']);
    });

    // ---- Đã đăng nhập ----
    $r->post('/logout', [AuthController::class, 'logout'], ['auth']);
    $r->group(['middleware' => ['auth']], function ($r) {
        $r->get('/account', [AccountController::class, 'profile']);
        $r->post('/account/profile', [AccountController::class, 'updateProfile']);
        $r->post('/account/password', [AccountController::class, 'changePassword']);

        $r->get('/custom-design/new/{slug:[a-z0-9\-]+}', [CustomDesignController::class, 'designer']);
        $r->get('/custom-design/designs', [CustomDesignController::class, 'mine']);
        $r->post('/custom-design/designs', [CustomDesignController::class, 'save']);
        $r->get('/custom-design/designs/{id:\d+}', [CustomDesignController::class, 'edit']);
        $r->post('/custom-design/designs/{id:\d+}/delete', [CustomDesignController::class, 'delete']);
        $r->get('/custom-design/designs/{id:\d+}/request', [CustomDesignController::class, 'requestForm']);
        $r->post('/custom-design/designs/{id:\d+}/request', [CustomDesignController::class, 'submitRequest']);
        $r->get('/custom-design/requests', [CustomDesignController::class, 'requests']);
        $r->get('/custom-design/requests/{id:\d+}', [CustomDesignController::class, 'requestShow']);
        $r->post('/custom-design/requests/{id:\d+}/approve', [CustomDesignController::class, 'approve']);
        $r->post('/custom-design/requests/{id:\d+}/cancel', [CustomDesignController::class, 'cancel']);
    });

    // ---- Quản trị: phải là nhân viên + có quyền cụ thể (kiểm tra ở backend trên từng route) ----
    $r->group(['prefix' => '/admin', 'middleware' => ['auth', 'staff']], function ($r) {
        $r->get('/', [DashboardController::class, 'index'], ['perm:dashboard.view']);

        // Bước 8: đơn hàng và kho (mỗi route tự kiểm tra quyền ở backend)
        $r->get('/orders', [OrderController::class, 'index'], ['perm:orders.view']);
        $r->get('/orders/{id:\d+}', [OrderController::class, 'show'], ['perm:orders.view']);
        $r->post('/orders/{id:\d+}/status', [OrderController::class, 'status'], ['perm:orders.update']);
        $r->post('/orders/{id:\d+}/cancel', [OrderController::class, 'cancel'], ['perm:orders.cancel']);
        $r->get('/inventory', [InventoryController::class, 'index'], ['perm:inventory.view']);
        $r->get('/inventory/{id:\d+}', [InventoryController::class, 'show'], ['perm:inventory.view']);
        $r->post('/inventory/{id:\d+}/receive', [InventoryController::class, 'receive'], ['perm:inventory.adjust']);
        $r->post('/inventory/{id:\d+}/adjust', [InventoryController::class, 'adjust'], ['perm:inventory.adjust']);

        // Bước 9: dịch vụ in áo
        $r->get('/printing', [PrintingController::class, 'index'], ['perm:printing.view']);
        $r->get('/printing/{id:\d+}', [PrintingController::class, 'show'], ['perm:printing.view']);
        $r->post('/printing/{id:\d+}/{action:review|quote|reject|produce|complete}', [PrintingController::class, 'act'], ['perm:printing.manage']);
    });
});
