-- =====================================================================
-- SPORTZONE – schema database (MySQL 8 / MariaDB 10.4+)  | InnoDB, utf8mb4
-- Tiền tệ: DECIMAL(12,0) (VND). Không dùng FLOAT cho tiền.
-- Chạy bằng: php database/install.php   (hoặc import file này + dữ liệu)
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------- 1. TÀI KHOẢN & PHÂN QUYỀN ----------
CREATE TABLE roles (
  id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(30) NOT NULL,
  name VARCHAR(80) NOT NULL,
  description VARCHAR(255) NULL,
  is_staff TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(60) NOT NULL,
  name VARCHAR(150) NOT NULL,
  module VARCHAR(60) NOT NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_permissions_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
  role_id TINYINT UNSIGNED NOT NULL,
  permission_id SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id TINYINT UNSIGNED NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(150) NOT NULL,
  phone VARCHAR(20) NULL,
  password_hash VARCHAR(255) NOT NULL,
  avatar VARCHAR(255) NULL,
  gender ENUM('male','female','other') NULL,
  birthday DATE NULL,
  status ENUM('active','locked','pending') NOT NULL DEFAULT 'active',
  email_verified_at DATETIME NULL,
  last_login_at DATETIME NULL,
  last_login_ip VARCHAR(45) NULL,
  failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role_id), KEY idx_users_status (status), KEY idx_users_phone (phone),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,           -- SHA-256 của token; token gốc chỉ nằm trong email
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_pr_token (token_hash), KEY idx_pr_user (user_id),
  CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- 2. ĐỊA CHỈ HÀNH CHÍNH (2 cấp: tỉnh/thành → phường/xã) ----------
CREATE TABLE provinces (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(40) NOT NULL,
  name VARCHAR(100) NOT NULL,
  kind ENUM('city','province') NOT NULL DEFAULT 'province',
  PRIMARY KEY (id), UNIQUE KEY uq_provinces_code (code), KEY idx_provinces_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wards (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(60) NOT NULL,
  province_id SMALLINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  kind VARCHAR(20) NULL,                  -- phường / xã / đặc khu
  PRIMARY KEY (id), UNIQUE KEY uq_wards_code (code), KEY idx_wards_province (province_id, name),
  CONSTRAINT fk_wards_province FOREIGN KEY (province_id) REFERENCES provinces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_addresses (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  receiver_name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  province_id SMALLINT UNSIGNED NOT NULL,
  ward_id INT UNSIGNED NULL,
  ward_text VARCHAR(120) NULL,            -- nhập tay khi bảng wards chưa nạp dữ liệu
  address_line VARCHAR(255) NOT NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_ua_user (user_id),
  CONSTRAINT fk_ua_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_ua_province FOREIGN KEY (province_id) REFERENCES provinces(id),
  CONSTRAINT fk_ua_ward FOREIGN KEY (ward_id) REFERENCES wards(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- 3. SẢN PHẨM ----------
CREATE TABLE sports (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL,
  image VARCHAR(255) NULL, description VARCHAR(255) NULL,
  sort_order SMALLINT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_sports_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (            -- loại sản phẩm, tối đa 2 cấp (cha/con)
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id SMALLINT UNSIGNED NULL,
  name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL,
  image VARCHAR(255) NULL,
  sort_order SMALLINT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_categories_slug (slug), KEY idx_categories_parent (parent_id),
  CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE brands (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL,
  logo VARCHAR(255) NULL, description VARCHAR(255) NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_brands_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sizes (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(20) NOT NULL, name VARCHAR(40) NOT NULL,
  size_type ENUM('apparel','shoes','ball','other') NOT NULL DEFAULT 'apparel',
  sort_order SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id), UNIQUE KEY uq_sizes_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE colors (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(10) NOT NULL, name VARCHAR(50) NOT NULL, hex_code CHAR(7) NOT NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_colors_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE size_guides (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  size_type ENUM('apparel','shoes','ball','other') NOT NULL DEFAULT 'apparel',
  content_json MEDIUMTEXT NOT NULL,       -- {"columns":[...],"rows":[[...]]}
  note VARCHAR(255) NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(40) NOT NULL,              -- mã sản phẩm (tìm kiếm theo mã)
  name VARCHAR(200) NOT NULL, slug VARCHAR(220) NOT NULL,
  brand_id SMALLINT UNSIGNED NULL, sport_id SMALLINT UNSIGNED NULL, category_id SMALLINT UNSIGNED NULL,
  size_guide_id SMALLINT UNSIGNED NULL,
  short_description VARCHAR(500) NULL,
  description MEDIUMTEXT NULL,
  warranty_policy TEXT NULL,
  video_url VARCHAR(255) NULL,
  base_price DECIMAL(12,0) NOT NULL,
  sale_price DECIMAL(12,0) NULL,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,   -- admin chọn hiển thị ở trang chủ
  status ENUM('draft','active','hidden') NOT NULL DEFAULT 'active',
  sold_count INT UNSIGNED NOT NULL DEFAULT 0,
  view_count INT UNSIGNED NOT NULL DEFAULT 0,
  rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0,
  rating_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id), UNIQUE KEY uq_products_code (code), UNIQUE KEY uq_products_slug (slug),
  KEY idx_products_brand (brand_id), KEY idx_products_sport (sport_id), KEY idx_products_category (category_id),
  KEY idx_products_status (status, deleted_at), KEY idx_products_price (base_price), KEY idx_products_sold (sold_count),
  KEY idx_products_created (created_at), KEY idx_products_featured (is_featured),
  FULLTEXT KEY ft_products_name (name),
  CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL,
  CONSTRAINT fk_products_sport FOREIGN KEY (sport_id) REFERENCES sports(id) ON DELETE SET NULL,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_products_sizeguide FOREIGN KEY (size_guide_id) REFERENCES size_guides(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_variants (        -- tồn kho nằm ở đây, không nằm ở sản phẩm cha
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  sku VARCHAR(60) NOT NULL,
  size_id SMALLINT UNSIGNED NOT NULL,
  color_id SMALLINT UNSIGNED NOT NULL,
  price DECIMAL(12,0) NULL,               -- NULL = dùng giá của sản phẩm cha
  sale_price DECIMAL(12,0) NULL,
  stock_qty INT NOT NULL DEFAULT 0,
  low_stock_threshold INT NOT NULL DEFAULT 5,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_variants_sku (sku), UNIQUE KEY uq_variants_combo (product_id, size_id, color_id),
  KEY idx_variants_stock (stock_qty),
  CONSTRAINT chk_variants_stock CHECK (stock_qty >= 0),
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_variants_size FOREIGN KEY (size_id) REFERENCES sizes(id),
  CONSTRAINT fk_variants_color FOREIGN KEY (color_id) REFERENCES colors(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_images (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  color_id SMALLINT UNSIGNED NULL,        -- ảnh theo màu; NULL = ảnh chung
  path VARCHAR(255) NOT NULL, alt VARCHAR(200) NULL,
  is_primary TINYINT(1) NOT NULL DEFAULT 0, sort_order SMALLINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_pi_product (product_id, sort_order),
  CONSTRAINT fk_pi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_pi_color FOREIGN KEY (color_id) REFERENCES colors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_specs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  spec_key VARCHAR(80) NOT NULL, spec_value VARCHAR(255) NOT NULL,
  sort_order SMALLINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id), KEY idx_ps_product (product_id),
  CONSTRAINT fk_ps_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NULL,          -- đơn hàng chứng minh đã mua
  rating TINYINT UNSIGNED NOT NULL,
  title VARCHAR(150) NULL, content TEXT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  admin_reply TEXT NULL, replied_by INT UNSIGNED NULL, replied_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_review_user_product (user_id, product_id),
  KEY idx_reviews_product (product_id, status),
  CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_replier FOREIGN KEY (replied_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wishlists (
  user_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, product_id),
  CONSTRAINT fk_wl_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_wl_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- 4. KHUYẾN MÃI, VẬN CHUYỂN, THANH TOÁN ----------
CREATE TABLE coupons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(40) NOT NULL, description VARCHAR(255) NULL,
  discount_type ENUM('percent','fixed') NOT NULL,
  discount_value DECIMAL(12,0) NOT NULL,
  max_discount DECIMAL(12,0) NULL,        -- trần giảm khi giảm theo %
  min_order_amount DECIMAL(12,0) NOT NULL DEFAULT 0,
  usage_limit INT UNSIGNED NULL, per_user_limit INT UNSIGNED NULL,
  used_count INT UNSIGNED NOT NULL DEFAULT 0,
  starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_coupons_code (code), KEY idx_coupons_active (is_active, starts_at, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shipping_methods (
  id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(30) NOT NULL, name VARCHAR(100) NOT NULL, description VARCHAR(255) NULL,
  base_fee DECIMAL(12,0) NOT NULL DEFAULT 0,
  free_threshold DECIMAL(12,0) NULL,      -- miễn phí khi đơn từ mức này
  est_days_min TINYINT UNSIGNED NOT NULL DEFAULT 2, est_days_max TINYINT UNSIGNED NOT NULL DEFAULT 5,
  is_active TINYINT(1) NOT NULL DEFAULT 1, sort_order TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id), UNIQUE KEY uq_shipping_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_methods (
  id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(30) NOT NULL, name VARCHAR(100) NOT NULL, description VARCHAR(255) NULL,
  is_online TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1, sort_order TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (id), UNIQUE KEY uq_payment_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- 5. GIỎ HÀNG & ĐƠN HÀNG ----------
CREATE TABLE carts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NULL,
  session_key CHAR(64) NULL,              -- giỏ của khách chưa đăng nhập
  coupon_code VARCHAR(40) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_carts_user (user_id), UNIQUE KEY uq_carts_session (session_key),
  CONSTRAINT fk_carts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cart_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cart_id INT UNSIGNED NOT NULL, variant_id INT UNSIGNED NOT NULL,
  quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_cart_variant (cart_id, variant_id),
  CONSTRAINT chk_cart_qty CHECK (quantity > 0),
  CONSTRAINT fk_ci_cart FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
  CONSTRAINT fk_ci_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_code VARCHAR(30) NOT NULL,        -- vd SZ261128-0001, dùng để tra cứu công khai
  user_id INT UNSIGNED NULL,
  customer_name VARCHAR(120) NOT NULL, customer_email VARCHAR(150) NULL, customer_phone VARCHAR(20) NOT NULL,
  ship_province_id SMALLINT UNSIGNED NULL, ship_ward_id INT UNSIGNED NULL,
  ship_province_name VARCHAR(100) NOT NULL, ship_ward_name VARCHAR(120) NULL,
  ship_address_line VARCHAR(255) NOT NULL,
  ship_latitude DECIMAL(10,7) NULL, ship_longitude DECIMAL(10,7) NULL,
  note VARCHAR(500) NULL,
  shipping_method_id TINYINT UNSIGNED NULL, payment_method_id TINYINT UNSIGNED NULL,
  subtotal DECIMAL(12,0) NOT NULL, shipping_fee DECIMAL(12,0) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(12,0) NOT NULL DEFAULT 0, total DECIMAL(12,0) NOT NULL,
  coupon_id INT UNSIGNED NULL, coupon_code VARCHAR(40) NULL,
  payment_status ENUM('unpaid','paid','failed','refunded') NOT NULL DEFAULT 'unpaid',
  status ENUM('pending','confirmed','processing','shipping','delivered','cancelled','return_requested') NOT NULL DEFAULT 'pending',
  cancel_reason VARCHAR(255) NULL,
  placed_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_orders_code (order_code),
  KEY idx_orders_user (user_id), KEY idx_orders_status (status), KEY idx_orders_placed (placed_at),
  KEY idx_orders_phone (customer_phone),
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_shipping FOREIGN KEY (shipping_method_id) REFERENCES shipping_methods(id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_payment FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE product_reviews
  ADD CONSTRAINT fk_reviews_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL;

CREATE TABLE order_items (          -- lưu snapshot: đổi giá/xóa sản phẩm không làm sai đơn cũ
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NULL, product_id INT UNSIGNED NULL,
  product_name VARCHAR(200) NOT NULL, sku VARCHAR(60) NOT NULL,
  size_name VARCHAR(40) NULL, color_name VARCHAR(50) NULL, image VARCHAR(255) NULL,
  unit_price DECIMAL(12,0) NOT NULL, quantity SMALLINT UNSIGNED NOT NULL, line_total DECIMAL(12,0) NOT NULL,
  PRIMARY KEY (id), KEY idx_oi_order (order_id), KEY idx_oi_variant (variant_id), KEY idx_oi_product (product_id),
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_oi_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL,
  CONSTRAINT fk_oi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_status_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(30) NULL, to_status VARCHAR(30) NOT NULL,
  note VARCHAR(255) NULL, changed_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_osh_order (order_id),
  CONSTRAINT fk_osh_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_osh_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coupon_usages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  coupon_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, order_id BIGINT UNSIGNED NOT NULL,
  discount_amount DECIMAL(12,0) NOT NULL,
  used_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_cu_order (order_id), KEY idx_cu_coupon_user (coupon_id, user_id),
  CONSTRAINT fk_cu_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE CASCADE,
  CONSTRAINT fk_cu_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_cu_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (             -- cấu trúc sẵn cho VNPay (thực tập); ĐA4 chỉ ghi giao dịch COD
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL, payment_method_id TINYINT UNSIGNED NULL,
  provider VARCHAR(30) NOT NULL DEFAULT 'cod',
  txn_ref VARCHAR(64) NOT NULL,           -- mã giao dịch phía hệ thống
  provider_txn_no VARCHAR(64) NULL,       -- mã giao dịch phía nhà cung cấp
  amount DECIMAL(12,0) NOT NULL,
  status ENUM('pending','success','failed','refunded') NOT NULL DEFAULT 'pending',
  response_code VARCHAR(20) NULL, raw_response MEDIUMTEXT NULL,
  paid_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_payments_ref (txn_ref), UNIQUE KEY uq_payments_provider_txn (provider, provider_txn_no),
  KEY idx_payments_order (order_id),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_payments_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- 6. KHO ----------
CREATE TABLE inventory_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  variant_id INT UNSIGNED NOT NULL,
  type ENUM('import','sale','cancel_return','return','adjust') NOT NULL,
  quantity_change INT NOT NULL,           -- dương = nhập, âm = xuất
  stock_before INT NOT NULL, stock_after INT NOT NULL,
  reference_type VARCHAR(30) NULL, reference_id BIGINT UNSIGNED NULL,
  note VARCHAR(255) NULL, created_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_it_variant (variant_id, created_at), KEY idx_it_ref (reference_type, reference_id),
  CONSTRAINT fk_it_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,
  CONSTRAINT fk_it_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_alerts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  variant_id INT UNSIGNED NOT NULL,
  status ENUM('open','resolved') NOT NULL DEFAULT 'open',
  triggered_stock INT NOT NULL,
  triggered_at DATETIME NOT NULL, resolved_at DATETIME NULL,
  PRIMARY KEY (id), KEY idx_sa_variant (variant_id, status),
  CONSTRAINT fk_sa_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- 7. THIẾT KẾ & IN ÁO ----------
CREATE TABLE jersey_materials (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL, description VARCHAR(255) NULL,
  price_adjust DECIMAL(12,0) NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jersey_collar_styles (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(20) NOT NULL, name VARCHAR(60) NOT NULL,
  price_adjust DECIMAL(12,0) NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id), UNIQUE KEY uq_collar_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jersey_templates (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL, slug VARCHAR(120) NOT NULL,
  sport_id SMALLINT UNSIGNED NULL,
  target_gender ENUM('men','women','kids','unisex') NULL DEFAULT NULL,
  style VARCHAR(30) NOT NULL DEFAULT 'classic',     -- classic | stripe | sash | split
  preview_image VARCHAR(255) NULL,
  back_image VARCHAR(255) NULL,
  base_price DECIMAL(12,0) NOT NULL, min_quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  description VARCHAR(255) NULL,
  sort_order SMALLINT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id), UNIQUE KEY uq_jt_slug (slug),
  CONSTRAINT fk_jt_sport FOREIGN KEY (sport_id) REFERENCES sports(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jersey_designs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL, template_id SMALLINT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  sport_id SMALLINT UNSIGNED NULL, material_id SMALLINT UNSIGNED NULL, collar_id SMALLINT UNSIGNED NULL,
  primary_color CHAR(7) NOT NULL DEFAULT '#2563EB', secondary_color CHAR(7) NOT NULL DEFAULT '#FFFFFF',
  team_name VARCHAR(80) NULL,
  design_json MEDIUMTEXT NULL,            -- toàn bộ cấu hình thiết kế (mở rộng nhiều layer ở thực tập)
  preview_image VARCHAR(255) NULL,
  status ENUM('draft','saved') NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_jd_user (user_id),
  CONSTRAINT fk_jd_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_jd_template FOREIGN KEY (template_id) REFERENCES jersey_templates(id) ON DELETE SET NULL,
  CONSTRAINT fk_jd_sport FOREIGN KEY (sport_id) REFERENCES sports(id) ON DELETE SET NULL,
  CONSTRAINT fk_jd_material FOREIGN KEY (material_id) REFERENCES jersey_materials(id) ON DELETE SET NULL,
  CONSTRAINT fk_jd_collar FOREIGN KEY (collar_id) REFERENCES jersey_collar_styles(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jersey_design_assets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  design_id INT UNSIGNED NOT NULL,
  position ENUM('chest_left','chest_center','back_top','back_center','sleeve_left','sleeve_right') NOT NULL DEFAULT 'chest_left',
  original_name VARCHAR(255) NOT NULL, stored_path VARCHAR(255) NOT NULL,
  mime_type VARCHAR(60) NOT NULL, size_bytes INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_jda_design (design_id),
  CONSTRAINT fk_jda_design FOREIGN KEY (design_id) REFERENCES jersey_designs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE printing_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_code VARCHAR(30) NOT NULL,
  user_id INT UNSIGNED NOT NULL, design_id INT UNSIGNED NOT NULL,
  contact_name VARCHAR(120) NOT NULL, contact_phone VARCHAR(20) NOT NULL, contact_email VARCHAR(150) NULL,
  quantity SMALLINT UNSIGNED NOT NULL, customer_note VARCHAR(1000) NULL,
  status ENUM('submitted','reviewing','quoted','customer_approved','in_production','completed','rejected','cancelled') NOT NULL DEFAULT 'submitted',
  quoted_unit_price DECIMAL(12,0) NULL, quoted_total DECIMAL(12,0) NULL,
  quote_note VARCHAR(500) NULL, quote_valid_until DATE NULL, admin_note VARCHAR(500) NULL,
  handled_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_pr_code (request_code), KEY idx_prq_user (user_id), KEY idx_prq_status (status),
  CONSTRAINT fk_prq_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_prq_design FOREIGN KEY (design_id) REFERENCES jersey_designs(id) ON DELETE CASCADE,
  CONSTRAINT fk_prq_handler FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE printing_request_items (   -- từng cầu thủ: tên, số áo, size, số lượng
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id INT UNSIGNED NOT NULL,
  player_name VARCHAR(40) NULL, player_number VARCHAR(3) NULL,
  size_id SMALLINT UNSIGNED NOT NULL, quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (id), KEY idx_pri_request (request_id),
  CONSTRAINT fk_pri_request FOREIGN KEY (request_id) REFERENCES printing_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_pri_size FOREIGN KEY (size_id) REFERENCES sizes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE print_status_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id INT UNSIGNED NOT NULL,
  from_status VARCHAR(30) NULL, to_status VARCHAR(30) NOT NULL,
  note VARCHAR(255) NULL, changed_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_psh_request (request_id),
  CONSTRAINT fk_psh_request FOREIGN KEY (request_id) REFERENCES printing_requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_psh_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- 8. HỆ THỐNG ----------
CREATE TABLE return_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL, order_item_id BIGINT UNSIGNED NULL, user_id INT UNSIGNED NOT NULL,
  reason VARCHAR(150) NOT NULL, description VARCHAR(1000) NULL,
  status ENUM('requested','approved','rejected','completed') NOT NULL DEFAULT 'requested',
  admin_note VARCHAR(500) NULL, handled_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_rr_order (order_id), KEY idx_rr_user (user_id), KEY idx_rr_status (status),
  CONSTRAINT fk_rr_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_rr_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL,
  CONSTRAINT fk_rr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rr_handler FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE warranty_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_item_id BIGINT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
  issue VARCHAR(1000) NOT NULL,
  status ENUM('requested','accepted','rejected','completed') NOT NULL DEFAULT 'requested',
  admin_note VARCHAR(500) NULL, handled_by INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_wr_user (user_id), KEY idx_wr_status (status),
  CONSTRAINT fk_wr_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_wr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_wr_handler FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL, title VARCHAR(150) NOT NULL, body VARCHAR(500) NULL, link VARCHAR(255) NULL,
  read_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_notif_user (user_id, read_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL, entity_type VARCHAR(40) NULL, entity_id BIGINT UNSIGNED NULL,
  description VARCHAR(500) NULL, ip_address VARCHAR(45) NULL, user_agent VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_al_user (user_id), KEY idx_al_action (action), KEY idx_al_entity (entity_type, entity_id), KEY idx_al_created (created_at),
  CONSTRAINT fk_al_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  setting_key VARCHAR(80) NOT NULL,
  setting_value TEXT NULL,
  group_name VARCHAR(40) NOT NULL DEFAULT 'general',
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE banners (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(150) NOT NULL, subtitle VARCHAR(255) NULL,
  image VARCHAR(255) NOT NULL, link_url VARCHAR(255) NULL, button_text VARCHAR(40) NULL,
  position ENUM('home_hero','home_strip') NOT NULL DEFAULT 'home_hero',
  sort_order SMALLINT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1,
  starts_at DATETIME NULL, ends_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_banners_pos (position, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL, email VARCHAR(150) NOT NULL, phone VARCHAR(20) NULL,
  subject VARCHAR(150) NOT NULL, message TEXT NOT NULL,
  status ENUM('new','read','replied') NOT NULL DEFAULT 'new',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_cm_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
