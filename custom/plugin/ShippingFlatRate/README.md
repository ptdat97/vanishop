# vani.shipping-flat-rate

Plugin hệ thống ([ADR-029](../../../docs/19-adr/ADR-029-commerce-microkernel.md)): `"bundled": true` — `php artisan vani:install` tự cài + bật.

Phí giao cố định (phương thức `standard`), tuỳ chọn phụ phí theo khối lượng. Cấu hình tại Admin → Cài đặt → Plugin → `vani.shipping-flat-rate`.

Phí nhập bằng tiền tệ của cửa hàng: đơn dùng tiền tệ khác không có phương thức này, cần plugin phí giao quốc tế ([ADR-061](../../../docs/19-adr/ADR-061-cross-border-markets.md) đợt 4).

Tắt được khi đã có plugin khác cùng extension point đang bật; Extension từ chối tắt implementation cuối cùng của extension point bắt buộc.

## Miễn phí giao theo ngưỡng (1.3.0)

Bỏ ngưỡng `free_over` (và thanh tiến độ 1.1.0): miễn phí giao là **khuyến mãi tự động** "Miễn phí vận chuyển" + điều kiện "đơn tối thiểu" của `vani.promotion-rules` (Admin → Khuyến mãi) — cùng hệ khuyến mãi với mã giảm giá, có ngân sách, lịch chạy, cộng dồn. Thanh tiến độ chuyển sang `vani.promotion-rules` 0.5.5, đọc gợi ý "suýt đạt" của Core (`promotion_hints`, Core 0.5.193).

- Nâng từ 1.2.x: cài đặt `free_over`, `progress_*` cũ còn trong DB không còn tác dụng. Cửa hàng đang dùng ngưỡng: tạo khuyến mãi tự động `free_shipping` với điều kiện `min_order_subtotal` = ngưỡng cũ, bật `vani.promotion-rules`.
- Trang sản phẩm không còn dòng "Miễn phí vận chuyển cho đơn từ …" (`GET /store` không còn `plugins.vani.shipping-flat-rate`).
