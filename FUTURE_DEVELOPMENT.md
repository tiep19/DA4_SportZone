# Định hướng Đồ án thực tập

Các hạng mục dưới đây **chưa triển khai** ở Đồ án 4; kiến trúc đã chừa sẵn điểm mở rộng để thêm vào mà không viết lại hệ thống. Mọi tích hợp đều phải chạy được khi chưa có API key.

| # | Hạng mục | Điểm mở rộng đã có | Cách triển khai dự kiến | Cần tài khoản/key |
|---|---|---|---|---|
| 1 | **VNPay Sandbox** | Bảng `payment_methods` (có dòng `vnpay` đang tắt), `payments` (UNIQUE `provider+provider_txn_no` chống xử lý lặp), thư mục `app/Integrations/Payment`, khóa `VNPAY_*` trong `.env` | Interface `PaymentGatewayInterface` + `CodGateway` (ĐA4) và `VnpayGateway`: tạo URL thanh toán có chữ ký HMAC-SHA512, endpoint return và IPN kiểm tra chữ ký, đối chiếu số tiền, cập nhật `payments` và `orders.payment_status` trong transaction, ghi `raw_response`. **Không đổi trạng thái đơn từ frontend.** | `TmnCode`, `HashSecret`; IPN cần URL công khai (ngrok/Cloudflare Tunnel) |
| 2 | **Chatbot AI tư vấn** | `app/Integrations/Ai`, khóa `AI_API_KEY` chỉ đọc ở backend | Endpoint `/api/chat` gọi API AI từ server, kèm ngữ cảnh sản phẩm từ DB; bảng mới `chat_sessions`, `chat_messages`; gợi ý size dựa trên `size_guides` | API key của nhà cung cấp AI |
| 3 | **Vận chuyển** | `shipping_methods`, `app/Integrations/Shipping`, `orders.ship_*` | `ShippingProviderInterface` (tính phí theo khu vực, tạo/tra cứu vận đơn), webhook cập nhật `order_status_history` | Tài khoản GHN/GHTK |
| 4 | **Thiết kế áo nâng cao** | `jersey_designs.design_json` (đã có version = 1), `jersey_design_assets`, `print_status_history` | Nhiều layer trong JSON, bảng `jersey_design_versions`, xuất PNG/PDF độ phân giải cao phía server (GD), báo giá tự động theo số lượng và chất liệu từ `jersey_materials.price_adjust`, quy trình sản xuất | Không |
| 5 | **Bản đồ theo khoảng cách** | `user_addresses.latitude/longitude`, `orders.ship_latitude/longitude`, cấu hình `maps` | `MapProviderInterface` (OSM/Leaflet mặc định, Google Maps khi có key); lớp `DistanceShippingCalculator` | Google Maps API key (tùy chọn) |
| 6 | **Đăng nhập Google OAuth** | Khóa `GOOGLE_OAUTH_*`, bảng `users` | Bảng `user_identities`; luồng Authorization Code + kiểm tra `state` | Google Cloud OAuth client |
| 7 | **Email thật** | `MailerInterface` + `LogMailer` (đang ghi file `storage/mail`) | `SmtpMailer` (SMTP/PHPMailer) cho quên mật khẩu, xác nhận và cập nhật trạng thái đơn | SMTP (Gmail App Password/Mailtrap) |
| 8 | **Thông báo realtime, PWA, phân tích** | Bảng `notifications`, `activity_logs` | Polling/SSE → WebSocket; Service Worker + manifest; bảng sự kiện hành vi | Không |

**Nguyên tắc:** mỗi hạng mục nằm trong `app/Integrations/<Tên>` sau một interface, bật/tắt bằng `.env` và `config/integrations.php`; không sửa `CheckoutService`/`OrderService` ngoài việc gọi interface.
