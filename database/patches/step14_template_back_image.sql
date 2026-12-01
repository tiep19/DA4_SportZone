-- Ảnh áo trắng mặt sau cho từng mẫu áo in (tùy chọn).
-- Chạy một lần trên database đang có dữ liệu (phpMyAdmin → SQL).
ALTER TABLE jersey_templates ADD COLUMN back_image VARCHAR(255) NULL AFTER preview_image;
