<?php
declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\Admin\BannerController;
use App\Controllers\Admin\CatalogController as AdminCatalogController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\InventoryController;
use App\Controllers\Admin\OrderController;
use App\Controllers\Admin\PrintingController;
use App\Controllers\Admin\ReviewController as AdminReviewController;
use App\Controllers\Admin\ProductController as AdminProductController;
use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CatalogController;
use App\Controllers\CheckoutController;
use App\Controllers\CustomDesignController;
use App\Controllers\HomeController;
use App\Controllers\ProductController;
use App\Controllers\ReviewController;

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
        // Bước 10: khách đánh giá sản phẩm đã mua (kiểm tra đã giao hàng ở service)
        $r->post('/products/{slug}/reviews', [ReviewController::class, 'store']);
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

        // Bước 4: danh mục, thương hiệu, môn thể thao, màu, size (catalog.manage)
        $T = '{type:categories|brands|sports|colors|sizes}';
        $r->get('/catalog', [AdminCatalogController::class, 'index'], ['perm:catalog.manage']);
        $r->get('/catalog/' . $T, [AdminCatalogController::class, 'index'], ['perm:catalog.manage']);
        $r->get('/catalog/' . $T . '/create', [AdminCatalogController::class, 'create'], ['perm:catalog.manage']);
        $r->post('/catalog/' . $T, [AdminCatalogController::class, 'store'], ['perm:catalog.manage']);
        $r->get('/catalog/' . $T . '/{id:\d+}/edit', [AdminCatalogController::class, 'edit'], ['perm:catalog.manage']);
        $r->post('/catalog/' . $T . '/{id:\d+}', [AdminCatalogController::class, 'update'], ['perm:catalog.manage']);
        $r->post('/catalog/' . $T . '/{id:\d+}/toggle', [AdminCatalogController::class, 'toggle'], ['perm:catalog.manage']);
        $r->post('/catalog/' . $T . '/{id:\d+}/delete', [AdminCatalogController::class, 'destroy'], ['perm:catalog.manage']);

        // Bước 4: sản phẩm (xem = products.view; sửa = products.manage; biến thể = variants.manage)
        $r->get('/products', [AdminProductController::class, 'index'], ['perm:products.view']);
        $r->get('/products/create', [AdminProductController::class, 'create'], ['perm:products.manage']);
        $r->post('/products', [AdminProductController::class, 'store'], ['perm:products.manage']);
        $r->get('/products/{id:\d+}', [AdminProductController::class, 'show'], ['perm:products.view']);
        $r->post('/products/{id:\d+}', [AdminProductController::class, 'update'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/status', [AdminProductController::class, 'status'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/feature', [AdminProductController::class, 'feature'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/delete', [AdminProductController::class, 'destroy'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/restore', [AdminProductController::class, 'restore'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/variants', [AdminProductController::class, 'variantsStore'], ['perm:variants.manage']);
        $r->post('/products/{id:\d+}/variants/{vid:\d+}', [AdminProductController::class, 'variantUpdate'], ['perm:variants.manage']);
        $r->post('/products/{id:\d+}/variants/{vid:\d+}/toggle', [AdminProductController::class, 'variantToggle'], ['perm:variants.manage']);
        $r->post('/products/{id:\d+}/variants/{vid:\d+}/delete', [AdminProductController::class, 'variantDelete'], ['perm:variants.manage']);
        $r->post('/products/{id:\d+}/images', [AdminProductController::class, 'imagesStore'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/images/{iid:\d+}', [AdminProductController::class, 'imageUpdate'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/images/{iid:\d+}/primary', [AdminProductController::class, 'imagePrimary'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/images/{iid:\d+}/move', [AdminProductController::class, 'imageMove'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/images/{iid:\d+}/delete', [AdminProductController::class, 'imageDelete'], ['perm:products.manage']);
        $r->post('/products/{id:\d+}/specs', [AdminProductController::class, 'specsSave'], ['perm:products.manage']);

        // Banner trang chủ (settings.manage)
        $r->get('/banners', [BannerController::class, 'index'], ['perm:settings.manage']);
        $r->get('/banners/create', [BannerController::class, 'create'], ['perm:settings.manage']);
        $r->post('/banners', [BannerController::class, 'store'], ['perm:settings.manage']);
        $r->get('/banners/{id:\d+}/edit', [BannerController::class, 'edit'], ['perm:settings.manage']);
        $r->post('/banners/{id:\d+}', [BannerController::class, 'update'], ['perm:settings.manage']);
        $r->post('/banners/{id:\d+}/toggle', [BannerController::class, 'toggle'], ['perm:settings.manage']);
        $r->post('/banners/{id:\d+}/move', [BannerController::class, 'move'], ['perm:settings.manage']);
        $r->post('/banners/{id:\d+}/delete', [BannerController::class, 'destroy'], ['perm:settings.manage']);

        // Bước 9: dịch vụ in áo
        $r->get('/printing', [PrintingController::class, 'index'], ['perm:printing.view']);
        $r->get('/printing/{id:\d+}', [PrintingController::class, 'show'], ['perm:printing.view']);
        $r->post('/printing/{id:\d+}/{action:review|quote|reject|produce|complete}', [PrintingController::class, 'act'], ['perm:printing.manage']);

        // Bước 10: kiểm duyệt và phản hồi đánh giá (reviews.moderate)
        $r->get('/reviews', [AdminReviewController::class, 'index'], ['perm:reviews.moderate']);
        $r->post('/reviews/{id:\d+}/moderate', [AdminReviewController::class, 'moderate'], ['perm:reviews.moderate']);
        $r->post('/reviews/{id:\d+}/reply', [AdminReviewController::class, 'reply'], ['perm:reviews.moderate']);
    });
});
