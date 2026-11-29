# Kiến trúc SPORTZONE

```
Trình duyệt ──► Apache (.htaccess gốc → public/) ──► public/index.php (front controller)
                  └► Router ► Middleware (csrf → auth → staff → perm:<quyền>) ► Controller
                                   ► Validator ► Service (nghiệp vụ) ► Repository (PDO) ► MySQL
                  └► View (resources/views) ► HTML      └► Integrations (Mail/Payment/Shipping/Map/Ai)
```

| Lớp | Trách nhiệm | Quy tắc |
|---|---|---|
| Controller | Nhận `Request`, validate, gọi Service, trả view/JSON/redirect | Không chứa SQL, không chứa nghiệp vụ |
| Service | Quy tắc nghiệp vụ (đăng nhập, giá, tồn kho, mã giảm giá…) | Nhiều bước ghi DB phải nằm trong `Database::transaction()` |
| Repository | Câu truy vấn SQL | Chỉ prepared statements |
| Middleware | `csrf`, `auth`, `guest`, `staff`, `perm:a,b` | Kiểm tra quyền ở backend trên **từng route** |
| Integrations | Interface + adapter cho dịch vụ ngoài | Có chế độ chạy khi chưa có key |

**Định tuyến trên XAMPP:** `.htaccess` ở gốc đưa mọi request vào `public/`, `public/.htaccess` chuyển các đường dẫn không phải file thật về `index.php`; `Request` tự cắt tiền tố từ `APP_URL` nên chạy được cả ở `/sportzone` lẫn tên miền gốc.

**RBAC:** `config/permissions.php` là nguồn duy nhất (22 quyền, 4 vai trò). Installer nạp vào `roles`, `permissions`, `role_permissions`. `Auth::can()` đọc quyền theo vai trò từ DB; Admin luôn toàn quyền.

**Tiến độ tính năng:** `config/app.php → features` quyết định liên kết nào hiện ra, nên giao diện không bao giờ trỏ tới trang chưa làm.
