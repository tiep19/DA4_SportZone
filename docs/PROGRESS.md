# Tiến độ Đồ án 4

| Bước | Nội dung | Trạng thái |
|---|---|---|
| 0 | Môi trường: `tools/check_env.php`, `.env`, `.htaccess`, bat cài đặt | Xong, đã kiểm thử trên Apache + mod_php |
| 1 | Database 47 bảng, seed tham chiếu + demo, ERD, `sportzone_full.sql` | Xong, đã kiểm thử |
| 2 | Core MVC: Router, Session, CSRF, Validator, View, ErrorHandler, toast, modal xác nhận, loading, skeleton | Xong, đã kiểm thử |
| 3 | Đăng ký/đăng nhập/đăng xuất, quên và đặt lại mật khẩu, hồ sơ, đổi mật khẩu, RBAC, Admin layout + Dashboard (dữ liệu thật + Chart.js) | Xong, 75 kiểm tra tự động đạt |
| – | Trang chủ lấy dữ liệu từ MySQL (banner, môn thể thao, 4 nhóm sản phẩm, thương hiệu, in áo, đánh giá, thông tin cửa hàng) | Xong |
| 4 | Admin catalog: danh mục (2 cấp), thương hiệu, môn thể thao, màu, size; sản phẩm (tạo/sửa/đăng bán/ẩn/nổi bật, xóa mềm + thùng rác + khôi phục); **biến thể** (tạo hàng loạt size × màu, SKU tự sinh, tồn đầu ghi sổ kho, giá riêng/KM, ngưỡng cảnh báo, bật/tắt/xóa có ràng buộc); ảnh sản phẩm (upload nhiều ảnh, kiểm tra nội dung thật + mã hóa lại bằng GD, ảnh chính, gán màu, đổi thứ tự, xóa); thông số kỹ thuật. Phân quyền backend `catalog.manage`, `products.view/manage`, `variants.manage`. Kèm quản lý **banner trang chủ** `/admin/banners` (upload ảnh ≥1200 px, thứ tự, bật/tắt, hẹn giờ hiển thị, liên kết nội bộ; quyền `settings.manage`) | Xong, 368 kiểm tra tự động đạt |
| 5 | Danh mục `/products`, lọc nhiều điều kiện (nhóm, môn, hãng, size, màu, giá, giảm giá, còn hàng), tìm kiếm không dấu + gợi ý ở header, sắp xếp, phân trang (`features.catalog` đã bật) | Xong, 91 kiểm tra tự động đạt |
| 6 | Chi tiết sản phẩm `/products/{slug}`: gallery đổi theo màu, chọn màu/size, giá + tồn kho theo biến thể, bảng size, thông số, bảo hành, đánh giá, sản phẩm liên quan, JSON-LD (`features.product_detail` đã bật). Nút "Thêm vào giỏ" đã nối ở Bước 7 | Xong, 101 kiểm tra tự động đạt |
| 7 | Giỏ hàng (khách vãng lai + thành viên, gộp giỏ khi đăng nhập), mã giảm giá, phí giao (freeship theo ngưỡng, nhận tại cửa hàng), đặt hàng COD bằng transaction: khóa dòng, trừ kho + sổ kho, snapshot đơn, lượt dùng mã, rollback khi lỗi (`features.cart` đã bật) | Xong, 181 kiểm tra tự động đạt |
| 8 | Admin quản lý đơn (lọc, tìm kiếm, phân trang, chi tiết, vòng đời pending→confirmed→processing→shipping→delivered, hủy có lý do + hoàn kho/sổ kho/lượt bán/lượt dùng mã, giao xong tự ghi đã thu COD) và quản lý kho (tồn, cảnh báo, nhập kho, kiểm kê, sổ kho); phân quyền ở backend theo `orders.*`, `inventory.*` | Xong, 240 kiểm tra tự động đạt |
| 9 | In áo theo yêu cầu (`features.custom_design`): trang giới thiệu + 6 mẫu, trình thiết kế Canvas 2D (mặt trước/sau/tay áo, màu, cổ áo, chất liệu, tên đội, tên/số, logo, giá tham khảo), lưu thiết kế + ảnh xem trước PNG + upload logo an toàn, gửi yêu cầu báo giá (danh sách cầu thủ/size/số lượng), khách đồng ý/hủy báo giá, admin xem xét → báo giá → sản xuất → hoàn thành / từ chối | Xong, 319 kiểm tra tự động đạt |
| 10 | Yêu thích (nút ♥ trên thanh menu và trang sản phẩm, trang danh sách), đánh giá sản phẩm (chỉ khách đã nhận hàng, admin duyệt/ẩn/phản hồi), đơn hàng của khách, đổi trả (7 ngày) và bảo hành từng sản phẩm (30 ngày), admin xử lý yêu cầu. **Chưa làm:** sổ địa chỉ giao hàng. Đã bỏ bản đồ theo quyết định của nhóm. | Phần lớn xong, kiểm tra thủ công trên web đạt |
| 11 | Báo cáo `/admin/reports` (doanh thu đơn đã giao, số đơn theo trạng thái, top sản phẩm bán chạy) và xuất CSV đơn hàng theo kỳ, tồn kho hiện tại. CSV có BOM UTF-8, chống CSV injection. Quyền `reports.view`. | Xong, kiểm tra thủ công trên web đạt |
| 12 | Kiểm thử tổng, tối ưu, tài liệu, nội dung bảo vệ | Chưa làm |

**Lưu ý:** thẻ sản phẩm ở trang chủ và danh mục chưa bấm vào được (chi tiết sản phẩm ở bước 6) và các mục menu admin còn lại ghi "Sắp có" – đây là chủ ý, không phải liên kết hỏng.
