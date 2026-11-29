<?php
declare(strict_types=1);
/** Kiểm tra môi trường XAMPP:  C:\xampp83\php\php.exe tools\check_env.php */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/bootstrap.php';

$ok = 0; $bad = 0;
function line(bool $good, string $label, string $hint = ''): void {
    global $ok, $bad; $good ? $ok++ : $bad++;
    echo ($good ? ' [ OK ] ' : ' [LỖI] ') . $label . (!$good && $hint ? "\n         → $hint" : '') . "\n";
}
echo "SPORTZONE – kiểm tra môi trường\n\n";
line(version_compare(PHP_VERSION, '8.1.0', '>='), 'PHP ' . PHP_VERSION . ' (cần 8.1 trở lên, khuyến nghị 8.3)', 'Dùng PHP của XAMPP 8.3');
foreach (['pdo_mysql' => 'kết nối MySQL', 'mbstring' => 'xử lý tiếng Việt', 'fileinfo' => 'kiểm tra MIME khi upload', 'gd' => 'xử lý ảnh upload',
          'openssl' => 'bảo mật/HTTPS', 'curl' => 'tích hợp API (giai đoạn thực tập)', 'json' => 'JSON', 'intl' => 'định dạng quốc tế (không bắt buộc)'] as $ext => $why) {
    $need = $ext !== 'intl' && $ext !== 'curl';
    line(extension_loaded($ext) || !$need, "Extension $ext – $why" . (extension_loaded($ext) ? '' : ($need ? '' : ' (chưa bật, không bắt buộc ở Đồ án 4)')),
        "Mở C:\\xampp83\\php\\php.ini, bỏ dấu ; ở dòng extension=$ext, rồi restart Apache");
}
$ini = fn(string $k) => (string) ini_get($k);
$bytes = function (string $v): int { $n = (int) $v; return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n }; };
line($bytes($ini('upload_max_filesize')) >= 8 << 20, 'upload_max_filesize = ' . $ini('upload_max_filesize') . ' (cần ≥ 8M để tải logo/ảnh)', 'Sửa upload_max_filesize=10M trong php.ini');
line($bytes($ini('post_max_size')) >= 10 << 20, 'post_max_size = ' . $ini('post_max_size') . ' (cần ≥ 10M)', 'Sửa post_max_size=12M trong php.ini');
line($bytes($ini('memory_limit')) >= 128 << 20 || $ini('memory_limit') === '-1', 'memory_limit = ' . $ini('memory_limit'));
line(is_file(BASE_PATH . '/.env'), 'Có file .env', 'Sao chép .env.example thành .env');
foreach (['storage/logs', 'storage/mail', 'storage/cache', 'public/uploads'] as $d) { line(is_dir(BASE_PATH . "/$d") && is_writable(BASE_PATH . "/$d"), "Thư mục $d ghi được", 'Kiểm tra quyền ghi thư mục'); }
try {
    $v = \App\Core\Database::value('SELECT VERSION()');
    line(true, 'Kết nối database ' . config('database.name') . " (máy chủ $v)");
    $n = (int) \App\Core\Database::value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
    line($n >= 47, "Database có $n/47 bảng", 'Chạy: php database\\install.php');
} catch (Throwable $e) { line(false, 'Kết nối database', 'Bật MySQL trong XAMPP, kiểm tra DB_* trong .env, rồi chạy php database\\install.php (' . $e->getMessage() . ')'); }
echo "\nAPP_URL hiện tại: " . config('app.url') . "\nSau khi chạy xong hãy mở: " . config('app.url') . "/api/health  (phải thấy {\"ok\":true} – chứng tỏ mod_rewrite hoạt động)\n";
echo "\nKết quả: $ok đạt, $bad lỗi\n";
exit($bad ? 1 : 0);
