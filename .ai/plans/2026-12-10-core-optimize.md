# Rà soát và tối ưu Core thương mại

- Ngày: 2026-12-10 · Yêu cầu: "rà soát lại dự án vanishop/ tiến hành improve, optimize lần lượt từng phần, tập trung từ core ecommerce trước"
- Trạng thái: Đang làm (đợt 1 xong)

## Phân tích

Đo số truy vấn từng luồng nóng bằng test tạm (`DB::enableQueryLog`, `Queue::fake()` để chỉ tính phần chạy trong request;
listener `ShouldQueue` chạy nền ở production). Đo hai cỡ dữ liệu (1 và 8 sản phẩm; 3 và 12 SKU một sản phẩm) để bắt N+1.

| Luồng | Truy vấn | Tăng theo N? |
|---|---|---|
| Trang chủ | 21 | không |
| Tìm kiếm `/tim-kiem` | 26 | không |
| Trang sản phẩm / API sản phẩm | 19 / 19 | không (3 → 12 SKU) |
| API danh sách sản phẩm | 20 | không |
| Thêm vào giỏ / xem giỏ / báo giá | 22 / 23 / 19 | không |
| Đặt hàng (2 dòng) | 79 → **77** | chỉ phần ghi (~5 ghi/dòng: tồn, biến động, giữ hàng, dòng đơn, chỉ mục tồn) |
| Admin: chi tiết đơn / danh sách đơn / danh sách SP / sửa SP | 19 / 13 / 25–29 / 49–50 | không |

Kết luận: đường đọc nóng của Core không có N+1; số truy vấn cố định theo cỡ dữ liệu. Không có `*_bench` nên chưa đo bằng
`vani:bench:measure`.

- Hợp đồng bị đụng: không (chỉ sửa private/Application; `FeeProviderContract` là bộ test, khẳng định giữ nguyên).
- Rủi ro: tạo hồ sơ khách song song — vẫn do unique `phone_active` + bắt `UniqueConstraintViolationException` lo.

## Các bước

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 1 | Đặt hàng: tra khách theo SĐT một lần (tách `createByPhone`) | `modules/Customer/Application/CustomerService.php` | `PlaceOrderQueriesTest` | ✅ |
| 2 | Đặt hàng: đóng giỏ dùng lại giỏ đã đọc (`convert`) | `modules/Cart/Application/CartService.php` | `PlaceOrderQueriesTest` | ✅ |
| 3 | PHPStan Checkout (5 lỗi tồn đọng): phí plugin kiểm bằng hàm nhận `mixed`; thuế phí đọc như thuế dòng; contract test kiểm từng phần tử | `FeeStage`, `TaxStage`, `Testing/FeeProviderContract` | `CheckoutFeesTest` (+ ca phần tử không phải Fee) | ✅ |
| 4 | Admin sửa sản phẩm: đồ thị tuỳ chọn (`option_types`, `product_options`, bản dịch) đọc 2–3 lần; `locations` 3 lần | Catalog/Inventory AdminQueries, `EloquentLocationRegistry` | test đếm truy vấn | ⬜ |
| 5 | Payload tích hợp `order.created`: `orders` đọc 3 lần, `order_lines` 2 lần (`find` + `lines` + `priceBreakdown`) | `Integration/Application/Listeners/PublishDomainEvents`, `Ordering/Application/EloquentOrderReader` | test đếm truy vấn | ⬜ |
| 6 | Listener sau đặt hàng đọc lại đơn theo id (thông báo, thanh toán COD): 3 lần | Notification, Payment | — | ⬜ cân nhắc (mỗi module đọc qua contract riêng) |
| 7 | Giữ hàng ghi từng dòng (biến động/giữ hàng chèn lẻ) | `Inventory/Application/ReservationService` | concurrency MySQL | ⏸ không làm: lợi ít với đơn 1–3 dòng, đụng bất biến tồn |

## Kiểm thử

`php artisan test --compact modules/Cart modules/Checkout modules/Customer modules/Ordering modules/Storefront custom/plugin`
(1221 pass) · `--testsuite=Architecture` (123 pass) · `--parallel` cả bộ (2738 pass, 3 skip) · PHPStan 9 module thương mại: 0 lỗi.

## Docs cần cập nhật

- Không (hành vi không đổi).

## Kết quả

Đợt 1: bước 1–3. Còn lại: 4, 5 (và cân nhắc 6).
