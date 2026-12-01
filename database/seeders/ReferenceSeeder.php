<?php
declare(strict_types=1);

use App\Core\Database;

/** Dữ liệu tham chiếu bắt buộc để hệ thống chạy (không phải dữ liệu demo). */
final class ReferenceSeeder
{
    public static function run(): void
    {
        self::rbac();
        self::provinces();
        self::sizesColors();
        self::sizeGuides();
        self::shippingPayment();
        self::jerseyOptions();
        self::settings();
    }

    private static function rbac(): void
    {
        $cfg = require BASE_PATH . '/config/permissions.php';
        $permIds = [];
        foreach ($cfg['catalog'] as $code => [$name, $module]) {
            $permIds[$code] = Database::insert('permissions', ['code' => $code, 'name' => $name, 'module' => $module]);
        }
        foreach ($cfg['roles'] as $code => $role) {
            $rid = Database::insert('roles', [
                'code' => $code, 'name' => $role['name'], 'description' => $role['description'], 'is_staff' => $role['is_staff'] ? 1 : 0,
            ]);
            $grant = in_array('*', $role['permissions'], true) ? array_keys($permIds) : $role['permissions'];
            foreach ($grant as $p) {
                Database::insert('role_permissions', ['role_id' => $rid, 'permission_id' => $permIds[$p]]);
            }
        }
    }

    private static function provinces(): void
    {
        // 34 tỉnh/thành sau sắp xếp đơn vị hành chính (cấp tỉnh). Phường/xã nạp bằng database/tools/import_locations.php
        $cities = ['Hà Nội', 'Huế', 'Hải Phòng', 'Đà Nẵng', 'TP. Hồ Chí Minh', 'Cần Thơ'];
        $provinces = ['Hà Nội', 'Huế', 'Lai Châu', 'Điện Biên', 'Sơn La', 'Lạng Sơn', 'Quảng Ninh', 'Thanh Hóa', 'Nghệ An', 'Hà Tĩnh',
            'Cao Bằng', 'Tuyên Quang', 'Lào Cai', 'Thái Nguyên', 'Phú Thọ', 'Bắc Ninh', 'Hưng Yên', 'Hải Phòng', 'Ninh Bình', 'Quảng Trị',
            'Đà Nẵng', 'Quảng Ngãi', 'Gia Lai', 'Khánh Hòa', 'Lâm Đồng', 'Đắk Lắk', 'TP. Hồ Chí Minh', 'Đồng Nai', 'Tây Ninh', 'Cần Thơ',
            'Vĩnh Long', 'Đồng Tháp', 'Cà Mau', 'An Giang'];
        foreach ($provinces as $name) {
            Database::insert('provinces', ['code' => slugify($name), 'name' => $name, 'kind' => in_array($name, $cities, true) ? 'city' : 'province']);
        }
    }

    private static function sizesColors(): void
    {
        $i = 0;
        foreach (['XS', 'S', 'M', 'L', 'XL', 'XXL'] as $s) {
            Database::insert('sizes', ['code' => $s, 'name' => $s, 'size_type' => 'apparel', 'sort_order' => ++$i]);
        }
        foreach ([38, 39, 40, 41, 42, 43, 44] as $s) {
            Database::insert('sizes', ['code' => 'EU' . $s, 'name' => (string) $s, 'size_type' => 'shoes', 'sort_order' => 100 + $s]);
        }
        foreach ([3 => 'Số 3', 4 => 'Số 4', 5 => 'Số 5', 7 => 'Số 7'] as $n => $label) {
            Database::insert('sizes', ['code' => 'B' . $n, 'name' => $label, 'size_type' => 'ball', 'sort_order' => 200 + $n]);
        }
        Database::insert('sizes', ['code' => 'FREE', 'name' => 'Free size', 'size_type' => 'other', 'sort_order' => 300]);

        $colors = [['BLK', 'Đen', '#1B1B1F'], ['WHT', 'Trắng', '#FFFFFF'], ['NVY', 'Xanh navy', '#101B35'], ['BLU', 'Xanh dương', '#2563EB'],
            ['ORG', 'Cam', '#FF6B35'], ['RED', 'Đỏ', '#DC2626'], ['GRN', 'Xanh lá', '#16A34A'], ['YEL', 'Vàng', '#FACC15'], ['GRY', 'Xám', '#6B7280']];
        foreach ($colors as [$c, $n, $h]) { Database::insert('colors', ['code' => $c, 'name' => $n, 'hex_code' => $h]); }
    }

    private static function sizeGuides(): void
    {
        $guides = [
            ['Bảng size quần áo (tham khảo)', 'apparel', ['Size', 'Chiều cao (cm)', 'Cân nặng (kg)'],
                [['S', '160–165', '50–58'], ['M', '165–170', '58–65'], ['L', '170–175', '65–72'], ['XL', '175–180', '72–80'], ['XXL', '180–185', '80–90']],
                'Số đo mang tính tham khảo, có thể chênh lệch theo từng hãng. Nếu phân vân giữa hai size, nên chọn size lớn hơn.'],
            ['Bảng size giày (tham khảo)', 'shoes', ['Size EU', 'Chiều dài bàn chân (cm)'],
                [['38', '24.0'], ['39', '24.5'], ['40', '25.0'], ['41', '25.5'], ['42', '26.0'], ['43', '26.5'], ['44', '27.0']],
                'Đo chiều dài bàn chân vào cuối ngày và cộng thêm 0,5–1 cm để thoải mái khi vận động.'],
            ['Bảng size bóng', 'ball', ['Size', 'Môn thường dùng'],
                [['Số 3', 'Bóng đá mini, trẻ em'], ['Số 4', 'Bóng đá sân 7 / thiếu niên'], ['Số 5', 'Bóng đá sân 11, bóng chuyền'], ['Số 7', 'Bóng rổ nam']],
                'Chọn kích cỡ theo môn và độ tuổi người chơi.'],
        ];
        foreach ($guides as [$name, $type, $cols, $rows, $note]) {
            Database::insert('size_guides', ['name' => $name, 'size_type' => $type, 'note' => $note,
                'content_json' => json_encode(['columns' => $cols, 'rows' => $rows], JSON_UNESCAPED_UNICODE)]);
        }
    }

    private static function shippingPayment(): void
    {
        Database::insert('shipping_methods', ['code' => 'standard', 'name' => 'Giao hàng tiêu chuẩn', 'description' => 'Giao trong 2–5 ngày làm việc', 'base_fee' => 30000, 'free_threshold' => 500000, 'est_days_min' => 2, 'est_days_max' => 5, 'sort_order' => 1]);
        Database::insert('shipping_methods', ['code' => 'express', 'name' => 'Giao hàng nhanh', 'description' => 'Giao trong 1–2 ngày làm việc', 'base_fee' => 55000, 'free_threshold' => null, 'est_days_min' => 1, 'est_days_max' => 2, 'sort_order' => 2]);
        Database::insert('shipping_methods', ['code' => 'pickup', 'name' => 'Nhận tại cửa hàng', 'description' => 'Miễn phí, nhận hàng tại cửa hàng SPORTZONE', 'base_fee' => 0, 'free_threshold' => null, 'est_days_min' => 0, 'est_days_max' => 1, 'sort_order' => 3]);

        Database::insert('payment_methods', ['code' => 'cod', 'name' => 'Thanh toán khi nhận hàng (COD)', 'description' => 'Thanh toán tiền mặt cho nhân viên giao hàng', 'is_online' => 0, 'is_active' => 1, 'sort_order' => 1]);
        Database::insert('payment_methods', ['code' => 'bank_transfer', 'name' => 'Chuyển khoản ngân hàng', 'description' => 'Chuyển khoản theo thông tin tài khoản hiển thị sau khi đặt hàng', 'is_online' => 0, 'is_active' => 1, 'sort_order' => 2]);
        Database::insert('payment_methods', ['code' => 'visa', 'name' => 'Thẻ Visa / Mastercard', 'description' => 'Xác nhận thanh toán thủ công', 'is_online' => 0, 'is_active' => 1, 'sort_order' => 3]);
        // Cổng thanh toán trực tuyến: cấu trúc có sẵn, chưa kích hoạt (Đồ án thực tập).
        Database::insert('payment_methods', ['code' => 'vnpay', 'name' => 'Thanh toán trực tuyến VNPay', 'description' => 'Sắp ra mắt', 'is_online' => 1, 'is_active' => 0, 'sort_order' => 4]);
    }

    private static function jerseyOptions(): void
    {
        foreach ([['Polyester thoáng khí', 'Nhẹ, nhanh khô, phổ biến cho thi đấu', 0], ['Polyester mè', 'Bề mặt mè, thấm hút tốt', 15000],
                  ['Microfiber cao cấp', 'Mềm, mịn, co giãn tốt', 35000], ['Cotton lạnh', 'Mát, thoải mái cho áo đồng phục', 25000]] as [$n, $d, $p]) {
            Database::insert('jersey_materials', ['name' => $n, 'description' => $d, 'price_adjust' => $p]);
        }
        foreach ([['round', 'Cổ tròn', 0], ['vneck', 'Cổ V', 0], ['polo', 'Cổ polo', 20000]] as [$c, $n, $p]) {
            Database::insert('jersey_collar_styles', ['code' => $c, 'name' => $n, 'price_adjust' => $p]);
        }
    }

    private static function settings(): void
    {
        $s = [
            ['store_name', 'SPORTZONE', 'store'], ['store_tagline', 'Dụng cụ thể thao và áo thi đấu theo thiết kế riêng', 'store'],
            ['store_address', 'Số 01 Đường Demo, TP. Cần Thơ (cập nhật địa chỉ thật ở Cài đặt)', 'store'],
            ['store_phone', '0900 000 000', 'store'], ['store_email', 'info@sportzone.local', 'store'],
            ['store_hours', '08:00 – 21:00, tất cả các ngày trong tuần', 'store'],
            ['store_lat', '10.0452', 'store'], ['store_lng', '105.7469', 'store'],
            ['return_policy_days', '7', 'policy'], ['warranty_note', 'Bảo hành lỗi sản xuất theo chính sách từng hãng.', 'policy'],
            ['demo_mode', '1', 'system'],
        ];
        foreach ($s as [$k, $v, $g]) { Database::insert('settings', ['setting_key' => $k, 'setting_value' => $v, 'group_name' => $g]); }
    }
}
