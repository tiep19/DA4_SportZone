<?php
declare(strict_types=1);

use App\Core\Database;
use App\Helpers\PlaceholderArt as Art;

/**
 * Dữ liệu trình diễn: tài khoản mẫu, danh mục, 44 sản phẩm có biến thể, đơn hàng, đánh giá, in áo...
 * TOÀN BỘ là dữ liệu giả lập để demo (tên, giá, số lượng, khách hàng). Thay bằng dữ liệu thật ở trang Admin.
 */
final class DemoSeeder
{
    public const PASSWORD = 'Demo@2026';
    private static array $colors = [];     // code => [id, hex, name]
    private static array $sizes = [];      // code => id
    private static array $ids = [];

    public static function run(): void
    {
        mt_srand(20261128);                // dữ liệu giống nhau ở mọi lần chạy
        self::loadLookups();
        self::users();
        self::catalog();
        self::products();
        self::marketing();
        self::jerseyService();
        self::orders();
        self::reviewsAndMisc();
        self::stockAlerts();
        self::aggregates();
    }

    // ---------------------------------------------------------------- tiện ích
    private static function save(string $rel, string $content): string
    {
        $path = BASE_PATH . '/public/uploads/' . $rel;
        if (!is_dir(dirname($path))) { mkdir(dirname($path), 0775, true); }
        file_put_contents($path, $content);
        return $rel;
    }
    private static function ago(int $days, int $hour = 10, int $min = 0): string
    {
        return date('Y-m-d H:i:s', strtotime('today') - $days * 86400 + $hour * 3600 + $min * 60);
    }
    private static function pick(array $a): mixed { return $a[mt_rand(0, count($a) - 1)]; }
    private static function loadLookups(): void
    {
        foreach (Database::select('SELECT id, code, hex_code, name FROM colors') as $c) { self::$colors[$c['code']] = [(int) $c['id'], $c['hex_code'], $c['name']]; }
        foreach (Database::select('SELECT id, code FROM sizes') as $s) { self::$sizes[$s['code']] = (int) $s['id']; }
    }

    // ---------------------------------------------------------------- tài khoản
    private static function users(): void
    {
        $roleId = fn(string $c) => (int) Database::value('SELECT id FROM roles WHERE code = ?', [$c]);
        $hash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);
        $rows = [
            ['admin', 'Quản trị viên', 'admin@sportzone.local', '0900000001'],
            ['sales', 'Nhân viên bán hàng', 'sales@sportzone.local', '0900000002'],
            ['warehouse', 'Nhân viên kho', 'warehouse@sportzone.local', '0900000003'],
            ['customer', 'Nguyễn Minh Anh', 'customer@sportzone.local', '0900000011'],
        ];
        $names = ['Trần Quốc Bảo', 'Lê Thu Hà', 'Phạm Gia Huy', 'Võ Ngọc Lan', 'Đặng Hoàng Nam', 'Bùi Khánh Linh', 'Huỳnh Tuấn Kiệt'];
        foreach ($names as $i => $n) { $rows[] = ['customer', $n, 'customer' . ($i + 2) . '@sportzone.local', '09000000' . (12 + $i)]; }
        foreach ($rows as $i => [$role, $name, $email, $phone]) {
            $id = Database::insert('users', [
                'role_id' => $roleId($role), 'full_name' => $name, 'email' => $email, 'phone' => $phone, 'password_hash' => $hash,
                'status' => 'active', 'email_verified_at' => self::ago(200), 'created_at' => self::ago(190 - $i * 12),
            ]);
            self::$ids['user:' . $email] = $id;
        }
        self::$ids['admin'] = self::$ids['user:admin@sportzone.local'];
        self::$ids['sales'] = self::$ids['user:sales@sportzone.local'];
        self::$ids['warehouse'] = self::$ids['user:warehouse@sportzone.local'];
        self::$ids['customers'] = array_values(array_filter(self::$ids, fn($v, $k) => str_starts_with((string) $k, 'user:customer'), ARRAY_FILTER_USE_BOTH));

        // Địa chỉ giao hàng mẫu (ward_text nhập tay vì bảng wards chưa nạp)
        $provinceIds = array_column(Database::select("SELECT id FROM provinces WHERE name IN ('Cần Thơ','TP. Hồ Chí Minh','Hà Nội','Đà Nẵng','Vĩnh Long','Đồng Nai')"), 'id');
        foreach (self::$ids['customers'] as $uid) {
            $u = Database::first('SELECT full_name, phone FROM users WHERE id = ?', [$uid]);
            Database::insert('user_addresses', [
                'user_id' => $uid, 'receiver_name' => $u['full_name'], 'phone' => $u['phone'], 'province_id' => self::pick($provinceIds),
                'ward_text' => 'Phường/Xã (địa chỉ mẫu)', 'address_line' => 'Số ' . mt_rand(1, 99) . ', đường số ' . mt_rand(1, 20) . ' (địa chỉ mẫu)', 'is_default' => 1,
            ]);
        }
    }

    // ---------------------------------------------------------------- danh mục, thương hiệu, môn thể thao
    private static function catalog(): void
    {
        $sports = [
            ['Bóng đá', 'football', '#166534', '#101B35', 'Giày, áo đấu và bóng cho sân cỏ'],
            ['Bóng rổ', 'basketball', '#1D3A7A', '#FF6B35', 'Trang bị cho sân bóng rổ'],
            ['Cầu lông', 'racket', '#0B3B66', '#FF6B35', 'Vợt, giày và phụ kiện cầu lông'],
            ['Chạy bộ', 'shoe', '#FF6B35', '#101B35', 'Giày và trang phục chạy bộ'],
            ['Tennis', 'tennisball', '#14532D', '#D9E21F', 'Vợt, bóng và trang phục tennis'],
            ['Bóng chuyền', 'volleyball', '#1E40AF', '#FF6B35', 'Bóng, giày và áo bóng chuyền'],
            ['Gym & Fitness', 'dumbbell', '#101B35', '#FF6B35', 'Dụng cụ tập luyện và phụ kiện'],
        ];
        foreach ($sports as $i => [$name, $art, $bg, $col, $desc]) {
            $img = self::save('sports/' . slugify($name) . '.svg', Art::sportTile($art, $bg, $col));
            self::$ids['sport:' . $name] = Database::insert('sports', ['name' => $name, 'slug' => slugify($name), 'image' => $img, 'description' => $desc, 'sort_order' => $i + 1]);
        }
        $tree = [
            'Giày thể thao' => ['Giày bóng đá', 'Giày chạy bộ', 'Giày bóng rổ', 'Giày cầu lông', 'Giày tennis', 'Giày bóng chuyền'],
            'Quần áo' => ['Áo thi đấu & áo tập', 'Quần thể thao', 'Áo khoác'],
            'Dụng cụ thi đấu' => ['Bóng', 'Vợt', 'Tạ & dụng cụ tập'],
            'Phụ kiện' => ['Túi & balo', 'Bình nước', 'Mũ', 'Găng tay'],
        ];
        $o = 0;
        foreach ($tree as $parent => $children) {
            $pid = Database::insert('categories', ['name' => $parent, 'slug' => slugify($parent), 'sort_order' => ++$o]);
            self::$ids['cat:' . $parent] = $pid;
            foreach ($children as $child) {
                self::$ids['cat:' . $child] = Database::insert('categories', ['parent_id' => $pid, 'name' => $child, 'slug' => slugify($child), 'sort_order' => ++$o]);
            }
        }
        $brands = [['Nike', '#101B35', 1], ['Adidas', '#101B35', 1], ['Puma', '#101B35', 1], ['Mizuno', '#1D3A7A', 1], ['Yonex', '#DC2626', 0], ['Li-Ning', '#DC2626', 0]];
        foreach ($brands as [$name, $color, $feat]) {
            $logo = self::save('brands/' . slugify($name) . '.svg', Art::brandMark($name, $color));
            self::$ids['brand:' . $name] = Database::insert('brands', ['name' => $name, 'slug' => slugify($name), 'logo' => $logo, 'is_featured' => $feat,
                'description' => 'Thương hiệu ' . $name . ' (dữ liệu mẫu)']);
        }
    }

    // ---------------------------------------------------------------- sản phẩm
    private static function products(): void
    {
        $S = ['app' => ['S', 'M', 'L', 'XL'], 'shoe' => ['EU39', 'EU40', 'EU41', 'EU42', 'EU43'], 'one' => ['FREE'], 'b5' => ['B4', 'B5'], 'b7' => ['B7'], 'b5v' => ['B5']];
        // [tên, hãng, môn, danh mục, art, giá, % giảm, bộ size, màu, nổi bật]
        $P = [
            ['Giày bóng đá Nike Striker Pro TF', 'Nike', 'Bóng đá', 'Giày bóng đá', 'shoe', 2350000, 15, 'shoe', ['BLU', 'BLK', 'ORG'], 1],
            ['Giày bóng đá Adidas Pitchmaster FG', 'Adidas', 'Bóng đá', 'Giày bóng đá', 'shoe', 2790000, 0, 'shoe', ['WHT', 'RED'], 1],
            ['Giày bóng đá Puma Turf Rush', 'Puma', 'Bóng đá', 'Giày bóng đá', 'shoe', 1890000, 20, 'shoe', ['GRN', 'BLK'], 0],
            ['Giày bóng đá Mizuno Morelia Lite', 'Mizuno', 'Bóng đá', 'Giày bóng đá', 'shoe', 3250000, 0, 'shoe', ['NVY', 'WHT'], 1],
            ['Áo đấu CLB Nike Dri Home', 'Nike', 'Bóng đá', 'Áo thi đấu & áo tập', 'jersey', 520000, 0, 'app', ['RED', 'NVY', 'WHT'], 0],
            ['Áo đấu Adidas Match Day', 'Adidas', 'Bóng đá', 'Áo thi đấu & áo tập', 'jersey', 590000, 0, 'app', ['BLU', 'BLK'], 0],
            ['Áo đấu Puma Goal Kit', 'Puma', 'Bóng đá', 'Áo thi đấu & áo tập', 'jersey', 450000, 25, 'app', ['YEL', 'GRN'], 0],
            ['Quần đá bóng Nike Pro Short', 'Nike', 'Bóng đá', 'Quần thể thao', 'shorts', 320000, 0, 'app', ['BLK', 'NVY'], 0],
            ['Bóng đá Adidas Pitch Ball', 'Adidas', 'Bóng đá', 'Bóng', 'football', 790000, 0, 'b5', ['WHT'], 1],
            ['Bóng đá Mizuno Arena Ball', 'Mizuno', 'Bóng đá', 'Bóng', 'football', 650000, 10, 'b5', ['WHT', 'YEL'], 0],
            ['Găng tay thủ môn Puma Keeper Grip', 'Puma', 'Bóng đá', 'Găng tay', 'gloves', 480000, 0, 'app', ['GRN', 'ORG'], 0],
            ['Giày bóng rổ Nike Court Surge', 'Nike', 'Bóng rổ', 'Giày bóng rổ', 'shoe', 2950000, 0, 'shoe', ['BLK', 'RED'], 1],
            ['Giày bóng rổ Adidas Hoop Elite', 'Adidas', 'Bóng rổ', 'Giày bóng rổ', 'shoe', 3150000, 12, 'shoe', ['WHT', 'NVY'], 0],
            ['Áo bóng rổ Nike Swing Jersey', 'Nike', 'Bóng rổ', 'Áo thi đấu & áo tập', 'jersey', 480000, 0, 'app', ['RED', 'BLK'], 0],
            ['Quần bóng rổ Puma Dunk Short', 'Puma', 'Bóng rổ', 'Quần thể thao', 'shorts', 360000, 0, 'app', ['BLK', 'BLU'], 0],
            ['Bóng rổ Mizuno Arena Pro', 'Mizuno', 'Bóng rổ', 'Bóng', 'basketball', 890000, 0, 'b7', ['ORG'], 1],
            ['Vợt cầu lông Yonex Nano Flare', 'Yonex', 'Cầu lông', 'Vợt', 'racket', 2390000, 0, 'one', ['RED', 'BLU'], 1],
            ['Vợt cầu lông Li-Ning Wind Edge', 'Li-Ning', 'Cầu lông', 'Vợt', 'racket', 1690000, 18, 'one', ['BLK', 'ORG'], 0],
            ['Giày cầu lông Yonex Power Court', 'Yonex', 'Cầu lông', 'Giày cầu lông', 'shoe', 2190000, 0, 'shoe', ['WHT', 'BLU'], 0],
            ['Giày cầu lông Mizuno Wave Fang', 'Mizuno', 'Cầu lông', 'Giày cầu lông', 'shoe', 2490000, 15, 'shoe', ['NVY', 'ORG'], 0],
            ['Áo cầu lông Li-Ning Dry Tee', 'Li-Ning', 'Cầu lông', 'Áo thi đấu & áo tập', 'jersey', 380000, 0, 'app', ['RED', 'WHT'], 0],
            ['Túi vợt cầu lông Yonex 6 Pack', 'Yonex', 'Cầu lông', 'Túi & balo', 'bag', 1150000, 0, 'one', ['BLK', 'RED'], 0],
            ['Giày chạy bộ Nike Velocity Run', 'Nike', 'Chạy bộ', 'Giày chạy bộ', 'shoe', 3290000, 0, 'shoe', ['ORG', 'BLK', 'WHT'], 1],
            ['Giày chạy bộ Adidas Cloud Stride', 'Adidas', 'Chạy bộ', 'Giày chạy bộ', 'shoe', 2890000, 10, 'shoe', ['BLU', 'GRY'], 1],
            ['Giày chạy bộ Puma Tempo Max', 'Puma', 'Chạy bộ', 'Giày chạy bộ', 'shoe', 1990000, 25, 'shoe', ['RED', 'BLK'], 0],
            ['Giày chạy bộ Mizuno Wave Sky Lite', 'Mizuno', 'Chạy bộ', 'Giày chạy bộ', 'shoe', 3590000, 0, 'shoe', ['NVY', 'ORG'], 0],
            ['Áo chạy bộ Nike AirFlow Tee', 'Nike', 'Chạy bộ', 'Áo thi đấu & áo tập', 'jersey', 420000, 0, 'app', ['ORG', 'BLK', 'GRY'], 0],
            ['Quần chạy bộ Adidas Sprint Short', 'Adidas', 'Chạy bộ', 'Quần thể thao', 'shorts', 340000, 0, 'app', ['BLK', 'BLU'], 0],
            ['Áo khoác chạy bộ Puma Windbreaker', 'Puma', 'Chạy bộ', 'Áo khoác', 'jacket', 890000, 0, 'app', ['ORG', 'NVY'], 0],
            ['Mũ lưỡi trai Nike Run Cap', 'Nike', 'Chạy bộ', 'Mũ', 'cap', 260000, 0, 'one', ['BLK', 'WHT', 'ORG'], 0],
            ['Vợt tennis Yonex Smash Ace', 'Yonex', 'Tennis', 'Vợt', 'racket', 3190000, 0, 'one', ['BLK', 'GRN'], 1],
            ['Bóng tennis Adidas Court Tube (hộp 3 quả)', 'Adidas', 'Tennis', 'Bóng', 'tennisball', 190000, 0, 'one', ['YEL'], 0],
            ['Áo polo tennis Nike Court Polo', 'Nike', 'Tennis', 'Áo thi đấu & áo tập', 'jersey', 560000, 0, 'app', ['WHT', 'NVY'], 0],
            ['Giày tennis Adidas Baseline', 'Adidas', 'Tennis', 'Giày tennis', 'shoe', 2690000, 10, 'shoe', ['WHT', 'BLU'], 0],
            ['Bóng chuyền Mizuno Spike Ball', 'Mizuno', 'Bóng chuyền', 'Bóng', 'volleyball', 580000, 0, 'b5v', ['BLU'], 1],
            ['Giày bóng chuyền Mizuno Wave Lightning', 'Mizuno', 'Bóng chuyền', 'Giày bóng chuyền', 'shoe', 2790000, 0, 'shoe', ['WHT', 'RED'], 0],
            ['Áo bóng chuyền Mizuno Rally Jersey', 'Mizuno', 'Bóng chuyền', 'Áo thi đấu & áo tập', 'jersey', 420000, 0, 'app', ['BLU', 'ORG'], 0],
            ['Tạ tay Adidas Hex Dumbbell 5kg', 'Adidas', 'Gym & Fitness', 'Tạ & dụng cụ tập', 'dumbbell', 450000, 0, 'one', ['BLK', 'BLU'], 0],
            ['Tạ tay Puma Neo Dumbbell 10kg', 'Puma', 'Gym & Fitness', 'Tạ & dụng cụ tập', 'dumbbell', 790000, 0, 'one', ['BLK', 'ORG'], 0],
            ['Túi trống tập gym Nike Duffel', 'Nike', 'Gym & Fitness', 'Túi & balo', 'bag', 790000, 15, 'one', ['BLK', 'NVY'], 1],
            ['Balo thể thao Adidas Daily Pack', 'Adidas', 'Gym & Fitness', 'Túi & balo', 'bag', 690000, 0, 'one', ['GRY', 'BLK'], 0],
            ['Bình nước thể thao Puma Hydro 750ml', 'Puma', 'Gym & Fitness', 'Bình nước', 'bottle', 190000, 0, 'one', ['BLU', 'ORG', 'BLK'], 0],
            ['Áo khoác gió Nike Training', 'Nike', 'Gym & Fitness', 'Áo khoác', 'jacket', 1150000, 20, 'app', ['BLK', 'GRN'], 1],
            ['Quần tập gym Puma Flex Short', 'Puma', 'Gym & Fitness', 'Quần thể thao', 'shorts', 380000, 0, 'app', ['GRY', 'NVY'], 0],
        ];
        $guideId = ['app' => 1, 'shoe' => 2, 'ball' => 3];
        $specsByArt = [
            'shoe' => [['Chất liệu thân giày', 'Vải lưới thoáng khí, lớp phủ chống mài mòn'], ['Đế ngoài', 'Cao su bám sân'], ['Đế giữa', 'Foam đàn hồi'], ['Độ ôm', 'Vừa chân, dây buộc truyền thống']],
            'jersey' => [['Chất liệu', 'Polyester co giãn, nhanh khô'], ['Kiểu dáng', 'Regular fit'], ['Công nghệ', 'Thấm hút mồ hôi'], ['Hướng dẫn giặt', 'Giặt nước lạnh, không dùng chất tẩy']],
            'jacket' => [['Chất liệu', 'Vải dù nhẹ chống gió'], ['Kiểu dáng', 'Regular fit, khóa kéo toàn thân'], ['Túi', 'Hai túi khóa kéo'], ['Hướng dẫn giặt', 'Giặt nước lạnh']],
            'shorts' => [['Chất liệu', 'Polyester thoáng khí'], ['Cạp quần', 'Chun co giãn, dây rút'], ['Kiểu dáng', 'Regular fit'], ['Hướng dẫn giặt', 'Giặt nước lạnh']],
            'football' => [['Chất liệu', 'Da tổng hợp PU'], ['Ruột bóng', 'Butyl giữ hơi tốt'], ['Môn sử dụng', 'Bóng đá'], ['Bảo quản', 'Bơm vừa đủ hơi, tránh phơi nắng gắt']],
            'basketball' => [['Chất liệu', 'Cao su/da tổng hợp'], ['Môn sử dụng', 'Bóng rổ'], ['Mặt bóng', 'Rãnh sâu tăng độ bám'], ['Bảo quản', 'Bơm vừa đủ hơi']],
            'volleyball' => [['Chất liệu', 'Da tổng hợp mềm'], ['Môn sử dụng', 'Bóng chuyền'], ['Cấu tạo', 'Ghép panel may/dán'], ['Bảo quản', 'Bơm vừa đủ hơi']],
            'tennisball' => [['Chất liệu', 'Cao su lõi, phủ nỉ'], ['Quy cách', 'Hộp 3 quả'], ['Môn sử dụng', 'Tennis'], ['Bảo quản', 'Đậy kín hộp sau khi dùng']],
            'racket' => [['Khung vợt', 'Carbon graphite'], ['Độ cứng', 'Trung bình'], ['Cân bằng', 'Hơi nặng đầu'], ['Phụ kiện kèm theo', 'Bao vợt']],
            'bag' => [['Chất liệu', 'Vải polyester chống nước nhẹ'], ['Ngăn chứa', 'Ngăn chính, ngăn phụ, ngăn giày'], ['Quai đeo', 'Quai xách và dây đeo chéo'], ['Hướng dẫn vệ sinh', 'Lau bằng khăn ẩm']],
            'bottle' => [['Chất liệu', 'Nhựa Tritan an toàn thực phẩm'], ['Dung tích', '750 ml'], ['Nắp', 'Nắp bật chống rò'], ['Vệ sinh', 'Rửa tay, không dùng nước sôi']],
            'cap' => [['Chất liệu', 'Cotton pha polyester'], ['Khóa điều chỉnh', 'Móc cài phía sau'], ['Kiểu dáng', 'Mũ lưỡi trai vành cong'], ['Vệ sinh', 'Giặt tay nhẹ']],
            'gloves' => [['Chất liệu lòng bàn tay', 'Latex bám tốt'], ['Cổ tay', 'Dây dán điều chỉnh'], ['Môn sử dụng', 'Thủ môn bóng đá'], ['Bảo quản', 'Rửa nước lạnh, phơi nơi thoáng mát']],
            'dumbbell' => [['Chất liệu', 'Lõi gang bọc cao su'], ['Tay cầm', 'Khía chống trượt'], ['Thiết kế', 'Lục giác chống lăn'], ['Môn sử dụng', 'Tập tạ, fitness']],
        ];
        $now = time();
        foreach ($P as $i => [$name, $brand, $sport, $cat, $art, $price, $pct, $sizeSet, $colors, $feat]) {
            $code = 'SZ' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT);
            $sale = $pct > 0 ? (int) (round($price * (100 - $pct) / 100 / 1000) * 1000) : null;
            $guide = in_array($art, ['shoe'], true) ? 2 : (in_array($art, ['jersey', 'jacket', 'shorts', 'gloves'], true) ? 1 : (in_array($art, ['football', 'basketball', 'volleyball'], true) ? 3 : null));
            $created = date('Y-m-d H:i:s', $now - (($i * 7) % 90) * 86400 - mt_rand(0, 40000));
            $pid = Database::insert('products', [
                'code' => $code, 'name' => $name, 'slug' => slugify($name), 'brand_id' => self::$ids['brand:' . $brand], 'sport_id' => self::$ids['sport:' . $sport],
                'category_id' => self::$ids['cat:' . $cat], 'size_guide_id' => $guide,
                'short_description' => $name . ' – thiết kế bền bỉ, phù hợp cho ' . mb_strtolower($sport) . '.',
                'description' => $name . ' dành cho người chơi ' . mb_strtolower($sport) . ' ở mọi trình độ. Sản phẩm chú trọng độ bền, sự thoải mái và khả năng vận động linh hoạt trong suốt buổi tập hoặc trận đấu.'
                    . "\n\nLưu ý: đây là sản phẩm dữ liệu mẫu phục vụ trình diễn hệ thống; tên mẫu, giá và hình ảnh minh họa không phải thông tin chính thức của hãng.",
                'warranty_policy' => "Bảo hành 6 tháng cho lỗi sản xuất (bong keo, đứt chỉ, hỏng khóa).\nKhông bảo hành hao mòn tự nhiên, hư hỏng do sử dụng sai cách.\nĐổi trả trong 7 ngày nếu sản phẩm còn nguyên tem mác.",
                'base_price' => $price, 'sale_price' => $sale, 'is_featured' => $feat, 'status' => 'active',
                'created_at' => $created,
            ]);
            self::$ids['product:' . $code] = $pid;
            $order = 0;
            foreach ($specsByArt[$art] as [$k, $v]) {
                Database::insert('product_specs', ['product_id' => $pid, 'spec_key' => $k, 'spec_value' => $v, 'sort_order' => ++$order]);
            }
            Database::insert('product_specs', ['product_id' => $pid, 'spec_key' => 'Thương hiệu', 'spec_value' => $brand, 'sort_order' => ++$order]);

            $sortImg = 0;
            foreach ($colors as $ci => $cc) {
                [$colorId, $hex] = self::$colors[$cc];
                $artColor = ($hex === '#FFFFFF') ? '#E8ECF4' : $hex;
                if ($art === 'football') { $artColor = $cc === 'WHT' ? '#101B35' : $hex; }
                if ($art === 'basketball') { $artColor = '#FF6B35'; }
                if ($art === 'tennisball') { $artColor = '#D9E21F'; }
                if ($art === 'volleyball') { $artColor = $hex === '#FFFFFF' ? '#2563EB' : $hex; }
                foreach (['main', 'angle', 'detail'] as $v) {
                    $rel = self::save('products/' . strtolower($code . '-' . $cc . '-' . $v) . '.svg', Art::product($art, $artColor, $v));
                    Database::insert('product_images', ['product_id' => $pid, 'color_id' => $colorId, 'path' => $rel,
                        'alt' => $name . ' – ' . self::$colors[$cc][2], 'is_primary' => ($ci === 0 && $v === 'main') ? 1 : 0, 'sort_order' => ++$sortImg]);
                }
                foreach ($S[$sizeSet] as $sz) {
                    $r = mt_rand(1, 100);
                    $stock = $r <= 8 ? 0 : ($r <= 18 ? mt_rand(1, 4) : mt_rand(6, 40));
                    $vid = Database::insert('product_variants', [
                        'product_id' => $pid, 'sku' => $code . '-' . $cc . '-' . $sz, 'size_id' => self::$sizes[$sz], 'color_id' => $colorId,
                        'stock_qty' => $stock, 'low_stock_threshold' => 5, 'created_at' => $created,
                    ]);
                    if ($stock > 0) {
                        Database::insert('inventory_transactions', ['variant_id' => $vid, 'type' => 'import', 'quantity_change' => $stock, 'stock_before' => 0,
                            'stock_after' => $stock, 'reference_type' => 'seed', 'note' => 'Nhập kho ban đầu (dữ liệu mẫu)', 'created_by' => self::$ids['admin'], 'created_at' => $created]);
                    }
                }
            }
        }
    }

    // ---------------------------------------------------------------- khuyến mãi, banner
    private static function marketing(): void
    {
        $c = [
            ['WELCOME10', 'Giảm 10% cho đơn từ 300.000₫ (tối đa 100.000₫), mỗi tài khoản dùng 1 lần', 'percent', 10, 100000, 300000, null, 1, -200, 365],
            ['GIAM50K', 'Giảm 50.000₫ cho đơn từ 500.000₫', 'fixed', 50000, null, 500000, null, null, -200, 365],
            ['SPORT20', 'Giảm 20% cho đơn từ 1.000.000₫ (tối đa 300.000₫), 100 lượt', 'percent', 20, 300000, 1000000, 100, null, -30, 120],
            ['HETHAN', 'Mã đã hết hạn – dùng để kiểm thử', 'fixed', 30000, null, 0, null, null, -60, -30],
            ['SAPDIENRA', 'Mã chưa đến ngày áp dụng – dùng để kiểm thử', 'fixed', 30000, null, 0, null, null, 30, 90],
            ['HETLUOT', 'Mã đã hết lượt sử dụng – dùng để kiểm thử', 'fixed', 30000, null, 0, 1, null, -30, 90],
        ];
        foreach ($c as [$code, $desc, $type, $val, $max, $min, $limit, $per, $from, $to]) {
            self::$ids['coupon:' . $code] = Database::insert('coupons', [
                'code' => $code, 'description' => $desc, 'discount_type' => $type, 'discount_value' => $val, 'max_discount' => $max,
                'min_order_amount' => $min, 'usage_limit' => $limit, 'per_user_limit' => $per, 'used_count' => $code === 'HETLUOT' ? 1 : 0,
                'starts_at' => self::ago(-$from, 0), 'ends_at' => self::ago(-$to, 23),   // $from/$to là số ngày so với hôm nay (âm = quá khứ)
            ]);
        }
        $banners = [
            ['Mùa giải mới, đôi giày mới', 'Ưu đãi đến 25% cho giày chạy bộ và giày bóng đá', 'shoe', '#2563EB', '26'],
            ['Áo đấu mang tên đội bạn', 'Thiết kế áo có tên, số và logo riêng, gửi yêu cầu báo giá ngay trên website', 'jersey', '#FFFFFF', '10'],
            ['Sân chơi cho mọi môn thể thao', 'Bóng, vợt và phụ kiện cho bóng đá, bóng rổ, cầu lông và tennis', 'basketball', '#FF6B35', '07'],
        ];
        foreach ($banners as $i => [$t, $sub, $art, $col, $num]) {
            $img = self::save('banners/hero-' . ($i + 1) . '.svg', Art::banner($art, $i === 1 ? '#2563EB' : '#FF6B35', $num, $col));
            Database::insert('banners', ['title' => $t, 'subtitle' => $sub, 'image' => $img, 'position' => 'home_hero', 'sort_order' => $i + 1]);
        }
    }

    // ---------------------------------------------------------------- dịch vụ in áo
    private static function jerseyService(): void
    {
        $tpl = [
            ['Classic Navy', 'classic', 'Bóng đá', 190000, '#101B35', '#2563EB', 'round', 'Áo trơn, viền ngực nổi bật'],
            ['Sọc đứng xanh', 'stripe', 'Bóng đá', 210000, '#2563EB', '#FFFFFF', 'vneck', 'Sọc đứng kiểu câu lạc bộ'],
            ['Chéo cam', 'sash', 'Bóng đá', 220000, '#FFFFFF', '#FF6B35', 'round', 'Dải chéo ngang thân áo'],
            ['Chia đôi', 'split', 'Bóng chuyền', 230000, '#101B35', '#FF6B35', 'round', 'Hai nửa thân áo khác màu'],
            ['Classic trắng', 'classic', 'Cầu lông', 180000, '#FFFFFF', '#2563EB', 'polo', 'Áo cổ polo thanh lịch'],
            ['Sọc chạy bộ', 'stripe', 'Chạy bộ', 200000, '#FF6B35', '#101B35', 'round', 'Áo nhẹ cho giải chạy phong trào'],
        ];
        $tplIds = [];
        foreach ($tpl as $i => [$name, $style, $sport, $price, $p, $s, $collar, $desc]) {
            $img = self::save('jerseys/template-' . slugify($name) . '.svg', Art::jersey($style, $p, $s, $collar, 'front', '10'));
            $tplIds[$name] = Database::insert('jersey_templates', ['name' => $name, 'slug' => slugify($name), 'sport_id' => self::$ids['sport:' . $sport], 'style' => $style,
                'preview_image' => $img, 'base_price' => $price, 'description' => $desc, 'sort_order' => $i + 1]);
        }
        $uid = self::$ids['user:customer@sportzone.local'];
        $collarId = fn(string $c) => (int) Database::value('SELECT id FROM jersey_collar_styles WHERE code = ?', [$c]);
        $designs = [
            ['Đội CNTT – áo sân nhà', 'Sọc đứng xanh', 'Bóng đá', '#2563EB', '#FFFFFF', 'vneck', 'CTUT FC', 'submitted', 12],
            ['Giải chạy sáng chủ nhật', 'Sọc chạy bộ', 'Chạy bộ', '#FF6B35', '#101B35', 'round', 'Sunday Run', 'quoted', 16],
            ['CLB bóng chuyền Phường 1', 'Chia đôi', 'Bóng chuyền', '#101B35', '#FF6B35', 'round', 'Phuong 1 VC', 'in_production', 10],
        ];
        $players = [['NAM', '7'], ['HUY', '10'], ['KIỆT', '9'], ['LONG', '5'], ['BẢO', '11'], ['KHOA', '3']];
        foreach ($designs as $i => [$dname, $tname, $sport, $p, $s, $collar, $team, $status, $qty]) {
            $tid = $tplIds[$tname];
            $style = Database::value('SELECT style FROM jersey_templates WHERE id = ?', [$tid]);
            $json = ['version' => 1, 'template' => $tname, 'style' => $style, 'colors' => ['primary' => $p, 'secondary' => $s], 'collar' => $collar,
                'text' => ['team' => $team, 'front_number' => true, 'back_name' => true], 'placements' => ['chest_left' => 'logo', 'back_center' => 'number'], 'view' => 'front'];
            $did = Database::insert('jersey_designs', [
                'user_id' => $uid, 'template_id' => $tid, 'name' => $dname, 'sport_id' => self::$ids['sport:' . $sport], 'material_id' => 1, 'collar_id' => $collarId($collar),
                'primary_color' => $p, 'secondary_color' => $s, 'team_name' => $team, 'design_json' => json_encode($json, JSON_UNESCAPED_UNICODE), 'status' => 'saved',
                'created_at' => self::ago(20 - $i * 5),
            ]);
            $prev = self::save('jerseys/design-' . $did . '.svg', Art::jersey($style, $p, $s, $collar, 'front', '10', null, $team));
            Database::update('jersey_designs', ['preview_image' => $prev], 'id = ?', [$did]);
            $created = self::ago(18 - $i * 5, 9);
            $quoted = $status === 'quoted' || $status === 'in_production';
            $rid = Database::insert('printing_requests', [
                'request_code' => 'IN' . date('ymd', strtotime($created)) . '-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'user_id' => $uid, 'design_id' => $did,
                'contact_name' => 'Nguyễn Minh Anh', 'contact_phone' => '0900000011', 'contact_email' => 'customer@sportzone.local', 'quantity' => $qty,
                'customer_note' => 'Mong nhận áo trước cuối tháng (yêu cầu mẫu).', 'status' => $status,
                'quoted_unit_price' => $quoted ? 245000 : null, 'quoted_total' => $quoted ? 245000 * $qty : null,
                'quote_note' => $quoted ? 'Giá đã gồm in tên, số và logo ngực (báo giá mẫu).' : null, 'quote_valid_until' => $quoted ? date('Y-m-d', strtotime('+14 days')) : null,
                'handled_by' => $status === 'submitted' ? null : self::$ids['sales'], 'created_at' => $created,
            ]);
            $perPlayer = intdiv($qty, 3);
            foreach (array_slice($players, 0, 3) as $k => [$pn, $num]) {
                Database::insert('printing_request_items', ['request_id' => $rid, 'player_name' => $pn, 'player_number' => $num,
                    'size_id' => self::$sizes[['M', 'L', 'XL'][$k]], 'quantity' => $k === 2 ? $qty - 2 * $perPlayer : $perPlayer]);
            }
            $chain = ['submitted' => ['submitted'], 'quoted' => ['submitted', 'reviewing', 'quoted'], 'in_production' => ['submitted', 'reviewing', 'quoted', 'customer_approved', 'in_production']][$status];
            $prev = null;
            foreach ($chain as $k => $st) {
                Database::insert('print_status_history', ['request_id' => $rid, 'from_status' => $prev, 'to_status' => $st,
                    'note' => $k === 0 ? 'Khách gửi yêu cầu' : null, 'changed_by' => $k === 0 ? $uid : self::$ids['sales'], 'created_at' => date('Y-m-d H:i:s', strtotime($created) + $k * 7200)]);
                $prev = $st;
            }
        }
    }

    // ---------------------------------------------------------------- đơn hàng
    private static function orders(): void
    {
        $ship = Database::select('SELECT id, code, base_fee, free_threshold FROM shipping_methods WHERE code <> \'pickup\'');
        $payId = (int) Database::value("SELECT id FROM payment_methods WHERE code = 'cod'");
        $variants = Database::select(
            "SELECT v.id, v.product_id, v.sku, v.stock_qty, p.name pname, p.base_price, p.sale_price, s.name size_name, c.name color_name,
                    (SELECT path FROM product_images i WHERE i.product_id = v.product_id AND i.color_id = v.color_id ORDER BY i.sort_order LIMIT 1) image
             FROM product_variants v JOIN products p ON p.id = v.product_id JOIN sizes s ON s.id = v.size_id JOIN colors c ON c.id = v.color_id");
        $stock = [];
        foreach ($variants as $v) { $stock[$v['id']] = (int) $v['stock_qty']; }
        $addr = [];
        foreach (Database::select('SELECT a.*, p.name province_name FROM user_addresses a JOIN provinces p ON p.id = a.province_id') as $a) { $addr[(int) $a['user_id']] = $a; }
        $provinces = Database::select("SELECT id, name FROM provinces WHERE name IN ('Cần Thơ','TP. Hồ Chí Minh','Hà Nội','Đà Nẵng','Vĩnh Long')");
        $guests = ['Lương Thế Vinh', 'Ngô Bảo Châu', 'Đỗ Thùy Trang', 'Mai Quốc Khánh', 'Châu Thanh Tâm'];
        $counter = [];
        $reasons = ['Khách đổi ý', 'Đặt nhầm size', 'Không liên lạc được khi giao', 'Đặt trùng đơn'];

        Database::transaction(function () use (&$stock, $ship, $payId, $variants, $addr, $provinces, $guests, &$counter, $reasons) {
            for ($n = 0; $n < 150; $n++) {
                $daysAgo = (int) floor(pow(mt_rand() / mt_getrandmax(), 1.5) * 150);
                $placedTs = strtotime('today') - $daysAgo * 86400 + mt_rand(8, 21) * 3600 + mt_rand(0, 59) * 60;
                if ($placedTs > time()) { $placedTs = time() - mt_rand(600, 7200); }
                $r = mt_rand(1, 100);
                if ($daysAgo >= 14)    { $status = $r <= 80 ? 'delivered' : ($r <= 91 ? 'cancelled' : ($r <= 96 ? 'return_requested' : 'delivered')); }
                elseif ($daysAgo >= 5) { $status = $r <= 45 ? 'delivered' : ($r <= 55 ? 'cancelled' : ($r <= 70 ? 'shipping' : ($r <= 85 ? 'processing' : 'confirmed'))); }
                else                   { $status = $r <= 40 ? 'pending' : ($r <= 65 ? 'confirmed' : ($r <= 85 ? 'processing' : ($r <= 95 ? 'shipping' : 'cancelled'))); }

                // chọn 1–3 biến thể còn hàng, khác sản phẩm nhau
                $items = []; $usedProducts = [];
                for ($k = 0, $want = mt_rand(1, 3); $k < $want; $k++) {
                    for ($try = 0; $try < 30; $try++) {
                        $v = self::pick($variants); $qty = mt_rand(1, 2);
                        if ($stock[$v['id']] >= $qty + 1 && !isset($usedProducts[$v['product_id']])) { $items[] = [$v, $qty]; $usedProducts[$v['product_id']] = true; break; }
                    }
                }
                if (!$items) { continue; }

                $subtotal = 0;
                foreach ($items as [$v, $q]) { $subtotal += (float) ($v['sale_price'] ?? $v['base_price']) * $q; }
                $sm = self::pick($ship);
                $fee = ($sm['free_threshold'] !== null && $subtotal >= (float) $sm['free_threshold']) ? 0 : (float) $sm['base_fee'];
                $couponId = null; $couponCode = null; $discount = 0;
                $rc = mt_rand(1, 100);
                if ($rc <= 18 && $subtotal >= 300000) { $couponCode = 'WELCOME10'; $discount = min(round($subtotal * 0.10), 100000); }
                elseif ($rc <= 30 && $subtotal >= 500000) { $couponCode = 'GIAM50K'; $discount = 50000; }
                if ($couponCode) { $couponId = self::$ids['coupon:' . $couponCode]; }

                $isGuest = mt_rand(1, 100) <= 15;
                if ($isGuest) {
                    $uid = null; $name = self::pick($guests); $phone = '09000' . mt_rand(10000, 99999); $email = null; $prov = self::pick($provinces);
                    $provName = $prov['name']; $provId = (int) $prov['id']; $wardText = 'Phường/Xã (địa chỉ mẫu)'; $line = 'Số ' . mt_rand(1, 99) . ', đường số ' . mt_rand(1, 20) . ' (địa chỉ mẫu)';
                } else {
                    $uid = (int) self::pick(self::$ids['customers']); $a = $addr[$uid];
                    $name = $a['receiver_name']; $phone = $a['phone']; $email = Database::value('SELECT email FROM users WHERE id = ?', [$uid]);
                    $provName = $a['province_name']; $provId = (int) $a['province_id']; $wardText = $a['ward_text']; $line = $a['address_line'];
                }

                $day = date('ymd', $placedTs);
                $counter[$day] = ($counter[$day] ?? 0) + 1;
                $code = 'SZ' . $day . '-' . str_pad((string) $counter[$day], 4, '0', STR_PAD_LEFT);
                $total = $subtotal + $fee - $discount;
                $payStatus = in_array($status, ['delivered', 'return_requested'], true) ? 'paid' : 'unpaid';
                $oid = Database::insert('orders', [
                    'order_code' => $code, 'user_id' => $uid, 'customer_name' => $name, 'customer_email' => $email, 'customer_phone' => $phone,
                    'ship_province_id' => $provId, 'ship_province_name' => $provName, 'ship_ward_name' => $wardText, 'ship_address_line' => $line,
                    'note' => mt_rand(1, 100) <= 20 ? 'Gọi trước khi giao hàng.' : null, 'shipping_method_id' => $sm['id'], 'payment_method_id' => $payId,
                    'subtotal' => $subtotal, 'shipping_fee' => $fee, 'discount_amount' => $discount, 'total' => $total, 'coupon_id' => $couponId, 'coupon_code' => $couponCode,
                    'payment_status' => $payStatus, 'status' => $status, 'cancel_reason' => $status === 'cancelled' ? self::pick($reasons) : null,
                    'placed_at' => date('Y-m-d H:i:s', $placedTs), 'created_at' => date('Y-m-d H:i:s', $placedTs),
                ]);

                // lịch sử trạng thái
                $chains = [
                    'pending' => ['pending'], 'confirmed' => ['pending', 'confirmed'], 'processing' => ['pending', 'confirmed', 'processing'],
                    'shipping' => ['pending', 'confirmed', 'processing', 'shipping'], 'delivered' => ['pending', 'confirmed', 'processing', 'shipping', 'delivered'],
                    'return_requested' => ['pending', 'confirmed', 'processing', 'shipping', 'delivered', 'return_requested'],
                    'cancelled' => mt_rand(0, 1) ? ['pending', 'confirmed', 'cancelled'] : ['pending', 'cancelled'],
                ];
                $ts = $placedTs; $prev = null; $deliveredTs = null; $cancelTs = null;
                foreach ($chains[$status] as $k => $st) {
                    if ($k > 0) { $ts = min(time() - 60, $ts + mt_rand(2, 20) * 3600); }
                    if ($st === 'delivered') { $deliveredTs = $ts; }
                    if ($st === 'cancelled') { $cancelTs = $ts; }
                    Database::insert('order_status_history', ['order_id' => $oid, 'from_status' => $prev, 'to_status' => $st,
                        'note' => $st === 'pending' ? 'Khách đặt hàng' : ($st === 'cancelled' ? 'Đơn bị hủy' : null),
                        'changed_by' => $k === 0 ? $uid : self::$ids['sales'], 'created_at' => date('Y-m-d H:i:s', $ts)]);
                    $prev = $st;
                }

                // chi tiết đơn + trừ kho theo biến thể
                foreach ($items as [$v, $q]) {
                    $unit = (float) ($v['sale_price'] ?? $v['base_price']);
                    Database::insert('order_items', ['order_id' => $oid, 'variant_id' => $v['id'], 'product_id' => $v['product_id'], 'product_name' => $v['pname'], 'sku' => $v['sku'],
                        'size_name' => $v['size_name'], 'color_name' => $v['color_name'], 'image' => $v['image'], 'unit_price' => $unit, 'quantity' => $q, 'line_total' => $unit * $q]);
                    $before = $stock[$v['id']]; $after = $before - $q; $stock[$v['id']] = $after;
                    Database::insert('inventory_transactions', ['variant_id' => $v['id'], 'type' => 'sale', 'quantity_change' => -$q, 'stock_before' => $before, 'stock_after' => $after,
                        'reference_type' => 'order', 'reference_id' => $oid, 'note' => 'Bán hàng ' . $code, 'created_at' => date('Y-m-d H:i:s', $placedTs)]);
                    if ($status === 'cancelled') {   // hủy đơn -> hoàn kho
                        $stock[$v['id']] = $before;
                        Database::insert('inventory_transactions', ['variant_id' => $v['id'], 'type' => 'cancel_return', 'quantity_change' => $q, 'stock_before' => $after, 'stock_after' => $before,
                            'reference_type' => 'order', 'reference_id' => $oid, 'note' => 'Hoàn kho do hủy ' . $code, 'created_at' => date('Y-m-d H:i:s', $cancelTs ?? $placedTs)]);
                    }
                }

                Database::insert('payments', ['order_id' => $oid, 'payment_method_id' => $payId, 'provider' => 'cod', 'txn_ref' => 'COD-' . $code, 'amount' => $total,
                    'status' => $payStatus === 'paid' ? 'success' : ($status === 'cancelled' ? 'failed' : 'pending'),
                    'paid_at' => $payStatus === 'paid' ? date('Y-m-d H:i:s', $deliveredTs ?? $placedTs) : null, 'created_at' => date('Y-m-d H:i:s', $placedTs)]);
                if ($couponId && $status !== 'cancelled') {
                    Database::insert('coupon_usages', ['coupon_id' => $couponId, 'user_id' => $uid, 'order_id' => $oid, 'discount_amount' => $discount, 'used_at' => date('Y-m-d H:i:s', $placedTs)]);
                    Database::execute('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?', [$couponId]);
                }
                if ($status === 'return_requested' && $uid) {
                    Database::insert('return_requests', ['order_id' => $oid, 'user_id' => $uid, 'reason' => self::pick(['Sản phẩm không vừa size', 'Sản phẩm lỗi đường may', 'Nhận sai màu']),
                        'description' => 'Yêu cầu đổi trả mẫu.', 'status' => 'requested', 'created_at' => date('Y-m-d H:i:s', $ts)]);
                }
            }
            foreach ($stock as $vid => $qty) { Database::execute('UPDATE product_variants SET stock_qty = ? WHERE id = ?', [$qty, $vid]); }
        });
    }

    // ---------------------------------------------------------------- đánh giá, yêu thích, liên hệ, nhật ký
    private static function reviewsAndMisc(): void
    {
        $pool = [
            5 => ['Rất hài lòng', 'Chất lượng đúng như mô tả, đóng gói cẩn thận. Sẽ ủng hộ tiếp.'],
            4 => ['Tốt', 'Sản phẩm ổn, giao hàng nhanh. Hơi chật một chút so với size thường mang.'],
            3 => ['Tạm được', 'Dùng được nhưng mình kỳ vọng hoàn thiện tốt hơn một chút.'],
            2 => ['Chưa như mong đợi', 'Màu thực tế hơi khác ảnh, mong shop cập nhật hình rõ hơn.'],
            1 => ['Không hài lòng', 'Sản phẩm không đúng kỳ vọng, đã liên hệ shop để đổi.'],
        ];
        $rows = Database::select("SELECT o.id order_id, o.user_id, o.placed_at, (SELECT product_id FROM order_items WHERE order_id = o.id ORDER BY id LIMIT 1) product_id
                                  FROM orders o WHERE o.status = 'delivered' AND o.user_id IS NOT NULL ORDER BY o.id");
        $seen = [];
        foreach ($rows as $row) {
            if (mt_rand(1, 100) > 45 || !$row['product_id']) { continue; }
            $key = $row['user_id'] . '-' . $row['product_id'];
            if (isset($seen[$key])) { continue; }
            $seen[$key] = true;
            $rr = mt_rand(1, 100); $rating = $rr <= 50 ? 5 : ($rr <= 80 ? 4 : ($rr <= 92 ? 3 : ($rr <= 97 ? 2 : 1)));
            $sr = mt_rand(1, 100); $status = $sr <= 85 ? 'approved' : 'pending';
            $at = date('Y-m-d H:i:s', min(time() - 3600, strtotime($row['placed_at']) + mt_rand(4, 12) * 86400));
            $reply = ($status === 'approved' && mt_rand(1, 100) <= 30) ? 'Cảm ơn bạn đã tin tưởng SPORTZONE, hẹn gặp lại bạn ở những đơn hàng sau!' : null;
            Database::insert('product_reviews', ['product_id' => $row['product_id'], 'user_id' => $row['user_id'], 'order_id' => $row['order_id'], 'rating' => $rating,
                'title' => $pool[$rating][0], 'content' => $pool[$rating][1], 'status' => $status, 'admin_reply' => $reply,
                'replied_by' => $reply ? self::$ids['sales'] : null, 'replied_at' => $reply ? $at : null, 'created_at' => $at]);
        }
        $allProducts = array_column(Database::select('SELECT id FROM products'), 'id');
        foreach (self::$ids['customers'] as $uid) {
            foreach (array_rand(array_flip($allProducts), mt_rand(3, 6)) as $pid) {
                Database::insert('wishlists', ['user_id' => $uid, 'product_id' => $pid]);
            }
        }
        $item = Database::first("SELECT oi.id, o.user_id FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.status = 'delivered' AND o.user_id IS NOT NULL LIMIT 1");
        if ($item) {
            Database::insert('warranty_requests', ['order_item_id' => $item['id'], 'user_id' => $item['user_id'], 'issue' => 'Đường chỉ ở phần đế bị bung sau 2 tuần sử dụng (yêu cầu mẫu).']);
        }
        foreach ([['Lê Thanh Tùng', 'tung@example.com', 'Hỏi về đặt in áo số lượng lớn', 'Đội mình cần khoảng 30 áo, shop báo giúp thời gian sản xuất nhé.'],
                  ['Phan Thị Mai', 'mai@example.com', 'Chính sách đổi trả', 'Mình mua giày nhưng chưa vừa size, còn đổi được không?']] as [$n, $e, $s, $m]) {
            Database::insert('contact_messages', ['name' => $n, 'email' => $e, 'subject' => $s, 'message' => $m]);
        }
        Database::insert('activity_logs', ['user_id' => self::$ids['admin'], 'action' => 'system.seed', 'description' => 'Nạp dữ liệu demo', 'ip_address' => '127.0.0.1']);
    }

    private static function stockAlerts(): void
    {
        Database::execute("INSERT INTO stock_alerts (variant_id, status, triggered_stock, triggered_at)
                           SELECT v.id, 'open', v.stock_qty, NOW() FROM product_variants v WHERE v.stock_qty <= v.low_stock_threshold");
    }

    private static function aggregates(): void
    {
        Database::execute("UPDATE products p SET
            sold_count   = COALESCE((SELECT SUM(oi.quantity) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = p.id AND o.status <> 'cancelled'), 0),
            rating_count = (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.id AND r.status = 'approved'),
            rating_avg   = COALESCE((SELECT ROUND(AVG(r.rating), 2) FROM product_reviews r WHERE r.product_id = p.id AND r.status = 'approved'), 0),
            view_count   = FLOOR(60 + RAND(7) * 1900)");
    }
}
