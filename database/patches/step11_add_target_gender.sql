-- Bộ lọc Giới tính (Nam / Nữ / Trẻ em / Unisex) cho sản phẩm.
-- Chạy một lần trên database đang có dữ liệu (phpMyAdmin → SQL). Không cần cài lại.
ALTER TABLE products
  ADD COLUMN target_gender ENUM('men','women','kids','unisex') NULL DEFAULT NULL AFTER sport_id,
  ADD INDEX idx_products_target_gender (target_gender);
