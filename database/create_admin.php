<?php
declare(strict_types=1);
/** php database/create_admin.php email@domain "Họ tên"  -> tạo admin với mật khẩu nhập tại dòng lệnh */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/app/bootstrap.php';
use App\Core\Database;

$email = $argv[1] ?? ''; $name = $argv[2] ?? 'Quản trị viên';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Cú pháp: php database/create_admin.php email \"Họ tên\"\n"); exit(1); }
fwrite(STDOUT, "Mật khẩu (ít nhất 10 ký tự, gồm chữ và số): ");
$pw = trim((string) fgets(STDIN));
if (strlen($pw) < 10 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) { fwrite(STDERR, "Mật khẩu chưa đủ mạnh.\n"); exit(1); }
$role = (int) Database::value("SELECT id FROM roles WHERE code = 'admin'");
Database::insert('users', ['role_id' => $role, 'full_name' => $name, 'email' => $email, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'status' => 'active', 'email_verified_at' => now()]);
echo "Đã tạo admin $email\n";
