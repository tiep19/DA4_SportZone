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

echo "\n" . ($fail === 0 ? "\033[32m" : "\033[31m") . "Kết quả: $pass đạt, $fail lỗi\033[0m\n";
if ($fail) { echo "Các mục lỗi:\n - " . implode("\n - ", $failures) . "\n"; }
exit($fail === 0 ? 0 : 1);
