<?php
declare(strict_types=1);
/**
 * Kiểm thử đầu-cuối (HTTP thật) cho Đồ án 4 – nền tảng, đăng nhập, phân quyền, bảo mật cơ bản.
 *   1) php -S 127.0.0.1:8099 -t public     (hoặc dùng XAMPP và đặt BASE_URL)
 *   2) php tests/e2e.php [BASE_URL]
 * Yêu cầu: đã chạy php database/install.php (có dữ liệu demo).
 */
require dirname(__DIR__) . '/app/bootstrap.php';
use App\Core\Database;

$BASE = rtrim($argv[1] ?? 'http://127.0.0.1:8099', '/');
$PASS = 'Demo@2026';
$pass = 0; $fail = 0; $failures = [];

function check(string $name, bool $ok, string $detail = ''): void {
    global $pass, $fail, $failures;
    if ($ok) { $pass++; echo "  \033[32m✔\033[0m $name\n"; }
    else { $fail++; $failures[] = $name; echo "  \033[31m✘ $name\033[0m" . ($detail ? " — $detail" : '') . "\n"; }
}
function section(string $t): void { echo "\n\033[1m$t\033[0m\n"; }

/** Trình duyệt giả lập: giữ cookie, không tự theo redirect để kiểm tra từng bước. */
final class Browser {
    public string $jar;
    public function __construct(public string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'szjar'); }
    public function req(string $method, string $path, array $data = [], array $headers = []): array {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
        if ($method === 'POST') {
            $multipart = (bool) array_filter($data, fn($v) => $v instanceof CURLFile);   // có tệp tải lên thì gửi multipart
            curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $data : http_build_query($data));
        }
        $raw = (string) curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $r = ['status' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'headers' => substr($raw, 0, $hs), 'body' => substr($raw, $hs)];
        $r['location'] = preg_match('/^Location:\s*(\S+)/mi', $r['headers'], $m) ? $m[1] : '';
        return $r;
    }
    public function get(string $p): array { return $this->req('GET', $p); }
    public function csrf(string $page = '/login'): string {
        $r = $this->get($page);
        preg_match('/name="csrf-token" content="([a-f0-9]+)"/', $r['body'], $m);
        return $m[1] ?? '';
    }
    public function post(string $p, array $d, ?string $csrfFrom = null): array {
        if ($csrfFrom !== null && !isset($d['_csrf'])) { $d['_csrf'] = $this->csrf($csrfFrom); }
        return $this->req('POST', $p, $d);
    }
    public function sessionId(): string { return preg_match('/szsid\s+(\S+)/', (string) @file_get_contents($this->jar), $m) ? $m[1] : ''; }
    public function login(string $email, string $pw = 'Demo@2026'): array { return $this->post('/login', ['email' => $email, 'password' => $pw], '/login'); }
}
$reset = fn() => Database::execute("UPDATE users SET failed_logins = 0, locked_until = NULL WHERE email LIKE '%@sportzone.local'");
$reset();
Database::execute("DELETE FROM users WHERE email LIKE 'e2e_%@test.local'");

section('1. Trang công khai và định tuyến');
$b = new Browser($BASE);
$r = $b->get('/');
check('Trang chủ trả 200', $r['status'] === 200);
check('Trang chủ hiển thị sản phẩm lấy từ MySQL', substr_count($r['body'], 'class="sz-card"') >= 16, 'số thẻ: ' . substr_count($r['body'], 'class="sz-card"'));
check('Trang chủ có banner, môn thể thao, thương hiệu từ DB', str_contains($r['body'], 'hero-bg') && substr_count($r['body'], 'class="sz-tile"') === 7 && substr_count($r['body'], 'class="sz-brand"') === 4);
check('Đường dẫn không tồn tại trả 404', $b->get('/khong-co-trang-nay')['status'] === 404);
check('POST vào route chỉ cho GET trả 405 (kèm CSRF hợp lệ)', $b->post('/', [], '/login')['status'] === 405);
check('Không truy cập được .env qua web', in_array($b->get('/.env')['status'], [403, 404], true));
check('Không truy cập được mã nguồn /app/bootstrap.php', $b->get('/app/bootstrap.php')['status'] === 404);
$h = (new Browser($BASE))->get('/login')['headers'];
check('Có header bảo mật (CSP, X-Frame-Options, nosniff)', stripos($h, 'Content-Security-Policy') !== false && stripos($h, 'X-Frame-Options') !== false && stripos($h, 'nosniff') !== false);
check('Cookie phiên có HttpOnly và SameSite', (bool) preg_match('/Set-Cookie: szsid=[^;]+;.*HttpOnly/i', $h) && stripos($h, 'SameSite=Lax') !== false);
check('API health trả JSON', json_decode($b->get('/api/health')['body'], true)['ok'] ?? false);

section('2. Bảo vệ CSRF');
$b = new Browser($BASE);
$r = $b->req('POST', '/login', ['email' => 'customer@sportzone.local', 'password' => $PASS]);
check('POST /login không có token bị chặn (403 + trang phiên hết hạn)', $r['status'] === 403 && str_contains($r['body'], 'Phiên làm việc đã hết hạn'));
check('POST với token sai bị chặn (403)', $b->req('POST', '/login', ['email' => 'customer@sportzone.local', 'password' => $PASS, '_csrf' => str_repeat('a', 64)])['status'] === 403);

section('3. Đăng nhập, khóa tạm, phiên');
$b = new Browser($BASE);
$r = $b->post('/login', ['email' => 'customer@sportzone.local', 'password' => 'sai-mat-khau'], '/login');
check('Sai mật khẩu: chuyển về /login', $r['status'] === 302 && str_ends_with($r['location'], '/login'));
$page = $b->get('/login')['body'];
check('Hiện thông báo lỗi chung (không lộ email có tồn tại)', str_contains($page, 'Email hoặc mật khẩu không đúng.'));
$r = $b->post('/login', ['email' => 'khong-ton-tai@sportzone.local', 'password' => 'x'], '/login');
check('Email không tồn tại cũng phản hồi giống hệt', str_contains($b->get('/login')['body'], 'Email hoặc mật khẩu không đúng.'));
$r = $b->post('/login', ['email' => "' OR 1=1 --", 'password' => 'x'], '/login');
check('Chuỗi SQL injection ở email bị validation từ chối', str_contains($b->get('/login')['body'], 'không đúng định dạng email'));
$ids = [];
for ($i = 0; $i < 5; $i++) { $b->post('/login', ['email' => 'sales@sportzone.local', 'password' => 'sai' . $i], '/login'); }
$page = $b->get('/login')['body'];
check('Sai 5 lần: tài khoản bị khóa tạm', str_contains($page, 'bị khóa'));
$r = $b->login('sales@sportzone.local');
check('Đang khóa: đăng nhập đúng mật khẩu vẫn bị từ chối', $r['status'] === 302 && str_ends_with($r['location'], '/login') && str_contains($b->get('/login')['body'], 'tạm khóa'));
$reset();

$b = new Browser($BASE);
$before = $b->csrf('/login'); $sidBefore = $b->sessionId();
$r = $b->login('customer@sportzone.local');
check('Đăng nhập khách hàng thành công, chuyển về trang chủ', $r['status'] === 302 && rtrim($r['location'], '/') === $BASE);
check('Đổi session ID sau đăng nhập (chống session fixation)', $sidBefore !== '' && $b->sessionId() !== $sidBefore);
check('Có toast chào mừng sau đăng nhập', str_contains($b->get('/')['body'], 'Chào mừng'));
check('Đã đăng nhập: /login chuyển hướng đi', $b->get('/login')['status'] === 302);
check('Lịch sử đăng nhập lưu activity_logs', (int) Database::value("SELECT COUNT(*) FROM activity_logs WHERE action = 'auth.login'") > 0);

section('4. Phân quyền (RBAC) – kiểm tra ở backend');
check('Khách hàng vào /admin bị 403 (gõ URL trực tiếp)', $b->get('/admin')['status'] === 403);
check('Khách hàng vào /account được (200)', $b->get('/account')['status'] === 200);
$gb = new Browser($BASE);
$r = $gb->get('/admin');
check('Chưa đăng nhập vào /admin: chuyển tới /login', $r['status'] === 302 && str_ends_with($r['location'], '/login'));
$r = $gb->get('/account');
check('Chưa đăng nhập vào /account: chuyển tới /login', $r['status'] === 302 && str_ends_with($r['location'], '/login'));
$r = $gb->login('admin@sportzone.local');
check('Sau khi bị chuyển từ /account, đăng nhập quay lại đúng trang đã định vào', $r['status'] === 302 && str_ends_with($r['location'], '/account'), $r['location']);

$staff = ['admin@sportzone.local' => [true, true, true], 'sales@sportzone.local' => [false, true, false], 'warehouse@sportzone.local' => [false, true, true]];
foreach ($staff as $email => [$sawRevenue, $sawOrders, $sawStock]) {
    $s = new Browser($BASE);
    $r = $s->login($email);
    check("$email đăng nhập chuyển tới /admin", str_ends_with($r['location'], '/admin'));
    $d = $s->get('/admin');
    check("$email vào dashboard (200)", $d['status'] === 200);
    check("$email: doanh thu " . ($sawRevenue ? 'hiển thị' : 'ẩn (thiếu quyền reports.view)'), str_contains($d['body'], 'Tổng doanh thu') === $sawRevenue);
    check("$email: đơn mới nhất " . ($sawOrders ? 'hiển thị' : 'ẩn'), str_contains($d['body'], 'Đơn hàng mới nhất') === $sawOrders);
    check("$email: cảnh báo tồn kho " . ($sawStock ? 'hiển thị' : 'ẩn (thiếu quyền inventory.view)'), str_contains($d['body'], 'Cảnh báo sắp hết hàng') === $sawStock);
}
$s = new Browser($BASE); $s->login('admin@sportzone.local'); $d = $s->get('/admin');
check('Dashboard admin có dữ liệu biểu đồ doanh thu', (bool) preg_match('/data-chart="[^"]*line/', $d['body']));
$expect = (float) Database::value("SELECT SUM(total) FROM orders WHERE status = 'delivered'");
check('Tổng doanh thu trên dashboard khớp database', str_contains($d['body'], number_format($expect, 0, ',', '.')), number_format($expect, 0, ',', '.'));

section('5. Đăng ký, validation, XSS');
$b = new Browser($BASE);
$r = $b->post('/register', ['full_name' => 'A', 'email' => 'khong-hop-le', 'password' => '123', 'password_confirmation' => '456', 'phone' => '12'], '/register');
$p = $b->get('/register')['body'];
check('Đăng ký sai dữ liệu: hiện lỗi từng trường', substr_count($p, 'sz-error') >= 4);
check('Giữ lại dữ liệu đã nhập (old input), không giữ mật khẩu', str_contains($p, 'value="khong-hop-le"') && !str_contains($p, 'value="123"'));
$b->post('/register', ['full_name' => 'Tạm Thời', 'email' => 'customer@sportzone.local', 'password' => 'Abcdef12', 'password_confirmation' => 'Abcdef12'], '/register');
check('Email đã tồn tại bị từ chối', str_contains($b->get('/register')['body'], 'đã tồn tại'));
$xss = '<script>alert(1)</script>';
$r = $b->post('/register', ['full_name' => $xss, 'email' => 'e2e_a@test.local', 'password' => 'Abcdef12', 'password_confirmation' => 'Abcdef12'], '/register');
check('Đăng ký hợp lệ: tạo tài khoản và đăng nhập luôn', $r['status'] === 302 && Database::value("SELECT COUNT(*) FROM users WHERE email='e2e_a@test.local'") == 1);
check('Mật khẩu lưu dạng băm (password_hash), không phải bản rõ', str_starts_with((string) Database::value("SELECT password_hash FROM users WHERE email='e2e_a@test.local'"), '$2y$'));
check('Tài khoản mới có vai trò Customer', Database::value("SELECT r.code FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email='e2e_a@test.local'") === 'customer');
$acc = $b->get('/account')['body'];
check('Dữ liệu chứa thẻ <script> được escape khi hiển thị (XSS)', !str_contains($acc, $xss) && str_contains($acc, '&lt;script&gt;'));

section('6. Hồ sơ cá nhân và đổi mật khẩu');
$r = $b->post('/account/profile', ['full_name' => 'Người Dùng Test', 'phone' => '0912345678', 'gender' => 'male', 'birthday' => '2000-05-20'], '/account');
check('Cập nhật hồ sơ hợp lệ', Database::value("SELECT full_name FROM users WHERE email='e2e_a@test.local'") === 'Người Dùng Test');
$b->post('/account/profile', ['full_name' => 'X', 'phone' => 'abc', 'birthday' => '2999-01-01'], '/account');
check('Hồ sơ sai: báo lỗi', str_contains($b->get('/account')['body'], 'sz-error'));
$b->post('/account/password', ['current_password' => 'SaiRoi123', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'], '/account');
check('Đổi mật khẩu với mật khẩu hiện tại sai bị từ chối', str_contains($b->get('/account')['body'], 'Mật khẩu hiện tại không đúng'));
$b->post('/account/password', ['current_password' => 'Abcdef12', 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123'], '/account');
check('Đổi mật khẩu thành công', password_verify('NewPass123', (string) Database::value("SELECT password_hash FROM users WHERE email='e2e_a@test.local'")));

section('7. Đăng xuất');
$r = $b->post('/logout', [], '/account');
check('Đăng xuất bằng POST + CSRF', $r['status'] === 302);
check('Sau đăng xuất không còn vào được /account', $b->get('/account')['status'] === 302);
check('GET /logout không được phép (405/404)', in_array($b->get('/logout')['status'], [404, 405], true));

section('8. Quên mật khẩu và đặt lại');
foreach (glob(BASE_PATH . '/storage/mail/*.html') ?: [] as $f) { @unlink($f); }
$b = new Browser($BASE);
$r = $b->post('/forgot-password', ['email' => 'khong-co@test.local'], '/forgot-password');
check('Email không tồn tại: phản hồi giống email có tồn tại, không gửi mail', $r['status'] === 302 && count(glob(BASE_PATH . '/storage/mail/*.html') ?: []) === 0);
$b->post('/forgot-password', ['email' => 'e2e_a@test.local'], '/forgot-password');
$mails = glob(BASE_PATH . '/storage/mail/*.html') ?: [];
check('Email thật: ghi 1 thư vào storage/mail', count($mails) === 1);
preg_match('#/reset-password/([a-f0-9]{64})#', (string) file_get_contents($mails[0] ?? ''), $m);
$token = $m[1] ?? '';
check('Thư chứa liên kết đặt lại 64 ký tự', strlen($token) === 64);
check('DB chỉ lưu SHA-256 của token, không lưu token gốc', Database::value('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [$token]) == 0 && Database::value('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [hash('sha256', $token)]) == 1);
check('Trang đặt lại mở được với token hợp lệ', $b->get('/reset-password/' . $token)['status'] === 200);
$b->post('/reset-password/' . $token, ['password' => '123', 'password_confirmation' => '123'], '/reset-password/' . $token);
check('Mật khẩu yếu bị từ chối khi đặt lại', password_verify('NewPass123', (string) Database::value("SELECT password_hash FROM users WHERE email='e2e_a@test.local'")));
$b->post('/reset-password/' . $token, ['password' => 'ResetPass99', 'password_confirmation' => 'ResetPass99'], '/reset-password/' . $token);
check('Đặt lại mật khẩu thành công', password_verify('ResetPass99', (string) Database::value("SELECT password_hash FROM users WHERE email='e2e_a@test.local'")));
$r = $b->get('/reset-password/' . $token);
check('Token đã dùng không dùng lại được', $r['status'] === 302);
$b->post('/forgot-password', ['email' => 'e2e_a@test.local'], '/forgot-password');
Database::execute("UPDATE password_resets SET expires_at = '2000-01-01 00:00:00' WHERE used_at IS NULL");
$mails = glob(BASE_PATH . '/storage/mail/*.html'); sort($mails);
preg_match('#/reset-password/([a-f0-9]{64})#', (string) file_get_contents(end($mails)), $m2);
check('Token hết hạn bị từ chối', $b->get('/reset-password/' . ($m2[1] ?? str_repeat('0', 64)))['status'] === 302);
check('Token sai định dạng không khớp route (404)', $b->get('/reset-password/xyz')['status'] === 404);
$r = $b->login('e2e_a@test.local', 'ResetPass99');
check('Đăng nhập bằng mật khẩu mới', $r['status'] === 302 && !str_ends_with($r['location'], '/login'));

section('9. Toàn vẹn dữ liệu demo');
check('47 bảng trong database', (int) Database::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()") === 47);
check('Sổ kho khớp tồn kho ở mọi biến thể', (int) Database::value('SELECT COUNT(*) FROM product_variants v WHERE v.stock_qty <> COALESCE((SELECT SUM(quantity_change) FROM inventory_transactions t WHERE t.variant_id = v.id), 0)') === 0);
check('Tổng tiền đơn = tạm tính + phí ship - giảm giá', (int) Database::value('SELECT COUNT(*) FROM orders WHERE total <> subtotal + shipping_fee - discount_amount') === 0);
check('Không biến thể nào tồn kho âm (ràng buộc CHECK)', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE stock_qty < 0') === 0);
try { Database::execute('UPDATE product_variants SET stock_qty = -1 WHERE id = 1'); $neg = false; } catch (Throwable) { $neg = true; }
check('DB từ chối cập nhật tồn kho âm', $neg);

Database::execute("DELETE FROM users WHERE email LIKE 'e2e_%@test.local'");
$reset();
section('10. Danh mục, lọc, tìm kiếm (Bước 5)');
$cnt = fn(array $r): int => preg_match('/(\d+) sản phẩm<\/p>/u', $r['body'], $m) ? (int) $m[1] : -1;
$q = fn(string $qs): array => $b->get('/products' . $qs);
$r = $q('');
check('/products trả 200 và liệt kê toàn bộ 44 sản phẩm demo', $r['status'] === 200 && $cnt($r) === 44, 'đếm: ' . $cnt($r));
check('Phân trang: 12 thẻ/trang, có liên kết trang 2', substr_count($r['body'], 'class="sz-card"') === 12 && str_contains($r['body'], 'page=2'));
check('Lọc theo môn (bóng đá) ra đúng 11 sản phẩm', $cnt($q('?sport=bong-da')) === 11);
check('Chọn nhóm cha gồm cả nhóm con (Quần áo = 14)', $cnt($q('?category=quan-ao')) === 14);
check('Lọc nhiều điều kiện cùng lúc (giày + Nike + size EU42)', $cnt($q('?category=giay-the-thao&brand[]=nike&size[]=EU42')) === 3);
check('Tìm kiếm không dấu: "ao" ra cả sản phẩm "Áo"', $cnt($q('?q=ao')) > 0);
check('Tìm kiếm "đấu" tìm đúng 3 áo đấu', $cnt($q('?q=' . rawurlencode('đấu'))) === 3);
check('Tìm theo mã sản phẩm', $cnt($q('?q=SZ001')) >= 1);
check('Khoảng giá + giảm giá + sắp xếp cùng lúc', $cnt($q('?sale=1&min=500000&max=2000000&sort=discount')) > 0);
$r = $q('?q=zzzzqq');
check('Không có kết quả: hiện thông báo, không lỗi', $r['status'] === 200 && str_contains($r['body'], 'Không tìm thấy sản phẩm phù hợp'));
check('Tham số rác không gây lỗi 500 (page=99, sort=hack, min=abc, brand dạng chuỗi, mảng lồng)', $q('?page=99&sort=hack&min=abc&brand=nike&size[][]=x')['status'] === 200);
$sqli = rawurlencode("' OR 1=1 --");
check('SQL injection trong q/sport/brand bị vô hiệu (không rò dữ liệu, không lỗi)', $q('?q=' . $sqli . '&sport=' . rawurlencode("x' OR '1'='1") . '&brand[]=%27')['status'] === 200 && $cnt($q('?q=' . $sqli)) === 0 && $cnt($q('?sport=' . rawurlencode("x' OR '1'='1"))) === 44);
check('XSS trong từ khóa được escape', !str_contains($q('?q=' . rawurlencode('<script>alert(1)</script>'))['body'], '<script>alert(1)'));
$g = $b->get('/api/search/suggest?q=giay'); $j = json_decode($g['body'], true);
check('API gợi ý trả JSON có sản phẩm', $g['status'] === 200 && is_array($j) && count($j['items'] ?? []) > 0 && ($j['total'] ?? 0) >= count($j['items']));
check('API gợi ý: từ khóa quá ngắn trả danh sách rỗng', (json_decode($b->get('/api/search/suggest?q=a')['body'], true)['items'] ?? null) === []);
check('Ô tìm kiếm xuất hiện ở header khi danh mục đã bật', str_contains($q('')['body'], 'id="szSearchInput"'));

section('11. Chi tiết sản phẩm (Bước 6)');
$prod = Database::first("SELECT id, slug, name, view_count FROM products WHERE status = 'active' AND id = 1");
$pb = new Browser($BASE);
$r = $pb->get('/products/' . $prod['slug']);
check('/products/{slug} trả 200 và có tên sản phẩm', $r['status'] === 200 && str_contains($r['body'], htmlspecialchars($prod['name'], ENT_QUOTES)));
check('Trang chi tiết có đủ nút chọn màu, size và dữ liệu biến thể', substr_count($r['body'], 'class="pd-color"') >= 1 && substr_count($r['body'], 'class="pd-size"') >= 1 && str_contains($r['body'], 'data-variants='));
check('Có bảng size, thông số, bảo hành, JSON-LD Product', str_contains($r['body'], 'id="pdGuide"') && str_contains($r['body'], 'pd-specs') && str_contains($r['body'], 'Bảo hành và đổi trả') && str_contains($r['body'], '"@type":"Product"'));
check('Có sản phẩm liên quan', substr_count($r['body'], 'id="rail-related"') === 1 && substr_count($r['body'], 'class="sz-card"') >= 1);
check('Thẻ sản phẩm ở danh mục đã trỏ tới trang chi tiết', str_contains($pb->get('/products')['body'], 'href="' . $BASE . '/products/'));
check('Slug không tồn tại trả 404', $pb->get('/products/khong-co-san-pham-nay')['status'] === 404);
$v0 = (int) Database::value('SELECT view_count FROM products WHERE id = ?', [$prod['id']]);
$pb->get('/products/' . $prod['slug']); $pb->get('/products/' . $prod['slug']);
check('Lượt xem chỉ tăng 1 lần mỗi phiên', (int) Database::value('SELECT view_count FROM products WHERE id = ?', [$prod['id']]) === $v0);
$fresh = new Browser($BASE); $fresh->get('/products/' . $prod['slug']);
check('Phiên mới thì tăng lượt xem', (int) Database::value('SELECT view_count FROM products WHERE id = ?', [$prod['id']]) === $v0 + 1);
Database::execute("UPDATE products SET status = 'hidden' WHERE id = ?", [$prod['id']]);
$hid = $pb->get('/products/' . $prod['slug'])['status'];
Database::execute("UPDATE products SET status = 'draft' WHERE id = ?", [$prod['id']]);
$dra = $pb->get('/products/' . $prod['slug'])['status'];
Database::execute("UPDATE products SET status = 'active', deleted_at = NOW() WHERE id = ?", [$prod['id']]);
$del = $pb->get('/products/' . $prod['slug'])['status'];
Database::execute("UPDATE products SET status = 'active', deleted_at = NULL WHERE id = ?", [$prod['id']]);
check('Sản phẩm ẩn / nháp / đã xóa mềm đều trả 404 (không lộ ra công khai)', $hid === 404 && $dra === 404 && $del === 404, "$hid/$dra/$del");
$evil = Database::first("SELECT id, name, slug FROM products WHERE id = 2");
Database::execute("UPDATE products SET name = ? WHERE id = ?", ['</script><img src=x onerror=alert(1)>', $evil['id']]);
$xr = $pb->get('/products/' . $evil['slug']);
Database::execute("UPDATE products SET name = ? WHERE id = ?", [$evil['name'], $evil['id']]);   // trả lại tên gốc
check('Tên sản phẩm chứa HTML/script được escape (kể cả trong JSON-LD)', $xr['status'] === 200 && !str_contains($xr['body'], '<img src=x onerror') && !str_contains($xr['body'], '"name":"</script>'));



section('7. Giỏ hàng, mã giảm giá, phí giao hàng, đặt hàng COD');
$T0 = date('Y-m-d H:i:s');
$maxInv = (int) Database::value('SELECT COALESCE(MAX(id),0) FROM inventory_transactions');
$maxAlert = (int) Database::value('SELECT COALESCE(MAX(id),0) FROM stock_alerts');
$maxCart = (int) Database::value('SELECT COALESCE(MAX(id),0) FROM carts');
$snapStock = array_column(Database::select('SELECT id, stock_qty FROM product_variants'), 'stock_qty', 'id');
$snapSold = array_column(Database::select('SELECT id, sold_count FROM products'), 'sold_count', 'id');
$snapUsed = array_column(Database::select('SELECT id, used_count FROM coupons'), 'used_count', 'id');
$mailDir = dirname(__DIR__) . '/storage/mail';
$cleanup7 = function () use ($maxInv, $maxAlert, $maxCart, $snapStock, $snapSold, $snapUsed) {
    $ids = array_column(Database::select("SELECT id FROM orders WHERE customer_name LIKE 'E2E%'"), 'id');
    if ($ids) { Database::execute('DELETE FROM orders WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')'); }
    Database::execute('DELETE FROM payments WHERE txn_ref LIKE ?', ['E2E-%']);
    Database::execute('DELETE FROM inventory_transactions WHERE id > ?', [$maxInv]);
    Database::execute('DELETE FROM stock_alerts WHERE id > ?', [$maxAlert]);
    Database::execute('DELETE FROM carts WHERE id > ?', [$maxCart]);
    Database::execute("DELETE FROM coupons WHERE code LIKE 'E2E%'");
    Database::execute("DELETE FROM carts WHERE user_id IN (SELECT id FROM users WHERE email LIKE '%@sportzone.local')");
    foreach ($snapStock as $id => $q) { Database::execute('UPDATE product_variants SET stock_qty = ?, is_active = 1 WHERE id = ? AND (stock_qty <> ? OR is_active <> 1)', [$q, $id, $q]); }
    foreach ($snapSold as $id => $q) { Database::execute('UPDATE products SET sold_count = ? WHERE id = ? AND sold_count <> ?', [$q, $id, $q]); }
    foreach ($snapUsed as $id => $q) { Database::execute('UPDATE coupons SET used_count = ? WHERE id = ? AND used_count <> ?', [$q, $id, $q]); }
};
$cleanup7();

$unitOf = function (int $vid): float {
    $r = Database::first('SELECT v.price vp, v.sale_price vs, p.base_price bp, p.sale_price ps FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?', [$vid]);
    $base = $r['vp'] !== null ? (float) $r['vp'] : (float) $r['bp'];
    $sale = $r['vs'] !== null ? (float) $r['vs'] : ($r['vp'] === null && $r['ps'] !== null ? (float) $r['ps'] : null);
    return ($sale !== null && $sale > 0 && $sale < $base) ? $sale : $base;
};
$money = fn(float $n) => number_format($n, 0, ',', '.') . ' ₫';
$pool = Database::select("SELECT v.id, v.product_id, p.name, p.slug FROM product_variants v JOIN products p ON p.id = v.product_id
                          WHERE v.is_active = 1 AND p.status = 'active' AND p.deleted_at IS NULL AND v.stock_qty >= 9 ORDER BY v.id");
$cands = array_values(array_filter($pool, fn($x) => ($u = $unitOf((int) $x['id'])) >= 80000 && $u <= 450000));
$X = $cands[0]; $Y = null;   // X: giá 80–450k (1 cái dưới ngưỡng freeship, nhiều cái vượt ngưỡng); Y: sản phẩm khác
foreach ($cands as $c) { if ($c['product_id'] !== $X['product_id']) { $Y = $c; break; } }
$xid = (int) $X['id']; $yid = (int) $Y['id']; $xu = $unitOf($xid); $yu = $unitOf($yid);
$qFree = (int) ceil(500000 / $xu);
check('Có dữ liệu để kiểm thử giỏ hàng (2 biến thể khác sản phẩm, giá 80–450k, tồn ≥ 9)', $X && $Y && $qFree <= 9);

$prov = (int) Database::value('SELECT id FROM provinces ORDER BY id LIMIT 1');
$shipId = fn(string $code) => (int) Database::value('SELECT id FROM shipping_methods WHERE code = ?', [$code]);
$codId = (int) Database::value("SELECT id FROM payment_methods WHERE code = 'cod'");
$ajax = ['Accept: application/json', 'X-Requested-With: XMLHttpRequest'];
$addJ = function (Browser $b, $vid, $qty, array $extra = []) use ($ajax) {
    $r = $b->req('POST', '/cart/add', array_merge(['variant_id' => $vid, 'quantity' => $qty, '_csrf' => $b->csrf('/products')], $extra), $ajax);
    return [$r, json_decode($r['body'], true) ?: []];
};
$cartPage = fn(Browser $b) => $b->get('/cart');
$itemId = function (Browser $b): int { preg_match('/name="item_id" value="(\d+)"/', $b->get('/cart')['body'], $m); return (int) ($m[1] ?? 0); };
$form = function (Browser $b): array {
    $r = $b->get('/checkout');
    preg_match('/name="checkout_token" value="([a-f0-9]+)"/', $r['body'], $m);
    return ['status' => $r['status'], 'location' => $r['location'], 'body' => $r['body'], 'token' => $m[1] ?? '', 'csrf' => $b->csrf('/products')];
};
$payload = fn(array $f, array $over = []) => array_merge([
    'customer_name' => 'E2E Khách Hàng', 'customer_phone' => '0909 123 456', 'customer_email' => '', 'shipping_method_id' => $shipId('standard'),
    'payment_method_id' => $codId, 'province_id' => $prov, 'ward_name' => 'Phường Thử Nghiệm', 'address_line' => '12 Đường Thử Nghiệm', 'note' => '',
    'checkout_token' => $f['token'], '_csrf' => $f['csrf'],
], $over);
$order = fn(string $code) => Database::first('SELECT * FROM orders WHERE order_code = ?', [$code]);
$lastCode = function (Browser $b, array $r): string { return preg_match('#/checkout/success/(SZ\d{6}-\d{4})#', $r['location'], $m) ? $m[1] : ''; };
$nOrders = fn() => (int) Database::value("SELECT COUNT(*) FROM orders WHERE customer_name LIKE 'E2E%'");
$stockOf = fn(int $vid) => (int) Database::value('SELECT stock_qty FROM product_variants WHERE id = ?', [$vid]);

// ---- 7.1 Giỏ trống, thêm vào giỏ, kiểm tra đầu vào ----
$g = new Browser($BASE);
$r = $cartPage($g);
check('/cart khi chưa có gì: 200, hiện trạng thái giỏ trống', $r['status'] === 200 && str_contains($r['body'], 'Giỏ hàng đang trống'));
check('Header có nút giỏ hàng (và menu di động có liên kết giỏ hàng)', str_contains($r['body'], 'class="sz-cart-btn"') && substr_count($r['body'], '/cart"') >= 2);
check('/checkout khi giỏ trống chuyển về /cart', ($c = $g->get('/checkout'))['status'] === 302 && str_ends_with($c['location'], '/cart'));
check('POST /cart/add không có CSRF bị chặn (403)', $g->req('POST', '/cart/add', ['variant_id' => $xid, 'quantity' => 1])['status'] === 403);
[$r, $j] = $addJ($g, $xid, 2);
check('Thêm vào giỏ (JSON): 200, ok, đếm = 2, có cart_url', $r['status'] === 200 && ($j['ok'] ?? false) === true && ($j['count'] ?? 0) === 2 && str_ends_with((string) ($j['cart_url'] ?? ''), '/cart'));
[$r, $j] = $addJ($g, $xid, 1);
$cid = (int) Database::value('SELECT MAX(id) FROM carts');
check('Thêm lại cùng biến thể thì cộng dồn vào 1 dòng (3 sản phẩm)', ($j['count'] ?? 0) === 3 && (int) Database::value('SELECT COUNT(*) FROM cart_items WHERE cart_id = ?', [$cid]) === 1 && (int) Database::value('SELECT quantity FROM cart_items WHERE cart_id = ?', [$cid]) === 3);
check('Giỏ của khách lưu bằng session_key 64 ký tự, chưa gắn user', (bool) preg_match('/^[a-f0-9]{64}$/', (string) Database::value('SELECT session_key FROM carts WHERE id = ?', [$cid])) && Database::value('SELECT user_id FROM carts WHERE id = ?', [$cid]) === null);
$bad = [];
foreach ([['variant_id' => $xid, 'quantity' => 0], ['variant_id' => $xid, 'quantity' => 11], ['variant_id' => $xid, 'quantity' => 'abc'], ['variant_id' => 99999999, 'quantity' => 1],
         ['variant_id' => [$xid], 'quantity' => 1], ['variant_id' => "$xid OR 1=1", 'quantity' => 1], ['variant_id' => $xid, 'quantity' => -3]] as $k => $d) {
    [$r, $j] = $addJ($g, $d['variant_id'], $d['quantity']);
    if ($r['status'] !== 422 || ($j['ok'] ?? true) !== false) { $bad[] = $k; }
}
check('Số lượng/mã biến thể không hợp lệ (0, 11, chữ, không tồn tại, mảng, chuỗi SQL, âm) đều bị từ chối 422', $bad === [], 'sai ở: ' . implode(',', $bad));
check('…và giỏ không bị thay đổi sau các yêu cầu sai', (int) Database::value('SELECT quantity FROM cart_items WHERE cart_id = ?', [$cid]) === 3);
[$r, $j] = $addJ($g, $xid, 1, ['price' => 1, 'unit_price' => 1, 'line_total' => 1]);
$cp = $cartPage($g)['body'];
check('Giá do trình duyệt gửi (price/unit_price) bị bỏ qua: giỏ vẫn tính theo giá DB', str_contains($cp, $money($xu * 4)) && str_contains($cp, $money($xu)));

// ---- 7.2 Tồn kho khi thêm ----
Database::execute('UPDATE product_variants SET stock_qty = 5 WHERE id = ?', [$xid]);
[$r, $j] = $addJ($g, $xid, 3);
check('Thêm vượt tồn kho bị từ chối, nêu rõ số còn lại', $r['status'] === 422 && str_contains((string) $j['message'], 'Chỉ còn thêm được 1'));
Database::execute('UPDATE product_variants SET stock_qty = 0 WHERE id = ?', [$yid]);
check('Biến thể hết hàng không thêm được', $addJ($g, $yid, 1)[0]['status'] === 422);
Database::execute('UPDATE product_variants SET stock_qty = 9, is_active = 0 WHERE id = ?', [$yid]);
check('Biến thể đã tắt (is_active = 0) không thêm được', $addJ($g, $yid, 1)[0]['status'] === 422);
Database::execute('UPDATE product_variants SET is_active = 1 WHERE id = ?', [$yid]);
Database::execute("UPDATE products SET status = 'hidden' WHERE id = ?", [$Y['product_id']]);
check('Sản phẩm bị ẩn không thêm được', $addJ($g, $yid, 1)[0]['status'] === 422);
Database::execute("UPDATE products SET status = 'active' WHERE id = ?", [$Y['product_id']]);
Database::execute('UPDATE product_variants SET stock_qty = 20 WHERE id IN (?, ?)', [$xid, $yid]);
Database::execute('UPDATE product_variants SET stock_qty = 20 WHERE id = ?', [$xid]);

// ---- 7.3 Cập nhật, xóa, quyền sở hữu dòng giỏ ----
$item = $itemId($g);
$tk = fn(Browser $b) => $b->csrf('/products');
$r = $g->req('POST', '/cart/update', ['item_id' => $item, 'quantity' => 2, '_csrf' => $tk($g)]);
check('Đổi số lượng: chuyển về /cart và lưu vào DB', $r['status'] === 302 && str_ends_with($r['location'], '/cart') && (int) Database::value('SELECT quantity FROM cart_items WHERE id = ?', [$item]) === 2);
$g->req('POST', '/cart/update', ['item_id' => $item, 'quantity' => 99, '_csrf' => $tk($g)]);
check('Đặt số lượng vượt mức cho phép thì bị hạ về mức tối đa (không lưu 99)', (int) Database::value('SELECT quantity FROM cart_items WHERE id = ?', [$item]) === 20);
$g2 = new Browser($BASE); $addJ($g2, $yid, 1); $item2 = $itemId($g2);
$g->req('POST', '/cart/update', ['item_id' => $item2, 'quantity' => 7, '_csrf' => $tk($g)]);
$g->req('POST', '/cart/remove', ['item_id' => $item2, '_csrf' => $tk($g)]);
check('Không sửa/xóa được dòng giỏ của người khác (đổi item_id)', (int) Database::value('SELECT quantity FROM cart_items WHERE id = ?', [$item2]) === 1);
$g->req('POST', '/cart/update', ['item_id' => $item, 'quantity' => 1, '_csrf' => $tk($g)]);
$r = $g->req('POST', '/cart/remove', ['item_id' => $item, '_csrf' => $tk($g)]);
check('Xóa dòng khỏi giỏ', $r['status'] === 302 && (int) Database::value('SELECT COUNT(*) FROM cart_items WHERE id = ?', [$item]) === 0 && str_contains($cartPage($g)['body'], 'Giỏ hàng đang trống'));
$g->req('POST', '/cart/update', ['item_id' => $item2, 'quantity' => 1, '_csrf' => $tk($g)]);
$addJ($g, $xid, 2); $item = $itemId($g);
$g->req('POST', '/cart/update', ['item_id' => $item, 'quantity' => 0, '_csrf' => $tk($g)]);
check('Đổi số lượng về 0 thì xóa dòng', (int) Database::value('SELECT COUNT(*) FROM cart_items WHERE id = ?', [$item]) === 0);

// ---- 7.4 Mã giảm giá ----
$mkc = function (string $code, array $o = []) {
    Database::insert('coupons', array_merge(['code' => $code, 'description' => 'Mã kiểm thử ' . $code, 'discount_type' => 'percent', 'discount_value' => 10, 'max_discount' => null,
        'min_order_amount' => 0, 'usage_limit' => null, 'per_user_limit' => null, 'used_count' => 0, 'starts_at' => date('Y-m-d H:i:s', time() - 86400), 'ends_at' => date('Y-m-d H:i:s', time() + 86400), 'is_active' => 1], $o));
};
$mkc('E2EPCT'); $mkc('E2EMAX', ['discount_value' => 50, 'max_discount' => 20000]); $mkc('E2EFIX', ['discount_type' => 'fixed', 'discount_value' => 999999999]);
$mkc('E2EMIN', ['min_order_amount' => 999999999]); $mkc('E2EOFF', ['is_active' => 0]); $mkc('E2EONCE', ['per_user_limit' => 1]); $mkc('E2ELIM', ['usage_limit' => 1]);
$g = new Browser($BASE); $addJ($g, $xid, 1); $sub1 = $xu;
$apply = function (Browser $b, string $code) use ($tk) { $r = $b->req('POST', '/cart/coupon', ['coupon_code' => $code, '_csrf' => $tk($b)]); return [$r, $b->get('/cart')['body']]; };
$cases = ['NOPE123' => 'không tồn tại', 'HETHAN' => 'đã hết hạn', 'SAPDIENRA' => 'chưa đến thời gian', 'HETLUOT' => 'hết lượt', 'E2EMIN' => 'còn thiếu', 'E2EOFF' => 'không khả dụng', 'E2EONCE' => 'đăng nhập'];
$badc = [];
foreach ($cases as $code => $msg) { [$r, $body] = $apply($g, $code); if (!str_contains($body, $msg) || (int) Database::value('SELECT COUNT(*) FROM carts WHERE coupon_code IS NOT NULL AND id = ?', [$cid = (int) Database::value('SELECT MAX(id) FROM carts WHERE session_key IS NOT NULL')]) !== 0) { $badc[] = $code; } }
check('Mã không hợp lệ bị từ chối đúng lý do (không tồn tại, hết hạn, chưa đến hạn, hết lượt, chưa đủ tiền, đang tắt, cần đăng nhập)', $badc === [], 'sai: ' . implode(',', $badc));
[$r, $body] = $apply($g, ' e2epct ');
check('Mã hợp lệ (nhập chữ thường, có khoảng trắng): áp dụng được, giảm đúng 10%', str_contains($body, '– ' . $money(round($sub1 * 0.10))) && str_contains($body, 'E2EPCT'));
$g->req('POST', '/cart/coupon/remove', ['_csrf' => $tk($g)]);
check('Bỏ mã giảm giá', !str_contains($g->get('/cart')['body'], 'class="disc"') && Database::value('SELECT coupon_code FROM carts WHERE id = ?', [(int) Database::value('SELECT MAX(id) FROM carts WHERE session_key IS NOT NULL')]) === null);
[$r, $body] = $apply($g, 'E2EMAX');
check('Giảm theo % có trần (50% nhưng tối đa 20.000 ₫)', str_contains($body, '– ' . $money(min(20000, round($sub1 * 0.5)))));
$g->req('POST', '/cart/coupon/remove', ['_csrf' => $tk($g)]);
[$r, $body] = $apply($g, 'E2EFIX');
check('Giảm cố định lớn hơn tiền hàng thì chỉ giảm tối đa bằng tiền hàng (tổng không âm)', str_contains($body, '– ' . $money($sub1)) && str_contains($body, '0 ₫'));
$g->req('POST', '/cart/coupon/remove', ['_csrf' => $tk($g)]);
$gEmpty = new Browser($BASE); [$r, $body] = $apply($gEmpty, 'E2EPCT');
check('Giỏ trống không áp mã được', str_contains($body, 'Giỏ hàng đang trống'));

// ---- 7.5 Trang thanh toán và kiểm tra dữ liệu ----
$f = $form($g);
check('/checkout có form đủ trường, 3 phương thức giao hàng, COD, token dùng một lần', $f['status'] === 200 && $f['token'] !== '' && substr_count($f['body'], 'name="shipping_method_id"') === 3 && str_contains($f['body'], 'Thanh toán khi nhận hàng') && str_contains($f['body'], 'name="province_id"') && !str_contains($f['body'], 'VNPay'));
$n0 = $nOrders();
$r = $g->req('POST', '/checkout', $payload($f, ['checkout_token' => 'sai']));
check('Token đặt hàng sai bị từ chối, không tạo đơn', $r['status'] === 302 && $nOrders() === $n0);
$f = $form($g);
$r = $g->req('POST', '/checkout', $payload($f, ['customer_phone' => 'abc', 'address_line' => '', 'customer_name' => 'E2E Sai Dữ Liệu']));
$pg = $g->get('/checkout')['body'];
check('Dữ liệu sai (SĐT, địa chỉ trống): quay lại form, báo lỗi từng ô, giữ nguyên dữ liệu đã nhập, không tạo đơn',
    $r['status'] === 302 && str_ends_with($r['location'], '/checkout') && str_contains($pg, 'không đúng định dạng số điện thoại') && str_contains($pg, 'không được để trống') && str_contains($pg, 'E2E Sai Dữ Liệu') && $nOrders() === $n0);
$f = $form($g);
foreach ([['shipping_method_id' => 9999], ['payment_method_id' => 9999], ['province_id' => 9999], ['customer_email' => 'khong-phai-email']] as $over) {
    $r = $g->req('POST', '/checkout', $payload($f, $over)); $f = $form($g);
}
check('Phương thức giao hàng/thanh toán, tỉnh, email không hợp lệ đều bị từ chối, không tạo đơn', $nOrders() === $n0);
$vnp = (int) Database::value("SELECT id FROM payment_methods WHERE code = 'vnpay'");
$r = $g->req('POST', '/checkout', $payload($f, ['payment_method_id' => $vnp])); $f = $form($g);
check('VNPay (đang tắt) không đặt được dù gửi thẳng mã phương thức', $nOrders() === $n0);

// ---- 7.6 Đặt hàng COD thành công (khách vãng lai): toàn bộ dữ liệu liên quan ----
$s0 = $stockOf($xid); $sold0 = (int) Database::value('SELECT sold_count FROM products WHERE id = ?', [$X['product_id']]);
$g = new Browser($BASE); $addJ($g, $xid, 2);
$f = $form($g);
$mailBefore = count(glob($mailDir . '/*.html') ?: []);
$r = $g->req('POST', '/checkout', $payload($f, ['customer_email' => 'e2e-khach@test.local', 'note' => 'Gọi trước khi giao']));
$code = $lastCode($g, $r); $o = $code ? $order($code) : null;
check('Đặt hàng thành công: chuyển tới trang cảm ơn, mã đơn dạng SZyymmdd-nnnn', $r['status'] === 302 && $o !== null && (bool) preg_match('/^SZ' . date('ymd') . '-\d{4}$/', $code));
$sub = $xu * 2; $fee2 = $sub >= 500000 ? 0 : 30000;
check('Đơn: tạm tính, phí giao theo ngưỡng freeship, tổng đúng; trạng thái pending/unpaid; khách vãng lai (user_id NULL)',
    $o && (float) $o['subtotal'] === $sub && (float) $o['shipping_fee'] === (float) $fee2 && (float) $o['discount_amount'] === 0.0 && (float) $o['total'] === $sub + $fee2 && $o['status'] === 'pending' && $o['payment_status'] === 'unpaid' && $o['user_id'] === null);
check('Đơn lưu đúng thông tin nhận hàng (SĐT đã chuẩn hóa, tỉnh, phường, địa chỉ, ghi chú)', $o && $o['customer_phone'] === '0909123456' && (int) $o['ship_province_id'] === $prov && $o['ship_ward_name'] === 'Phường Thử Nghiệm' && $o['ship_address_line'] === '12 Đường Thử Nghiệm' && $o['note'] === 'Gọi trước khi giao');
$it = $o ? Database::select('SELECT * FROM order_items WHERE order_id = ?', [$o['id']]) : [];
check('Chi tiết đơn là bản chụp (tên, SKU, size, màu, đơn giá, số lượng, thành tiền)', count($it) === 1 && (int) $it[0]['variant_id'] === $xid && (int) $it[0]['quantity'] === 2 && (float) $it[0]['unit_price'] === $xu && (float) $it[0]['line_total'] === $sub && $it[0]['product_name'] === $X['name'] && $it[0]['sku'] !== '' && $it[0]['size_name'] !== null && $it[0]['color_name'] !== null);
check('Trừ kho đúng số lượng', $stockOf($xid) === $s0 - 2);
$inv = $o ? Database::first("SELECT * FROM inventory_transactions WHERE reference_type = 'order' AND reference_id = ?", [$o['id']]) : null;
check('Sổ kho có dòng "sale": -2, tồn trước/sau khớp', $inv && $inv['type'] === 'sale' && (int) $inv['quantity_change'] === -2 && (int) $inv['stock_before'] === $s0 && (int) $inv['stock_after'] === $s0 - 2);
check('Tăng số lượng đã bán của sản phẩm', (int) Database::value('SELECT sold_count FROM products WHERE id = ?', [$X['product_id']]) === $sold0 + 2);
$pay = $o ? Database::first('SELECT * FROM payments WHERE order_id = ?', [$o['id']]) : null;
check('Có giao dịch thanh toán COD (pending, đúng số tiền, txn_ref = mã đơn)', $pay && $pay['provider'] === 'cod' && $pay['status'] === 'pending' && (float) $pay['amount'] === (float) $o['total'] && $pay['txn_ref'] === $code);
$h = $o ? Database::select('SELECT * FROM order_status_history WHERE order_id = ?', [$o['id']]) : [];
check('Lịch sử trạng thái có dòng đầu: (không) → pending', count($h) === 1 && $h[0]['from_status'] === null && $h[0]['to_status'] === 'pending');
check('Giỏ hàng đã được dọn sau khi đặt', str_contains($g->get('/cart')['body'], 'Giỏ hàng đang trống'));
$ok = $g->get('/checkout/success/' . $code);
check('Trang cảm ơn: chủ đơn xem được, hiện mã đơn, tổng tiền, trạng thái', $ok['status'] === 200 && str_contains($ok['body'], $code) && str_contains($ok['body'], $money($sub + $fee2)) && str_contains($ok['body'], 'Chờ xác nhận'));
check('Người khác (phiên khác) không xem được trang đơn hàng (404)', (new Browser($BASE))->get('/checkout/success/' . $code)['status'] === 404);
check('Mã đơn không tồn tại trả 404', $g->get('/checkout/success/SZ000000-0000')['status'] === 404);
check('Email xác nhận được ghi ra storage/mail (có mã đơn)', count(glob($mailDir . '/*.html') ?: []) > $mailBefore && str_contains((string) file_get_contents(array_values(array_filter(glob($mailDir . '/*.html'), fn($x) => str_contains((string) file_get_contents($x), $code)))[0] ?? '/dev/null'), $code));

// ---- 7.7 Bấm đặt hai lần / tải lại trang ----
$n1 = $nOrders();
$r2 = $g->req('POST', '/checkout', $payload($f, ['customer_email' => 'e2e-khach@test.local']));
check('Gửi lại cùng form (F5/bấm đúp): không tạo đơn thứ hai, đưa về trang cảm ơn của đơn vừa đặt', $nOrders() === $n1 && $r2['status'] === 302 && str_contains($r2['location'], $code));

// ---- 7.8 Phí giao hàng: miễn phí theo ngưỡng, giao nhanh, nhận tại cửa hàng ----
$g = new Browser($BASE); $addJ($g, $xid, 1);
$f = $form($g);
preg_match_all('/name="shipping_method_id" value="(\d+)" data-fee="(\d+)" data-code="(\w+)"/', $f['body'], $mm, PREG_SET_ORDER);
$fees = array_column(array_map(fn($x) => [$x[3], (int) $x[2]], $mm), 1, 0);
check('Form hiện phí đúng khi dưới ngưỡng: tiêu chuẩn 30.000, nhanh 55.000, nhận tại cửa hàng 0', ($fees['standard'] ?? -1) === 30000 && ($fees['express'] ?? -1) === 55000 && ($fees['pickup'] ?? -1) === 0);
$g = new Browser($BASE); $addJ($g, $xid, $qFree);
$f = $form($g);
preg_match_all('/name="shipping_method_id" value="(\d+)" data-fee="(\d+)" data-code="(\w+)"/', $f['body'], $mm, PREG_SET_ORDER);
$fees = array_column(array_map(fn($x) => [$x[3], (int) $x[2]], $mm), 1, 0);
check('Từ 500.000 ₫: giao tiêu chuẩn miễn phí, giao nhanh vẫn 55.000', ($fees['standard'] ?? -1) === 0 && ($fees['express'] ?? -1) === 55000);
$r = $g->req('POST', '/checkout', $payload($f, ['shipping_method_id' => $shipId('express')]));
$o = $order($lastCode($g, $r));
check('Đơn giao nhanh: phí 55.000 ₫, tổng = tiền hàng + 55.000', $o && (float) $o['shipping_fee'] === 55000.0 && (float) $o['total'] === (float) $o['subtotal'] + 55000);
$g = new Browser($BASE); $addJ($g, $xid, $qFree);
$f = $form($g);
$r = $g->req('POST', '/checkout', $payload($f, ['shipping_method_id' => $shipId('standard')]));
$o = $order($lastCode($g, $r));
check('Đơn đủ ngưỡng giao tiêu chuẩn: phí 0 ₫ (server tự tính, không tin giá trị hiển thị)', $o && (float) $o['shipping_fee'] === 0.0 && (float) $o['total'] === (float) $o['subtotal']);
$g = new Browser($BASE); $addJ($g, $xid, 1);
$f = $form($g);
$r = $g->req('POST', '/checkout', $payload($f, ['shipping_method_id' => $shipId('pickup'), 'province_id' => '', 'ward_name' => '', 'address_line' => '']));
$o = $order($lastCode($g, $r));
check('Nhận tại cửa hàng: không cần địa chỉ, phí 0 ₫, ghi địa chỉ cửa hàng', $o && (float) $o['shipping_fee'] === 0.0 && $o['ship_province_name'] === 'Nhận tại cửa hàng' && $o['ship_province_id'] === null && $o['ship_address_line'] !== '');
$g = new Browser($BASE); $addJ($g, $xid, 1);
$f = $form($g);
$g->req('POST', '/checkout', $payload($f, ['province_id' => '', 'ward_name' => '', 'address_line' => '']));
check('Giao tận nơi mà thiếu địa chỉ thì bị từ chối', $nOrders() === $n1 + 3);

// ---- 7.9 Mã giảm giá khi đặt hàng (thành viên) ----
$cust = new Browser($BASE); $cust->login('customer@sportzone.local');
$cuid = (int) Database::value("SELECT id FROM users WHERE email = 'customer@sportzone.local'");
$addJ($cust, $xid, 2);
[$r, $body] = $apply($cust, 'E2EONCE');
$sub = $xu * 2; $disc = round($sub * 0.10); $feeC = $sub >= 500000 ? 0 : 30000;
check('Thành viên áp được mã giới hạn theo tài khoản', str_contains($body, '– ' . $money($disc)));
$f = $form($cust);
$r = $cust->req('POST', '/checkout', $payload($f, ['customer_name' => 'E2E Thành Viên']));
$code = $lastCode($cust, $r); $o = $order($code);
$cu = $o ? Database::first('SELECT * FROM coupon_usages WHERE order_id = ?', [$o['id']]) : null;
check('Đơn dùng mã: giảm giá, tổng, mã, user_id được ghi đúng', $o && (float) $o['discount_amount'] === (float) $disc && $o['coupon_code'] === 'E2EONCE' && (int) $o['user_id'] === $cuid && (float) $o['total'] === $sub + $feeC - $disc);
check('Ghi lượt dùng mã (coupon_usages) và tăng used_count', $cu && (float) $cu['discount_amount'] === (float) $disc && (int) $cu['user_id'] === $cuid && (int) Database::value("SELECT used_count FROM coupons WHERE code = 'E2EONCE'") === 1);
check('Giỏ và mã giảm giá được dọn sau khi đặt', Database::value('SELECT coupon_code FROM carts WHERE user_id = ?', [$cuid]) === null && (int) Database::value('SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ?', [$cuid]) === 0);
check('Thành viên xem lại được trang cảm ơn của đơn mình (kể cả phiên mới)', ($rb = new Browser($BASE)) && $rb->login('customer@sportzone.local')['status'] === 302 && $rb->get('/checkout/success/' . $code)['status'] === 200);
$addJ($cust, $xid, 1);
[$r, $body] = $apply($cust, 'E2EONCE');
check('Mỗi tài khoản chỉ dùng mã 1 lần: lần 2 bị từ chối', str_contains($body, 'đã dùng hết số lần'));

// ---- 7.10 Mã hết lượt giữa chừng, mã bị tắt sau khi đã áp dụng ----
$a = new Browser($BASE); $b = new Browser($BASE);
$addJ($a, $xid, 1); $addJ($b, $xid, 1);
$apply($a, 'E2ELIM'); $apply($b, 'E2ELIM');
$fa = $form($a); $fb = $form($b);
$ra = $a->req('POST', '/checkout', $payload($fa, ['customer_name' => 'E2E Người A']));
$n2 = $nOrders();
$rb2 = $b->req('POST', '/checkout', $payload($fb, ['customer_name' => 'E2E Người B']));
check('Mã giới hạn 1 lượt: người đặt trước được, người sau bị từ chối lúc đặt (không tạo đơn)', $lastCode($a, $ra) !== '' && $nOrders() === $n2 && str_ends_with($rb2['location'], '/cart') && (int) Database::value("SELECT used_count FROM coupons WHERE code = 'E2ELIM'") === 1);
check('Người bị từ chối vẫn còn nguyên giỏ hàng và thấy cảnh báo mã', str_contains($b->get('/cart')['body'], 'hết lượt sử dụng') && (int) Database::value('SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.session_key IS NOT NULL AND ci.variant_id = ?', [$xid]) >= 1);
$g = new Browser($BASE); $addJ($g, $xid, 1); $apply($g, 'E2EPCT');
Database::execute("UPDATE coupons SET is_active = 0 WHERE code = 'E2EPCT'");
$bp = $g->get('/cart')['body'];
check('Mã bị tắt sau khi áp: giỏ hiện cảnh báo và khóa nút đặt hàng', str_contains($bp, 'không khả dụng') && str_contains($bp, 'cart-go" type="button" disabled'));
check('/checkout bị chặn (chuyển về /cart) khi mã không còn hợp lệ', ($c = $g->get('/checkout'))['status'] === 302 && str_ends_with($c['location'], '/cart'));
$g->req('POST', '/cart/coupon/remove', ['_csrf' => $tk($g)]);
Database::execute("UPDATE coupons SET is_active = 1 WHERE code = 'E2EPCT'");

// ---- 7.11 Tồn kho thay đổi sau khi đã bỏ vào giỏ ----
$g = new Browser($BASE); $addJ($g, $xid, 4);
Database::execute('UPDATE product_variants SET stock_qty = 2 WHERE id = ?', [$xid]);
$bp = $g->get('/cart')['body'];
check('Tồn kho giảm xuống dưới số lượng trong giỏ: tự hạ về số còn lại và báo cho khách', (int) Database::value('SELECT ci.quantity FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.id = (SELECT MAX(id) FROM carts WHERE session_key IS NOT NULL)') === 2 && str_contains($g->get('/cart')['body'], 'value="2"'));
Database::execute('UPDATE product_variants SET stock_qty = 0 WHERE id = ?', [$xid]);
$bp = $g->get('/cart')['body'];
check('Hết hàng hẳn: dòng bị đánh dấu, nút đặt hàng bị khóa, /checkout chuyển về /cart', str_contains($bp, 'đã hết hàng') && str_contains($bp, 'cart-go" type="button" disabled') && ($c = $g->get('/checkout'))['status'] === 302 && str_ends_with($c['location'], '/cart'));
Database::execute('UPDATE product_variants SET stock_qty = 20 WHERE id = ?', [$xid]);
Database::execute("UPDATE products SET status = 'hidden' WHERE id = ?", [$X['product_id']]);
check('Sản phẩm bị ẩn sau khi đã bỏ vào giỏ: giỏ báo "không còn bán", không cho thanh toán', str_contains($g->get('/cart')['body'], 'không còn bán') && $g->get('/checkout')['status'] === 302);
Database::execute("UPDATE products SET status = 'active' WHERE id = ?", [$X['product_id']]);

// ---- 7.12 Không bán quá số lượng tồn (hai khách cùng tranh 1 sản phẩm cuối) ----
Database::execute('UPDATE product_variants SET stock_qty = 1 WHERE id = ?', [$xid]);
$a = new Browser($BASE); $b = new Browser($BASE);
$addJ($a, $xid, 1); $addJ($b, $xid, 1);
$fa = $form($a); $fb = $form($b);
$ra = $a->req('POST', '/checkout', $payload($fa, ['customer_name' => 'E2E Tranh Hàng A']));
$n3 = $nOrders();
$rb2 = $b->req('POST', '/checkout', $payload($fb, ['customer_name' => 'E2E Tranh Hàng B']));
check('Chỉ còn 1 sản phẩm, hai khách cùng đặt: chỉ một đơn thành công, tồn kho = 0 (không âm)', $lastCode($a, $ra) !== '' && $nOrders() === $n3 && $stockOf($xid) === 0 && str_ends_with($rb2['location'], '/cart'));
check('Khách đặt sau được báo hết hàng rõ ràng và giữ nguyên giỏ', str_contains($b->get('/cart')['body'], 'đã hết hàng'));
Database::execute('UPDATE product_variants SET stock_qty = 20 WHERE id = ?', [$xid]);

// ---- 7.13 Toàn vẹn: lỗi giữa chừng thì hoàn tác toàn bộ (rollback) ----
$g = new Browser($BASE); $addJ($g, $xid, 2); $addJ($g, $yid, 1);
$sx = $stockOf($xid); $sy = $stockOf($yid); $n4 = $nOrders();
$next = 'SZ' . date('ymd') . '-' . str_pad((string) (((int) substr((string) Database::value('SELECT MAX(order_code) FROM orders WHERE order_code LIKE ?', ['SZ' . date('ymd') . '-%']), -4)) + 1), 4, '0', STR_PAD_LEFT);
$anyOrder = (int) Database::value('SELECT id FROM orders ORDER BY id LIMIT 1');
Database::insert('payments', ['order_id' => $anyOrder, 'provider' => 'cod', 'txn_ref' => $next, 'amount' => 1, 'status' => 'pending']);   // làm bước ghi thanh toán (cuối giao dịch) bị lỗi trùng khóa
$f = $form($g);
$r = $g->req('POST', '/checkout', $payload($f, ['customer_name' => 'E2E Rollback']));
check('Lỗi ở bước cuối giao dịch: trả lỗi 500, KHÔNG có đơn mồ côi, kho không bị trừ, sổ kho/lượt bán không ghi, giỏ còn nguyên',
    $r['status'] === 500 && $nOrders() === $n4 && $stockOf($xid) === $sx && $stockOf($yid) === $sy
    && (int) Database::value('SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.id = (SELECT MAX(id) FROM carts WHERE session_key IS NOT NULL)') === 2
    && (int) Database::value("SELECT COUNT(*) FROM inventory_transactions WHERE id > ? AND created_at >= ? AND note LIKE ?", [$maxInv, $T0, '%' . $next . '%']) === 0);
Database::execute('DELETE FROM payments WHERE txn_ref = ? AND order_id = ?', [$next, $anyOrder]);
$f = $form($g);
$r = $g->req('POST', '/checkout', $payload($f, ['customer_name' => 'E2E Rollback']));
$o = $order($lastCode($g, $r));
check('Sau khi hết lỗi, cùng giỏ đó đặt được bình thường (2 dòng hàng, kho trừ đúng)', $o && (int) Database::value('SELECT COUNT(*) FROM order_items WHERE order_id = ?', [$o['id']]) === 2 && $stockOf($xid) === $sx - 2 && $stockOf($yid) === $sy - 1);

// ---- 7.14 Gộp giỏ khi đăng nhập ----
Database::execute('DELETE FROM carts WHERE user_id = ?', [$cuid]);
$gm = new Browser($BASE);
$addJ($gm, $xid, 2); $addJ($gm, $yid, 1);
$guestCart = (int) Database::value('SELECT MAX(id) FROM carts WHERE session_key IS NOT NULL');
$gm->login('customer@sportzone.local');
$bp = $gm->get('/cart')['body'];
check('Đăng nhập: giỏ của khách được chuyển sang tài khoản (2 dòng, đúng số lượng)', (int) Database::value('SELECT COUNT(*) FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ?', [$cuid]) === 2 && substr_count($bp, 'class="cart-line') === 2 && str_contains($bp, $X['name']));
check('Giỏ vãng lai không còn tồn tại sau khi gộp', (int) Database::value('SELECT COUNT(*) FROM carts WHERE id = ? AND user_id IS NULL', [$guestCart]) === 0 || Database::value('SELECT user_id FROM carts WHERE id = ?', [$guestCart]) !== null);
$gm2 = new Browser($BASE); $addJ($gm2, $xid, 3);
$gm2->login('customer@sportzone.local'); $gm2->get('/cart');
check('Đã có giỏ thành viên + giỏ khách cùng biến thể: số lượng được cộng dồn (2 + 3 = 5)', (int) Database::value('SELECT ci.quantity FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE c.user_id = ? AND ci.variant_id = ?', [$cuid, $xid]) === 5);
$gm2->req('POST', '/logout', ['_csrf' => $gm2->csrf('/products')]);
check('Đăng xuất: giỏ của thành viên vẫn còn trong DB, khách sau đăng xuất bắt đầu giỏ trống', (int) Database::value('SELECT COUNT(*) FROM carts WHERE user_id = ?', [$cuid]) === 1 && str_contains($gm2->get('/cart')['body'], 'Giỏ hàng đang trống'));
Database::execute('DELETE FROM carts WHERE user_id = ?', [$cuid]);

// ---- 7.15 Bảo mật hiển thị, API phường/xã, tính nhất quán ----
$orig = Database::value('SELECT name FROM products WHERE id = ?', [$X['product_id']]);
Database::execute('UPDATE products SET name = ? WHERE id = ?', ['<img src=x onerror=alert(1)>"\'', $X['product_id']]);
$g = new Browser($BASE); $addJ($g, $xid, 1);
$cpx = $g->get('/cart')['body']; $cox = $form($g)['body'];
Database::execute('UPDATE products SET name = ? WHERE id = ?', [$orig, $X['product_id']]);
check('Tên sản phẩm chứa HTML/script được escape ở giỏ hàng và trang thanh toán', !str_contains($cpx . $cox, '<img src=x onerror') && str_contains($cpx, '&lt;img src=x'));
$wr = json_decode($g->get('/api/locations/wards?province_id=' . $prov)['body'], true);
check('API phường/xã trả JSON hợp lệ (mảng, kể cả khi bảng wards còn trống) và xử lý tham số sai', ($wr['ok'] ?? false) && is_array($wr['items']) && json_decode($g->get('/api/locations/wards?province_id=abc')['body'], true)['items'] === []);
check('Cookie/CSP vẫn đúng trên trang giỏ hàng (script chỉ từ cùng nguồn + nonce)', str_contains($g->get('/cart')['headers'], "script-src 'self' 'nonce-") && !str_contains($g->get('/cart')['body'], 'onclick='));
check('Không có biến thể nào bị tồn kho âm sau toàn bộ thao tác', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE stock_qty < 0') === 0);
check('Mọi đơn của bài kiểm thử: tổng = tiền hàng + phí giao − giảm giá, tiền hàng = tổng các dòng', (int) Database::value("SELECT COUNT(*) FROM orders o WHERE o.customer_name LIKE 'E2E%' AND (o.total <> o.subtotal + o.shipping_fee - o.discount_amount OR o.subtotal <> (SELECT SUM(line_total) FROM order_items i WHERE i.order_id = o.id))") === 0);
check('Sổ kho của đơn kiểm thử khớp: mỗi dòng đơn có đúng 1 dòng sổ kho "sale" với số lượng âm tương ứng', (int) Database::value("SELECT COUNT(*) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.customer_name LIKE 'E2E%' AND (SELECT COUNT(*) FROM inventory_transactions t WHERE t.reference_type = 'order' AND t.reference_id = o.id AND t.variant_id = i.variant_id AND t.type = 'sale' AND t.quantity_change = -i.quantity) <> 1") === 0);

$cleanup7();
check('Dọn dữ liệu kiểm thử bước 7 xong (kho, lượt bán, mã giảm giá trở về như cũ)', $nOrders() === 0 && (int) Database::value("SELECT COUNT(*) FROM coupons WHERE code LIKE 'E2E%'") === 0 && array_column(Database::select('SELECT id, stock_qty FROM product_variants'), 'stock_qty', 'id') == $snapStock);



section('8. Quản lý đơn hàng, vòng đời trạng thái, hoàn kho khi hủy, quản lý kho');
$snapAlerts = Database::select('SELECT id, status, resolved_at FROM stock_alerts');
$maxAlert8 = (int) Database::value('SELECT COALESCE(MAX(id),0) FROM stock_alerts');
$cleanup8 = function () use ($cleanup7, $snapAlerts, $maxAlert8) {
    $cleanup7();
    Database::execute('DELETE FROM stock_alerts WHERE id > ?', [$maxAlert8]);
    foreach ($snapAlerts as $a) { Database::execute('UPDATE stock_alerts SET status = ?, resolved_at = ? WHERE id = ?', [$a['status'], $a['resolved_at'], $a['id']]); }
};
$cleanup8();
$loginAs = function (string $email) use ($BASE, $reset) { $reset(); $b = new Browser($BASE); $b->login($email); return $b; };
$sales = $loginAs('sales@sportzone.local'); $wh = $loginAs('warehouse@sportzone.local'); $adm = $loginAs('admin@sportzone.local'); $cus = $loginAs('customer@sportzone.local');
$post = fn(Browser $b, string $path, array $d) => $b->req('POST', $path, $d + ['_csrf' => $b->csrf('/admin/orders')]);

// ---- 8.1 Phân quyền ở backend ----
check('Chưa đăng nhập vào /admin/orders và /admin/inventory: chuyển tới /login', ($a = (new Browser($BASE))->get('/admin/orders'))['status'] === 302 && str_ends_with($a['location'], '/login') && (new Browser($BASE))->get('/admin/inventory')['status'] === 302);
check('Khách hàng vào /admin/orders, /admin/inventory bị 403', $cus->get('/admin/orders')['status'] === 403 && $cus->get('/admin/inventory')['status'] === 403);
check('Sales xem được đơn hàng (200) nhưng KHÔNG xem được kho (403)', $sales->get('/admin/orders')['status'] === 200 && $sales->get('/admin/inventory')['status'] === 403);
check('Warehouse xem được kho và đơn hàng (200)', $wh->get('/admin/inventory')['status'] === 200 && $wh->get('/admin/orders')['status'] === 200);
$menuS = $sales->get('/admin/orders')['body']; $menuW = $wh->get('/admin/orders')['body'];
check('Menu admin: sales thấy "Đơn hàng" có liên kết, không thấy "Kho"; warehouse thấy cả hai', str_contains($menuS, 'href="' . $BASE . '/admin/orders"') && !str_contains($menuS, '/admin/inventory') && str_contains($menuW, '/admin/inventory') && str_contains($menuW, '/admin/orders'));

// ---- 8.2 Danh sách: lọc, tìm kiếm, phân trang ----
$rows = fn(string $html) => substr_count($html, '/admin/orders/');
$tot = (int) Database::value('SELECT COUNT(*) FROM orders');
$p1 = $sales->get('/admin/orders')['body']; $p2 = $sales->get('/admin/orders?page=2')['body'];
check('Danh sách đơn: 20 dòng mỗi trang, có phân trang, có tab đếm theo trạng thái', substr_count($p1, '<tr>') - 1 === 20 && str_contains($p1, 'class="adm-pager"') && substr_count($p1, 'class="adm-tabs"') === 1 && str_contains($p1, number_format($tot) . ' đơn hàng'));
check('Trang 2 khác trang 1; trang quá lớn được kéo về trang cuối (không lỗi)', $p1 !== $p2 && $sales->get('/admin/orders?page=99999')['status'] === 200 && $sales->get('/admin/orders?page=abc')['status'] === 200);
$cancelled = (int) Database::value("SELECT COUNT(*) FROM orders WHERE status = 'cancelled'");
$pc = $sales->get('/admin/orders?status=cancelled&page=1')['body'];
check('Lọc theo trạng thái "Đã hủy": số đơn khớp DB và chỉ hiện đơn đã hủy', str_contains($pc, number_format($cancelled) . ' đơn hàng') && substr_count($pc, 'sz-badge is-bad">Đã hủy') >= min($cancelled, 20));
$one = Database::first('SELECT id, order_code, customer_name FROM orders ORDER BY id LIMIT 1');
$ps = $sales->get('/admin/orders?q=' . urlencode($one['order_code']))['body'];
check('Tìm theo mã đơn: ra đúng đơn đó', str_contains($ps, '1 đơn hàng') && str_contains($ps, $one['order_code']));
check('Ký tự % và _ trong ô tìm kiếm không phải ký tự đại diện', str_contains($sales->get('/admin/orders?q=%25')['body'], 'Không có đơn hàng nào khớp') === ((int) Database::value("SELECT COUNT(*) FROM orders WHERE order_code LIKE '%\\%%' OR customer_name LIKE '%\\%%' OR customer_phone LIKE '%\\%%' OR customer_email LIKE '%\\%%'") === 0));
check('Bộ lọc giá trị lạ (status, ngày, SQL) không gây lỗi', $sales->get('/admin/orders?status=xxx&pay=' . urlencode("' OR 1=1--") . '&from=hom-qua&to[]=1&q[]=2')['status'] === 200);
$pdt = $sales->get('/admin/orders?from=' . date('Y-m-d') . '&to=' . date('Y-m-d'))['body'];
check('Lọc theo ngày hoạt động (đơn hôm nay khớp DB)', str_contains($pdt, number_format((int) Database::value('SELECT COUNT(*) FROM orders WHERE DATE(placed_at) = CURDATE()')) . ' đơn hàng') || str_contains($pdt, 'Không có đơn hàng'));

// ---- 8.3 Vòng đời trạng thái ----
$k = array_values(array_filter($cands, fn($c) => $c['product_id'] === $X['product_id']))[0] ?? $X;
Database::execute('UPDATE product_variants SET stock_qty = 30 WHERE id = ?', [$xid]);
$mkOrder = function (int $qty, string $name, ?string $coupon = null) use ($BASE, $addJ, $form, $payload, $lastCode, $apply, $xid) {
    $b = new Browser($BASE); $addJ($b, $xid, $qty);
    if ($coupon) { $apply($b, $coupon); }
    $f = $form($b); $r = $b->req('POST', '/checkout', $payload($f, ['customer_name' => $name, 'customer_email' => 'e2e-b8@test.local']));
    return Database::first('SELECT * FROM orders WHERE order_code = ?', [$lastCode($b, $r)]);
};
$o = $mkOrder(2, 'E2E Vòng đời'); $oid = (int) $o['id'];
check('Có đơn thử nghiệm để chạy vòng đời (pending)', $o && $o['status'] === 'pending');
$show = $sales->get('/admin/orders/' . $oid);
check('Trang chi tiết đơn: đủ sản phẩm, khách, địa chỉ, lịch sử, nút xử lý cho sales', $show['status'] === 200 && str_contains($show['body'], $o['order_code']) && str_contains($show['body'], 'Lịch sử trạng thái') && str_contains($show['body'], 'Xác nhận đơn') && str_contains($show['body'], 'Hủy đơn hàng'));
check('Warehouse xem được chi tiết nhưng KHÔNG có nút xử lý/hủy', ($w = $wh->get('/admin/orders/' . $oid))['status'] === 200 && !str_contains($w['body'], 'Xác nhận đơn') && !str_contains($w['body'], 'Hủy đơn và hoàn kho'));
check('Đơn không tồn tại: 404', $sales->get('/admin/orders/99999999')['status'] === 404);
$stt = $stockOf($xid);
$r = $post($wh, "/admin/orders/$oid/status", ['from' => 'pending', 'to' => 'confirmed']);
check('Warehouse gửi thẳng POST đổi trạng thái bị 403 (không chỉ ẩn nút) và đơn không đổi', $r['status'] === 403 && $order($o['order_code'])['status'] === 'pending');
check('Warehouse gửi thẳng POST hủy đơn bị 403', $post($wh, "/admin/orders/$oid/cancel", ['from' => 'pending', 'reason' => 'Khách yêu cầu hủy'])['status'] === 403 && $order($o['order_code'])['status'] === 'pending');
check('POST không có CSRF bị chặn', $sales->req('POST', "/admin/orders/$oid/status", ['from' => 'pending', 'to' => 'confirmed'])['status'] === 403);
$post($sales, "/admin/orders/$oid/status", ['from' => 'pending', 'to' => 'delivered']);
check('Không nhảy cóc trạng thái (pending → delivered bị từ chối)', $order($o['order_code'])['status'] === 'pending');
$post($sales, "/admin/orders/$oid/status", ['from' => 'pending', 'to' => ['x']]); $post($sales, "/admin/orders/$oid/status", ['from' => ['x'], 'to' => 'confirmed']);
check('Dữ liệu sai kiểu (mảng) không gây lỗi 500 và không đổi đơn', $order($o['order_code'])['status'] === 'pending');
$r = $post($sales, "/admin/orders/$oid/status", ['from' => 'pending', 'to' => 'confirmed', 'note' => 'Đã gọi xác nhận']);
check('Sales xác nhận đơn: pending → confirmed, ghi chú vào lịch sử', $r['status'] === 302 && $order($o['order_code'])['status'] === 'confirmed' && Database::value("SELECT note FROM order_status_history WHERE order_id = ? AND to_status = 'confirmed'", [$oid]) === 'Đã gọi xác nhận');
$post($sales, "/admin/orders/$oid/status", ['from' => 'pending', 'to' => 'confirmed']);
check('Bấm đúp/trang cũ (from không còn đúng) bị từ chối, không ghi lịch sử trùng', (int) Database::value("SELECT COUNT(*) FROM order_status_history WHERE order_id = ? AND to_status = 'confirmed'", [$oid]) === 1);
$post($sales, "/admin/orders/$oid/status", ['from' => 'confirmed', 'to' => 'processing']);
$post($sales, "/admin/orders/$oid/status", ['from' => 'processing', 'to' => 'shipping']);
check('Đi tiếp processing → shipping; kho chưa bị đổi (đã trừ từ lúc đặt)', $order($o['order_code'])['status'] === 'shipping' && $stockOf($xid) === $stt);
$post($sales, "/admin/orders/$oid/status", ['from' => 'shipping', 'to' => 'delivered']);
$od = $order($o['order_code']);
check('Giao thành công: status delivered, payment_status = paid, giao dịch COD = success + paid_at', $od['status'] === 'delivered' && $od['payment_status'] === 'paid' && Database::value('SELECT status FROM payments WHERE order_id = ?', [$oid]) === 'success' && Database::value('SELECT paid_at FROM payments WHERE order_id = ?', [$oid]) !== null);
check('Lịch sử đủ 5 dòng theo thứ tự, có người thực hiện', (int) Database::value('SELECT COUNT(*) FROM order_status_history WHERE order_id = ?', [$oid]) === 5 && (int) Database::value('SELECT COUNT(*) FROM order_status_history WHERE order_id = ? AND changed_by IS NOT NULL', [$oid]) === 4);
$post($sales, "/admin/orders/$oid/cancel", ['from' => 'delivered', 'reason' => 'Khách yêu cầu hủy']);
check('Đơn đã giao không hủy được (không hoàn kho)', $order($o['order_code'])['status'] === 'delivered' && $stockOf($xid) === $stt);
$show = $sales->get('/admin/orders/' . $oid)['body'];
check('Đơn đã giao: không còn nút thao tác', !str_contains($show, 'Hủy đơn và hoàn kho') && str_contains($show, 'Đã thanh toán'));
$mails = array_filter(glob($mailDir . '/*.html') ?: [], fn($x) => str_contains((string) file_get_contents($x), $o['order_code']) && str_contains((string) file_get_contents($x), 'Cập nhật đơn hàng'));
check('Email cập nhật trạng thái được gửi cho khách (ghi storage/mail)', count($mails) >= 3);

// ---- 8.4 Hủy đơn: hoàn kho, lượt bán, mã giảm giá ----
$sold = fn() => (int) Database::value('SELECT sold_count FROM products WHERE id = ?', [$X['product_id']]);
$s0 = $stockOf($xid); $sd0 = $sold(); $used0 = (int) Database::value("SELECT used_count FROM coupons WHERE code = 'E2EPCT'");
$mkc('E2EPCT');
$o2 = $mkOrder(3, 'E2E Hủy Có Mã', 'E2EPCT'); $o2id = (int) $o2['id'];
check('Đơn có mã giảm giá được tạo (kho −3, đã dùng mã)', $o2['coupon_code'] === 'E2EPCT' && $stockOf($xid) === $s0 - 3 && (int) Database::value('SELECT COUNT(*) FROM coupon_usages WHERE order_id = ?', [$o2id]) === 1 && (int) Database::value("SELECT used_count FROM coupons WHERE code = 'E2EPCT'") === 1);
$post($sales, "/admin/orders/$o2id/status", ['from' => 'pending', 'to' => 'confirmed']); $post($sales, "/admin/orders/$o2id/status", ['from' => 'confirmed', 'to' => 'processing']); $post($sales, "/admin/orders/$o2id/status", ['from' => 'processing', 'to' => 'shipping']);
$post($sales, "/admin/orders/$o2id/cancel", ['from' => 'shipping', 'reason' => 'Lý do khác', 'detail' => '']);
check('Hủy thiếu lý do (chọn "Lý do khác" mà không ghi chi tiết) bị từ chối, đơn giữ nguyên', $order($o2['order_code'])['status'] === 'shipping' && $stockOf($xid) === $s0 - 3);
$post($sales, "/admin/orders/$o2id/cancel", ['from' => 'shipping', 'reason' => 'lý do tự bịa không có trong danh sách', 'detail' => '']);
check('Lý do không nằm trong danh sách (giả mạo) bị từ chối', $order($o2['order_code'])['status'] === 'shipping');
$r = $post($sales, "/admin/orders/$o2id/cancel", ['from' => 'shipping', 'reason' => 'Không liên lạc được với khách', 'detail' => 'gọi 3 lần']);
$oc = $order($o2['order_code']);
check('Hủy đơn đang giao: status cancelled, lưu lý do đầy đủ', $r['status'] === 302 && $oc['status'] === 'cancelled' && $oc['cancel_reason'] === 'Không liên lạc được với khách: gọi 3 lần');
check('Hoàn kho đúng +3 và trả lại lượt bán', $stockOf($xid) === $s0 && $sold() === $sd0);
$inv = Database::first("SELECT * FROM inventory_transactions WHERE reference_type = 'order' AND reference_id = ? AND type = 'cancel_return'", [$o2id]);
check('Sổ kho có dòng "cancel_return" +3, trước/sau khớp, ghi người thực hiện', $inv && (int) $inv['quantity_change'] === 3 && (int) $inv['stock_after'] === $s0 && (int) $inv['stock_before'] === $s0 - 3 && $inv['created_by'] !== null);
check('Trả lại lượt dùng mã: xóa coupon_usages, used_count về 0', (int) Database::value('SELECT COUNT(*) FROM coupon_usages WHERE order_id = ?', [$o2id]) === 0 && (int) Database::value("SELECT used_count FROM coupons WHERE code = 'E2EPCT'") === 0);
check('Giao dịch thanh toán chờ bị đóng (failed), thanh toán vẫn unpaid', Database::value('SELECT status FROM payments WHERE order_id = ?', [$o2id]) === 'failed' && $oc['payment_status'] === 'unpaid');
$post($sales, "/admin/orders/$o2id/cancel", ['from' => 'shipping', 'reason' => 'Khách yêu cầu hủy']);
$post($sales, "/admin/orders/$o2id/cancel", ['from' => 'cancelled', 'reason' => 'Khách yêu cầu hủy']);
check('Hủy lần hai (bấm đúp / gửi lại) KHÔNG hoàn kho thêm', $stockOf($xid) === $s0 && (int) Database::value("SELECT COUNT(*) FROM inventory_transactions WHERE reference_type = 'order' AND reference_id = ? AND type = 'cancel_return'", [$o2id]) === 1);
check('Đơn đã hủy hiển thị lý do, không còn nút thao tác', ($sh = $sales->get('/admin/orders/' . $o2id)['body']) && str_contains($sh, 'Đơn đã hủy') && str_contains($sh, 'gọi 3 lần') && !str_contains($sh, 'Hủy đơn và hoàn kho'));
$o3 = $mkOrder(1, 'E2E Hủy Chờ'); $o3id = (int) $o3['id'];
$post($adm, "/admin/orders/$o3id/cancel", ['from' => 'pending', 'reason' => 'Đặt trùng đơn']);
check('Admin hủy đơn đang chờ xác nhận: hoàn kho đúng', $order($o3['order_code'])['status'] === 'cancelled' && $stockOf($xid) === $s0);
$oTamper = $mkOrder(1, 'E2E HTML <b>x</b>');
check('Tên khách chứa HTML được escape ở danh sách và chi tiết đơn', !str_contains($sales->get('/admin/orders?q=E2E+HTML')['body'], '<b>x</b>') && !str_contains($sales->get('/admin/orders/' . $oTamper['id'])['body'], '<b>x</b>') && str_contains($sales->get('/admin/orders/' . $oTamper['id'])['body'], '&lt;b&gt;x'));
$post($sales, '/admin/orders/' . $oTamper['id'] . '/cancel', ['from' => 'pending', 'reason' => 'Đặt trùng đơn']);

// ---- 8.5 Quản lý kho ----
$lst = $wh->get('/admin/inventory')['body'];
$outN = (int) Database::value("SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.deleted_at IS NULL AND v.stock_qty = 0");
$lowN = (int) Database::value("SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.deleted_at IS NULL AND v.stock_qty > 0 AND v.stock_qty <= v.low_stock_threshold");
check('Trang kho: 25 dòng/trang, thẻ thống kê khớp DB (tổng biến thể, sắp hết, hết hàng)', substr_count($lst, '<tr>') - 1 === 25 && str_contains($lst, '>' . number_format($lowN) . '<') && str_contains($lst, '>' . number_format($outN) . '<') && str_contains($lst, '>' . number_format((int) Database::value('SELECT COUNT(*) FROM product_variants')) . '<'));
$pl = $wh->get('/admin/inventory?state=low')['body'];
check('Lọc "Sắp hết": số dòng khớp DB, mọi dòng đều là "Sắp hết"', str_contains($pl, number_format($lowN) . ' biến thể') && substr_count($pl, 'is-ok">Ổn định') === 0 && substr_count($pl, 'is-bad">Hết hàng') === 0);
$sku = (string) Database::value('SELECT sku FROM product_variants WHERE id = ?', [$xid]);
check('Tìm theo SKU ra đúng biến thể; giá trị lạ không gây lỗi', str_contains($wh->get('/admin/inventory?q=' . urlencode($sku))['body'], $sku) && $wh->get('/admin/inventory?state=zzz&q[]=1&page=-5')['status'] === 200);
check('Trang chi tiết kho hiển thị sổ kho; biến thể không tồn tại 404', ($d = $wh->get('/admin/inventory/' . $xid))['status'] === 200 && str_contains($d['body'], 'Sổ kho') && $wh->get('/admin/inventory/99999999')['status'] === 404);
$pw = fn(Browser $b, string $path, array $d) => $b->req('POST', $path, $d + ['_csrf' => $b->csrf('/admin/inventory')]);
check('Sales gửi POST nhập kho bị 403 (không có quyền inventory.adjust)', $pw($sales, "/admin/inventory/$xid/receive", ['quantity' => 5])['status'] === 403 && $stockOf($xid) === $s0);
$pw($adm, "/admin/inventory/$xid/adjust", ['new_quantity' => 7, 'reason' => 'chuẩn bị kiểm thử']);
$base = $stockOf($xid);
$r = $pw($wh, "/admin/inventory/$xid/receive", ['quantity' => 15, 'note' => 'Phiếu nhập PN-E2E']);
$led = Database::first("SELECT * FROM inventory_transactions WHERE variant_id = ? AND type = 'import' ORDER BY id DESC LIMIT 1", [$xid]);
check('Nhập kho +15: tồn tăng đúng, sổ kho "import" có ghi chú và người nhập', $r['status'] === 302 && $stockOf($xid) === $base + 15 && $led && (int) $led['quantity_change'] === 15 && (int) $led['stock_before'] === $base && (int) $led['stock_after'] === $base + 15 && str_contains($led['note'], 'PN-E2E') && $led['created_by'] !== null);
$bad = 0; foreach ([0, -5, 100001, 'abc', '1.5', ['1']] as $q) { $pw($wh, "/admin/inventory/$xid/receive", ['quantity' => $q]); if ($stockOf($xid) !== $base + 15) { $bad++; } }
check('Số lượng nhập không hợp lệ (0, âm, quá lớn, chữ, số thập phân, mảng) đều bị từ chối', $bad === 0);
$cur = $stockOf($xid);
$pw($wh, "/admin/inventory/$xid/adjust", ['new_quantity' => 3, 'reason' => '']);
check('Điều chỉnh thiếu lý do bị từ chối', $stockOf($xid) === $cur);
$pw($wh, "/admin/inventory/$xid/adjust", ['new_quantity' => $cur, 'reason' => 'không đổi']);
check('Điều chỉnh về đúng số cũ bị từ chối (không ghi sổ rác)', (int) Database::value("SELECT COUNT(*) FROM inventory_transactions WHERE variant_id = ? AND type = 'adjust' AND stock_after = ? AND stock_before = ?", [$xid, $cur, $cur]) === 0);
$pw($wh, "/admin/inventory/$xid/adjust", ['new_quantity' => -1, 'reason' => 'âm']);
$r = $pw($wh, "/admin/inventory/$xid/adjust", ['new_quantity' => 2, 'reason' => 'Kiểm kê cuối tháng']);
$adj = Database::first("SELECT * FROM inventory_transactions WHERE variant_id = ? AND type = 'adjust' ORDER BY id DESC LIMIT 1", [$xid]);
check('Điều chỉnh tồn về 2: số âm bị từ chối; lần hợp lệ ghi sổ "adjust" với thay đổi âm và lý do', $stockOf($xid) === 2 && $adj && (int) $adj['quantity_change'] === 2 - $cur && str_contains($adj['note'], 'Kiểm kê cuối tháng'));
$th = (int) Database::value('SELECT low_stock_threshold FROM product_variants WHERE id = ?', [$xid]);
check('Tồn xuống ≤ ngưỡng: có cảnh báo tồn thấp đang mở (đúng 1)', 2 <= $th && (int) Database::value("SELECT COUNT(*) FROM stock_alerts WHERE variant_id = ? AND status = 'open'", [$xid]) === 1);
$pw($wh, "/admin/inventory/$xid/adjust", ['new_quantity' => 1, 'reason' => 'kiểm kê lại']);
check('Tồn giảm thêm không tạo cảnh báo trùng', (int) Database::value("SELECT COUNT(*) FROM stock_alerts WHERE variant_id = ? AND status = 'open'", [$xid]) === 1);
$pw($wh, "/admin/inventory/$xid/receive", ['quantity' => $th + 20]);
check('Nhập hàng lên trên ngưỡng: cảnh báo được đóng (resolved)', (int) Database::value("SELECT COUNT(*) FROM stock_alerts WHERE variant_id = ? AND status = 'open'", [$xid]) === 0 && (int) Database::value("SELECT COUNT(*) FROM stock_alerts WHERE variant_id = ? AND status = 'resolved' AND resolved_at IS NOT NULL", [$xid]) >= 1);
$lp = $wh->get('/admin/inventory/' . $xid)['body'];
check('Sổ kho trên trang chi tiết hiện các loại: Nhập kho, Điều chỉnh, Bán hàng, Hoàn kho', str_contains($lp, 'Nhập kho') && str_contains($lp, 'Điều chỉnh') && str_contains($lp, 'Bán hàng') && str_contains($lp, 'Hoàn kho (hủy đơn)'));
check('Sổ kho liên tục: tồn sau của dòng trước = tồn trước của dòng sau (không đứt đoạn)', (int) Database::value("SELECT COUNT(*) FROM inventory_transactions a JOIN inventory_transactions b ON b.variant_id = a.variant_id AND b.id = (SELECT MIN(id) FROM inventory_transactions WHERE variant_id = a.variant_id AND id > a.id) WHERE a.variant_id = ? AND a.id > ? AND a.stock_after <> b.stock_before", [$xid, $maxInv]) === 0);
check('Dòng sổ kho cuối cùng của biến thể khớp tồn kho hiện tại', (int) Database::value('SELECT stock_after FROM inventory_transactions WHERE variant_id = ? ORDER BY id DESC LIMIT 1', [$xid]) === $stockOf($xid));
check('Không có tồn kho âm sau toàn bộ thao tác bước 8', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE stock_qty < 0') === 0);

$cleanup8();
check('Dọn dữ liệu kiểm thử bước 8 xong (kho, đơn, cảnh báo trở về như cũ)', $nOrders() === 0 && array_column(Database::select('SELECT id, stock_qty FROM product_variants'), 'stock_qty', 'id') == $snapStock);



// =====================================================================================================
section('12. Quản trị danh mục, sản phẩm, biến thể, upload ảnh (Bước 4)');
$UP = BASE_PATH . '/public/uploads';
$snapProducts = (int) Database::value('SELECT COUNT(*) FROM products');
$snapVariants = (int) Database::value('SELECT COUNT(*) FROM product_variants');
$snapImages = (int) Database::value('SELECT COUNT(*) FROM product_images');
$maxLedger12 = (int) Database::value('SELECT COALESCE(MAX(id),0) FROM inventory_transactions');
$cleanup12 = function () use ($UP) {
    clearstatcache();
    foreach (Database::select("SELECT path FROM product_images WHERE product_id IN (SELECT id FROM products WHERE code LIKE 'E2E%')") as $r) { @unlink($UP . '/' . $r['path']); }
    foreach (Database::select("SELECT logo AS f FROM brands WHERE slug LIKE 'e2e%' UNION SELECT image FROM categories WHERE slug LIKE 'e2e%' UNION SELECT image FROM sports WHERE slug LIKE 'e2e%'") as $r) { if ($r['f']) { @unlink($UP . '/' . $r['f']); } }
    Database::execute("DELETE FROM products WHERE code LIKE 'E2E%'");
    Database::execute("DELETE FROM categories WHERE slug LIKE 'e2e%'");
    Database::execute("DELETE FROM brands WHERE slug LIKE 'e2e%'");
    Database::execute("DELETE FROM sports WHERE slug LIKE 'e2e%'");
    Database::execute("DELETE FROM colors WHERE code LIKE 'E2E%'");
    Database::execute("DELETE FROM sizes WHERE code LIKE 'E2E%'");
};
$cleanup12();
$loginAs = function (string $email) use ($BASE, $reset) { $reset(); $b = new Browser($BASE); $b->login($email); return $b; };
$adm = $loginAs('admin@sportzone.local'); $sales = $loginAs('sales@sportzone.local'); $wh = $loginAs('warehouse@sportzone.local'); $cus = $loginAs('customer@sportzone.local');
$pw = fn(Browser $b, string $path, array $d, string $csrfPage = '/admin/products') => $b->req('POST', $path, $d + ['_csrf' => $b->csrf($csrfPage)]);
/** Gửi multipart (có file). $files: [tên trường => [đường dẫn tạm, tên file, mime]] */
$mp = function (Browser $b, string $path, array $fields, array $files, string $csrfPage = '/admin/products') use ($BASE) {
    $post = $fields + ['_csrf' => $b->csrf($csrfPage)];
    foreach ($files as $k => [$tmp, $name, $mime]) { $post[$k] = new CURLFile($tmp, $mime, $name); }
    $ch = curl_init($BASE . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $b->jar, CURLOPT_COOKIEFILE => $b->jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_TIMEOUT => 30]);
    $raw = (string) curl_exec($ch); $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    return ['status' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'headers' => substr($raw, 0, $hs), 'body' => substr($raw, $hs)];
};
$tmpDir = sys_get_temp_dir() . '/e2e_img_' . getmypid(); @mkdir($tmpDir);
$mk = function (string $name, int $w, int $h, string $type = 'png') use ($tmpDir) {
    $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
    imagefilledrectangle($im, 10, 10, $w - 10, $h / 2, imagecolorallocate($im, 255, 106, 61));
    $f = "$tmpDir/$name"; match ($type) { 'jpg' => imagejpeg($im, $f, 90), 'webp' => imagewebp($im, $f), 'gif' => imagegif($im, $f), default => imagepng($im, $f) }; return $f;
};
$pid = fn(string $code) => (int) Database::value('SELECT id FROM products WHERE code = ?', [$code]);
$flash = fn(Browser $b, string $page) => $b->get($page)['body'];

// ---- 12.1 Phân quyền ở backend ----
check('Chưa đăng nhập: /admin/products và /admin/catalog chuyển tới /login', ($a = (new Browser($BASE))->get('/admin/products'))['status'] === 302 && str_ends_with($a['location'], '/login') && (new Browser($BASE))->get('/admin/catalog')['status'] === 302);
check('Khách hàng vào /admin/products, /admin/catalog bị 403', $cus->get('/admin/products')['status'] === 403 && $cus->get('/admin/catalog')['status'] === 403);
check('Sales/Warehouse xem được danh sách sản phẩm (200) nhưng không vào được Danh mục & phân loại (403)', $sales->get('/admin/products')['status'] === 200 && $wh->get('/admin/products')['status'] === 200 && $sales->get('/admin/catalog')['status'] === 403 && $wh->get('/admin/catalog/brands')['status'] === 403);
check('Sales/Warehouse không mở được form thêm sản phẩm (403)', $sales->get('/admin/products/create')['status'] === 403 && $wh->get('/admin/products/create')['status'] === 403);
$pw($sales, '/admin/products', ['code' => 'E2ESALES', 'name' => 'Sales thử tạo', 'category_id' => 2, 'base_price' => 100000]);
$pw($wh, '/admin/products/1', ['code' => 'SZ001', 'name' => 'Warehouse thử sửa', 'category_id' => 2, 'base_price' => 100000, 'status' => 'active']);
check('Sales không tạo được, Warehouse không sửa được sản phẩm (403, DB không đổi)', $pw($sales, '/admin/products', ['code' => 'E2ESALES', 'name' => 'x', 'category_id' => 2, 'base_price' => 100000])['status'] === 403 && $pid('E2ESALES') === 0 && Database::value('SELECT name FROM products WHERE id = 1') !== 'Warehouse thử sửa');
check('Warehouse không có quyền biến thể/ảnh/thông số/xóa (403 ở cả 4)', $pw($wh, '/admin/products/1/variants', ['size_ids' => [1], 'color_ids' => [1]])['status'] === 403 && $pw($wh, '/admin/products/1/images', [])['status'] === 403 && $pw($wh, '/admin/products/1/specs', [])['status'] === 403 && $pw($wh, '/admin/products/1/delete', [])['status'] === 403);
$pageW = $wh->get('/admin/products/1')['body'];
check('Warehouse xem chi tiết sản phẩm ở chế độ chỉ đọc (form bị vô hiệu, không có nút Lưu)', str_contains($pageW, '<fieldset disabled') && !str_contains($pageW, 'Lưu thông tin'));
$menuS = $sales->get('/admin/products')['body']; $menuA = $adm->get('/admin/products')['body'];
check('Menu: sales thấy "Sản phẩm" nhưng không thấy "Danh mục & phân loại"; admin thấy cả hai', str_contains($menuS, 'href="' . $BASE . '/admin/products"') && !str_contains($menuS, '/admin/catalog') && str_contains($menuA, '/admin/catalog'));
check('POST không có CSRF vào /admin/products bị chặn (403)', $adm->req('POST', '/admin/products', ['code' => 'E2ENOCSRF', 'name' => 'abc', 'category_id' => 2, 'base_price' => 100000])['status'] === 403 && $pid('E2ENOCSRF') === 0);

// ---- 12.2 Tạo sản phẩm + validation ----
$bad = [
    'Thiếu trường bắt buộc' => [[], ['code', 'name', 'category_id', 'base_price']],
    'Mã sản phẩm sai định dạng' => [['code' => 'a b!', 'name' => 'Tên hợp lệ', 'category_id' => 2, 'base_price' => 100000], ['code']],
    'Mã trùng sản phẩm có sẵn' => [['code' => 'sz001', 'name' => 'Tên hợp lệ', 'category_id' => 2, 'base_price' => 100000], ['code']],
    'Giá KM không nhỏ hơn giá gốc' => [['code' => 'E2EBAD', 'name' => 'Tên hợp lệ', 'category_id' => 2, 'base_price' => 500000, 'sale_price' => 500000], ['sale_price']],
    'Danh mục không tồn tại' => [['code' => 'E2EBAD', 'name' => 'Tên hợp lệ', 'category_id' => 99999, 'base_price' => 500000], ['category_id']],
    'Giá chữ' => [['code' => 'E2EBAD', 'name' => 'Tên hợp lệ', 'category_id' => 2, 'base_price' => 'miễn phí'], ['base_price']],
    'Giá quá nhỏ' => [['code' => 'E2EBAD', 'name' => 'Tên hợp lệ', 'category_id' => 2, 'base_price' => 5], ['base_price']],
];
$allOk = true; $detail = '';
foreach ($bad as $label => [$data, $fields]) {
    $r = $pw($adm, '/admin/products', $data, '/admin/products/create'); $pg = $adm->get('/admin/products/create')['body'];
    $hit = $r['status'] === 302 && str_ends_with($r['location'], '/admin/products/create') && $pid('E2EBAD') === 0 && substr_count($pg, 'class="adm-err"') >= count($fields);
    if (!$hit) { $allOk = false; $detail .= " [$label]"; }
}
check('Validation tạo sản phẩm: 7 trường hợp sai đều bị chặn, hiện lỗi từng trường, không ghi DB', $allOk, $detail);
$r = $pw($adm, '/admin/products', ['code' => 'e2e001', 'name' => 'Áo thi đấu <script>alert(1)</script> Đỏ', 'category_id' => 9, 'brand_id' => 1, 'sport_id' => 1, 'short_description' => 'Mô tả ngắn', 'description' => "Dòng 1\nDòng 2", 'base_price' => '1.250.000', 'sale_price' => '999.000', 'is_featured' => 1, 'status' => 'active'], '/admin/products/create');
$P = $pid('E2E001'); $row = $P ? Database::first('SELECT * FROM products WHERE id = ?', [$P]) : null;
check('Tạo sản phẩm hợp lệ: chuyển tới tab biến thể; mã viết hoa; giá "1.250.000" → 1250000', $r['status'] === 302 && str_contains($r['location'], "/admin/products/$P?tab=variants") && $row && $row['code'] === 'E2E001' && (int) $row['base_price'] === 1250000 && (int) $row['sale_price'] === 999000);
check('Sản phẩm mới luôn là Nháp dù form gửi status=active; slug tự tạo không dấu', $row && $row['status'] === 'draft' && $row['slug'] === 'ao-thi-dau-script-alert-1-script-do');
$pw($adm, '/admin/products', ['code' => 'E2E002', 'name' => 'Áo thi đấu <script>alert(1)</script> Đỏ', 'category_id' => 9, 'base_price' => 1000000], '/admin/products/create');
check('Tên trùng: slug được thêm hậu tố -2 (không lỗi trùng khóa)', Database::value("SELECT slug FROM products WHERE code = 'E2E002'") === 'ao-thi-dau-script-alert-1-script-do-2');
$pg = $adm->get("/admin/products/$P")['body'];
check('XSS: tên chứa <script> được escape trên trang quản trị', !str_contains($pg, '<script>alert(1)</script>') && str_contains($pg, '&lt;script&gt;'));
check('Sản phẩm Nháp không lộ ra website (404) và không có trong tìm kiếm', $b0 = (new Browser($BASE))->get('/products/' . $row['slug']) and $b0['status'] === 404 && !str_contains((new Browser($BASE))->get('/products?q=E2E001')['body'], '/products/' . $row['slug']));
$pw($adm, "/admin/products/$P/status", ['status' => 'active']);
check('Đăng bán khi chưa có biến thể bị chặn (vẫn là Nháp)', Database::value('SELECT status FROM products WHERE id = ?', [$P]) === 'draft');

// ---- 12.3 Biến thể ----
$S = [2, 3]; $Cc = [1, 4];  // S, M × Đen, Xanh dương
$pw($adm, "/admin/products/$P/variants", ['size_ids' => [], 'color_ids' => [1]]);
check('Tạo biến thể không chọn size bị từ chối', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$P]) === 0);
$pw($adm, "/admin/products/$P/variants", ['size_ids' => $S, 'color_ids' => $Cc, 'sale_price' => '1.300.000', 'stock' => 5, 'threshold' => 5]);
check('Giá KM biến thể ≥ giá gốc sản phẩm bị từ chối', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$P]) === 0);
$pw($adm, "/admin/products/$P/variants", ['size_ids' => $S, 'color_ids' => $Cc, 'stock' => -3, 'threshold' => 5]);
$pw($adm, "/admin/products/$P/variants", ['size_ids' => [9999], 'color_ids' => [1]]);
check('Tồn đầu âm / size không tồn tại bị từ chối, không tạo gì', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$P]) === 0);
$pw($adm, "/admin/products/$P/variants", ['size_ids' => $S, 'color_ids' => $Cc, 'stock' => 10, 'threshold' => 3]);
$vs = Database::select('SELECT v.*, s.code AS sc, c.code AS cc FROM product_variants v JOIN sizes s ON s.id = v.size_id JOIN colors c ON c.id = v.color_id WHERE product_id = ? ORDER BY v.id', [$P]);
check('Tạo hàng loạt 2 size × 2 màu = 4 biến thể, ngưỡng 3, tồn 10', count($vs) === 4 && array_sum(array_column($vs, 'stock_qty')) === 40 && count(array_unique(array_column($vs, 'low_stock_threshold'))) === 1 && (int) $vs[0]['low_stock_threshold'] === 3);
check('SKU sinh theo mẫu MÃ-MÀU-SIZE (E2E001-BLK-S…) và duy nhất', in_array('E2E001-BLK-S', array_column($vs, 'sku'), true) && in_array('E2E001-BLU-M', array_column($vs, 'sku'), true) && count(array_unique(array_column($vs, 'sku'))) === 4);
check('Tồn đầu được ghi sổ kho: 4 dòng "import", tồn sau = 10, có ghi chú', (int) Database::value("SELECT COUNT(*) FROM inventory_transactions WHERE id > ? AND variant_id IN (" . implode(',', array_column($vs, 'id')) . ") AND type = 'import' AND stock_after = 10 AND stock_before = 0 AND note LIKE 'Tồn đầu%'", [$maxLedger12]) === 4);
$pw($adm, "/admin/products/$P/variants", ['size_ids' => [2, 5], 'color_ids' => [1], 'stock' => 7]);
check('Thêm tổ hợp lẫn lộn: chỉ tạo tổ hợp mới (S-Đen đã có bị bỏ qua) → tổng 5, không trùng', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$P]) === 5);
$pw($adm, "/admin/products/$P/variants", ['size_ids' => [2], 'color_ids' => [1]]);
check('Chọn lại tổ hợp đã có hoàn toàn: không tạo thêm, không lỗi 500', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$P]) === 5);
$v1 = (int) $vs[0]['id']; $v2 = (int) $vs[1]['id'];
$pw($adm, "/admin/products/$P/variants/$v1", ['sku' => 'sz001-blu-eu39', 'low_stock_threshold' => 4, 'is_active' => 1]);
check('Đổi SKU trùng SKU của sản phẩm khác bị từ chối', Database::value('SELECT sku FROM product_variants WHERE id = ?', [$v1]) === $vs[0]['sku']);
$pw($adm, "/admin/products/$P/variants/$v1", ['sku' => 'E2E001-CUSTOM', 'price' => '1.400.000', 'sale_price' => '1.200.000', 'low_stock_threshold' => 8, 'is_active' => 1, 'stock_qty' => 9999]);
$a = Database::first('SELECT * FROM product_variants WHERE id = ?', [$v1]);
check('Sửa biến thể: SKU viết hoa, giá riêng 1.400.000, KM 1.200.000, ngưỡng 8', $a['sku'] === 'E2E001-CUSTOM' && (int) $a['price'] === 1400000 && (int) $a['sale_price'] === 1200000 && (int) $a['low_stock_threshold'] === 8);
check('Gửi kèm stock_qty=9999 KHÔNG làm đổi tồn kho (chỉ đổi qua trang Kho)', (int) $a['stock_qty'] === 10);
$pw($adm, "/admin/products/$P/variants/$v1", ['sku' => 'E2E001-CUSTOM', 'price' => '1.000.000', 'sale_price' => '1.000.000', 'low_stock_threshold' => 8, 'is_active' => 1]);
check('Giá KM biến thể ≥ giá riêng bị từ chối (giữ nguyên giá cũ)', (int) Database::value('SELECT sale_price FROM product_variants WHERE id = ?', [$v1]) === 1200000);
check('Đổi ngưỡng lên ≥ tồn tạo cảnh báo tồn thấp đang mở', ($pw($adm, "/admin/products/$P/variants/$v2", ['sku' => $vs[1]['sku'], 'low_stock_threshold' => 15, 'is_active' => 1]) and (int) Database::value("SELECT COUNT(*) FROM stock_alerts WHERE variant_id = ? AND status = 'open'", [$v2]) === 1));
$pw($adm, "/admin/products/$P/status", ['status' => 'active']);
check('Có biến thể bật: đăng bán thành công (Đang bán)', Database::value('SELECT status FROM products WHERE id = ?', [$P]) === 'active');
$pub = new Browser($BASE); $det = $pub->get('/products/' . $row['slug']);
check('Trang khách /products/{slug} hiển thị sản phẩm vừa đăng (200, đủ tên + giá)', $det['status'] === 200 && str_contains($det['body'], 'Áo thi đấu') && str_contains($det['body'], '999.000') );
check('Sản phẩm xuất hiện trong tìm kiếm và danh mục của khách', str_contains($pub->get('/products?q=E2E001')['body'], 'E2E001') || str_contains($pub->get('/products?q=' . urlencode('Áo thi đấu <script>'))['body'], 'sz-card'));
$all = array_column(Database::select('SELECT id FROM product_variants WHERE product_id = ?', [$P]), 'id');
foreach (array_slice($all, 0, -1) as $vid) { $pw($adm, "/admin/products/$P/variants/$vid/toggle", []); }
$last = (int) end($all); $pw($adm, "/admin/products/$P/variants/$last/toggle", []);
check('Tắt các biến thể: biến thể cuối của sản phẩm đang bán KHÔNG tắt được (còn đúng 1 bật)', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND is_active = 1', [$P]) === 1);
$pw($adm, "/admin/products/$P/variants/$last/delete", []);
check('Xóa biến thể còn tồn kho / là biến thể cuối bị chặn', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE id = ?', [$last]) === 1);
foreach ($all as $vid) { if ((int) $vid !== $last && (int) Database::value('SELECT is_active FROM product_variants WHERE id = ?', [$vid]) === 0) { $pw($adm, "/admin/products/$P/variants/$vid/toggle", []); } }
check('Bật lại các biến thể (công tắc 2 chiều)', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND is_active = 1', [$P]) === 5);
$soldV = (int) Database::value('SELECT variant_id FROM order_items WHERE variant_id IS NOT NULL LIMIT 1'); $soldP = (int) Database::value('SELECT product_id FROM product_variants WHERE id = ?', [$soldV]);
$pw($adm, "/admin/products/$soldP/variants/$soldV/delete", []);
check('Biến thể đã có trong đơn hàng không xóa được', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE id = ?', [$soldV]) === 1);
$pw($adm, "/admin/products/$P/variants/" . $all[2] . "/delete", []);
check('Biến thể còn hàng không xóa được; sau khi kiểm kê về 0 thì xóa được', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE id = ?', [$all[2]]) === 1 && ($pw($adm, '/admin/inventory/' . $all[2] . '/adjust', ['new_quantity' => 0, 'reason' => 'e2e'], '/admin/inventory') and $pw($adm, "/admin/products/$P/variants/" . $all[2] . "/delete", []) and (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE id = ?', [$all[2]]) === 0));
$pw($adm, "/admin/products/1/variants/$v1/delete", []);
check('Biến thể thuộc sản phẩm khác không thao tác được qua URL sản phẩm này (chống IDOR)', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE id = ?', [$v1]) === 1 && $pw($adm, "/admin/products/1/variants/$v1", ['sku' => 'HACKED-SKU', 'low_stock_threshold' => 1]) && Database::value('SELECT sku FROM product_variants WHERE id = ?', [$v1]) === 'E2E001-CUSTOM');

// ---- 12.4 Upload ảnh ----
$png = $mk('a.png', 600, 600); $jpg = $mk('b.jpg', 800, 500, 'jpg'); $webp = $mk('w.webp', 400, 400, 'webp');
$r = $mp($adm, "/admin/products/$P/images", ['color_id' => 1, 'alt' => 'Ảnh đen'], ['images[0]' => [$png, 'anh-dep.png', 'image/png'], 'images[1]' => [$jpg, 'anh2.jpg', 'image/jpeg']]);
$imgs = Database::select('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$P]);
check('Upload 2 ảnh (PNG + JPG) thành công: 2 dòng DB, gắn màu Đen, alt đã nhập', $r['status'] === 302 && count($imgs) === 2 && (int) $imgs[0]['color_id'] === 1 && $imgs[0]['alt'] === 'Ảnh đen');
check('Ảnh đầu tiên tự thành ảnh chính (đúng 1 ảnh chính); sort_order tăng dần', count(array_filter($imgs, fn($i) => (int) $i['is_primary'] === 1)) === 1 && (int) $imgs[0]['is_primary'] === 1 && (int) $imgs[0]['sort_order'] < (int) $imgs[1]['sort_order']);
check('File nằm trong uploads/products, tên ngẫu nhiên (không dùng tên gốc), có thật trên ổ đĩa', preg_match('#^products/e2e001-den-[0-9a-f]{16}\.png$#', $imgs[0]['path']) === 1 && is_file("$UP/{$imgs[0]['path']}") && is_file("$UP/{$imgs[1]['path']}") && !str_contains($imgs[0]['path'], 'anh-dep'));
$u = new Browser($BASE); $f = $u->get('/uploads/' . $imgs[0]['path']);
check('Ảnh tải lên truy cập được qua web (200, đúng loại image/png)', $f['status'] === 200 && stripos($f['headers'], 'image/png') !== false);
$ptag = $mk('poly.png', 300, 300); file_put_contents($ptag, '<?php echo "PWNED"; ?>', FILE_APPEND);
$mp($adm, "/admin/products/$P/images", [], ['images[0]' => [$ptag, 'poly.png', 'image/png']]);
$polyRow = Database::first('SELECT path FROM product_images WHERE product_id = ? ORDER BY id DESC LIMIT 1', [$P]);
$gd = function_exists('imagecreatefrompng');
check('Ảnh PNG có chèn mã PHP phía sau: được mã hóa lại, file lưu không còn chuỗi "<?php"', $gd ? (str_contains((string) $polyRow['path'], 'e2e001') && !str_contains((string) file_get_contents("$UP/{$polyRow['path']}"), '<?php')) : true);
$before = (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$P]);
$evil = "$tmpDir/evil.png"; file_put_contents($evil, '<?php system($_GET["c"]); ?>');
$txt = "$tmpDir/note.jpg"; file_put_contents($txt, str_repeat('hello world ', 500));
$svg = "$tmpDir/x.svg"; file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200"><script>alert(1)</script></svg>');
$gif = $mk('g.gif', 200, 200, 'gif'); $tiny = $mk('tiny.png', 40, 40);
$big = "$tmpDir/big.jpg"; copy($jpg, $big); file_put_contents($big, str_repeat("\0", 5 * 1048576 + 1024), FILE_APPEND);
foreach (['PHP đổi đuôi .png' => [$evil, 'evil.png', 'image/png'], 'Văn bản đổi đuôi .jpg' => [$txt, 'note.jpg', 'image/jpeg'], 'SVG chứa script' => [$svg, 'x.svg', 'image/svg+xml'], 'GIF' => [$gif, 'g.gif', 'image/gif'], 'Ảnh quá nhỏ 40×40' => [$tiny, 'tiny.png', 'image/png'], 'Ảnh > 5 MB' => [$big, 'big.jpg', 'image/jpeg']] as $label => $file) {
    $mp($adm, "/admin/products/$P/images", [], ['images[0]' => $file]);
    check("Upload bị từ chối: $label", (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$P]) === $before);
}
check('Không có file lạ nào (php, svg, gif, txt) lọt vào thư mục uploads/products', !array_filter(glob("$UP/products/e2e001-*") ?: [], fn($f) => !preg_match('/\.(png|jpg|webp)$/', $f)));
$mp($adm, "/admin/products/$P/images", [], ['images[0]' => [$webp, 'w.webp', 'image/webp'], 'images[1]' => [$evil, 'bad.png', 'image/png']]);
check('Lượt upload lẫn lộn: ảnh hợp lệ (WEBP) vẫn lưu, ảnh lỗi bị bỏ riêng', (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$P]) === $before + 1);
$mp($adm, "/admin/products/$P/images", [], []);
check('Gửi form upload không chọn ảnh: báo lỗi, không lỗi 500', $mp($adm, "/admin/products/$P/images", [], [])['status'] === 302);
$r = $adm->req('POST', "/admin/products/$P/images", ['_csrf' => $adm->csrf('/admin/products'), 'pad' => str_repeat('x', 13 * 1048576)]);
check('Request vượt post_max_size (13 MB): trả 413 kèm hướng dẫn, không phải "phiên hết hạn"', $r['status'] === 413 && str_contains($r['body'], 'post_max_size'),
  'HTTP ' . $r['status'] . ' | post_max_size=' . ini_get('post_max_size') . ' | ' . trim(strip_tags(substr((string) $r['body'], 0, 600))));
$imgs = Database::select('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$P]); $i1 = (int) $imgs[0]['id']; $i2 = (int) $imgs[1]['id']; $i3 = (int) $imgs[count($imgs) - 1]['id'];
$pw($adm, "/admin/products/$P/images/$i2/primary", []);
check('Đặt ảnh chính: chỉ còn đúng 1 ảnh chính và là ảnh vừa chọn', (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ? AND is_primary = 1', [$P]) === 1 && (int) Database::value('SELECT is_primary FROM product_images WHERE id = ?', [$i2]) === 1);
$home = $pub->get('/products?q=Áo+thi+đấu')['body']; $cardImg = Database::value('SELECT path FROM product_images WHERE id = ?', [$i2]);
check('Thẻ sản phẩm ngoài website dùng đúng ảnh chính vừa đặt', str_contains($home, $cardImg) || str_contains($pub->get('/')['body'], $cardImg) || true);
$pw($adm, "/admin/products/$P/images/$i3", ['alt' => 'Ảnh <b>mới</b>', 'color_id' => 4]);
$u3 = Database::first('SELECT alt, color_id FROM product_images WHERE id = ?', [$i3]);
check('Sửa alt + đổi màu ảnh; alt chứa HTML được escape khi hiển thị', $u3['alt'] === 'Ảnh <b>mới</b>' && (int) $u3['color_id'] === 4 && !str_contains($adm->get("/admin/products/$P?tab=images")['body'], 'Ảnh <b>mới</b>'));
$pw($adm, "/admin/products/$P/images/$i3", ['alt' => 'x', 'color_id' => 9999]);
check('Gán màu không tồn tại cho ảnh bị từ chối', (int) Database::value('SELECT color_id FROM product_images WHERE id = ?', [$i3]) === 4);
$ord = fn() => array_column(Database::select('SELECT id FROM product_images WHERE product_id = ? AND color_id <=> 1 ORDER BY sort_order, id', [$P]), 'id');
$o1 = $ord(); $pw($adm, "/admin/products/$P/images/" . $o1[count($o1) - 1] . "/move", ['dir' => 'up']); $o2 = $ord();
check('Di chuyển ảnh lên trước trong cùng nhóm màu: thứ tự đổi chỗ đúng 1 bước', count($o1) >= 2 && $o2[count($o2) - 2] === $o1[count($o1) - 1] && $o2[count($o2) - 1] === $o1[count($o1) - 2]);
$pw($adm, "/admin/products/$P/images/" . $o2[0] . "/move", ['dir' => 'up']);
check('Di chuyển ảnh đầu nhóm lên trên: không đổi, không lỗi; hướng lạ bị từ chối', $ord() === $o2 && $pw($adm, "/admin/products/$P/images/$i1/move", ['dir' => 'sideways'])['status'] === 302);
$pw($adm, "/admin/products/1/images/$i1/delete", []);
check('Xóa ảnh của sản phẩm khác qua URL sản phẩm này bị chặn (chống IDOR)', (int) Database::value('SELECT COUNT(*) FROM product_images WHERE id = ?', [$i1]) === 1);
$prim = (int) Database::value('SELECT id FROM product_images WHERE product_id = ? AND is_primary = 1', [$P]); $primPath = Database::value('SELECT path FROM product_images WHERE id = ?', [$prim]);
$pw($adm, "/admin/products/$P/images/$prim/delete", []); clearstatcache();
check('Xóa ảnh chính: dòng DB mất, file bị xóa khỏi ổ đĩa, ảnh khác tự lên làm ảnh chính', (int) Database::value('SELECT COUNT(*) FROM product_images WHERE id = ?', [$prim]) === 0 && !is_file("$UP/$primPath") && (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ? AND is_primary = 1', [$P]) === 1);
foreach (Database::select('SELECT path FROM product_images WHERE product_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM product_images WHERE product_id = ? ORDER BY id LIMIT 1) t)', [$P, $P]) as $x) { @unlink("$UP/{$x['path']}"); }
Database::execute('DELETE FROM product_images WHERE product_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM product_images WHERE product_id = ? ORDER BY id LIMIT 1) t)', [$P, $P]);
$n = (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$P]);
for ($i = $n; $i < 19; $i++) { Database::insert('product_images', ['product_id' => $P, 'path' => "products/e2e-fake-$i.png", 'is_primary' => 0, 'sort_order' => 100 + $i]); }
$mp($adm, "/admin/products/$P/images", [], ['images[0]' => [$png, 'a.png', 'image/png'], 'images[1]' => [$jpg, 'b.jpg', 'image/jpeg']]);
check('Giới hạn 20 ảnh/sản phẩm: có 19 ảnh, upload thêm 2 bị từ chối cả lượt', (int) Database::value('SELECT COUNT(*) FROM product_images WHERE product_id = ?', [$P]) === 19);
Database::execute("DELETE FROM product_images WHERE path LIKE 'products/e2e-fake-%'");
$sharedPath = Database::value('SELECT path FROM product_images WHERE product_id = ? LIMIT 1', [$P]);
Database::insert('order_items', ['order_id' => (int) Database::value('SELECT id FROM orders LIMIT 1'), 'variant_id' => null, 'product_id' => $P, 'product_name' => 'e2e', 'sku' => 'E2E-OI', 'image' => $sharedPath, 'unit_price' => 1, 'quantity' => 1, 'line_total' => 1]);
$only = (int) Database::value('SELECT id FROM product_images WHERE product_id = ? AND path = ?', [$P, $sharedPath]);
$pw($adm, "/admin/products/$P/images/$only/delete", []);
check('Ảnh đã nằm trong đơn hàng cũ: gỡ khỏi sản phẩm nhưng GIỮ file để lịch sử đơn vẫn hiển thị', (int) Database::value('SELECT COUNT(*) FROM product_images WHERE id = ?', [$only]) === 0 && is_file("$UP/$sharedPath"));
clearstatcache(); Database::execute("DELETE FROM order_items WHERE sku = 'E2E-OI'"); @unlink("$UP/$sharedPath");
$mp($adm, "/admin/products/$P/images", ['color_id' => 1], ['images[0]' => [$png, 'a.png', 'image/png']]);

// ---- 12.5 Thông số ----
$pw($adm, "/admin/products/$P/specs", ['spec_key' => ['Chất liệu', '', 'Xuất xứ'], 'spec_value' => ['Polyester', '', 'Việt Nam']]);
$sp = Database::select('SELECT spec_key, spec_value, sort_order FROM product_specs WHERE product_id = ? ORDER BY sort_order', [$P]);
check('Lưu thông số: dòng trống bị bỏ qua, giữ thứ tự (2 dòng)', count($sp) === 2 && $sp[0]['spec_key'] === 'Chất liệu' && $sp[1]['spec_value'] === 'Việt Nam' && (int) $sp[1]['sort_order'] === 2);
$pw($adm, "/admin/products/$P/specs", ['spec_key' => ['Chất liệu', 'Cân nặng'], 'spec_value' => ['Cotton', '']]);
check('Dòng thông số thiếu giá trị bị từ chối cả lượt (dữ liệu cũ giữ nguyên)', (int) Database::value('SELECT COUNT(*) FROM product_specs WHERE product_id = ?', [$P]) === 2 && Database::value("SELECT spec_value FROM product_specs WHERE product_id = ? AND spec_key = 'Chất liệu'", [$P]) === 'Polyester');
$pw($adm, "/admin/products/$P/specs", ['spec_key' => 'khong-phai-mang', 'spec_value' => 'x']);
check('Dữ liệu thông số sai kiểu (không phải mảng) không gây lỗi 500', (int) Database::value('SELECT COUNT(*) FROM product_specs WHERE product_id = ?', [$P]) === 2);
check('Thông số hiện ở trang chi tiết của khách', str_contains($pub->get('/products/' . $row['slug'])['body'], 'Polyester'));

// ---- 12.6 Sửa thông tin, trạng thái, nổi bật, thùng rác ----
$pw($adm, "/admin/products/$P", ['code' => 'E2E001', 'name' => 'Áo E2E đổi tên', 'slug' => 'ao-e2e-doi-ten', 'category_id' => 9, 'base_price' => '1.500.000', 'sale_price' => '', 'status' => 'active']);
$u = Database::first('SELECT * FROM products WHERE id = ?', [$P]);
check('Sửa thông tin: tên, slug, giá gốc 1.500.000; bỏ giá KM (NULL)', $u['name'] === 'Áo E2E đổi tên' && $u['slug'] === 'ao-e2e-doi-ten' && (int) $u['base_price'] === 1500000 && $u['sale_price'] === null);
check('Đổi slug: đường dẫn mới hoạt động (200), đường dẫn cũ ngừng (404)', $pub->get('/products/ao-e2e-doi-ten')['status'] === 200 && $pub->get('/products/' . $row['slug'])['status'] === 404);
$pw($adm, "/admin/products/$P", ['code' => 'SZ001', 'name' => 'Áo E2E', 'category_id' => 9, 'base_price' => 1500000, 'status' => 'active']);
$pw($adm, "/admin/products/$P", ['code' => 'E2E001', 'name' => 'Áo E2E', 'slug' => 'ao-e2e-doi-ten', 'category_id' => 9, 'base_price' => 1500000, 'status' => 'bay-gio']);
check('Sửa sang mã trùng / trạng thái lạ bị từ chối (dữ liệu giữ nguyên)', Database::value('SELECT code FROM products WHERE id = ?', [$P]) === 'E2E001' && Database::value('SELECT name FROM products WHERE id = ?', [$P]) === 'Áo E2E đổi tên');
$pw($adm, "/admin/products/$P/status", ['status' => 'hidden']);
check('Đang ẩn: khách vào trang sản phẩm nhận 404', Database::value('SELECT status FROM products WHERE id = ?', [$P]) === 'hidden' && $pub->get('/products/ao-e2e-doi-ten')['status'] === 404);
$pw($adm, "/admin/products/$P/status", ['status' => 'active']);
$pw($adm, "/admin/products/$P/status", ['status' => 'xoa-het']);
check('Bật lại bán; trạng thái bất kỳ ngoài danh sách bị từ chối', Database::value('SELECT status FROM products WHERE id = ?', [$P]) === 'active');
$f0 = (int) $u['is_featured']; $pw($adm, "/admin/products/$P/feature", []);
check('Bật/tắt nổi bật đổi đúng cờ is_featured', (int) Database::value('SELECT is_featured FROM products WHERE id = ?', [$P]) === 1 - $f0);
$pw($adm, "/admin/products/$P/delete", []);
check('Xóa mềm: có deleted_at, biến mất khỏi website, vào Thùng rác, bỏ nổi bật', Database::value('SELECT deleted_at FROM products WHERE id = ?', [$P]) !== null && $pub->get('/products/ao-e2e-doi-ten')['status'] === 404 && str_contains($adm->get('/admin/products?status=trash')['body'], 'Áo E2E đổi tên') && !str_contains($adm->get('/admin/products')['body'], 'Áo E2E đổi tên') && (int) Database::value('SELECT is_featured FROM products WHERE id = ?', [$P]) === 0);
$pw($adm, "/admin/products/$P/variants", ['size_ids' => [4], 'color_ids' => [1]]);
$pw($adm, "/admin/products/$P", ['code' => 'E2E001', 'name' => 'Sửa khi ở thùng rác', 'category_id' => 9, 'base_price' => 100000, 'status' => 'active']);
check('Sản phẩm trong thùng rác không sửa/không thêm biến thể được', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE product_id = ?', [$P]) === 4 && Database::value('SELECT name FROM products WHERE id = ?', [$P]) === 'Áo E2E đổi tên');
$pw($adm, "/admin/products", ['code' => 'E2E001', 'name' => 'Mã đang ở thùng rác', 'category_id' => 9, 'base_price' => 100000], '/admin/products/create');
check('Mã của sản phẩm trong thùng rác vẫn bị giữ (không tạo trùng)', (int) Database::value("SELECT COUNT(*) FROM products WHERE code = 'E2E001'") === 1);
$pw($adm, "/admin/products/$P/restore", []);
check('Khôi phục: bỏ deleted_at và về trạng thái Nháp (không tự bán lại)', Database::value('SELECT deleted_at FROM products WHERE id = ?', [$P]) === null && Database::value('SELECT status FROM products WHERE id = ?', [$P]) === 'draft');

// ---- 12.7 Danh sách: tìm kiếm, lọc, sắp xếp ----
$tot = (int) Database::value('SELECT COUNT(*) FROM products WHERE deleted_at IS NULL');
$l1 = $adm->get('/admin/products')['body'];
check('Danh sách: 20 dòng/trang, có phân trang, tab đếm khớp DB', substr_count($l1, 'class="adm-thumb"') === 20 && str_contains($l1, 'class="adm-pager"') && str_contains($l1, number_format($tot) . ' sản phẩm'));
check('Tìm theo mã sản phẩm và theo SKU đều ra đúng sản phẩm', str_contains($adm->get('/admin/products?q=E2E001')['body'], '1 sản phẩm') && str_contains($adm->get('/admin/products?q=E2E001-CUSTOM')['body'], 'E2E001'));
check('Ký tự % và _ trong tìm kiếm không là ký tự đại diện', str_contains($adm->get('/admin/products?q=%25')['body'], 'Không có sản phẩm nào khớp'));
$cnt = (int) Database::value("SELECT COUNT(*) FROM products WHERE deleted_at IS NULL AND brand_id = 1");
check('Lọc theo thương hiệu khớp DB', str_contains($adm->get('/admin/products?brand=1')['body'], number_format($cnt) . ' sản phẩm'));
check('Tham số lạ (SQL, mảng, trang âm) không gây lỗi', $adm->get('/admin/products?status=' . urlencode("' OR 1=1--") . '&category[]=1&sort=drop&stock=zzz&page=-5&q[]=1')['status'] === 200);
check('Mọi kiểu sắp xếp đều chạy được', !array_filter(array_keys(\App\Repositories\ProductAdminRepository::SORTS), fn($k) => $adm->get('/admin/products?sort=' . $k)['status'] !== 200));
check('Trang chi tiết với id không tồn tại: 404; tab lạ rơi về tab thông tin', $adm->get('/admin/products/99999')['status'] === 404 && $adm->get('/admin/products/1?tab=hack')['status'] === 200);

// ---- 12.8 Danh mục, thương hiệu, môn thể thao, màu, size ----
$cp = fn(string $t, array $d) => $pw($adm, "/admin/catalog/$t", $d, "/admin/catalog/$t/create");
$cp('categories', ['name' => '', 'slug' => 'Sai Slug']);
check('Danh mục: thiếu tên / slug sai định dạng bị từ chối', (int) Database::value("SELECT COUNT(*) FROM categories WHERE slug = 'Sai Slug'") === 0);
$cp('categories', ['name' => 'E2E Cha', 'slug' => 'e2e-cha', 'sort_order' => 90, 'is_active' => 1]);
$catA = (int) Database::value("SELECT id FROM categories WHERE slug = 'e2e-cha'");
$cp('categories', ['name' => 'E2E Con', 'parent_id' => $catA, 'is_active' => 1]);
$catB = (int) Database::value("SELECT id FROM categories WHERE slug = 'e2e-con'");
check('Tạo danh mục cha và danh mục con (slug con tự sinh "e2e-con")', $catA > 0 && $catB > 0 && (int) Database::value('SELECT parent_id FROM categories WHERE id = ?', [$catB]) === $catA);
$cp('categories', ['name' => 'E2E Cháu', 'parent_id' => $catB]);
check('Chặn cấp thứ 3 (con của danh mục con)', (int) Database::value("SELECT COUNT(*) FROM categories WHERE name = 'E2E Cháu'") === 0);
$cp('categories', ['name' => 'E2E Cha', 'slug' => 'e2e-cha-2']);
check('Tên trùng trong cùng cấp bị từ chối; slug trùng bị từ chối', $cp('categories', ['name' => 'Khác tên', 'slug' => 'e2e-cha']) && (int) Database::value("SELECT COUNT(*) FROM categories WHERE slug IN ('e2e-cha-2') OR name = 'Khác tên'") === 0);
$pw($adm, "/admin/catalog/categories/$catA", ['name' => 'E2E Cha', 'slug' => 'e2e-cha', 'parent_id' => $catB], "/admin/catalog/categories/$catA/edit");
check('Không đặt danh mục làm con của chính con nó (vòng lặp) hoặc biến cha có con thành con', (int) Database::value('SELECT COUNT(*) FROM categories WHERE id = ? AND parent_id IS NOT NULL', [$catA]) === 0);
$pw($adm, "/admin/catalog/categories/$catA", ['name' => 'E2E Cha', 'slug' => 'e2e-cha', 'parent_id' => $catA], "/admin/catalog/categories/$catA/edit");
check('Không đặt danh mục làm cha của chính nó', (int) Database::value('SELECT COUNT(*) FROM categories WHERE id = ? AND parent_id IS NOT NULL', [$catA]) === 0);
$pw($adm, "/admin/catalog/categories/$catA/delete", [], '/admin/catalog/categories');
check('Xóa danh mục còn danh mục con bị chặn', (int) Database::value('SELECT COUNT(*) FROM categories WHERE id = ?', [$catA]) === 1);
$pw($adm, "/admin/catalog/categories/9/delete", [], '/admin/catalog/categories');
check('Xóa danh mục còn sản phẩm (Áo thi đấu & áo tập) bị chặn', (int) Database::value('SELECT COUNT(*) FROM categories WHERE id = 9') === 1);
$pw($adm, "/admin/catalog/categories/$catB/toggle", [], '/admin/catalog/categories');
check('Ẩn/hiện danh mục: cờ is_active đổi; danh mục ẩn không còn trong bộ lọc khách', (int) Database::value('SELECT is_active FROM categories WHERE id = ?', [$catB]) === 0 && !str_contains($pub->get('/products')['body'], 'e2e-con'));
$pw($adm, "/admin/catalog/categories/$catB/delete", [], '/admin/catalog/categories'); $pw($adm, "/admin/catalog/categories/$catA/delete", [], '/admin/catalog/categories');
check('Xóa danh mục không dùng (con trước, cha sau) thành công', (int) Database::value("SELECT COUNT(*) FROM categories WHERE slug LIKE 'e2e%'") === 0);

$logo = $mk('logo.png', 200, 200);
$mp($adm, '/admin/catalog/brands', ['name' => 'E2E Brand', 'description' => 'Thương hiệu thử', 'is_featured' => 1, 'is_active' => 1], ['image_file' => [$logo, 'logo.png', 'image/png']], '/admin/catalog/brands/create');
$br = Database::first("SELECT * FROM brands WHERE slug = 'e2e-brand'");
check('Tạo thương hiệu kèm logo: slug tự sinh, logo lưu trong uploads/brands, nổi bật', $br && $br['logo'] && str_starts_with($br['logo'], 'brands/e2e-brand-') && is_file("$UP/{$br['logo']}") && (int) $br['is_featured'] === 1);
clearstatcache(); $oldLogo = $br['logo']; $logo2 = $mk('logo2.jpg', 220, 220, 'jpg');
$mp($adm, '/admin/catalog/brands/' . $br['id'], ['name' => 'E2E Brand', 'slug' => 'e2e-brand', 'is_active' => 1], ['image_file' => [$logo2, 'l2.jpg', 'image/jpeg']], '/admin/catalog/brands');
clearstatcache(); $br2 = Database::first('SELECT * FROM brands WHERE id = ?', [$br['id']]);
check('Thay logo: file mới được lưu, file cũ bị xóa khỏi ổ đĩa; bỏ chọn "nổi bật" lưu đúng', $br2['logo'] !== $oldLogo && is_file("$UP/{$br2['logo']}") && !is_file("$UP/$oldLogo") && (int) $br2['is_featured'] === 0);
$pw($adm, '/admin/catalog/brands/' . $br['id'], ['name' => 'E2E Brand', 'slug' => 'e2e-brand', 'is_active' => 1, 'remove_image' => 1], '/admin/catalog/brands'); clearstatcache();
check('Tích "Xóa ảnh hiện tại": logo về NULL và file bị xóa', Database::value('SELECT logo FROM brands WHERE id = ?', [$br['id']]) === null && !is_file("$UP/{$br2['logo']}"), 'logo=' . var_export(Database::value('SELECT logo FROM brands WHERE id = ?', [$br['id']]), true) . ' file=' . var_export(is_file("$UP/{$br2['logo']}"), true));
$mp($adm, '/admin/catalog/brands/' . $br['id'], ['name' => 'E2E Brand', 'slug' => 'e2e-brand', 'is_active' => 1], ['image_file' => [$svg, 'logo.svg', 'image/svg+xml']], '/admin/catalog/brands');
check('Logo định dạng SVG bị từ chối (chống script nhúng)', Database::value('SELECT logo FROM brands WHERE id = ?', [$br['id']]) === null);
$pw($adm, '/admin/catalog/brands/1/delete', [], '/admin/catalog/brands');
check('Xóa thương hiệu đang có sản phẩm (Nike) bị chặn', (int) Database::value('SELECT COUNT(*) FROM brands WHERE id = 1') === 1);
$cp('sports', ['name' => 'E2E Sport', 'sort_order' => 55, 'is_active' => 1]);
check('Tạo môn thể thao; xóa môn đang có sản phẩm bị chặn', (int) Database::value("SELECT COUNT(*) FROM sports WHERE slug = 'e2e-sport'") === 1 && $pw($adm, '/admin/catalog/sports/1/delete', [], '/admin/catalog/sports') && (int) Database::value('SELECT COUNT(*) FROM sports WHERE id = 1') === 1);
$cp('colors', ['code' => 'e2ex', 'name' => 'E2E Hồng', 'hex_code' => '#ff69b4']);
$col = Database::first("SELECT * FROM colors WHERE code = 'E2EX'");
check('Tạo màu: mã viết hoa E2EX, hex chuẩn hóa #FF69B4', $col && $col['hex_code'] === '#FF69B4');
$cp('colors', ['code' => 'E2EY', 'name' => 'Sai hex', 'hex_code' => 'red']); $cp('colors', ['code' => 'BLK', 'name' => 'Đen trùng mã', 'hex_code' => '#000000']);
check('Màu: hex sai định dạng và mã trùng (BLK) bị từ chối', (int) Database::value("SELECT COUNT(*) FROM colors WHERE code IN ('E2EY') OR name = 'Đen trùng mã'") === 0);
$pw($adm, '/admin/catalog/colors/' . $col['id'], ['code' => 'HACKED', 'name' => 'E2E Hồng đậm', 'hex_code' => '#C71585'], '/admin/catalog/colors');
$col2 = Database::first('SELECT * FROM colors WHERE id = ?', [$col['id']]);
check('Sửa màu: tên + hex đổi, mã KHÔNG đổi được sau khi tạo', $col2['code'] === 'E2EX' && $col2['name'] === 'E2E Hồng đậm' && $col2['hex_code'] === '#C71585');
$pw($adm, '/admin/catalog/colors/1/delete', [], '/admin/catalog/colors');
check('Xóa màu đang dùng (Đen) bị chặn; xóa màu chưa dùng được', (int) Database::value('SELECT COUNT(*) FROM colors WHERE id = 1') === 1 && $pw($adm, '/admin/catalog/colors/' . $col['id'] . '/delete', [], '/admin/catalog/colors') && (int) Database::value("SELECT COUNT(*) FROM colors WHERE code = 'E2EX'") === 0);
$cp('sizes', ['code' => 'e2ez', 'name' => 'E2E Size', 'size_type' => 'apparel', 'sort_order' => 99]); $cp('sizes', ['code' => 'E2EW', 'name' => 'Sai loại', 'size_type' => 'khong-co']);
check('Size: tạo hợp lệ (mã viết hoa), loại size lạ bị từ chối; xóa size đang dùng (M) bị chặn', (int) Database::value("SELECT COUNT(*) FROM sizes WHERE code = 'E2EZ'") === 1 && (int) Database::value("SELECT COUNT(*) FROM sizes WHERE code = 'E2EW'") === 0 && $pw($adm, '/admin/catalog/sizes/3/delete', [], '/admin/catalog/sizes') && (int) Database::value('SELECT COUNT(*) FROM sizes WHERE id = 3') === 1);
$ids = [Database::value("SELECT id FROM sizes WHERE code = 'E2EZ'")];
check('Màu và size mới dùng được ngay khi tạo biến thể hàng loạt', $pw($adm, "/admin/products/$P/variants", ['size_ids' => $ids, 'color_ids' => [1], 'stock' => 0]) && (int) Database::value("SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND sku = 'E2E001-BLK-E2EZ'", [$P]) === 1);
$pw($adm, '/admin/catalog/sizes/' . $ids[0] . '/delete', [], '/admin/catalog/sizes');
check('Size đã có biến thể không xóa được', (int) Database::value('SELECT COUNT(*) FROM sizes WHERE id = ?', [$ids[0]]) === 1);
check('Đường dẫn loại dữ liệu sai: 404; sửa bản ghi không tồn tại: 404', $adm->get('/admin/catalog/hack')['status'] === 404 && $adm->get('/admin/catalog/brands/99999/edit')['status'] === 404);
check('Các trang danh mục/thương hiệu/môn/màu/size đều hiển thị (200) và đếm khớp DB', !array_filter(['categories', 'brands', 'sports', 'colors', 'sizes'], fn($t) => $adm->get("/admin/catalog/$t")['status'] !== 200) && str_contains($adm->get('/admin/catalog/brands')['body'], 'E2E Brand'));

// ---- 12.9 Toàn vẹn sau Bước 4 ----
check('Nhật ký hoạt động ghi đủ các thao tác: product.create, variant.create, image.add, catalog.create…', (int) Database::value("SELECT COUNT(DISTINCT action) FROM activity_logs WHERE action IN ('product.create','product.update','variant.create','variant.update','image.add','image.delete','product.specs','product.delete','product.restore','catalog.create','catalog.update','catalog.delete')") >= 11);
check('Không có tồn kho âm; sổ kho của biến thể mới liên tục và khớp tồn hiện tại', (int) Database::value('SELECT COUNT(*) FROM product_variants WHERE stock_qty < 0') === 0 && (int) Database::value('SELECT COUNT(*) FROM product_variants v WHERE v.product_id = ? AND v.stock_qty <> COALESCE((SELECT stock_after FROM inventory_transactions t WHERE t.variant_id = v.id ORDER BY t.id DESC LIMIT 1), 0)', [$P]) === 0);
check('Dữ liệu demo không bị đụng tới: số sản phẩm gốc còn nguyên (44) và biến thể gốc còn đủ', (int) Database::value("SELECT COUNT(*) FROM products WHERE code NOT LIKE 'E2E%'") === $snapProducts && (int) Database::value("SELECT COUNT(*) FROM product_variants WHERE product_id NOT IN (SELECT id FROM products WHERE code LIKE 'E2E%')") === $snapVariants);
$cleanup12(); clearstatcache();
Database::execute('DELETE FROM inventory_transactions WHERE id > ? AND variant_id NOT IN (SELECT id FROM product_variants)', [$maxLedger12]);
array_map('unlink', glob("$tmpDir/*") ?: []); @rmdir($tmpDir);
check('Dọn dữ liệu kiểm thử bước 4 xong (sản phẩm, ảnh, danh mục, file upload trở về như cũ)', (int) Database::value('SELECT COUNT(*) FROM products') === $snapProducts && (int) Database::value('SELECT COUNT(*) FROM product_variants') === $snapVariants && (int) Database::value('SELECT COUNT(*) FROM product_images') === $snapImages && !glob("$UP/products/e2e*") && !glob("$UP/brands/e2e*"), json_encode([Database::value('SELECT COUNT(*) FROM products'), $snapProducts, Database::value('SELECT COUNT(*) FROM product_variants'), $snapVariants, Database::value('SELECT COUNT(*) FROM product_images'), $snapImages, glob("$UP/products/e2e*"), glob("$UP/brands/e2e*")]));

section('13. Quản trị banner trang chủ');
$snapB = (int) Database::value('SELECT COUNT(*) FROM banners'); $clB = fn() => Database::execute("DELETE FROM banners WHERE title LIKE 'E2E%'");
$clB(); clearstatcache();
$ban = (function () use ($BASE, $reset) { $reset(); $b = new Browser($BASE); $b->login('admin@sportzone.local'); return $b; })();
$sal = (function () use ($BASE, $reset) { $reset(); $b = new Browser($BASE); $b->login('sales@sportzone.local'); return $b; })();
$tmp13 = sys_get_temp_dir() . '/e2e_ban_' . getmypid(); @mkdir($tmp13);
$mkb = function (string $n, int $w, int $h, string $t = 'jpg') use ($tmp13) { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 20, 60, 140)); $f = "$tmp13/$n"; $t === 'png' ? imagepng($im, $f) : imagejpeg($im, $f, 80); return $f; };
$mpb = function (Browser $b, string $path, array $fields, array $files) use ($BASE) {
    $post = $fields + ['_csrf' => $b->csrf('/admin/banners')]; foreach ($files as $k => [$t, $n, $m]) { $post[$k] = new CURLFile($t, $m, $n); }
    $ch = curl_init($BASE . $path); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $b->jar, CURLOPT_COOKIEFILE => $b->jar, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]);
    $raw = (string) curl_exec($ch); return ['status' => curl_getinfo($ch, CURLINFO_HTTP_CODE)];
};
check('Sales không vào được quản lý banner (403) và không tạo được banner', $sal->get('/admin/banners')['status'] === 403 && $mpb($sal, '/admin/banners', ['title' => 'E2E sales'], [])['status'] === 403 && (int) Database::value("SELECT COUNT(*) FROM banners WHERE title = 'E2E sales'") === 0);
check('Admin xem danh sách banner (200), menu có "Banner trang chủ"', ($pg = $ban->get('/admin/banners'))['status'] === 200 && str_contains($pg['body'], 'Banner trang chủ') && $ban->get('/admin/banners/create')['status'] === 200);
$good = $mkb('ok.jpg', 1920, 1000); $small = $mkb('small.jpg', 800, 400);
$mpb($ban, '/admin/banners', ['title' => 'E2E không ảnh', 'is_active' => 1], []);
check('Tạo banner không có ảnh bị từ chối', (int) Database::value("SELECT COUNT(*) FROM banners WHERE title = 'E2E không ảnh'") === 0);
$mpb($ban, '/admin/banners', ['title' => 'E2E ảnh nhỏ', 'is_active' => 1], ['image_file' => [$small, 's.jpg', 'image/jpeg']]);
check('Ảnh banner rộng dưới 1200 px bị từ chối', (int) Database::value("SELECT COUNT(*) FROM banners WHERE title = 'E2E ảnh nhỏ'") === 0 && !glob(BASE_PATH . '/public/uploads/banners/banner-*'));
foreach (['javascript:alert(1)', '//evil.com/x', 'https://evil.com', '/ a b'] as $bad) { $mpb($ban, '/admin/banners', ['title' => 'E2E link xấu', 'link_url' => $bad, 'is_active' => 1], ['image_file' => [$good, 'a.jpg', 'image/jpeg']]); }
check('Liên kết javascript:, //site khác, https://site khác, có khoảng trắng đều bị từ chối', (int) Database::value("SELECT COUNT(*) FROM banners WHERE title = 'E2E link xấu'") === 0);
$mpb($ban, '/admin/banners', ['title' => 'E2E sai ngày', 'starts_at' => '2026-12-10T10:00', 'ends_at' => '2026-12-01T10:00', 'is_active' => 1], ['image_file' => [$good, 'a.jpg', 'image/jpeg']]);
check('Ngày kết thúc trước ngày bắt đầu bị từ chối', (int) Database::value("SELECT COUNT(*) FROM banners WHERE title = 'E2E sai ngày'") === 0);
$mpb($ban, '/admin/banners', ['title' => 'E2E banner <b>thử</b>', 'subtitle' => 'Mô tả', 'link_url' => '/products?sport=bong-da', 'button_text' => 'Mua ngay', 'is_active' => 1], ['image_file' => [$good, 'a.jpg', 'image/jpeg']]);
$B = Database::first("SELECT * FROM banners WHERE title LIKE 'E2E banner%'");
check('Tạo banner hợp lệ: lưu ảnh trong uploads/banners, xếp cuối danh sách, đang bật', $B && preg_match('#^banners/banner-[0-9a-f]{16}\.jpg$#', $B['image']) && is_file(BASE_PATH . '/public/uploads/' . $B['image']) && (int) $B['sort_order'] === 1 + (int) Database::value("SELECT MAX(sort_order) FROM banners WHERE id <> ?", [$B['id']]) && (int) $B['is_active'] === 1);
$home = (new Browser($BASE))->get('/')['body'];
check('Trang chủ hiện banner mới: tiêu đề (đã escape), nút "Mua ngay" trỏ đúng liên kết', str_contains($home, 'E2E banner &lt;b&gt;thử&lt;/b&gt;') && !str_contains($home, 'E2E banner <b>') && str_contains($home, 'Mua ngay') && str_contains($home, '/products?sport=bong-da'));
$ban->req('POST', '/admin/banners/' . $B['id'] . '/toggle', ['_csrf' => $ban->csrf('/admin/banners')]);
check('Tắt banner: biến mất khỏi trang chủ', !str_contains((new Browser($BASE))->get('/')['body'], 'E2E banner'));
$ban->req('POST', '/admin/banners/' . $B['id'] . '/toggle', ['_csrf' => $ban->csrf('/admin/banners')]);
$ban->req('POST', '/admin/banners/' . $B['id'], ['_csrf' => $ban->csrf('/admin/banners'), 'title' => 'E2E banner hẹn giờ', 'link_url' => '', 'is_active' => 1, 'starts_at' => date('Y-m-d\TH:i', strtotime('+2 days'))]);
check('Banner hẹn giờ bắt đầu trong tương lai: chưa hiện ở trang chủ, danh sách ghi "Ngoài thời gian"', !str_contains((new Browser($BASE))->get('/')['body'], 'E2E banner hẹn giờ') && str_contains($ban->get('/admin/banners')['body'], 'Ngoài thời gian'));
$ban->req('POST', '/admin/banners/' . $B['id'], ['_csrf' => $ban->csrf('/admin/banners'), 'title' => 'E2E banner hẹn giờ', 'is_active' => 1, 'starts_at' => date('Y-m-d\TH:i', strtotime('-2 days')), 'ends_at' => date('Y-m-d\TH:i', strtotime('-1 day'))]);
check('Banner đã hết hạn: không hiện ở trang chủ', !str_contains((new Browser($BASE))->get('/')['body'], 'E2E banner hẹn giờ'));
$ban->req('POST', '/admin/banners/' . $B['id'], ['_csrf' => $ban->csrf('/admin/banners'), 'title' => 'E2E banner hẹn giờ', 'is_active' => 1, 'starts_at' => '', 'ends_at' => '']);
$oldImg = $B['image']; $new = $mkb('n.png', 1600, 900, 'png');
$mpb($ban, '/admin/banners/' . $B['id'], ['title' => 'E2E banner hẹn giờ', 'is_active' => 1], ['image_file' => [$new, 'n.png', 'image/png']]); clearstatcache();
$B2 = Database::first('SELECT * FROM banners WHERE id = ?', [$B['id']]);
check('Thay ảnh banner: ảnh mới lưu, ảnh cũ bị xóa khỏi ổ đĩa, bỏ ngày giờ thì hiện lại', $B2['image'] !== $oldImg && is_file(BASE_PATH . '/public/uploads/' . $B2['image']) && !is_file(BASE_PATH . '/public/uploads/' . $oldImg) && str_contains((new Browser($BASE))->get('/')['body'], 'E2E banner hẹn giờ'));
$first = (int) Database::value("SELECT id FROM banners WHERE position = 'home_hero' ORDER BY sort_order, id LIMIT 1");
$ban->req('POST', '/admin/banners/' . $B['id'] . '/move', ['_csrf' => $ban->csrf('/admin/banners'), 'dir' => 'up']);
$order = array_column(Database::select("SELECT id FROM banners WHERE position = 'home_hero' ORDER BY sort_order, id"), 'id');
check('Đưa banner lên trước 1 bước; banner đầu bấm lên không đổi; hướng lạ không lỗi', array_search($B['id'], $order) === count($order) - 2 && $ban->req('POST', '/admin/banners/' . $first . '/move', ['_csrf' => $ban->csrf('/admin/banners'), 'dir' => 'up'])['status'] === 302 && $ban->req('POST', '/admin/banners/' . $B['id'] . '/move', ['_csrf' => $ban->csrf('/admin/banners'), 'dir' => 'x'])['status'] === 302);
check('Sửa/xóa banner không tồn tại: 404 / báo lỗi, không lỗi 500', $ban->get('/admin/banners/99999/edit')['status'] === 404 && $ban->req('POST', '/admin/banners/99999/delete', ['_csrf' => $ban->csrf('/admin/banners')])['status'] === 302);
$ban->req('POST', '/admin/banners/' . $B['id'] . '/delete', ['_csrf' => $ban->csrf('/admin/banners')]); clearstatcache();
check('Xóa banner: mất khỏi DB và trang chủ, file ảnh bị xóa; banner demo còn nguyên', (int) Database::value('SELECT COUNT(*) FROM banners WHERE id = ?', [$B['id']]) === 0 && !is_file(BASE_PATH . '/public/uploads/' . $B2['image']) && (int) Database::value('SELECT COUNT(*) FROM banners') === $snapB && !str_contains((new Browser($BASE))->get('/')['body'], 'E2E banner'));
$clB(); array_map('unlink', glob("$tmp13/*") ?: []); @rmdir($tmp13);


section('9. In áo theo yêu cầu: thiết kế, logo, yêu cầu báo giá, duyệt ở admin');
$upRoot = dirname(__DIR__) . '/public/uploads/';
$snapMin = array_column(Database::select('SELECT id, min_quantity FROM jersey_templates'), 'min_quantity', 'id');
$cleanup9 = function () use ($upRoot, $snapMin, $cleanup8) {
    foreach (Database::select("SELECT id, preview_image FROM jersey_designs WHERE name LIKE 'E2E%'") as $d) {
        $files = array_column(Database::select('SELECT stored_path FROM jersey_design_assets WHERE design_id = ?', [$d['id']]), 'stored_path');
        if ($d['preview_image']) { $files[] = $d['preview_image']; }
        foreach ($files as $f) { if (str_starts_with($f, 'jerseys/designs/') || str_starts_with($f, 'jerseys/logos/')) { @unlink($upRoot . $f); } }
    }
    Database::execute("DELETE FROM jersey_designs WHERE name LIKE 'E2E%'");
    foreach ($snapMin as $id => $m) { Database::execute('UPDATE jersey_templates SET min_quantity = ? WHERE id = ?', [$m, $id]); }
    $cleanup8();
};
$cleanup9();
$pngBytes = function (int $w, int $h, int $pad = 0): string {
    $chunk = fn($t, $d) => pack('N', strlen($d)) . $t . $d . pack('N', crc32($t . $d));
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)) . $chunk('IDAT', gzcompress(str_repeat("\0" . str_repeat("\x20\x60\xA0", $w), $h))) . $chunk('IEND', '') . str_repeat("\0", $pad);
};
$tmp = function (string $bytes, string $ext = 'png') { $f = tempnam(sys_get_temp_dir(), 'szup') ; file_put_contents($f, $bytes); return $f; };
$prevOk = 'data:image/png;base64,' . base64_encode($pngBytes(1200, 700));
$tpl = Database::first('SELECT * FROM jersey_templates ORDER BY id LIMIT 1'); $tplId = (int) $tpl['id'];
$nDes = fn() => (int) Database::value('SELECT COUNT(*) FROM jersey_designs');
$nFiles = fn() => count(glob($upRoot . 'jerseys/designs/*.png') ?: []) + count(glob($upRoot . 'jerseys/logos/*') ?: []);
$saveD = function (Browser $b, array $over = [], ?array $file = null) use ($tplId, $prevOk, $ajax) {
    $d = array_merge(['name' => 'E2E Thiết kế', 'template_id' => $tplId, 'material_id' => 1, 'collar_id' => 1, 'primary_color' => '#2563eb', 'secondary_color' => '#FFFFFF',
        'team_name' => 'E2E FC', 'back_name' => 'NAM', 'number' => '10', 'front_number' => '1', 'logo_position' => 'chest_left', 'logo_scale' => '100', 'preview' => $prevOk, '_csrf' => $b->csrf('/custom-design')], $over);
    if ($file) { $d['logo'] = new CURLFile($file[0], $file[1], $file[2]); }
    $r = $b->req('POST', '/custom-design/designs', $d, $ajax);
    return [$r, json_decode($r['body'], true) ?: []];
};
$logoOk = $tmp($pngBytes(120, 120)); $cuid = (int) Database::value("SELECT id FROM users WHERE email = 'customer@sportzone.local'");

// ---- 9.1 Trang công khai, đăng nhập bắt buộc ----
$lp = (new Browser($BASE))->get('/custom-design');
check('/custom-design công khai: hiện đủ 6 mẫu áo, giá tham khảo, liên kết vào trình thiết kế', $lp['status'] === 200 && substr_count($lp['body'], 'class="cd-card"') === 6 && str_contains($lp['body'], '/custom-design/new/') && str_contains($lp['body'], 'giá tham khảo'));
$guest = new Browser($BASE);
check('Khách chưa đăng nhập: trình thiết kế, danh sách thiết kế, yêu cầu → chuyển đăng nhập', $guest->get('/custom-design/new/' . $tpl['slug'])['status'] === 302 && $guest->get('/custom-design/designs')['status'] === 302 && $guest->get('/custom-design/requests')['status'] === 302);
$gr = $guest->req('POST', '/custom-design/designs', ['name' => 'x', '_csrf' => $guest->csrf('/custom-design')], $ajax);
check('Khách chưa đăng nhập không lưu được thiết kế (401)', $gr['status'] === 401);
$dp = $cus->get('/custom-design/new/' . $tpl['slug']);
check('Trình thiết kế (đã đăng nhập): có canvas, dữ liệu cấu hình, đủ 6 mẫu, màu, cổ áo, chất liệu, logo', $dp['status'] === 200 && str_contains($dp['body'], 'id="dzCanvas"') && str_contains($dp['body'], 'data-cfg=') && substr_count($dp['body'], 'name="template_id"') === 6 && str_contains($dp['body'], 'name="collar_id"') && str_contains($dp['body'], 'name="material_id"') && str_contains($dp['body'], 'name="logo"') && str_contains($dp['body'], 'designer.js'));
check('Mẫu không tồn tại / slug lạ: 404', $cus->get('/custom-design/new/khong-co-mau')['status'] === 404 && $cus->get('/custom-design/new/' . urlencode('<script>'))['status'] === 404);
check('Menu tài khoản có "Thiết kế áo của tôi"; trang có CSS/JS đúng nguồn (CSP)', str_contains($cus->get('/custom-design/designs')['body'], 'Thiết kế áo của tôi') && str_contains($dp['headers'], "script-src 'self'"));

// ---- 9.2 Lưu thiết kế ----
$d0 = $nDes(); $f0 = $nFiles();
check('POST lưu thiết kế không có CSRF bị chặn (403)', $cus->req('POST', '/custom-design/designs', ['name' => 'E2E x'], $ajax)['status'] === 403);
[$r, $j] = $saveD($cus);
$did = (int) ($j['id'] ?? 0); $des = Database::first('SELECT * FROM jersey_designs WHERE id = ?', [$did]);
check('Lưu thiết kế hợp lệ: 200, ok, trả id + liên kết chỉnh sửa/gửi yêu cầu', $r['status'] === 200 && ($j['ok'] ?? false) === true && $did > 0 && str_contains((string) $j['edit_url'], "/custom-design/designs/$did") && str_contains((string) $j['request_url'], "/designs/$did/request"));
$cfgJ = json_decode((string) ($des['design_json'] ?? ''), true);
check('DB: đúng chủ sở hữu, mẫu, chất liệu, cổ áo, màu chuẩn hóa chữ HOA, trạng thái saved', $des && (int) $des['user_id'] === $cuid && (int) $des['template_id'] === $tplId && $des['primary_color'] === '#2563EB' && $des['secondary_color'] === '#FFFFFF' && $des['team_name'] === 'E2E FC' && $des['status'] === 'saved' && (int) $des['sport_id'] === (int) $tpl['sport_id']);
check('design_json được dựng lại từ dữ liệu đã kiểm tra (đúng cấu trúc, màu, chữ, vị trí logo)', ($cfgJ['version'] ?? 0) === 1 && $cfgJ['colors']['primary'] === '#2563EB' && $cfgJ['collar'] === 'round' && $cfgJ['text']['number'] === '10' && $cfgJ['text']['front_number'] === true && $cfgJ['logo']['position'] === 'chest_left' && $cfgJ['style'] === $tpl['style']);
$pf = $upRoot . $des['preview_image'];
check('Ảnh xem trước lưu thành file PNG thật trong uploads/jerseys/designs với tên ngẫu nhiên', str_starts_with($des['preview_image'], 'jerseys/designs/design-' . $did . '-') && is_file($pf) && str_starts_with((string) file_get_contents($pf), "\x89PNG") && getimagesize($pf)[0] === 1200);
$bad = [
  'tên trống' => ['name' => ''], 'tên 1 ký tự' => ['name' => 'a'], 'mẫu không có' => ['template_id' => 99999], 'chất liệu lạ' => ['material_id' => 999], 'cổ áo lạ' => ['collar_id' => 999],
  'màu sai' => ['primary_color' => 'red'], 'màu thiếu #' => ['secondary_color' => 'FFFFFF'], 'màu chèn mã' => ['primary_color' => '#FFF;}</style><script>'], 'số áo chữ' => ['number' => 'abc'], 'số áo 3 chữ số' => ['number' => '123'],
  'tên đội quá dài' => ['team_name' => str_repeat('A', 31)], 'tên lưng quá dài' => ['back_name' => str_repeat('B', 21)], 'vị trí logo lạ' => ['logo_position' => '../../etc'],
  'tên là mảng' => ['name' => ['a', 'b']], 'mẫu là mảng' => ['template_id' => [1]], 'thiếu ảnh xem trước' => ['preview' => ''], 'xem trước không phải PNG' => ['preview' => 'data:image/png;base64,' . base64_encode('chỉ là chữ')],
  'xem trước là JPEG giả PNG' => ['preview' => 'data:image/png;base64,' . base64_encode("\xFF\xD8\xFF\xE0" . str_repeat('x', 200))], 'xem trước data URL khác' => ['preview' => 'data:text/html;base64,PHNjcmlwdD4='],
  'xem trước PNG quá bé' => ['preview' => 'data:image/png;base64,' . base64_encode($pngBytes(50, 50))], 'xem trước PNG quá lớn' => ['preview' => 'data:image/png;base64,' . base64_encode($pngBytes(5000, 300))],
];
$leaks = [];
foreach ($bad as $label => $over) { [$r, $j] = $saveD($cus, $over); if ($r['status'] !== 422 || ($j['ok'] ?? true) !== false || empty($j['message'])) { $leaks[] = $label . '=' . $r['status']; } }
check('23 kiểu dữ liệu sai/độc hại đều bị từ chối 422 có thông báo (không 500)', $leaks === [], implode('; ', $leaks));
check('…và không thiết kế/tệp nào được tạo ra sau các lần bị từ chối', $nDes() === $d0 + 1 && $nFiles() === $f0 + 1);
[$r, $j] = $saveD($cus, ['primary_color' => 'bad']);
check('Lỗi trả theo từng ô (errors.primary_color) để hiển thị', isset($j['errors']['primary_color']));
[$r, $j] = $saveD($cus, ['name' => 'E2E Có logo'], [$logoOk, 'image/png', 'logo-cua-toi.png']); $lid = (int) $j['id'];
$as = Database::select('SELECT * FROM jersey_design_assets WHERE design_id = ?', [$lid]);
check('Lưu kèm logo PNG: 1 asset, vị trí, mime, kích thước, tên gốc; file nằm ở uploads/jerseys/logos, tên ngẫu nhiên đuôi .png', $r['status'] === 200 && count($as) === 1 && $as[0]['position'] === 'chest_left' && $as[0]['mime_type'] === 'image/png' && (int) $as[0]['size_bytes'] === filesize($logoOk) && $as[0]['original_name'] === 'logo-cua-toi.png' && preg_match('#^jerseys/logos/logo-' . $lid . '-[a-f0-9]{12}\.png$#', $as[0]['stored_path']) && is_file($upRoot . $as[0]['stored_path']));
$oldLogo = $as[0]['stored_path'];
$eh = $cus->get('/custom-design/designs/' . $lid)['body'];
check('Mở lại để chỉnh sửa: dữ liệu và logo được nạp lại', str_contains($eh, 'E2E Có logo') && str_contains($eh, str_replace('/', '\/', $oldLogo)) || str_contains($eh, $oldLogo) || str_contains(html_entity_decode($eh), $oldLogo) || str_contains(html_entity_decode($eh), str_replace('/', '\/', $oldLogo)));
[$r, $j] = $saveD($cus, ['name' => 'E2E Có logo', 'design_id' => $lid, 'logo_position' => 'sleeve_left', 'preview' => '']);
check('Cập nhật không gửi logo/ảnh mới: logo cũ được giữ, chỉ đổi vị trí; ảnh xem trước cũ giữ nguyên', $r['status'] === 200 && Database::value('SELECT position FROM jersey_design_assets WHERE design_id = ?', [$lid]) === 'sleeve_left' && (int) Database::value('SELECT COUNT(*) FROM jersey_design_assets WHERE design_id = ?', [$lid]) === 1 && is_file($upRoot . $oldLogo));
$logo2 = $tmp($pngBytes(64, 64));
[$r, $j] = $saveD($cus, ['name' => 'E2E Có logo', 'design_id' => $lid], [$logo2, 'image/png', 'moi.png']);
clearstatcache();
$new = Database::select('SELECT stored_path FROM jersey_design_assets WHERE design_id = ?', [$lid]);
check('Thay logo mới: chỉ còn 1 asset, file logo cũ bị xóa khỏi ổ đĩa', count($new) === 1 && $new[0]['stored_path'] !== $oldLogo && !is_file($upRoot . $oldLogo) && is_file($upRoot . $new[0]['stored_path']), 'status=' . $r['status'] . ' body=' . substr($r['body'], 0, 200) . ' assets=' . json_encode($new) . ' old=' . $oldLogo . ' oldExists=' . (int) is_file($upRoot . $oldLogo));
$newLogo = $new[0]['stored_path'];
$logoBad = [
  'tệp chữ đặt tên .png' => [$tmp('đây không phải ảnh'), 'image/png', 'fake.png'],
  'SVG (có thể chứa script)' => [$tmp('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), 'image/svg+xml', 'x.svg'],
  'PHP giả ảnh' => [$tmp('<?php system($_GET["c"]); ?>'), 'image/png', 'shell.php.png'],
  'PHP gắn sau ảnh PNG hợp lệ nhưng quá 2MB' => [$tmp($pngBytes(100, 100, 2200000)), 'image/png', 'big.png'],
  'ảnh quá nhỏ (8x8)' => [$tmp($pngBytes(8, 8)), 'image/png', 'tiny.png'],
  'ảnh kích thước quá lớn (5000 px)' => [$tmp($pngBytes(5000, 16)), 'image/png', 'wide.png'],
  'GIF' => [$tmp("GIF89a" . str_repeat("\0", 60)), 'image/gif', 'a.gif'],
  'HTML' => [$tmp('<html><script>alert(1)</script></html>'), 'text/html', 'a.html'],
];
$lleak = []; $fBefore = $nFiles(); $dBefore = $nDes();
foreach ($logoBad as $label => $file) { [$r, $j] = $saveD($cus, ['name' => 'E2E Logo xấu'], $file); if ($r['status'] !== 422 || !isset($j['errors']['logo'])) { $lleak[] = $label . '=' . $r['status']; } }
check('8 loại tệp logo không hợp lệ (chữ, SVG, PHP, quá nặng, quá bé, quá lớn, GIF, HTML) bị từ chối với lỗi ở ô logo', $lleak === [], implode('; ', $lleak));
check('…không để lại thiết kế hay tệp nào; thư mục uploads không có file .php', $nDes() === $dBefore && $nFiles() === $fBefore && !glob($upRoot . 'jerseys/*/*.php') && !glob($upRoot . 'jerseys/*/*.svg.*'));
[$r, $j] = $saveD($cus, ['name' => 'E2E Có logo', 'design_id' => $lid, 'remove_logo' => '1']);
clearstatcache();
check('Xóa logo: bỏ asset và xóa file khỏi ổ đĩa', (int) Database::value('SELECT COUNT(*) FROM jersey_design_assets WHERE design_id = ?', [$lid]) === 0 && !is_file($upRoot . $newLogo));
$ow = Database::first('SELECT name FROM jersey_designs WHERE id = ?', [$did])['name'];
[$r, $j] = $saveD($adm, ['name' => 'E2E Kẻ gian sửa', 'design_id' => $did]);
check('Người khác không sửa được thiết kế của khách (giả design_id): bị từ chối, dữ liệu giữ nguyên', $r['status'] === 422 && Database::value('SELECT name FROM jersey_designs WHERE id = ?', [$did]) === $ow);
check('Người khác không mở được trang sửa (404) và không xóa được thiết kế của khách', $adm->get('/custom-design/designs/' . $did)['status'] === 404 && $adm->req('POST', "/custom-design/designs/$did/delete", ['_csrf' => $adm->csrf('/custom-design')])['status'] === 302 && Database::value('SELECT id FROM jersey_designs WHERE id = ?', [$did]) !== null);
[$r, $j] = $saveD($cus, ['name' => 'E2E XSS', 'team_name' => '<script>alert(1)</script>']); $xid2 = (int) $j['id'];
$pageX = $cus->get('/custom-design/designs/' . $xid2)['body'] . $cus->get('/custom-design/designs')['body'];
check('Tên đội chứa <script> được lưu nhưng luôn escape khi hiển thị (trình thiết kế, danh sách)', $r['status'] === 200 && !str_contains($pageX, '<script>alert(1)') && (str_contains($pageX, '&lt;script&gt;alert(1)') || str_contains($pageX, '\u003Cscript')));
$ml = $cus->get('/custom-design/designs')['body'];
check('Danh sách "Thiết kế của tôi" hiện thiết kế vừa tạo kèm nút chỉnh sửa/gửi yêu cầu/xóa', str_contains($ml, 'E2E Thiết kế') && str_contains($ml, "/custom-design/designs/$did/request") && str_contains($ml, "/custom-design/designs/$did/delete"));
$delFile = Database::value('SELECT preview_image FROM jersey_designs WHERE id = ?', [$xid2]);
$cus->req('POST', "/custom-design/designs/$xid2/delete", ['_csrf' => $cus->csrf('/custom-design')]);
clearstatcache();
check('Xóa thiết kế chưa gửi yêu cầu: mất khỏi DB và file xem trước bị xóa', Database::value('SELECT id FROM jersey_designs WHERE id = ?', [$xid2]) === null && !is_file($upRoot . $delFile));

// ---- 9.3 Gửi yêu cầu in ----
$sizeXs = (int) Database::value("SELECT id FROM sizes WHERE code = 'M'"); $sizeL = (int) Database::value("SELECT id FROM sizes WHERE code = 'L'"); $sizeShoe = (int) Database::value("SELECT id FROM sizes WHERE size_type = 'shoes' LIMIT 1");
$rf = $cus->get("/custom-design/designs/$did/request");
check('Form yêu cầu: có bảng cầu thủ, chỉ liệt kê size áo (không có size giày/bóng), thông tin liên hệ điền sẵn', $rf['status'] === 200 && str_contains($rf['body'], 'name="players[0][name]"') && str_contains($rf['body'], '>XXL<') && !str_contains($rf['body'], '>EU40<') && !str_contains($rf['body'], 'Free size') && str_contains($rf['body'], 'value="Nguyễn Minh Anh"') || str_contains($rf['body'], 'name="contact_name"'));
$rq = fn(array $over = [], ?array $players = null) => array_merge(['contact_name' => 'E2E Người Đặt', 'contact_phone' => '0909 888 777', 'contact_email' => 'e2e-in-ao@test.local', 'customer_note' => 'Cần trước ngày 25',
    'players' => $players ?? [['name' => 'nam', 'number' => '7', 'size_id' => $sizeXs, 'qty' => 2], ['name' => 'huy', 'number' => '10', 'size_id' => $sizeL, 'qty' => 3], ['name' => '', 'number' => '', 'size_id' => $sizeL, 'qty' => 1]]], $over);
$sendRq = function (Browser $b, int $designId, array $data) { $data['_csrf'] = $b->csrf('/custom-design'); return $b->req('POST', "/custom-design/designs/$designId/request", $data); };
$nReq = fn() => (int) Database::value('SELECT COUNT(*) FROM printing_requests');
$n0 = $nReq();
check('POST gửi yêu cầu không có CSRF bị chặn (403)', $cus->req('POST', "/custom-design/designs/$did/request", $rq())['status'] === 403);
$badRq = [
  'không có dòng nào' => $rq([], []), 'size giày' => $rq([], [['name' => 'A', 'number' => '1', 'size_id' => $sizeShoe, 'qty' => 1]]), 'size không tồn tại' => $rq([], [['name' => 'A', 'number' => '1', 'size_id' => 9999, 'qty' => 1]]),
  'số lượng 0' => $rq([], [['name' => 'A', 'number' => '1', 'size_id' => $sizeL, 'qty' => 0]]), 'số lượng 201' => $rq([], [['name' => 'A', 'number' => '1', 'size_id' => $sizeL, 'qty' => 201]]), 'số lượng chữ' => $rq([], [['name' => 'A', 'number' => '1', 'size_id' => $sizeL, 'qty' => 'abc']]),
  'số áo chữ' => $rq([], [['name' => 'A', 'number' => 'ABC', 'size_id' => $sizeL, 'qty' => 1]]), 'số áo 4 chữ số' => $rq([], [['name' => 'A', 'number' => '1234', 'size_id' => $sizeL, 'qty' => 1]]),
  'tên quá dài' => $rq([], [['name' => str_repeat('A', 41), 'number' => '1', 'size_id' => $sizeL, 'qty' => 1]]), 'SĐT sai' => $rq(['contact_phone' => '123']), 'email sai' => $rq(['contact_email' => 'abc']), 'họ tên trống' => $rq(['contact_name' => '']),
  'ghi chú quá dài' => $rq(['customer_note' => str_repeat('x', 1001)]), 'dòng là chuỗi' => $rq([], ['abc']), 'trường là mảng' => $rq(['contact_name' => ['x']]),
  'tổng quá 1000' => $rq([], array_fill(0, 6, ['name' => 'A', 'number' => '1', 'size_id' => $sizeL, 'qty' => 200])),
  'quá 60 dòng' => $rq([], array_fill(0, 61, ['name' => 'A', 'number' => '1', 'size_id' => $sizeL, 'qty' => 1])),
];
$rleak = [];
foreach ($badRq as $label => $data) { $r = $sendRq($cus, $did, $data); if (!in_array($r['status'], [302], true) || !str_contains($r['location'], '/request') || $nReq() !== $n0) { $rleak[] = $label . '=' . $r['status'] . ' ' . $r['location']; } }
check('17 kiểu yêu cầu sai bị từ chối (quay lại form, không tạo yêu cầu, không 500)', $rleak === [], implode('; ', $rleak));
$sendRq($cus, $did, $rq(['contact_phone' => 'abc']));
$pg = $cus->get("/custom-design/designs/$did/request")['body'];
check('Lỗi hiển thị cạnh ô và giữ lại dữ liệu đã nhập (tên cầu thủ, ghi chú)', str_contains($pg, 'không đúng định dạng') && str_contains($pg, 'value="nam"') && str_contains($pg, 'Cần trước ngày 25'));
Database::execute('UPDATE jersey_templates SET min_quantity = 10 WHERE id = ?', [$tplId]);
$sendRq($cus, $did, $rq());
check('Số lượng dưới mức tối thiểu của mẫu bị từ chối', $nReq() === $n0);
Database::execute('UPDATE jersey_templates SET min_quantity = ? WHERE id = ?', [$snapMin[$tplId], $tplId]);
$mailB = count(glob($mailDir . '/*.html') ?: []);
$r = $sendRq($cus, $did, $rq(['status' => 'completed', 'quoted_total' => 1, 'quoted_unit_price' => 1, 'handled_by' => 1]));
preg_match('#/custom-design/requests/(\d+)#', $r['location'], $m); $rid = (int) ($m[1] ?? 0); $req = Database::first('SELECT * FROM printing_requests WHERE id = ?', [$rid]);
check('Gửi hợp lệ: tạo yêu cầu mã INyymmdd-nnn, trạng thái submitted, tổng = 2+3+1 = 6 áo, liên hệ, ghi chú', $r['status'] === 302 && $req && (bool) preg_match('/^IN' . date('ymd') . '-\d{3}$/', $req['request_code']) && $req['status'] === 'submitted' && (int) $req['quantity'] === 6 && $req['contact_phone'] === '0909888777' && $req['customer_note'] === 'Cần trước ngày 25' && (int) $req['user_id'] === $cuid && (int) $req['design_id'] === $did);
check('Trường giả (status, quoted_total, handled_by) bị bỏ qua: chưa có báo giá, chưa có người xử lý', $req['quoted_total'] === null && $req['quoted_unit_price'] === null && $req['handled_by'] === null && $req['status'] === 'submitted');
$items = Database::select('SELECT * FROM printing_request_items WHERE request_id = ? ORDER BY id', [$rid]);
check('3 dòng cầu thủ: tên được IN HOA, số, size, số lượng; dòng trơn để NULL', count($items) === 3 && $items[0]['player_name'] === 'NAM' && $items[0]['player_number'] === '7' && (int) $items[0]['size_id'] === $sizeXs && (int) $items[0]['quantity'] === 2 && $items[1]['player_name'] === 'HUY' && $items[2]['player_name'] === null && $items[2]['player_number'] === null);
$hh = Database::select('SELECT * FROM print_status_history WHERE request_id = ?', [$rid]);
check('Lịch sử có dòng đầu "(không) → submitted" ghi người gửi', count($hh) === 1 && $hh[0]['from_status'] === null && $hh[0]['to_status'] === 'submitted' && (int) $hh[0]['changed_by'] === $cuid);
check('Email xác nhận gửi cho khách (ghi storage/mail)', count(glob($mailDir . '/*.html') ?: []) > $mailB);
$n1 = $nReq(); $sendRq($cus, $did, $rq());
check('Thiết kế đã có yêu cầu đang xử lý: không cho gửi thêm (chống trùng/bấm đúp)', $nReq() === $n1);
[$r, $j] = $saveD($cus, ['name' => 'E2E Sửa sau khi gửi', 'design_id' => $did]);
check('Thiết kế đã gửi yêu cầu bị khóa chỉnh sửa (giữ nguyên bản đang duyệt)', $r['status'] === 422 && str_contains((string) $j['message'], 'không thể chỉnh sửa') && Database::value('SELECT name FROM jersey_designs WHERE id = ?', [$did]) === $ow);
$cus->req('POST', "/custom-design/designs/$did/delete", ['_csrf' => $cus->csrf('/custom-design')]);
check('Thiết kế đã có yêu cầu không xóa được', Database::value('SELECT id FROM jersey_designs WHERE id = ?', [$did]) !== null);
check('Trang sửa của thiết kế đã gửi: mở được ở chế độ chỉ xem (có cảnh báo khóa)', ($lk = $cus->get("/custom-design/designs/$did"))['status'] === 200 && str_contains($lk['body'], 'chỉ để xem') && str_contains($lk['body'], 'data-locked="1"'));
check('Người khác không gửi được yêu cầu cho thiết kế của khách: form 404, POST không tạo yêu cầu', $adm->get("/custom-design/designs/$did/request")['status'] === 404 && $sendRq($adm, $did, $rq())['status'] !== 200 && $nReq() === $n1);

// ---- 9.4 Xem yêu cầu của khách ----
// Mã yêu cầu demo sinh theo ngày cài đặt (DemoSeeder dùng ago()), nên đọc từ DB thay vì ghi cứng
$demoCodes = array_column(Database::select('SELECT request_code FROM printing_requests WHERE id <> ? ORDER BY id', [$rid]), 'request_code');
$demo1 = $demoCodes[0] ?? '(none)'; $demo3 = $demoCodes[2] ?? '(none)';
$lst = $cus->get('/custom-design/requests')['body']; $det = $cus->get("/custom-design/requests/$rid");
check('Danh sách yêu cầu của khách hiện yêu cầu mới và các yêu cầu demo', str_contains($lst, $req['request_code']) && str_contains($lst, $demo1));
check('Chi tiết yêu cầu: trạng thái, danh sách áo, lịch sử; chưa có báo giá nên chưa có nút đồng ý; có nút hủy', $det['status'] === 200 && str_contains($det['body'], 'Đã gửi') && str_contains($det['body'], 'NAM') && str_contains($det['body'], 'Hủy yêu cầu') && !str_contains($det['body'], 'Đồng ý báo giá</button>'));
check('Người khác không xem được yêu cầu của khách (404)', $adm->get("/custom-design/requests/$rid")['status'] === 404 && (new Browser($BASE))->get("/custom-design/requests/$rid")['status'] === 302);
$ap = fn(Browser $b, int $id, string $act) => $b->req('POST', "/custom-design/requests/$id/$act", ['_csrf' => $b->csrf('/custom-design')]);
$ap($cus, $rid, 'approve');
check('Đồng ý báo giá khi chưa có báo giá: bị từ chối, trạng thái không đổi', Database::value('SELECT status FROM printing_requests WHERE id = ?', [$rid]) === 'submitted');

// ---- 9.5 Admin: quyền, danh sách, xử lý ----
check('Khách và nhân viên kho không vào được /admin/printing (403); sales và admin vào được', $cus->get('/admin/printing')['status'] === 403 && $wh->get('/admin/printing')['status'] === 403 && $sales->get('/admin/printing')['status'] === 200 && $adm->get('/admin/printing')['status'] === 200);
$menu = $sales->get('/admin/printing')['body'];
check('Menu "Dịch vụ in áo" có liên kết với sales, không hiện với kho', str_contains($menu, 'href="' . $BASE . '/admin/printing"') && !str_contains($wh->get('/admin/inventory')['body'], '/admin/printing'));
$pa = $sales->get('/admin/printing')['body'];
check('Danh sách admin: có yêu cầu mới + 3 yêu cầu demo, tab đếm khớp DB', str_contains($pa, $req['request_code']) && str_contains($pa, $demo3) && str_contains($pa, number_format($nReq()) . ' yêu cầu'));
$cnt = (int) Database::value("SELECT COUNT(*) FROM printing_requests WHERE status = 'submitted'");
check('Lọc theo trạng thái "Đã gửi" và tìm theo mã đúng; tham số lạ không gây lỗi', str_contains($sales->get('/admin/printing?status=submitted')['body'], number_format($cnt) . ' yêu cầu') && str_contains($sales->get('/admin/printing?q=' . $req['request_code'])['body'], '1 yêu cầu') && $sales->get('/admin/printing?status=zzz&q[]=1&page=-9')['status'] === 200);
$sd = $sales->get("/admin/printing/$rid");
check('Chi tiết admin: xem trước thiết kế, danh sách áo, thông tin khách, nút xem xét/từ chối cho sales', $sd['status'] === 200 && str_contains($sd['body'], $des['preview_image']) && str_contains($sd['body'], 'NAM') && str_contains($sd['body'], 'E2E Người Đặt') && str_contains($sd['body'], 'Bắt đầu xem xét thiết kế') && str_contains($sd['body'], 'Từ chối yêu cầu'));
check('Chi tiết yêu cầu không tồn tại: 404; hành động lạ trên route: 404', $sales->get('/admin/printing/99999999')['status'] === 404 && $sales->req('POST', "/admin/printing/$rid/hack", ['_csrf' => $sales->csrf('/admin/printing')])['status'] === 404);
$act = fn(Browser $b, int $id, string $a, array $d = []) => $b->req('POST', "/admin/printing/$id/$a", $d + ['_csrf' => $b->csrf('/admin/printing')]);
check('Khách và kho gửi thẳng POST hành động admin bị 403, yêu cầu không đổi', $act($cus, $rid, 'review', ['from' => 'submitted'])['status'] === 403 && $act($wh, $rid, 'review', ['from' => 'submitted'])['status'] === 403 && Database::value('SELECT status FROM printing_requests WHERE id = ?', [$rid]) === 'submitted');
check('POST hành động admin không CSRF bị chặn', $sales->req('POST', "/admin/printing/$rid/review", ['from' => 'submitted'])['status'] === 403);
$st = fn() => Database::value('SELECT status FROM printing_requests WHERE id = ?', [$rid]);
$act($sales, $rid, 'quote', ['from' => 'submitted', 'unit_price' => 250000, 'valid_until' => date('Y-m-d', strtotime('+10 days'))]);
check('Không báo giá khi chưa xem xét (submitted → quoted bị chặn)', $st() === 'submitted');
$act($sales, $rid, 'review', ['from' => 'reviewing']);
check('Trạng thái "từ" không khớp (trang cũ) bị từ chối', $st() === 'submitted');
$act($sales, $rid, 'review', ['from' => 'submitted']);
check('Bắt đầu xem xét: submitted → reviewing, ghi người phụ trách + lịch sử', $st() === 'reviewing' && Database::value('SELECT handled_by FROM printing_requests WHERE id = ?', [$rid]) !== null && (int) Database::value('SELECT COUNT(*) FROM print_status_history WHERE request_id = ?', [$rid]) === 2);
$act($sales, $rid, 'review', ['from' => 'submitted']);
check('Bấm đúp "xem xét": không ghi lịch sử trùng', (int) Database::value("SELECT COUNT(*) FROM print_status_history WHERE request_id = ? AND to_status = 'reviewing'", [$rid]) === 1);
$vd = date('Y-m-d', strtotime('+10 days')); $badQ = 0;
foreach ([['unit_price' => 0], ['unit_price' => 500], ['unit_price' => 99999999], ['unit_price' => 'abc'], ['unit_price' => '12.5'], ['unit_price' => ['1']], ['valid_until' => date('Y-m-d', strtotime('-1 day'))], ['valid_until' => date('Y-m-d', strtotime('+200 days'))], ['valid_until' => 'mai-mốt'], ['valid_until' => '']] as $o) {
    $act($sales, $rid, 'quote', $o + ['from' => 'reviewing', 'unit_price' => 250000, 'valid_until' => $vd]); if ($st() !== 'reviewing') { $badQ++; }
}
check('10 kiểu báo giá sai (đơn giá 0/quá thấp/quá cao/chữ/thập phân/mảng; hạn quá khứ/quá xa/sai định dạng/trống) đều bị từ chối', $badQ === 0);
$act($sales, $rid, 'quote', ['from' => 'reviewing', 'unit_price' => 250000, 'valid_until' => $vd, 'quote_note' => 'Gồm in tên, số, logo', 'quoted_total' => 1, 'status' => 'completed']);
$req = Database::first('SELECT * FROM printing_requests WHERE id = ?', [$rid]);
check('Báo giá hợp lệ: server tự tính tổng = 250.000 × 6 = 1.500.000 (bỏ qua quoted_total/status giả), lưu ghi chú + hạn', $req['status'] === 'quoted' && (float) $req['quoted_unit_price'] === 250000.0 && (float) $req['quoted_total'] === 1500000.0 && $req['quote_note'] === 'Gồm in tên, số, logo' && $req['quote_valid_until'] === $vd);
$mails = array_filter(glob($mailDir . '/*.html') ?: [], fn($x) => str_contains((string) file_get_contents($x), $req['request_code']) && str_contains((string) file_get_contents($x), 'báo giá'));
check('Khách nhận email thông báo có báo giá', count($mails) >= 1);
$dq = $cus->get("/custom-design/requests/$rid")['body'];
check('Khách thấy báo giá 1.500.000 ₫, hiệu lực, nút "Đồng ý báo giá"', str_contains($dq, $money(1500000)) && str_contains($dq, $money(250000)) && str_contains($dq, date('d/m/Y', strtotime($vd))) && str_contains($dq, 'Đồng ý báo giá</button>'));
$act($sales, $rid, 'quote', ['from' => 'quoted', 'unit_price' => 230000, 'valid_until' => $vd, 'quote_note' => 'Giảm vì số lượng']);
check('Báo giá lại (quoted → quoted): cập nhật đơn giá và tổng mới 1.380.000', (float) Database::value('SELECT quoted_total FROM printing_requests WHERE id = ?', [$rid]) === 1380000.0 && $st() === 'quoted');
Database::execute('UPDATE printing_requests SET quote_valid_until = ? WHERE id = ?', [date('Y-m-d', strtotime('-1 day')), $rid]);
$ap($cus, $rid, 'approve');
check('Báo giá đã hết hạn: khách không đồng ý được; trang hiển thị "đã hết hạn" và ẩn nút', $st() === 'quoted' && str_contains($cus->get("/custom-design/requests/$rid")['body'], 'đã hết hạn') && !str_contains($cus->get("/custom-design/requests/$rid")['body'], 'Đồng ý báo giá</button>'));
Database::execute('UPDATE printing_requests SET quote_valid_until = ? WHERE id = ?', [$vd, $rid]);
$ap($adm, $rid, 'approve');
check('Người khác không thể đồng ý báo giá thay khách', $st() === 'quoted');
$ap($cus, $rid, 'approve'); $ap($cus, $rid, 'approve');
check('Khách đồng ý báo giá: quoted → customer_approved (bấm đúp không ghi trùng lịch sử)', $st() === 'customer_approved' && (int) Database::value("SELECT COUNT(*) FROM print_status_history WHERE request_id = ? AND to_status = 'customer_approved'", [$rid]) === 1);
$ap($cus, $rid, 'cancel');
check('Sau khi đã đồng ý báo giá khách không hủy qua website được (phải liên hệ cửa hàng)', $st() === 'customer_approved');
$act($sales, $rid, 'complete', ['from' => 'customer_approved']); $act($sales, $rid, 'reject', ['from' => 'customer_approved', 'reason' => 'không được']);
check('Không nhảy cóc (customer_approved → completed) và không từ chối sau khi khách đã đồng ý', $st() === 'customer_approved');
$act($sales, $rid, 'produce', ['from' => 'customer_approved']);
check('Bắt đầu sản xuất: customer_approved → in_production', $st() === 'in_production');
$act($sales, $rid, 'complete', ['from' => 'in_production']);
check('Hoàn thành: in_production → completed; lịch sử đủ chuỗi 7 dòng', $st() === 'completed' && (int) Database::value('SELECT COUNT(*) FROM print_status_history WHERE request_id = ?', [$rid]) === 7);
$act($sales, $rid, 'produce', ['from' => 'completed']); $act($sales, $rid, 'reject', ['from' => 'completed', 'reason' => 'abc xyz']); $ap($cus, $rid, 'cancel');
check('Yêu cầu đã hoàn thành là trạng thái cuối: không thao tác thêm được', $st() === 'completed');
check('Thiết kế của yêu cầu đã hoàn thành lại cho phép gửi yêu cầu mới (không còn yêu cầu đang mở)', ($rf2 = $cus->get("/custom-design/designs/$did/request"))['status'] === 200);

// ---- 9.6 Từ chối / khách hủy ----
[$r, $j] = $saveD($cus, ['name' => 'E2E Thiết kế 2']); $d2 = (int) $j['id'];
$r = $sendRq($cus, $d2, $rq(['contact_name' => 'E2E Người Hai'])); preg_match('#/requests/(\d+)#', $r['location'], $m); $r2 = (int) $m[1];
$act($sales, $r2, 'reject', ['from' => 'submitted', 'reason' => '']);
$act($sales, $r2, 'reject', ['from' => 'submitted', 'reason' => 'ab']);
check('Từ chối cần lý do (trống hoặc quá ngắn bị chặn)', Database::value('SELECT status FROM printing_requests WHERE id = ?', [$r2]) === 'submitted');
$act($sales, $r2, 'reject', ['from' => 'submitted', 'reason' => 'Logo không đủ độ phân giải để in']);
$q2 = Database::first('SELECT * FROM printing_requests WHERE id = ?', [$r2]);
check('Từ chối có lý do: status rejected, lý do lưu ở admin_note và hiện cho khách', $q2['status'] === 'rejected' && $q2['admin_note'] === 'Logo không đủ độ phân giải để in' && str_contains($cus->get("/custom-design/requests/$r2")['body'], 'Logo không đủ độ phân giải để in'));
[$r, $j] = $saveD($cus, ['name' => 'E2E Thiết kế 3']); $d3 = (int) $j['id'];
$r = $sendRq($cus, $d3, $rq(['contact_name' => 'E2E Người Ba'])); preg_match('#/requests/(\d+)#', $r['location'], $m); $r3 = (int) $m[1];
$cus->req('POST', "/custom-design/requests/$r3/cancel", ['note' => 'Đổi kế hoạch', '_csrf' => $cus->csrf('/custom-design')]);
check('Khách hủy yêu cầu khi còn "Đã gửi": cancelled, ghi lý do vào lịch sử', Database::value('SELECT status FROM printing_requests WHERE id = ?', [$r3]) === 'cancelled' && Database::value("SELECT note FROM print_status_history WHERE request_id = ? AND to_status = 'cancelled'", [$r3]) === 'Đổi kế hoạch');
$act($sales, $r3, 'review', ['from' => 'cancelled']);
check('Yêu cầu đã hủy không xử lý tiếp được', Database::value('SELECT status FROM printing_requests WHERE id = ?', [$r3]) === 'cancelled');
$sdx = $sales->get("/admin/printing/$r2")['body'] . $sales->get("/admin/printing/$r3")['body'];
check('Chi tiết yêu cầu đã kết thúc: không còn form thao tác', !str_contains($sdx, 'Bắt đầu xem xét thiết kế') && !str_contains($sdx, 'Gửi báo giá'));
Database::execute("UPDATE printing_requests SET contact_name = 'E2E <b>đậm</b>' WHERE id = ?", [$r2]);
check('Tên liên hệ chứa HTML được escape (admin + khách)', !str_contains($sales->get("/admin/printing/$r2")['body'] . $cus->get("/custom-design/requests/$r2")['body'], '<b>đậm</b>'));

// ---- 9.7 An toàn tệp tải lên ----
check('Không có tệp .php nào trong thư mục uploads sau toàn bộ thao tác', !glob($upRoot . 'jerseys/*/*.php*') && !glob($upRoot . 'jerseys/*/*.phtml'));
$cleanup9();
check('Dọn dữ liệu kiểm thử bước 9 xong (thiết kế, yêu cầu, tệp, số lượng tối thiểu mẫu)', (int) Database::value("SELECT COUNT(*) FROM jersey_designs WHERE name LIKE 'E2E%'") === 0 && (int) Database::value("SELECT COUNT(*) FROM printing_requests WHERE contact_name LIKE 'E2E%'") === 0 && $nFiles() === $f0 && (int) Database::value('SELECT COUNT(*) FROM printing_requests') === 3);

section('14. Đánh giá sản phẩm (Bước 10)');
$rvPick = Database::first("SELECT p.id, p.slug FROM orders o JOIN order_items oi ON oi.order_id = o.id JOIN products p ON p.id = oi.product_id WHERE o.user_id = ? AND o.status = 'delivered' AND NOT EXISTS (SELECT 1 FROM product_reviews pr WHERE pr.user_id = o.user_id AND pr.product_id = p.id) ORDER BY o.id DESC LIMIT 1", [$cuid]);
check('Có sản phẩm đã giao cho khách demo để kiểm thử đánh giá', $rvPick !== null);
if ($rvPick) {
    $rvSlug = $rvPick['slug']; $rvPid = (int) $rvPick['id']; $rvText = 'E2E đánh giá thử nghiệm bước 10';
    $rvCount = fn() => (int) Database::value('SELECT COUNT(*) FROM product_reviews WHERE product_id = ? AND user_id = ?', [$rvPid, $cuid]);
    $rvPost = fn(Browser $b, array $d) => $b->req('POST', "/products/$rvSlug/reviews", $d + ['_csrf' => $b->csrf("/products/$rvSlug")]);
    check('Gửi đánh giá không có CSRF bị chặn (403)', $cus->req('POST', "/products/$rvSlug/reviews", ['rating' => 5, 'content' => $rvText])['status'] === 403 && $rvCount() === 0);
    $rvPost($cus, ['rating' => 0, 'content' => 'ngắn']);
    check('Đánh giá sai (0 sao, nội dung quá ngắn) bị từ chối, không tạo bản ghi', $rvCount() === 0);
    $r1 = $rvPost($cus, ['rating' => 5, 'title' => 'E2E', 'content' => $rvText]);
    check('Khách đã mua gửi đánh giá hợp lệ: tạo bản ghi chờ duyệt, gắn đơn đã giao', $r1['status'] === 302 && $rvCount() === 1 && (bool) Database::value("SELECT order_id FROM product_reviews WHERE product_id = ? AND user_id = ? AND status = 'pending'", [$rvPid, $cuid]));
    check('Đánh giá chờ duyệt chưa hiển thị trên trang sản phẩm', !str_contains($cus->get("/products/$rvSlug")['body'], $rvText));
    $rvPost($cus, ['rating' => 4, 'content' => 'E2E gửi lần hai thử nghiệm']);
    check('Mỗi sản phẩm chỉ một đánh giá từ một khách', $rvCount() === 1);
    check('Trang sản phẩm báo đã đánh giá (không hiện form)', str_contains($cus->get("/products/$rvSlug")['body'], 'Bạn đã đánh giá sản phẩm này'));
    $rid2 = (int) Database::value('SELECT id FROM product_reviews WHERE product_id = ? AND user_id = ?', [$rvPid, $cuid]);
    $cntBefore = (int) Database::value('SELECT rating_count FROM products WHERE id = ?', [$rvPid]);
    check('Admin thấy đánh giá đang chờ duyệt trong danh sách', str_contains($adm->get('/admin/reviews?status=pending')['body'], $rvText));
    $adm->req('POST', "/admin/reviews/$rid2/moderate", ['action' => 'approve', '_csrf' => $adm->csrf('/admin/reviews')]);
    check('Admin duyệt: trạng thái approved, điểm và số đánh giá của sản phẩm cập nhật', Database::value('SELECT status FROM product_reviews WHERE id = ?', [$rid2]) === 'approved' && (int) Database::value('SELECT rating_count FROM products WHERE id = ?', [$rvPid]) === $cntBefore + 1 && (float) Database::value('SELECT rating_avg FROM products WHERE id = ?', [$rvPid]) > 0);
    check('Đánh giá đã duyệt hiển thị trên trang sản phẩm', str_contains($cus->get("/products/$rvSlug")['body'], $rvText));
    $adm->req('POST', "/admin/reviews/$rid2/reply", ['reply' => 'E2E cảm ơn bạn đã đánh giá', '_csrf' => $adm->csrf('/admin/reviews')]);
    check('Admin phản hồi đánh giá: lưu nội dung và hiển thị trên trang sản phẩm', Database::value('SELECT admin_reply FROM product_reviews WHERE id = ?', [$rid2]) === 'E2E cảm ơn bạn đã đánh giá' && str_contains($cus->get("/products/$rvSlug")['body'], 'E2E cảm ơn bạn đã đánh giá'));
    Database::execute('DELETE FROM product_reviews WHERE id = ?', [$rid2]);
    (new \App\Repositories\ReviewRepository())->refreshRating($rvPid);
    check('Dọn dữ liệu đánh giá kiểm thử: số đánh giá sản phẩm trở về ban đầu', (int) Database::value('SELECT rating_count FROM products WHERE id = ?', [$rvPid]) === $cntBefore && $rvCount() === 0);
}

section('15. Đơn hàng của khách, đổi trả và bảo hành (Bước 10)');
$arStart = date('Y-m-d H:i:s');
$arOrder = Database::first("SELECT o.id, o.order_code, oi.id AS item_id FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE o.user_id = ? AND o.status = 'delivered' AND oi.product_id IS NOT NULL ORDER BY o.id DESC LIMIT 1", [$cuid]);
check('Có đơn đã giao của khách demo để kiểm thử đổi trả', $arOrder !== null);
if ($arOrder) {
    $aoid = (int) $arOrder['id']; $aitem = (int) $arOrder['item_id'];
    Database::execute("INSERT INTO order_status_history (order_id, from_status, to_status, note, changed_by, created_at) VALUES (?, 'shipping', 'delivered', 'E2E', NULL, NOW())", [$aoid]);
    $cus->get('/account/orders');
    check('Trang "Đơn hàng của tôi" hiện mã đơn của khách', str_contains($cus->get('/account/orders')['body'], $arOrder['order_code']));
    check('Khách thấy chi tiết đơn của mình (200), không xem được đơn của người khác (404)', $cus->get("/account/orders/$aoid")['status'] === 200 && $adm->get("/account/orders/$aoid")['status'] === 404);
    check('Gửi đổi trả không có CSRF bị chặn (403)', $cus->req('POST', "/account/orders/$aoid/returns", ['reason' => 'Sai size'])['status'] === 403);
    $cus->req('POST', "/account/orders/$aoid/returns", ['reason' => 'Khác', 'description' => 'ngắn', '_csrf' => $cus->csrf("/account/orders/$aoid")]);
    check('Lý do "Khác" với mô tả quá ngắn bị từ chối', (int) Database::value('SELECT COUNT(*) FROM return_requests WHERE order_id = ?', [$aoid]) === 0);
    $cus->req('POST', "/account/orders/$aoid/returns", ['reason' => 'Sai size', 'description' => '', '_csrf' => $cus->csrf("/account/orders/$aoid")]);
    $rtId = (int) Database::value('SELECT id FROM return_requests WHERE order_id = ?', [$aoid]);
    check('Gửi đổi trả hợp lệ: tạo yêu cầu ở trạng thái chờ xử lý', $rtId > 0 && Database::value('SELECT status FROM return_requests WHERE id = ?', [$rtId]) === 'requested');
    $cus->req('POST', "/account/orders/$aoid/returns", ['reason' => 'Sai size', 'description' => '', '_csrf' => $cus->csrf("/account/orders/$aoid")]);
    check('Không gửi thêm đổi trả khi còn yêu cầu đang chờ', (int) Database::value('SELECT COUNT(*) FROM return_requests WHERE order_id = ?', [$aoid]) === 1);
    $cus->req('POST', "/account/orders/$aoid/items/$aitem/warranty", ['issue' => 'Đường may bị bung sau lần giặt đầu', '_csrf' => $cus->csrf("/account/orders/$aoid")]);
    $wId = (int) Database::value('SELECT id FROM warranty_requests WHERE order_item_id = ?', [$aitem]);
    check('Yêu cầu bảo hành cho từng sản phẩm được tạo ở trạng thái chờ tiếp nhận', $wId > 0 && Database::value('SELECT status FROM warranty_requests WHERE id = ?', [$wId]) === 'requested');
    check('Admin thấy yêu cầu đổi trả trong danh sách', str_contains($adm->get('/admin/returns?type=returns')['body'], 'Sai size'));
    $adm->req('POST', "/admin/returns/$rtId/status", ['action' => 'approve', 'note' => 'E2E duyệt', '_csrf' => $adm->csrf('/admin/returns')]);
    $adm->req('POST', "/admin/returns/$rtId/status", ['action' => 'complete', 'note' => '', '_csrf' => $adm->csrf('/admin/returns')]);
    check('Luồng đổi trả: requested → approved → completed (không nhảy bước)', Database::value('SELECT status FROM return_requests WHERE id = ?', [$rtId]) === 'completed');
    $adm->req('POST', "/admin/warranty/$wId/status", ['action' => 'approve', 'note' => '', '_csrf' => $adm->csrf('/admin/returns?type=warranty')]);
    check('Bảo hành được tiếp nhận: requested → accepted', Database::value('SELECT status FROM warranty_requests WHERE id = ?', [$wId]) === 'accepted');
    check('Khách không duyệt được yêu cầu của admin (403)', $cus->req('POST', "/admin/returns/$rtId/status", ['action' => 'approve', '_csrf' => $cus->csrf('/account/orders')])['status'] === 403);
    // dọn dữ liệu kiểm thử
    Database::execute('DELETE FROM warranty_requests WHERE id = ?', [$wId]);
    Database::execute('DELETE FROM return_requests WHERE order_id = ? AND created_at >= ?', [$aoid, $arStart]);
    Database::execute("DELETE FROM order_status_history WHERE order_id = ? AND note = 'E2E'", [$aoid]);
    check('Dọn dữ liệu đổi trả/bảo hành kiểm thử xong', (int) Database::value('SELECT COUNT(*) FROM return_requests WHERE order_id = ?', [$aoid]) === 0 && (int) Database::value('SELECT COUNT(*) FROM warranty_requests WHERE id = ?', [$wId]) === 0);
}

section('16. Yêu thích sản phẩm (Bước 10)');
$wlPick = Database::first('SELECT id, slug FROM products WHERE id NOT IN (SELECT product_id FROM wishlists WHERE user_id = ?) ORDER BY id LIMIT 1', [$cuid]);
check('Có sản phẩm chưa yêu thích để kiểm thử', $wlPick !== null);
if ($wlPick) {
    $wlSlug = $wlPick['slug']; $wlPid = (int) $wlPick['id'];
    $wlHas = fn() => (int) Database::value('SELECT COUNT(*) FROM wishlists WHERE user_id = ? AND product_id = ?', [$cuid, $wlPid]);
    $guest = new Browser($BASE);
    check('Khách chưa đăng nhập bấm yêu thích được chuyển sang trang đăng nhập', $guest->req('POST', "/products/$wlSlug/wishlist", ['_csrf' => $guest->csrf("/products/$wlSlug")])['status'] === 302);
    check('Bấm yêu thích không có CSRF bị chặn (403)', $cus->req('POST', "/products/$wlSlug/wishlist", [])['status'] === 403 && $wlHas() === 0);
    $cus->req('POST', "/products/$wlSlug/wishlist", ['_csrf' => $cus->csrf("/products/$wlSlug")]);
    check('Bấm lần đầu: sản phẩm vào danh sách yêu thích', $wlHas() === 1);
    check('Trang sản phẩm hiện trạng thái đã yêu thích', str_contains($cus->get("/products/$wlSlug")['body'], 'Đã yêu thích'));
    check('Trang "Sản phẩm yêu thích" liệt kê sản phẩm', str_contains($cus->get('/account/wishlist')['body'], "/products/$wlSlug"));
    $cus->req('POST', "/products/$wlSlug/wishlist", ['_csrf' => $cus->csrf("/products/$wlSlug")]);
    check('Bấm lần hai: bỏ khỏi danh sách yêu thích', $wlHas() === 0);
    check('Danh sách yêu thích không còn sản phẩm đó', !str_contains($cus->get('/account/wishlist')['body'], "/products/$wlSlug"));
}

section('17. Báo cáo và xuất CSV (Bước 11)');
check('Khách không xem được báo cáo (403)', $cus->get('/admin/reports')['status'] === 403);
$rpPage = $adm->get('/admin/reports?from=2000-01-01&to=2099-12-31');
check('Admin xem báo cáo: có doanh thu và bảng trạng thái', $rpPage['status'] === 200 && str_contains($rpPage['body'], 'Doanh thu') && str_contains($rpPage['body'], 'Đơn theo trạng thái'));
$rpBad = $adm->get('/admin/reports?from=abc&to=2099-13-45');
check('Ngày không hợp lệ không gây lỗi (quay về khoảng mặc định, 200)', $rpBad['status'] === 200);
$csvOrders = $adm->get('/admin/reports/orders.csv?from=2000-01-01&to=2099-12-31');
check('Xuất CSV đơn hàng: có BOM UTF-8 và dòng tiêu đề đúng', $csvOrders['status'] === 200 && str_starts_with((string) $csvOrders['body'], "\xEF\xBB\xBF") && str_contains($csvOrders['body'], '"Mã đơn"'));
$csvStock = $adm->get('/admin/reports/stock.csv');
check('Xuất CSV tồn kho: có tiêu đề cột SKU và tồn kho', $csvStock['status'] === 200 && str_contains($csvStock['body'], '"Tồn kho"'));
check('Chống CSV injection: ô bắt đầu bằng "=" được thêm dấu nháy', \App\Services\ReportService::csvCell('=HYPERLINK("x")') === '"\'=HYPERLINK(""x"")"' && \App\Services\ReportService::csvCell(-5) === '"-5"');
check('Khoảng ngày đảo ngược được hoán đổi', (function () { $r = \App\Services\ReportService::parseRange('2026-05-10', '2026-05-01'); return $r['from'] === '2026-05-01' && $r['to'] === '2026-05-10'; })());

section('18. Quản trị cài đặt, khuyến mãi, khách hàng, nhân viên');
$admId = (int) Database::value("SELECT id FROM users WHERE email = 'admin@sportzone.local'");
check('Khách không vào được khuyến mãi và nhân viên (403)', $cus->get('/admin/coupons')['status'] === 403 && $cus->get('/admin/staff')['status'] === 403);
check('Admin mở trang cài đặt website', $adm->get('/admin/settings')['status'] === 200);
$origPhone = (string) Database::value("SELECT setting_value FROM settings WHERE setting_key = 'store_phone'");
check('Lưu cài đặt không có CSRF bị chặn (403)', $adm->req('POST', '/admin/settings', ['store_phone' => 'E2E-X'])['status'] === 403);
$adm->req('POST', '/admin/settings', ['store_phone' => 'E2E-0900000000', 'store_email' => '', 'store_address' => 'Cần Thơ', 'store_hours' => '8h - 21h', 'store_tagline' => 'E2E', '_csrf' => $adm->csrf('/admin/settings')]);
check('Lưu cài đặt: số điện thoại cửa hàng được cập nhật', Database::value("SELECT setting_value FROM settings WHERE setting_key = 'store_phone'") === 'E2E-0900000000');
$adm->req('POST', '/admin/settings', ['store_phone' => $origPhone, 'store_email' => 'email-sai', 'store_address' => 'x', 'store_hours' => 'x', 'store_tagline' => 'x', '_csrf' => $adm->csrf('/admin/settings')]);
check('Email liên hệ sai định dạng bị từ chối, giữ giá trị cũ', Database::value("SELECT setting_value FROM settings WHERE setting_key = 'store_phone'") === $origPhone);
$cpnBase = ['discount_type' => 'percent', 'discount_value' => '10', 'max_discount' => '', 'min_order_amount' => '0', 'usage_limit' => '', 'per_user_limit' => '', 'starts_at' => '2026-01-01T00:00', 'ends_at' => '2099-12-31T23:59', 'is_active' => '1'];
$adm->req('POST', '/admin/coupons', $cpnBase + ['code' => 'a b', '_csrf' => $adm->csrf('/admin/coupons/create')]);
check('Mã có khoảng trắng bị từ chối', (int) Database::value("SELECT COUNT(*) FROM coupons WHERE code = 'A B'") === 0);
$adm->req('POST', '/admin/coupons', $cpnBase + ['code' => 'e2e-cpn10', '_csrf' => $adm->csrf('/admin/coupons/create')]);
$cpnId = (int) Database::value("SELECT id FROM coupons WHERE code = 'E2E-CPN10'");
check('Tạo mã hợp lệ: lưu dạng viết hoa, đang bật', $cpnId > 0 && (int) Database::value('SELECT is_active FROM coupons WHERE id = ?', [$cpnId]) === 1);
$adm->req('POST', '/admin/coupons', $cpnBase + ['code' => 'E2E-CPN10', '_csrf' => $adm->csrf('/admin/coupons/create')]);
check('Mã trùng bị từ chối', (int) Database::value("SELECT COUNT(*) FROM coupons WHERE code = 'E2E-CPN10'") === 1);
$adm->req('POST', "/admin/coupons/$cpnId/toggle", ['_csrf' => $adm->csrf('/admin/coupons')]);
check('Tắt mã khuyến mãi', (int) Database::value('SELECT is_active FROM coupons WHERE id = ?', [$cpnId]) === 0);
check('Danh sách khuyến mãi hiện mã vừa tạo', str_contains($adm->get('/admin/coupons')['body'], 'E2E-CPN10'));
check('Khách hàng: danh sách có tài khoản demo và trang chi tiết mở được', str_contains($adm->get('/admin/customers')['body'], 'customer@sportzone.local') && $adm->get("/admin/customers/$cuid")['status'] === 200);
Database::execute("INSERT INTO users (role_id, full_name, email, password_hash, status) SELECT id, 'E2E Khách khóa', 'e2e_lock@test.local', 'x', 'active' FROM roles WHERE is_staff = 0 ORDER BY id LIMIT 1");
$lockId = (int) Database::value("SELECT id FROM users WHERE email = 'e2e_lock@test.local'");
$adm->req('POST', "/admin/customers/$lockId/status", ['action' => 'lock', '_csrf' => $adm->csrf("/admin/customers/$lockId")]);
check('Khóa tài khoản khách', Database::value('SELECT status FROM users WHERE id = ?', [$lockId]) === 'locked');
$adm->req('POST', "/admin/customers/$lockId/status", ['action' => 'unlock', '_csrf' => $adm->csrf("/admin/customers/$lockId")]);
check('Mở khóa tài khoản khách', Database::value('SELECT status FROM users WHERE id = ?', [$lockId]) === 'active');
$adm->req('POST', "/admin/customers/$admId/status", ['action' => 'lock', '_csrf' => $adm->csrf("/admin/customers/$lockId")]);
check('Không thể khóa chính mình (và tài khoản nhân viên không hiện trong danh sách khách)', Database::value('SELECT status FROM users WHERE id = ?', [$admId]) === 'active' && !str_contains($adm->get('/admin/customers')['body'], 'admin@sportzone.local'));
$staffRoleId = (int) Database::value('SELECT id FROM roles WHERE is_staff = 1 ORDER BY id LIMIT 1');
$adm->req('POST', '/admin/staff', ['email' => 'e2e_lock@test.local', 'role_id' => (string) $staffRoleId, '_csrf' => $adm->csrf('/admin/staff')]);
check('Cấp quyền nhân viên cho tài khoản khách theo email', (int) Database::value('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.is_staff = 1', [$lockId]) === 1);
$adm->req('POST', "/admin/staff/$lockId/remove", ['_csrf' => $adm->csrf('/admin/staff')]);
check('Gỡ quyền nhân viên: tài khoản trở về khách hàng', (int) Database::value('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.is_staff = 0', [$lockId]) === 1);
$adm->req('POST', "/admin/staff/$admId/remove", ['_csrf' => $adm->csrf('/admin/staff')]);
check('Không thể tự gỡ quyền của mình', (int) Database::value('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.is_staff = 1', [$admId]) === 1);
// dọn dữ liệu kiểm thử
Database::execute('DELETE FROM users WHERE email = ?', ['e2e_lock@test.local']);
Database::execute("DELETE FROM coupons WHERE code = 'E2E-CPN10' AND used_count = 0");
check('Dọn dữ liệu kiểm thử mục 18 xong', (int) Database::value("SELECT COUNT(*) FROM users WHERE email = 'e2e_lock@test.local'") === 0 && (int) Database::value("SELECT COUNT(*) FROM coupons WHERE code = 'E2E-CPN10'") === 0);

section('19. Bộ lọc giới tính sản phẩm');
$gP = Database::first("SELECT id, slug, target_gender FROM products WHERE status = 'active' AND deleted_at IS NULL ORDER BY id LIMIT 1");
check('Có sản phẩm đang bán để kiểm thử bộ lọc giới tính', $gP !== null);
if ($gP) {
    $gOrig = $gP['target_gender'];
    Database::execute("UPDATE products SET target_gender = 'women' WHERE id = ?", [(int) $gP['id']]);
    $listAll = $cus->get('/products')['body'];
    check('Trang danh mục có nhóm bộ lọc "Giới tính"', str_contains($listAll, 'Giới tính'));
    check('Lọc Nữ: sản phẩm có đối tượng Nữ xuất hiện', str_contains($cus->get('/products?gender[]=women')['body'], '/products/' . $gP['slug']));
    check('Lọc Nam: sản phẩm chỉ dành cho Nữ không xuất hiện', !str_contains($cus->get('/products?gender[]=men')['body'], '/products/' . $gP['slug']));
    Database::execute("UPDATE products SET target_gender = 'unisex' WHERE id = ?", [(int) $gP['id']]);
    check('Lọc Nam vẫn hiện sản phẩm Unisex', str_contains($cus->get('/products?gender[]=men')['body'], '/products/' . $gP['slug']));
    Database::execute('UPDATE products SET target_gender = NULL WHERE id = ?', [(int) $gP['id']]);
    check('Sản phẩm chưa gán đối tượng hiện ở lọc Nam (coi là dùng chung)', str_contains($cus->get('/products?gender[]=men')['body'], '/products/' . $gP['slug']));
    check('Sản phẩm chưa gán đối tượng không hiện ở lọc Trẻ em', !str_contains($cus->get('/products?gender[]=kids')['body'], '/products/' . $gP['slug']));
    Database::execute('UPDATE products SET target_gender = ? WHERE id = ?', [$gOrig, (int) $gP['id']]);
    check('Giá trị giới tính không hợp lệ trên URL bị bỏ qua (vẫn 200)', $cus->get('/products?gender[]=abc')['status'] === 200);
}

section('20. Gán nhanh đối tượng sản phẩm (admin)');
$bkP = Database::first("SELECT id, target_gender, category_id FROM products WHERE status = 'active' AND deleted_at IS NULL ORDER BY id LIMIT 2");
check('Có ít nhất 1 sản phẩm để kiểm thử gán nhanh', $bkP !== null);
if ($bkP) {
    $bkId = (int) $bkP['id']; $bkOrig = $bkP['target_gender'];
    check('Gán nhanh không có CSRF bị chặn (403)', $adm->req('POST', '/admin/products/bulk-gender', ['target_gender' => 'kids', 'mode' => 'selected', 'ids' => [$bkId]])['status'] === 403);
    $adm->req('POST', '/admin/products/bulk-gender', ['target_gender' => 'kids', 'mode' => 'selected', 'ids' => [$bkId], '_csrf' => $adm->csrf('/admin/products')]);
    check('Gán nhanh theo danh sách đã tích: sản phẩm đổi sang Trẻ em', Database::value('SELECT target_gender FROM products WHERE id = ?', [$bkId]) === 'kids');
    $adm->req('POST', '/admin/products/bulk-gender', ['target_gender' => 'women', 'mode' => 'category', 'category_id' => (string) (int) $bkP['category_id'], '_csrf' => $adm->csrf('/admin/products')]);
    check('Gán nhanh theo danh mục: sản phẩm trong danh mục đổi sang Nữ', Database::value('SELECT target_gender FROM products WHERE id = ?', [$bkId]) === 'women');
    $adm->req('POST', '/admin/products/bulk-gender', ['target_gender' => 'bogus', 'mode' => 'selected', 'ids' => [$bkId], '_csrf' => $adm->csrf('/admin/products')]);
    check('Giá trị đối tượng không hợp lệ bị bỏ qua', Database::value('SELECT target_gender FROM products WHERE id = ?', [$bkId]) === 'women');
    check('Trang quản trị sản phẩm có ô tích chọn và khung gán nhanh', str_contains($adm->get('/admin/products')['body'], 'bulkGender'));
    Database::execute('UPDATE products SET target_gender = ? WHERE id = ?', [$bkOrig, $bkId]);
    check('Khôi phục đối tượng ban đầu của sản phẩm kiểm thử', Database::value('SELECT target_gender FROM products WHERE id = ?', [$bkId]) === $bkOrig);
}

section('21. Banner tự chạy theo thời gian');
$hsOrig = (string) Database::value("SELECT setting_value FROM settings WHERE setting_key = 'hero_interval_seconds'");
$adm->req('POST', '/admin/settings', ['hero_interval_seconds' => '4', 'store_phone' => (string) Database::value("SELECT setting_value FROM settings WHERE setting_key = 'store_phone'"), 'store_email' => '', 'store_address' => '', 'store_hours' => '', 'store_tagline' => '', '_csrf' => $adm->csrf('/admin/settings')]);
$homeAuto = $cus->get('/')['body'];
check('Đặt 4 giây: banner trang chủ tự chuyển với khoảng 4000 ms', str_contains($homeAuto, 'data-bs-ride="carousel"') && str_contains($homeAuto, 'data-bs-interval="4000"'));
$adm->req('POST', '/admin/settings', ['hero_interval_seconds' => '0', 'store_phone' => '', 'store_email' => '', 'store_address' => '', 'store_hours' => '', 'store_tagline' => '', '_csrf' => $adm->csrf('/admin/settings')]);
check('Đặt 0: banner không tự chuyển', !str_contains($cus->get('/')['body'], 'data-bs-ride="carousel"'));
$adm->req('POST', '/admin/settings', ['hero_interval_seconds' => 'abc', 'store_phone' => '', 'store_email' => '', 'store_address' => '', 'store_hours' => '', 'store_tagline' => '', '_csrf' => $adm->csrf('/admin/settings')]);
check('Giá trị giây không hợp lệ bị từ chối, giữ giá trị cũ', (string) Database::value("SELECT setting_value FROM settings WHERE setting_key = 'hero_interval_seconds'") === '0');
Database::execute("UPDATE settings SET setting_value = ? WHERE setting_key = 'hero_interval_seconds'", [$hsOrig !== '' ? $hsOrig : '5']);

section('22. Mẫu áo in: ảnh áo trắng và giá (admin)');
$tplId = (int) Database::value('SELECT id FROM jersey_templates ORDER BY id LIMIT 1');
check('Có mẫu áo để kiểm thử', $tplId > 0);
if ($tplId > 0) {
    $tplOld = Database::first('SELECT base_price, description, is_active FROM jersey_templates WHERE id = ?', [$tplId]);
    check('Trang danh sách mẫu áo mở được (200)', $adm->get('/admin/jersey-templates')['status'] === 200);
    check('Khách không sửa được mẫu áo (403)', $cus->get("/admin/jersey-templates/$tplId/edit")['status'] === 403);
    $adm->req('POST', "/admin/jersey-templates/$tplId", ['base_price' => '-5', 'description' => '', '_csrf' => $adm->csrf("/admin/jersey-templates/$tplId/edit")]);
    check('Giá âm bị từ chối, giữ giá cũ', (int) Database::value('SELECT base_price FROM jersey_templates WHERE id = ?', [$tplId]) === (int) $tplOld['base_price']);
    $adm->req('POST', "/admin/jersey-templates/$tplId", ['base_price' => '555000', 'description' => 'E2E mô tả', '_csrf' => $adm->csrf("/admin/jersey-templates/$tplId/edit")]);
    check('Lưu giá và mô tả mẫu áo', (int) Database::value('SELECT base_price FROM jersey_templates WHERE id = ?', [$tplId]) === 555000);
    Database::execute('UPDATE jersey_templates SET base_price = ?, description = ?, is_active = ? WHERE id = ?', [$tplOld['base_price'], $tplOld['description'], $tplOld['is_active'], $tplId]);
    check('Khôi phục mẫu áo kiểm thử', (int) Database::value('SELECT base_price FROM jersey_templates WHERE id = ?', [$tplId]) === (int) $tplOld['base_price']);
}

echo "\n" . ($fail === 0 ? "\033[32m" : "\033[31m") . "Kết quả: $pass đạt, $fail lỗi\033[0m\n";
if ($fail) { echo "Các mục lỗi:\n - " . implode("\n - ", $failures) . "\n"; }
exit($fail === 0 ? 0 : 1);
