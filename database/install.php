<?php
declare(strict_types=1);
/**
 * Cài đặt database SPORTZONE.
 *   php database/install.php            -> tạo DB (nếu chưa có), nạp schema + dữ liệu tham chiếu + dữ liệu demo
 *   php database/install.php --fresh    -> XÓA database cũ rồi cài lại từ đầu
 *   php database/install.php --no-demo  -> chỉ schema + dữ liệu tham chiếu (cho môi trường thật)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/seeders/ReferenceSeeder.php';
require __DIR__ . '/seeders/DemoSeeder.php';

use App\Core\Database;

$fresh  = in_array('--fresh', $argv, true);
$demo   = !in_array('--no-demo', $argv, true);
$dbName = (string) config('database.name');
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) { fwrite(STDERR, "Tên database không hợp lệ\n"); exit(1); }

try { $server = Database::connectServer(); }
catch (Throwable $e) { fwrite(STDERR, "Không kết nối được MySQL: {$e->getMessage()}\nHãy bật MySQL trong XAMPP Control Panel và kiểm tra DB_* trong .env\n"); exit(1); }

$exists = (bool) $server->query("SHOW DATABASES LIKE '$dbName'")->fetch();
if ($exists && !$fresh) {
    $tables = (int) $server->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$dbName'")->fetchColumn();
    if ($tables > 0) { fwrite(STDERR, "Database '$dbName' đã có $tables bảng. Dùng --fresh để cài lại (sẽ xóa dữ liệu cũ).\n"); exit(1); }
}
if ($fresh) { $server->exec("DROP DATABASE IF EXISTS `$dbName`"); echo "Đã xóa database cũ.\n"; }
$server->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
echo "Database `$dbName` sẵn sàng.\n";
Database::reset();

Database::pdo()->exec((string) file_get_contents(__DIR__ . '/sportzone.sql'));
echo "Đã tạo " . count(Database::select('SHOW TABLES')) . " bảng.\n";

ReferenceSeeder::run();
echo "Đã nạp dữ liệu tham chiếu (vai trò, quyền, tỉnh/thành, size, màu, vận chuyển...).\n";

if ($demo) {
    DemoSeeder::run();
    $n = fn(string $t) => (int) Database::value("SELECT COUNT(*) FROM `$t`");
    echo sprintf("Đã nạp dữ liệu demo: %d sản phẩm, %d biến thể, %d đơn hàng, %d đánh giá, %d yêu cầu in áo.\n",
        $n('products'), $n('product_variants'), $n('orders'), $n('product_reviews'), $n('printing_requests'));
    echo "\nTài khoản demo (mật khẩu chung: " . DemoSeeder::PASSWORD . ")\n";
    foreach (['admin@sportzone.local' => 'Admin', 'sales@sportzone.local' => 'Sales Staff', 'warehouse@sportzone.local' => 'Warehouse Staff', 'customer@sportzone.local' => 'Customer'] as $e => $r) {
        echo sprintf("  %-28s %s\n", $e, $r);
    }
    echo "CẢNH BÁO: chỉ dùng cho demo. Khi triển khai thật hãy chạy với --no-demo và tạo tài khoản admin mật khẩu mạnh.\n";
} else {
    $hash = null;
    echo "Chưa có tài khoản nào. Tạo admin bằng: php database/create_admin.php email \"Họ tên\"\n";
}
echo "\nHoàn tất.\n";
