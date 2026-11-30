# Kế hoạch và kết quả kiểm thử – Bước 0 đến 3

**Môi trường chạy thử:** Apache 2.4 + mod_php 8.3 + MariaDB 10.11 (tương đương XAMPP 8.3), truy cập qua `/sportzone/` bằng `.htaccess`; chạy lại bằng PHP built-in server. **Kết quả: 75/75 kiểm tra tự động đạt trên cả hai.** Giao diện được chụp bằng trình duyệt Chromium thật (desktop 1366px và mobile 390px), không có lỗi console, không có tài nguyên 404.

Chạy lại: `php tests/e2e.php http://localhost/sportzone`

| Nhóm | Số kiểm tra | Nội dung chính |
|---|---|---|
| Trang công khai, định tuyến | 10 | Trang chủ đọc DB (≥16 thẻ sản phẩm, 7 môn, 4 thương hiệu), 404, 405, chặn `.env` và `app/`, header bảo mật, cookie HttpOnly/SameSite |
| CSRF | 2 | Thiếu token hoặc sai token đều bị chặn (HTTP 403 + trang "phiên hết hạn") |
| Đăng nhập, khóa, phiên | 11 | Thông báo lỗi chung, SQL injection ở email bị validation chặn, khóa tạm sau 5 lần sai, đổi session ID sau đăng nhập, ghi `activity_logs` |
| RBAC | 21 | Khách hàng vào `/admin` bị 403; chưa đăng nhập bị chuyển `/login` rồi quay lại đúng trang; admin/sales/warehouse thấy đúng phần dashboard theo quyền; doanh thu khớp DB |
| Đăng ký, validation, XSS | 7 | Lỗi từng trường, giữ old input (không giữ mật khẩu), email trùng, mật khẩu băm bcrypt, vai trò Customer, escape `<script>` |
| Hồ sơ, đổi mật khẩu | 4 | Cập nhật hợp lệ/không hợp lệ, kiểm tra mật khẩu hiện tại |
| Đăng xuất | 3 | POST + CSRF, không còn truy cập sau đăng xuất, `GET /logout` không được phép |
| Quên/đặt lại mật khẩu | 11 | Không lộ email tồn tại, token 64 ký tự chỉ lưu dạng SHA-256, dùng một lần, hết hạn, mật khẩu yếu bị từ chối |
| Toàn vẹn dữ liệu | 5 | 47 bảng, sổ kho khớp tồn kho, tổng tiền đơn đúng, không tồn kho âm (ràng buộc CHECK) |

Kiểm tra thủ công thêm trên Apache: file `evil.php` đặt trong `public/uploads/` trả **403, không thực thi**; `/config/database.php`, `/database/sportzone.sql`, `/storage/logs/` đều 404.

## Lỗi đã phát hiện và sửa trong quá trình kiểm thử
1. HTTP 419 (không chuẩn) bị Apache đổi thành 500 → CSRF dùng 403 kèm trang riêng.
2. Font Awesome 404 do sai thư mục `webfonts` → đã sửa.
3. Route có regex chứa `{64}` làm hỏng bộ phân tích route → đổi sang `[a-f0-9]+` và kiểm tra độ dài trong Service.
4. Yêu cầu đặt lại mật khẩu cho email không tồn tại gây vi phạm khóa ngoại → bỏ ghi DB cho trường hợp này.

## Checklist kiểm thử thủ công (làm trên máy của bạn)
- [ ] `tools\check_env.php` không báo lỗi; `/api/health` trả `{"ok":true}`
- [ ] Đăng nhập 4 tài khoản demo, đúng trang đích mỗi vai trò
- [ ] Thu nhỏ trình duyệt về 390px: header, lưới môn thể thao, thẻ sản phẩm không vỡ bố cục
- [ ] Bàn phím: Tab qua form đăng nhập, Enter gửi form, focus nhìn thấy rõ
- [ ] Đăng xuất hiện hộp thoại xác nhận; toast hiện sau đăng nhập
- [ ] Mở `storage/mail/` sau khi bấm "Quên mật khẩu" thấy file email

## Bước 4 – Admin danh mục, sản phẩm, biến thể, ảnh
Chạy `php tests/e2e.php http://localhost/sportzone` (mục 12). Bao gồm: phân quyền (guest/customer/sales/warehouse/admin) và CSRF; validation tạo/sửa sản phẩm; slug/mã duy nhất; chặn đăng bán khi chưa có biến thể; tạo biến thể hàng loạt + SKU + sổ kho tồn đầu; tồn kho không sửa trực tiếp; chặn tắt/xóa biến thể cuối, biến thể còn hàng hoặc đã có đơn; chống IDOR giữa sản phẩm; upload ảnh thật (PNG/JPG/WEBP) và từ chối PHP đổi đuôi, văn bản đổi đuôi, SVG, GIF, ảnh quá nhỏ/quá nặng, request vượt `post_max_size` (413); ảnh chứa mã PHP bị mã hóa lại; giới hạn 20 ảnh; ảnh chính/thứ tự/xóa (giữ file nếu còn nằm trong đơn cũ); thông số; xóa mềm/khôi phục; tìm kiếm/lọc/sắp xếp; CRUD danh mục (2 cấp, chống vòng lặp), thương hiệu (logo), môn, màu, size và chặn xóa khi đang dùng; nhật ký hoạt động; dữ liệu demo không bị đụng tới.
Thủ công: mở `/admin/products`, tạo 1 sản phẩm → thêm biến thể → tải ảnh → đăng bán → xem `/products/{slug}`.
