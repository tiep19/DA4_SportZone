# SportZone – Design system "Matchday"

## Nguyên tắc
Giấy ngà + mực đen + **một** màu nhấn cam đỏ cháy. Góc vuông (radius 0), đường kẻ mảnh thay bóng đổ,
chữ số tabular, tiêu đề chữ hoa condensed. Không gradient trang trí, không glassmorphism, không emoji.

## Token (đầu `public/assets/css/app.css`)
| Token | Giá trị | Dùng cho |
|---|---|---|
| `--paper` / `--paper-2` | #F4F2EC / #E9E6DC | nền trang / nền khung ảnh |
| `--ink` | #111111 | chữ, khối đậm, viền |
| `--accent` | #D93B12 | nút chính, điểm nhấn (tương phản 4.6:1 với chữ trắng) |
| `--accent-l` | #FF6A3D | điểm nhấn trên nền tối |
| `--mute`, `--line` | #625F57, #D3CFC3 | chữ phụ, đường kẻ |

Font (tự host, CSP không cho CDN): **Barlow Condensed** (tiêu đề), **Be Vietnam Pro** (nội dung).
Khu admin dùng cùng token, chỉ đảo màu bằng `body.sz-admin` trong `admin.css`.

## Component
- Icon: `resources/views/partials/icons.php` là sprite SVG. Dùng `<svg class="i"><use href="#i-ten"/></svg>`. Thêm icon = thêm một `<symbol>`.
- Nút: `.sz-btn` + `.sz-btn-primary | -dark | -ghost | -light`, cỡ nhỏ `.is-sm`.
- Form: `.sz-field`, `.sz-input`, `.sz-error`, `.sz-pw`, `.sz-alert`. Huy hiệu `.sz-badge.is-ok|warn|bad`.
- Khung ảnh: `.frame` (ảnh dùng `mix-blend-mode:multiply` nên ảnh thật nền trắng hòa vào nền giấy).
  Thay ảnh thật: chỉ cần thay file trong `public/uploads/`, không phải sửa CSS.
- Thẻ sản phẩm: `partials/product-card.php` + `.sz-grid` (thẻ đầu tiên tự phóng to khi có từ 5 thẻ).
- Lưới/section: `.sz-wrap`, `.sz-section`, `.sz-head`, `.eyebrow`.

## Ràng buộc đã giữ nguyên (không được đổi nếu không sửa test)
`class="sz-card"` (thẻ sản phẩm), `class="sz-sport"` (7), `class="sz-brand"` (4), class `hero-img`,
các hook JS `data-confirm`, `data-loading`, `data-toggle-password`, `data-tab`, `data-chart`, id `confirmModal`/`toastHost`.

## Đã chạm vào ngoài view/CSS/JS
`app/Helpers/functions.php`: hàm `stars()` giờ in SVG thay cho thẻ Font Awesome (logic giữ nguyên).
Font Awesome không còn được tải; thư mục `public/assets/vendor/fontawesome/` có thể xóa nếu muốn.
