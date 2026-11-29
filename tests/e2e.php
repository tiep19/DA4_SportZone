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
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data)); }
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


// =====================================================================================================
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

echo "\n" . ($fail === 0 ? "\033[32m" : "\033[31m") . "Kết quả: $pass đạt, $fail lỗi\033[0m\n";
if ($fail) { echo "Các mục lỗi:\n - " . implode("\n - ", $failures) . "\n"; }
exit($fail === 0 ? 0 : 1);
