# vani.promotion-rules

Plugin cung cấp điều kiện và cách tính giảm giá qua `vani.promotion.rules` và `vani.promotion.actions`.

## Các điều kiện hỗ trợ

| Mã (`type`) | Tên | Cấu hình mẫu | Ý nghĩa |
|---|---|---|---|
| `min_order_subtotal` | Giá trị đơn tối thiểu | `{"min_subtotal": 500000, "basis": "after_discount"}` | Tổng giá trị các dòng ứng viên phải đạt mức tối thiểu. `basis` (0.5.4): `after_discount` (mặc định) trừ phần đã giảm trước khuyến mãi này — khuyến mãi xét trước (priority cao hơn), và ở ưu đãi phí giao là toàn bộ giảm tiền hàng; `before_discount` tính trên thành tiền theo giá bán |
| `min_quantity` | Số lượng sản phẩm tối thiểu | `{"min_quantity": 3}` | Tổng số lượng sản phẩm ứng viên phải đạt mức tối thiểu |
| `in_collections` | Thuộc bộ sưu tập | `{"collection_ids": [4, 9]}` | Chỉ giảm cho sản phẩm thuộc ít nhất một bộ sưu tập chỉ định (đang hiển thị). So theo id: đổi slug không ảnh hưởng |
| `in_brands` | Thuộc thương hiệu | `{"brand_ids": [2]}` | Chỉ giảm cho sản phẩm của thương hiệu chỉ định (đang hiển thị) |
| `in_products` | Thuộc sản phẩm | `{"product_ids": [12, 15]}` | Chỉ giảm cho các sản phẩm chỉ định (mọi size/màu) |
| `in_categories` | Thuộc danh mục | `{"category_ids": [3]}` | Chỉ giảm cho sản phẩm thuộc danh mục chỉ định, kể cả danh mục con |
| `exclude_on_sale` | Không áp cho hàng đang giảm giá | `{}` | Bỏ dòng có giá sale/thành viên hoặc giá gạch |
| `first_order_only` | Đơn hàng đầu tiên | `{"scope": "brand"}` | Chỉ áp dụng nếu khách chưa từng có đơn hợp lệ nào (không tính huỷ) |

## Cách tính giảm giá

| Mã | Cấu hình mẫu trong Admin |
|---|---|
| `buy_x_get_y` | `{"buy_product_ids":[12],"buy_quantity":2,"get_product_ids":[15],"get_quantity":1,"basis_points":10000,"max_applications":1}` |
| `free_shipping` | `{"shipping_methods":["standard"],"max_shipping_fee":50000,"max_discount":20000}` |

- **Mua X nhận Y.** Khách thêm cả X và Y vào các dòng được chọn của giỏ. Có thể dùng chung sản phẩm cho hai nhóm, mỗi đơn vị chỉ đếm vào một nhóm. Engine chọn Y rẻ nhất trong các lựa chọn vẫn dành đủ X, sau đó giảm theo `basis_points` và trần giảm giá của cửa hàng. Dùng `10000` để đề xuất giảm toàn bộ giá Y. Bỏ `max_applications` để áp dụng cho mọi bộ đủ điều kiện. Khi huỷ một phần, engine kiểm tra lại với cấu hình đã lưu lúc đặt đơn.
- **Miễn phí giao.** Bỏ `shipping_methods` để áp cho mọi phương thức. Bỏ `max_shipping_fee` để áp cho mọi mức phí. `max_discount` (0.5.6): giảm tối đa X ₫ (bỏ = miễn phí toàn bộ phí giao). Mã có action này là **mã giảm phí giao** (Core 0.5.194): mỗi đơn tối đa một mã giảm phí giao và một mã giảm giá sản phẩm. Có thể ghép thêm rule `min_order_subtotal` để xét ngưỡng tiền hàng sau giảm giá (mặc định) hoặc trước giảm (`basis`). Plugin giảm phí khi đã có cước giao dương.
- Khi tạo ưu đãi giảm theo sản phẩm của Core, thêm rule `in_products` hoặc `in_collections` để chọn nhóm hàng.

## Cách cài & kích hoạt

```bash
php artisan vani:plugin:install vani.promotion-rules
php artisan vani:plugin:enable vani.promotion-rules
```

Nếu plugin đã được cài, chạy `php artisan vani:plugin:upgrade vani.promotion-rules` để nâng lên 0.5.1.

Khi được bật, các điều kiện và cách tính giảm giá tự động xuất hiện trong form tạo/sửa khuyến mãi tại trang Admin.

## Kiểm tra lại khi khách bớt hàng (0.2.0, Core 0.3.31)

`min_order_subtotal`, `min_quantity`, `in_collections`, `in_brands` implement `CartContentRule`: khi nhân viên huỷ một phần với nguyên nhân "khách yêu cầu bớt hàng", Core kiểm tra lại các rule này trên phần hàng còn lại và thu hồi ưu đãi không còn đủ điều kiện. `first_order_only` không được kiểm tra lại (đơn đã tồn tại thì luôn "không còn là đơn đầu tiên").

## Gợi ý "mua thêm" (0.5.0, Core 0.5.109)

`min_order_subtotal` và `min_quantity` implement `ExplainsIneligibility`: mã bị từ chối vì chưa đủ ngưỡng mang câu "Mua thêm 120.000 ₫ để dùng ưu đãi." (số tiền/số lượng còn thiếu, tính trên các dòng đã qua rule đứng trước). Đặt rule phạm vi (`in_products`, `in_categories`, `in_brands`, `in_collections`, `exclude_on_sale`) **trước** rule ngưỡng để ngưỡng tính trên hàng được giảm. `in_products`, `in_categories`, `exclude_on_sale` là `CartContentRule`.

## Thanh tiến độ miễn phí giao (0.5.5, Core 0.5.193)

Chuyển từ `vani.shipping-flat-rate` (1.3.0 bỏ ngưỡng `free_over`). Miễn phí giao theo ngưỡng = khuyến mãi **tự động** action `free_shipping` + rule `min_order_subtotal`. Thanh tiến độ ở trang giỏ (slot `cart.after_lines`) và thanh toán (`checkout.contact_before`) đọc `promotion_hints` (gợi ý suýt đạt, `target = shipping`) và `shipping_discount` của giỏ/báo giá — không tự tính ngưỡng nên khớp phí giao thật. Storefront ngoài đọc thanh dựng sẵn ở `extensions["vani.promotion-rules"].free_shipping_progress` của `GET /carts/{id}`, `/me/cart` và báo giá ([openapi.json](openapi.json)); không có khoá = không hiện. Cấu hình (Admin → Cài đặt → `vani.promotion-rules`): bật/tắt, vị trí giỏ/thanh toán, màu `#rrggbb`, thông báo theo ngôn ngữ (bắt buộc có `{amount}`). [Đặc tả](../../../docs/05-plugin/specs/free-shipping-progress.md).
