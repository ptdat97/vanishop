# Đặc tả: Thanh tiến độ miễn phí giao hàng (`vani.promotion-rules` 0.5.5)

> Trạng thái: **Implemented** 2026-10-14 (`vani.shipping-flat-rate` 1.1.0); **chuyển** 2026-12-09 sang `vani.promotion-rules` 0.5.5 (Core 0.5.193, Owner duyệt). Nguồn: plugin FreeShippingProgress 1.0.0 của VaniCommerce (Owner). Đợt: M1.

## 1. Mục tiêu

Cho khách thấy còn thiếu bao nhiêu để được miễn phí giao, khuyến khích mua thêm.

## 2. Thay đổi 2026-12-09: một nguồn là khuyến mãi

Trước đây `vani.shipping-flat-rate` có ngưỡng `free_over` riêng, chạy song song với hệ khuyến mãi (không ngân sách, không lịch, không quy tắc cộng dồn, mã freeship cộng đè lên). Nay:

- Miễn phí giao theo ngưỡng = **khuyến mãi tự động** action `free_shipping` + rule `min_order_subtotal` (`vani.promotion-rules`). `vani.shipping-flat-rate` 1.3.0 bỏ `free_over`.
- Core (0.5.193) trả **gợi ý khuyến mãi suýt đạt** (`PromotionResult::$hints`, `PromotionHint`) — khuyến mãi tự động chưa áp dụng vì thiếu một khoản tiền (rule có `ExplainsIneligibility` trả `shortfall`). Giỏ (`GET /carts/{id}`, `/me/cart`, trang giỏ Blade) và báo giá có `promotion_hints` + `shipping_discount`.
- Thanh tiến độ ở `vani.promotion-rules`, đọc hai trường đó — không tự tính ngưỡng, nên luôn khớp phí giao thật.
- Không chuyển dữ liệu: cửa hàng đang dùng `free_over` tạo khuyến mãi tương ứng (seeder demo tạo sẵn "Miễn phí giao đơn từ 500.000 ₫").

## 3. Hành vi

- Chưa đạt: có gợi ý `target = shipping` → `remaining` = `shortfall` nhỏ nhất, `percent = min(99, floor(tiền hàng / (tiền hàng + remaining) × 100))`, thông báo "Hãy thêm {amount}…".
- Đã đạt: không còn gợi ý phí giao và `shipping_discount > 0` → 100%, thông báo đã đạt.
- Không hiện: tắt, giỏ trống, hoặc không có khuyến mãi phí giao tự động nào (không gợi ý, không giảm).
- Tiền hàng để tính phần trăm: trang giỏ — tạm tính giỏ; thanh toán — tiền hàng sau giảm giá. Số còn thiếu do rule tính (theo `basis` của rule, mặc định sau giảm giá).
- Gợi ý chỉ có khi báo giá có phí giao dương (bước phí giao chạy với phương thức đầu tiên khi khách chưa chọn).
- Trang sản phẩm: **bỏ** dòng "Miễn phí vận chuyển cho đơn từ …" (trang có cache, không có giỏ; ngưỡng nay nằm trong điều kiện khuyến mãi). `GET /store` không còn `plugins.vani.shipping-flat-rate`.

## 4. Dữ liệu

Không có bảng; cấu hình của plugin.

## 5. Cấu hình (`vani.promotion-rules`)

| Khoá | Kiểu | Mặc định |
|---|---|---|
| `progress_enabled` | bool | bật |
| `progress_message_pending.<locale>` | chuỗi, bắt buộc có `{amount}` | "Hãy thêm {amount} để được miễn phí vận chuyển" |
| `progress_message_achieved.<locale>` | chuỗi | "Tuyệt vời! Đơn hàng của bạn đã được miễn phí vận chuyển" |
| `progress_color` | `#rrggbb` | màu nhấn của theme |
| `progress_on_cart`, `progress_on_checkout` | bool | bật, bật |

Cài đặt `progress_*` cũ ở namespace `vani.shipping-flat-rate` không được chuyển.

## 6. Extension point

| Nhu cầu | Extension point | Có sẵn? |
|---|---|---|
| Số còn thiếu / đã đạt | `promotion_hints`, `shipping_discount` của giỏ và báo giá (Core 0.5.193) | ✅ |
| Hiển thị giỏ / thanh toán | Slot `vani.storefront.cart.after`, `vani.storefront.checkout.contact_before` | ✅ |
| Storefront ngoài (G52) | `StorefrontEnricher` `cart`, `quote` → `extensions["vani.promotion-rules"].free_shipping_progress`; slot Blade in cùng dữ liệu | ✅ |
| Cấu hình | `settings()` | ✅ |

## 7. Tiêu chí chấp nhận

1. Khuyến mãi tự động freeship đơn từ 500.000 ₫, giỏ 300.000 ₫ → còn thiếu 200.000 ₫, 60%; giỏ 600.000 ₫ → đã đạt, phí giao 0 ở báo giá.
2. Giảm giá làm tiền hàng tụt dưới ngưỡng → thanh tiến độ và phí giao cùng đổi (một nguồn số liệu).
3. Không có khuyến mãi freeship tự động hoặc tắt `progress_enabled` → không có khối.
4. Thông báo thiếu `{amount}` bị từ chối khi lưu cấu hình.
