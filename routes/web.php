<?php
declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\Admin\DashboardController;
use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Controllers\HomeController;

/** @var App\Core\Router $router */

$router->group(['middleware' => ['csrf']], function ($r) {
    // ---- Công khai ----
    $r->get('/', [HomeController::class, 'index']);
    $r->get('/products', [CatalogController::class, 'index']);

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
    });

    // ---- Quản trị: phải là nhân viên + có quyền cụ thể (kiểm tra ở backend trên từng route) ----
    $r->group(['prefix' => '/admin', 'middleware' => ['auth', 'staff']], function ($r) {
        $r->get('/', [DashboardController::class, 'index'], ['perm:dashboard.view']);
    });
});
