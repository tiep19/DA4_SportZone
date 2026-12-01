-- Thêm phương thức thanh toán: thẻ Visa/Mastercard và chuyển khoản ngân hàng.
-- Chạy một lần trên database đang có dữ liệu (phpMyAdmin → SQL). An toàn khi chạy lại (INSERT IGNORE theo mã duy nhất).
INSERT IGNORE INTO payment_methods (code, name, description, is_online, is_active, sort_order) VALUES
  ('bank_transfer', 'Chuyển khoản ngân hàng', 'Chuyển khoản theo thông tin tài khoản hiển thị sau khi đặt hàng', 0, 1, 2),
  ('visa', 'Thẻ Visa / Mastercard', 'Xác nhận thanh toán thủ công', 0, 1, 3);
-- Lưu ý: VNPay đang ở sort_order 2 sẽ nằm sau các phương thức trên khi đổi thứ tự; không ảnh hưởng vì đang tắt.
UPDATE payment_methods SET sort_order = 4 WHERE code = 'vnpay';
