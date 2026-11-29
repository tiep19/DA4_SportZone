<?php
/**
 * Nguồn dữ liệu duy nhất cho RBAC.
 * - 'catalog': danh sách quyền (code => [tên, module]).
 * - 'roles'  : vai trò và quyền được cấp ('*' = tất cả quyền).
 * Installer đọc file này để nạp vào bảng roles, permissions, role_permissions.
 * Backend kiểm tra bằng can('orders.update') hoặc middleware 'perm:orders.update'.
 */
return [
    'catalog' => [
        'dashboard.view'   => ['Xem Dashboard', 'Dashboard'],
        'products.view'    => ['Xem sản phẩm', 'Sản phẩm'],
        'products.manage'  => ['Thêm/sửa/ẩn/xóa sản phẩm', 'Sản phẩm'],
        'variants.manage'  => ['Quản lý biến thể (size, màu, SKU)', 'Sản phẩm'],
        'catalog.manage'   => ['Quản lý danh mục, thương hiệu, môn thể thao', 'Sản phẩm'],
        'inventory.view'   => ['Xem tồn kho', 'Kho'],
        'inventory.adjust' => ['Nhập kho / điều chỉnh tồn kho', 'Kho'],
        'orders.view'      => ['Xem đơn hàng', 'Đơn hàng'],
        'orders.update'    => ['Cập nhật trạng thái đơn hàng', 'Đơn hàng'],
        'orders.cancel'    => ['Hủy đơn hàng', 'Đơn hàng'],
        'returns.manage'   => ['Xử lý đổi trả và bảo hành', 'Đơn hàng'],
        'customers.view'   => ['Xem khách hàng', 'Khách hàng'],
        'customers.manage' => ['Khóa/mở khóa khách hàng', 'Khách hàng'],
        'reviews.moderate' => ['Kiểm duyệt và phản hồi đánh giá', 'Đánh giá'],
        'coupons.manage'   => ['Quản lý khuyến mãi', 'Khuyến mãi'],
        'printing.view'    => ['Xem yêu cầu in áo', 'In áo'],
        'printing.manage'  => ['Duyệt mẫu, báo giá, cập nhật tiến độ in áo', 'In áo'],
        'reports.view'     => ['Xem báo cáo và thống kê', 'Báo cáo'],
        'staff.manage'     => ['Quản lý nhân viên và phân quyền', 'Hệ thống'],
        'settings.manage'  => ['Cài đặt website, banner', 'Hệ thống'],
        'contacts.view'    => ['Xem liên hệ của khách', 'Hệ thống'],
        'logs.view'        => ['Xem nhật ký hoạt động', 'Hệ thống'],
    ],
    'roles' => [
        'admin' => [
            'name' => 'Quản trị viên', 'is_staff' => true,
            'description' => 'Toàn quyền hệ thống',
            'permissions' => ['*'],
        ],
        'sales' => [
            'name' => 'Nhân viên bán hàng', 'is_staff' => true,
            'description' => 'Đơn hàng, khách hàng, đánh giá, in áo',
            'permissions' => [
                'dashboard.view', 'products.view', 'orders.view', 'orders.update', 'orders.cancel',
                'returns.manage', 'customers.view', 'reviews.moderate',
                'printing.view', 'printing.manage', 'contacts.view',
            ],
        ],
        'warehouse' => [
            'name' => 'Nhân viên kho', 'is_staff' => true,
            'description' => 'Tồn kho và chuẩn bị hàng',
            'permissions' => [
                'dashboard.view', 'products.view', 'inventory.view', 'inventory.adjust', 'orders.view',
            ],
        ],
        'customer' => [
            'name' => 'Khách hàng', 'is_staff' => false,
            'description' => 'Mua hàng và quản lý tài khoản cá nhân',
            'permissions' => [],
        ],
    ],
];
