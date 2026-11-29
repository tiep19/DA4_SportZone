# SPORTZONE – Sports Equipment & Custom Jersey Store

Đồ án 4 – Công nghệ thông tin. PHP 8.3 (MVC thuần) + MySQL/MariaDB (PDO) + HTML5/CSS3/JS ES6 + Bootstrap 5 + Chart.js. Chạy trực tiếp trên XAMPP, không cần Node.js hay Composer.

> **Trạng thái hiện tại: Bước 0–3 hoàn thành và đã kiểm thử** (nền tảng, database 47 bảng + dữ liệu mẫu, đăng nhập, phân quyền, trang chủ, tài khoản, Dashboard admin). Các module còn lại xem [docs/PROGRESS.md](docs/PROGRESS.md).

## 1. Cài đặt trên XAMPP (Windows)

1. Giải nén thư mục vào `C:\xampp83\htdocs\sportzone` (đường dẫn phải đúng như vậy để truy cập `http://localhost/sportzone/`).
2. Mở **XAMPP Control Panel**, bật **Apache** và **MySQL**.
3. Bật PHP extension (nếu chưa): mở `C:\xampp83\php\php.ini`, bỏ dấu `;` trước các dòng `extension=pdo_mysql`, `mbstring`, `fileinfo`, `gd`, `openssl`, `curl`, `intl`; đặt `upload_max_filesize=10M`, `post_max_size=12M`. **Restart Apache** sau khi sửa.
4. Bấm đúp **`install-db.bat`** (hoặc chạy tay):
   ```
   cd C:\xampp83\htdocs\sportzone
   C:\xampp83\php\php.exe tools\check_env.php
   C:\xampp83\php\php.exe database\install.php --fresh
   ```
   Lệnh này tạo database `sportzone_db`, 47 bảng, dữ liệu tham chiếu và dữ liệu demo.
   *Không dùng được dòng lệnh?* Tạo database `sportzone_db` (utf8mb4_unicode_ci) trong phpMyAdmin rồi **Import** file `database/sportzone_full.sql`.
5. Mở **http://localhost/sportzone/**. Kiểm tra `http://localhost/sportzone/api/health` hiển thị `{"ok":true,...}` (chứng tỏ `mod_rewrite` hoạt động; XAMPP bật sẵn).

Cấu hình nằm ở `.env` (đã đặt sẵn cho XAMPP: MySQL `root`, mật khẩu rỗng). Nếu MySQL của bạn có mật khẩu, sửa `DB_PASS`.

## 2. Tài khoản demo (mật khẩu chung: `Demo@2026`)

| Email | Vai trò | Quyền chính |
|---|---|---|
| admin@sportzone.local | Admin | Toàn quyền |
| sales@sportzone.local | Sales Staff | Đơn hàng, khách hàng, đánh giá, in áo (không thấy doanh thu, không thấy kho) |
| warehouse@sportzone.local | Warehouse Staff | Kho, xem đơn để chuẩn bị hàng |
| customer@sportzone.local | Customer | Mua hàng, tài khoản cá nhân (không vào được `/admin`) |

Còn 7 khách hàng mẫu `customer2..8@sportzone.local`. **Chỉ dùng cho demo.** Khi triển khai thật: `php database\install.php --fresh --no-demo` rồi `php database\create_admin.php email "Họ tên"` để tạo admin với mật khẩu mạnh.

## 3. Kiểm thử

```
C:\xampp83\php\php.exe tests\e2e.php http://localhost/sportzone      (hoặc run-tests.bat)
```
75 kiểm tra tự động qua HTTP thật: định tuyến, CSRF, đăng nhập/khóa tạm, session, RBAC theo từng vai trò, validation, XSS, quên/đặt lại mật khẩu, toàn vẹn dữ liệu. Chi tiết: [docs/TEST_PLAN.md](docs/TEST_PLAN.md).

## 4. Cấu trúc thư mục

```
sportzone/
├── .htaccess                 chuyển mọi request vào public/ (không cần sửa cấu hình XAMPP)
├── app/
│   ├── Core/                 Router, Request, Response, View, Session, Csrf, Auth, Database (PDO), Validator, ErrorHandler
│   ├── Controllers/ (Admin/) nhận request, validate, trả view/JSON
│   ├── Services/             nghiệp vụ (AuthService, ActivityLogger…)
│   ├── Repositories/         truy vấn SQL (prepared statements)
│   ├── Middleware/           csrf, auth, guest, staff, perm:<quyền>
│   ├── Integrations/         giao diện + adapter cho dịch vụ ngoài (Mail, Payment, Shipping, Map, Ai)
│   └── Helpers/              hàm tiện ích, PlaceholderArt (sinh ảnh minh họa)
├── config/                   app.php, database.php, integrations.php, permissions.php (nguồn RBAC)
├── database/                 sportzone.sql (schema), install.php, seeders/, sportzone_full.sql, tools/
├── public/                   index.php (front controller), assets/, uploads/ (đã tắt thực thi PHP)
├── resources/views/          layouts, partials, home, auth, account, admin, errors
├── routes/                   web.php, api.php
├── storage/                  logs/, mail/ (email ghi ra file khi chưa có SMTP), cache/
├── tests/e2e.php   tools/check_env.php   docs/   FUTURE_DEVELOPMENT.md
```

## 5. Bảo mật đã triển khai

PDO prepared statements · `password_hash`/`password_verify` (bcrypt, tự rehash) · CSRF token cho mọi request thay đổi dữ liệu · escape đầu ra (`e()`) chống XSS · Content-Security-Policy có nonce, `X-Frame-Options`, `nosniff` · session `HttpOnly` + `SameSite=Lax`, đổi session ID khi đăng nhập, hết hạn khi không hoạt động · khóa tài khoản tạm sau 5 lần sai · phản hồi giống nhau dù email tồn tại hay không · token đặt lại mật khẩu chỉ lưu dạng băm, dùng 1 lần, hết hạn 60 phút · RBAC kiểm tra ở backend trên từng route · chặn truy cập `.env`, `app/`, `config/`, `database/`, `storage/` qua web · thư mục `uploads/` không thực thi được PHP · nhật ký `activity_logs` và `storage/logs`.

## 6. Dữ liệu mẫu

44 sản phẩm / 309 biến thể (mỗi biến thể có SKU và tồn kho riêng), 150 đơn hàng 150 ngày gần nhất, đánh giá, mã giảm giá (`WELCOME10`, `GIAM50K`, `SPORT20`; thêm `HETHAN`, `SAPDIENRA`, `HETLUOT` để kiểm thử mã không hợp lệ), 6 mẫu áo, 3 yêu cầu in áo. **Tên sản phẩm, giá, khách hàng và hình ảnh đều là dữ liệu giả lập để trình diễn**; ảnh là SVG sinh tự động và sẽ được thay bằng ảnh thật ở trang quản lý sản phẩm (module Admin ở bước 4).

## 7. Xử lý sự cố

| Hiện tượng | Cách xử lý |
|---|---|
| Mọi trang `/login`, `/admin`… báo 404 của Apache | Bật `mod_rewrite` (`httpd.conf`: `LoadModule rewrite_module`) và `AllowOverride All` cho `htdocs` |
| "Không kết nối được MySQL" | Bật MySQL trong XAMPP; kiểm tra `DB_*` trong `.env` |
| Trang trắng / lỗi 500 | Đặt `APP_DEBUG=true` trong `.env` để xem chi tiết; xem `storage/logs/` |
| Chữ tiếng Việt lỗi khi import SQL | Dùng `install.php` hoặc import `sportzone_full.sql` với bộ mã `utf8mb4` |
| CSS/JS không tải | Kiểm tra `APP_URL` trong `.env` đúng `http://localhost/sportzone` |
