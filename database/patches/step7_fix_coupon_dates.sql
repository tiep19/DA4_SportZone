-- Sửa ngày hiệu lực của 6 mã giảm giá demo (bản seed cũ đặt ngược dấu: mã bị coi là chưa đến hạn / đã hết hạn).
-- Chạy một lần trong phpMyAdmin (chọn database sportzone_db) nếu bạn không cài lại DB bằng install.php --fresh.
UPDATE coupons SET starts_at = CONCAT(CURDATE() - INTERVAL 200 DAY, ' 00:00:00'), ends_at = CONCAT(CURDATE() + INTERVAL 365 DAY, ' 23:00:00') WHERE code IN ('WELCOME10','GIAM50K');
UPDATE coupons SET starts_at = CONCAT(CURDATE() - INTERVAL 30 DAY, ' 00:00:00'),  ends_at = CONCAT(CURDATE() + INTERVAL 120 DAY, ' 23:00:00') WHERE code = 'SPORT20';
UPDATE coupons SET starts_at = CONCAT(CURDATE() - INTERVAL 60 DAY, ' 00:00:00'),  ends_at = CONCAT(CURDATE() - INTERVAL 30 DAY, ' 23:00:00')  WHERE code = 'HETHAN';
UPDATE coupons SET starts_at = CONCAT(CURDATE() + INTERVAL 30 DAY, ' 00:00:00'),  ends_at = CONCAT(CURDATE() + INTERVAL 90 DAY, ' 23:00:00')  WHERE code = 'SAPDIENRA';
UPDATE coupons SET starts_at = CONCAT(CURDATE() - INTERVAL 30 DAY, ' 00:00:00'),  ends_at = CONCAT(CURDATE() + INTERVAL 90 DAY, ' 23:00:00') WHERE code = 'HETLUOT';
