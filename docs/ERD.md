# SPORTZONE – ERD và giải thích quan hệ giữa các bảng

File này được sinh tự động từ database `sportzone_db` (47 bảng, InnoDB, utf8mb4). Mở bằng trình xem hỗ trợ Mermaid (GitHub, VS Code với extension Markdown Preview Mermaid Support, hoặc https://mermaid.live).

**Quy ước:** tiền dùng `DECIMAL(12,0)` (VND); bảng nghiệp vụ có `created_at`/`updated_at` (không vẽ trong sơ đồ cho gọn); khóa ngoại có `ON DELETE` rõ ràng (CASCADE cho dữ liệu con, SET NULL cho dữ liệu cần giữ lịch sử).


## 1. Tài khoản và phân quyền

RBAC: mỗi `users` thuộc một `roles`; quyền chi tiết nằm ở `permissions` và gắn vào vai trò qua `role_permissions`. Backend kiểm tra quyền theo vai trò của người dùng đang đăng nhập. `password_resets` chỉ lưu SHA-256 của token. Địa chỉ dùng hai cấp: `provinces` → `wards`; `user_addresses.ward_text` cho phép nhập tay khi bảng `wards` chưa nạp.

```mermaid
erDiagram
  roles {
    int id PK
    string code
    string name
    string description
    int is_staff
  }
  permissions {
    int id PK
    string code
    string name
    string module
  }
  role_permissions {
    int role_id PK
    int permission_id PK
  }
  users {
    int id PK
    int role_id FK
    string full_name
    string email
    string phone
    string password_hash
    string avatar
    enum gender
    date birthday
    enum status
    datetime email_verified_at
    datetime last_login_at
    string last_login_ip
    int failed_logins
    datetime locked_until
  }
  password_resets {
    int id PK
    int user_id FK
    string token_hash
    datetime expires_at
    datetime used_at
    string ip_address
  }
  user_addresses {
    int id PK
    int user_id FK
    string receiver_name
    string phone
    int province_id FK
    int ward_id FK
    string ward_text
    string address_line
    decimal latitude
    decimal longitude
    int is_default
  }
  provinces {
    int id PK
    string code
    string name
    enum kind
  }
  wards {
    int id PK
    string code
    int province_id FK
    string name
    string kind
  }
  users ||--o{ password_resets : "user_id"
  provinces ||--o{ user_addresses : "province_id"
  users ||--o{ user_addresses : "user_id"
  wards ||--o{ user_addresses : "ward_id"
  permissions ||--o{ role_permissions : "permission_id"
  roles ||--o{ role_permissions : "role_id"
  provinces ||--o{ wards : "province_id"
  roles ||--o{ users : "role_id"
```

## 2. Danh mục và sản phẩm

`products` là sản phẩm cha (thông tin chung, giá cơ sở). **Tồn kho nằm ở `product_variants`**: mỗi tổ hợp (sản phẩm, size, màu) có SKU và `stock_qty` riêng, ràng buộc UNIQUE(product_id, size_id, color_id) và CHECK(stock_qty ≥ 0). Ảnh gắn theo màu qua `product_images.color_id`. `categories` có `parent_id` (2 cấp). Mỗi người chỉ đánh giá một sản phẩm một lần (UNIQUE user_id, product_id), và `product_reviews.order_id` chứng minh đã mua.

```mermaid
erDiagram
  sports {
    int id PK
    string name
    string slug
    string image
    string description
    int sort_order
    int is_active
  }
  categories {
    int id PK
    int parent_id FK
    string name
    string slug
    string image
    int sort_order
    int is_active
  }
  brands {
    int id PK
    string name
    string slug
    string logo
    string description
    int is_featured
    int is_active
  }
  sizes {
    int id PK
    string code
    string name
    enum size_type
    int sort_order
  }
  colors {
    int id PK
    string code
    string name
    string hex_code
  }
  size_guides {
    int id PK
    string name
    enum size_type
    text content_json
    string note
  }
  products {
    int id PK
    string code
    string name
    string slug
    int brand_id FK
    int sport_id FK
    int category_id FK
    int size_guide_id FK
    string short_description
    text description
    text warranty_policy
    string video_url
    decimal base_price
    decimal sale_price
    int is_featured
    enum status
    int sold_count
    int view_count
    decimal rating_avg
    int rating_count
  }
  product_variants {
    int id PK
    int product_id FK
    string sku
    int size_id FK
    int color_id FK
    decimal price
    decimal sale_price
    int stock_qty
    int low_stock_threshold
    int is_active
  }
  product_images {
    int id PK
    int product_id FK
    int color_id FK
    string path
    string alt
    int is_primary
    int sort_order
  }
  product_specs {
    int id PK
    int product_id FK
    string spec_key
    string spec_value
    int sort_order
  }
  product_reviews {
    int id PK
    int product_id FK
    int user_id FK
    bigint order_id FK
    int rating
    string title
    text content
    enum status
    text admin_reply
    int replied_by FK
    datetime replied_at
  }
  wishlists {
    int user_id PK
    int product_id PK
  }
  products ||--o{ product_specs : "product_id"
  colors ||--o{ product_images : "color_id"
  products ||--o{ product_images : "product_id"
  products ||--o{ wishlists : "product_id"
  categories ||--o{ categories : "parent_id"
  products ||--o{ product_reviews : "product_id"
  brands ||--o{ products : "brand_id"
  categories ||--o{ products : "category_id"
  size_guides ||--o{ products : "size_guide_id"
  sports ||--o{ products : "sport_id"
  colors ||--o{ product_variants : "color_id"
  products ||--o{ product_variants : "product_id"
  sizes ||--o{ product_variants : "size_id"
```

## 3. Giỏ hàng, đơn hàng, khuyến mãi, thanh toán

`orders` lưu **bản chụp** thông tin giao hàng và tiền (subtotal, shipping_fee, discount_amount, total). `order_items` lưu snapshot tên, SKU, giá nên đổi giá hoặc xóa sản phẩm không làm sai đơn cũ (FK `ON DELETE SET NULL`). `order_status_history` ghi người đổi trạng thái. `coupon_usages` UNIQUE(order_id) chống dùng mã hai lần cho một đơn. `payments` có UNIQUE(provider, provider_txn_no) để chống xử lý lặp khi tích hợp VNPay ở thực tập.

```mermaid
erDiagram
  carts {
    int id PK
    int user_id FK
    string session_key
    string coupon_code
  }
  cart_items {
    int id PK
    int cart_id FK
    int variant_id FK
    int quantity
  }
  orders {
    bigint id PK
    string order_code
    int user_id FK
    string customer_name
    string customer_email
    string customer_phone
    int ship_province_id
    int ship_ward_id
    string ship_province_name
    string ship_ward_name
    string ship_address_line
    decimal ship_latitude
    decimal ship_longitude
    string note
    int shipping_method_id FK
    int payment_method_id FK
    decimal subtotal
    decimal shipping_fee
    decimal discount_amount
    decimal total
    int coupon_id FK
    string coupon_code
    enum payment_status
    enum status
    string cancel_reason
    datetime placed_at
  }
  order_items {
    bigint id PK
    bigint order_id FK
    int variant_id FK
    int product_id FK
    string product_name
    string sku
    string size_name
    string color_name
    string image
    decimal unit_price
    int quantity
    decimal line_total
  }
  order_status_history {
    bigint id PK
    bigint order_id FK
    string from_status
    string to_status
    string note
    int changed_by FK
  }
  coupons {
    int id PK
    string code
    string description
    enum discount_type
    decimal discount_value
    decimal max_discount
    decimal min_order_amount
    int usage_limit
    int per_user_limit
    int used_count
    datetime starts_at
    datetime ends_at
    int is_active
  }
  coupon_usages {
    int id PK
    int coupon_id FK
    int user_id FK
    bigint order_id FK
    decimal discount_amount
    datetime used_at
  }
  shipping_methods {
    int id PK
    string code
    string name
    string description
    decimal base_fee
    decimal free_threshold
    int est_days_min
    int est_days_max
    int is_active
    int sort_order
  }
  payment_methods {
    int id PK
    string code
    string name
    string description
    int is_online
    int is_active
    int sort_order
  }
  payments {
    bigint id PK
    bigint order_id FK
    int payment_method_id FK
    string provider
    string txn_ref
    string provider_txn_no
    decimal amount
    enum status
    string response_code
    text raw_response
    datetime paid_at
  }
  return_requests {
    int id PK
    bigint order_id FK
    bigint order_item_id FK
    int user_id FK
    string reason
    string description
    enum status
    string admin_note
    int handled_by FK
  }
  warranty_requests {
    int id PK
    bigint order_item_id FK
    int user_id FK
    string issue
    enum status
    string admin_note
    int handled_by FK
  }
  payment_methods ||--o{ payments : "payment_method_id"
  orders ||--o{ payments : "order_id"
  order_items ||--o{ warranty_requests : "order_item_id"
  carts ||--o{ cart_items : "cart_id"
  coupons ||--o{ coupon_usages : "coupon_id"
  orders ||--o{ coupon_usages : "order_id"
  coupons ||--o{ orders : "coupon_id"
  payment_methods ||--o{ orders : "payment_method_id"
  shipping_methods ||--o{ orders : "shipping_method_id"
  order_items ||--o{ return_requests : "order_item_id"
  orders ||--o{ return_requests : "order_id"
  orders ||--o{ order_status_history : "order_id"
  orders ||--o{ order_items : "order_id"
```

## 4. Kho

`inventory_transactions` là sổ cái biến động kho (nhập, bán, hoàn kho khi hủy, điều chỉnh) với `stock_before` và `stock_after`. Tổng `quantity_change` của một biến thể luôn bằng `stock_qty` (đã kiểm thử). `stock_alerts` lưu cảnh báo sắp hết.

```mermaid
erDiagram
  inventory_transactions {
    bigint id PK
    int variant_id FK
    enum type
    int quantity_change
    int stock_before
    int stock_after
    string reference_type
    bigint reference_id
    string note
    int created_by FK
  }
  stock_alerts {
    int id PK
    int variant_id FK
    enum status
    int triggered_stock
    datetime triggered_at
    datetime resolved_at
  }
  product_variants {
    int id PK
    int product_id FK
    string sku
    int size_id FK
    int color_id FK
    decimal price
    decimal sale_price
    int stock_qty
    int low_stock_threshold
    int is_active
  }
  product_variants ||--o{ stock_alerts : "variant_id"
  product_variants ||--o{ inventory_transactions : "variant_id"
```

## 5. Thiết kế và in áo

`jersey_designs` giữ cấu hình thiết kế (`design_json`) và ảnh xem trước; logo tải lên nằm ở `jersey_design_assets` (kèm vị trí in). Khách gửi `printing_requests` (kèm danh sách từng cầu thủ ở `printing_request_items`); nhân viên báo giá và cập nhật tiến độ, mọi thay đổi trạng thái ghi vào `print_status_history`.

```mermaid
erDiagram
  jersey_templates {
    int id PK
    string name
    string slug
    int sport_id FK
    string style
    string preview_image
    decimal base_price
    int min_quantity
    string description
    int sort_order
    int is_active
  }
  jersey_materials {
    int id PK
    string name
    string description
    decimal price_adjust
    int is_active
  }
  jersey_collar_styles {
    int id PK
    string code
    string name
    decimal price_adjust
    int is_active
  }
  jersey_designs {
    int id PK
    int user_id FK
    int template_id FK
    string name
    int sport_id FK
    int material_id FK
    int collar_id FK
    string primary_color
    string secondary_color
    string team_name
    text design_json
    string preview_image
    enum status
  }
  jersey_design_assets {
    int id PK
    int design_id FK
    enum position
    string original_name
    string stored_path
    string mime_type
    int size_bytes
  }
  printing_requests {
    int id PK
    string request_code
    int user_id FK
    int design_id FK
    string contact_name
    string contact_phone
    string contact_email
    int quantity
    string customer_note
    enum status
    decimal quoted_unit_price
    decimal quoted_total
    string quote_note
    date quote_valid_until
    string admin_note
    int handled_by FK
  }
  printing_request_items {
    int id PK
    int request_id FK
    string player_name
    string player_number
    int size_id FK
    int quantity
  }
  print_status_history {
    int id PK
    int request_id FK
    string from_status
    string to_status
    string note
    int changed_by FK
  }
  sports {
    int id PK
    string name
    string slug
    string image
    string description
    int sort_order
    int is_active
  }
  users {
    int id PK
    int role_id FK
    string full_name
    string email
    string phone
    string password_hash
    string avatar
    enum gender
    date birthday
    enum status
    datetime email_verified_at
    datetime last_login_at
    string last_login_ip
    int failed_logins
    datetime locked_until
  }
  sizes {
    int id PK
    string code
    string name
    enum size_type
    int sort_order
  }
  printing_requests ||--o{ print_status_history : "request_id"
  users ||--o{ print_status_history : "changed_by"
  jersey_collar_styles ||--o{ jersey_designs : "collar_id"
  jersey_materials ||--o{ jersey_designs : "material_id"
  sports ||--o{ jersey_designs : "sport_id"
  jersey_templates ||--o{ jersey_designs : "template_id"
  users ||--o{ jersey_designs : "user_id"
  sports ||--o{ jersey_templates : "sport_id"
  jersey_designs ||--o{ jersey_design_assets : "design_id"
  printing_requests ||--o{ printing_request_items : "request_id"
  sizes ||--o{ printing_request_items : "size_id"
  jersey_designs ||--o{ printing_requests : "design_id"
  users ||--o{ printing_requests : "handled_by"
  users ||--o{ printing_requests : "user_id"
```

## 6. Hệ thống

`activity_logs` ghi thao tác quan trọng (đăng nhập, đổi mật khẩu, đổi trạng thái...). `settings` là cặp khóa-giá trị cho thông tin cửa hàng. `banners` điều khiển slider trang chủ từ database.

```mermaid
erDiagram
  settings {
    string setting_key PK
    text setting_value
    string group_name
  }
  banners {
    int id PK
    string title
    string subtitle
    string image
    string link_url
    string button_text
    enum position
    int sort_order
    int is_active
    datetime starts_at
    datetime ends_at
  }
  contact_messages {
    int id PK
    string name
    string email
    string phone
    string subject
    text message
    enum status
  }
  notifications {
    int id PK
    int user_id FK
    string type
    string title
    string body
    string link
    datetime read_at
  }
  activity_logs {
    bigint id PK
    int user_id FK
    string action
    string entity_type
    bigint entity_id
    string description
    string ip_address
    string user_agent
  }
  users {
    int id PK
    int role_id FK
    string full_name
    string email
    string phone
    string password_hash
    string avatar
    enum gender
    date birthday
    enum status
    datetime email_verified_at
    datetime last_login_at
    string last_login_ip
    int failed_logins
    datetime locked_until
  }
  users ||--o{ activity_logs : "user_id"
  users ||--o{ notifications : "user_id"
```

## Danh sách khóa ngoại đầy đủ

| Bảng con | Cột | Bảng cha |
|---|---|---|
| activity_logs | user_id | users |
| cart_items | cart_id | carts |
| cart_items | variant_id | product_variants |
| carts | user_id | users |
| categories | parent_id | categories |
| coupon_usages | coupon_id | coupons |
| coupon_usages | order_id | orders |
| coupon_usages | user_id | users |
| inventory_transactions | created_by | users |
| inventory_transactions | variant_id | product_variants |
| jersey_design_assets | design_id | jersey_designs |
| jersey_designs | collar_id | jersey_collar_styles |
| jersey_designs | material_id | jersey_materials |
| jersey_designs | sport_id | sports |
| jersey_designs | template_id | jersey_templates |
| jersey_designs | user_id | users |
| jersey_templates | sport_id | sports |
| notifications | user_id | users |
| order_items | order_id | orders |
| order_items | product_id | products |
| order_items | variant_id | product_variants |
| order_status_history | changed_by | users |
| order_status_history | order_id | orders |
| orders | coupon_id | coupons |
| orders | payment_method_id | payment_methods |
| orders | shipping_method_id | shipping_methods |
| orders | user_id | users |
| password_resets | user_id | users |
| payments | order_id | orders |
| payments | payment_method_id | payment_methods |
| print_status_history | changed_by | users |
| print_status_history | request_id | printing_requests |
| printing_request_items | request_id | printing_requests |
| printing_request_items | size_id | sizes |
| printing_requests | design_id | jersey_designs |
| printing_requests | handled_by | users |
| printing_requests | user_id | users |
| product_images | color_id | colors |
| product_images | product_id | products |
| product_reviews | order_id | orders |
| product_reviews | product_id | products |
| product_reviews | replied_by | users |
| product_reviews | user_id | users |
| product_specs | product_id | products |
| product_variants | color_id | colors |
| product_variants | product_id | products |
| product_variants | size_id | sizes |
| products | brand_id | brands |
| products | category_id | categories |
| products | size_guide_id | size_guides |
| products | sport_id | sports |
| return_requests | handled_by | users |
| return_requests | order_id | orders |
| return_requests | order_item_id | order_items |
| return_requests | user_id | users |
| role_permissions | permission_id | permissions |
| role_permissions | role_id | roles |
| stock_alerts | variant_id | product_variants |
| user_addresses | province_id | provinces |
| user_addresses | user_id | users |
| user_addresses | ward_id | wards |
| users | role_id | roles |
| wards | province_id | provinces |
| warranty_requests | handled_by | users |
| warranty_requests | order_item_id | order_items |
| warranty_requests | user_id | users |
| wishlists | product_id | products |
| wishlists | user_id | users |
