-- Gán đối tượng tự động cho sản phẩm còn trống, dựa trên từ khóa trong tên sản phẩm.
-- Chỉ đụng tới sản phẩm đang NULL; sản phẩm đã gán tay không bị thay đổi.
-- Chạy một lần sau step11_add_target_gender.sql. Nên kiểm tra lại trong admin vì đây chỉ là đoán theo tên.
-- Thứ tự quan trọng: trẻ em trước, rồi nữ, rồi nam (tên "Women" không bị gán thành Nam).
UPDATE products SET target_gender = 'kids'
 WHERE target_gender IS NULL
   AND (CONCAT(' ', LOWER(name), ' ') LIKE '% trẻ em %' OR CONCAT(' ', LOWER(name), ' ') LIKE '% bé %'
        OR CONCAT(' ', LOWER(name), ' ') LIKE '% kids %' OR CONCAT(' ', LOWER(name), ' ') LIKE '% junior %');

UPDATE products SET target_gender = 'women'
 WHERE target_gender IS NULL
   AND (CONCAT(' ', LOWER(name), ' ') LIKE '% nữ %' OR CONCAT(' ', LOWER(name), ' ') LIKE '% women %'
        OR CONCAT(' ', LOWER(name), ' ') LIKE '% woman %');

UPDATE products SET target_gender = 'men'
 WHERE target_gender IS NULL
   AND (CONCAT(' ', LOWER(name), ' ') LIKE '% nam %' OR CONCAT(' ', LOWER(name), ' ') LIKE '% men %'
        OR CONCAT(' ', LOWER(name), ' ') LIKE '% man %');
