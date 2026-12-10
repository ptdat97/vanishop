# Rà soát và tối ưu Core thương mại

- Ngày: 2026-12-10 · Yêu cầu: "rà soát lại dự án vanishop/ tiến hành improve, optimize lần lượt từng phần, tập trung từ core ecommerce trước"
- Trạng thái: Xong (đợt 1, 2, 3 — storefront, 4 — admin)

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
| Admin: chi tiết đơn / danh sách đơn / danh sách SP / sửa SP | 19 / 13 / 25–29 / 49–50 → **45–46** | không |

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
| 4 | Admin sửa sản phẩm: SKU dùng lại sản phẩm đang sửa (không nạp lại `products`, `product_options`, `option_types`, `product_option_values`: −4 truy vấn). `locations` đọc 2 lần (VariantStockFields tạo mới mỗi lần `tagged()`) — không làm: cần nhớ theo request + xoá khi kho đổi, chỉ để bớt 1 truy vấn Admin | `Catalog/Http/Controllers/Admin/ProductController::edit` | `ProductFormQueriesTest` | ✅ |
| 5 | Payload tích hợp `order.created`: `linesOf` + `priceBreakdowns` cùng nạp đơn/dòng (~3 truy vấn khoá chính, sau commit) | `Ordering/Application/EloquentOrderReader` | — | ⏸ không làm: `OrderReader` là `#[PluginApi]` — gộp cần method mới (đổi hợp đồng) hoặc cache trong reader (rủi ro dữ liệu cũ); lợi không đủ |
| 6 | Listener sau đặt hàng đọc lại đơn theo id (thông báo, thanh toán COD): 3 lần | Notification, Payment | — | ⏸ không làm: mỗi module đọc đơn qua contract của mình; truyền đơn qua event là đổi hợp đồng event |
| 7 | Giữ hàng ghi từng dòng (biến động/giữ hàng chèn lẻ) | `Inventory/Application/ReservationService` | concurrency MySQL | ⏸ không làm: lợi ít với đơn 1–3 dòng, đụng bất biến tồn |

## Đợt 3 — Storefront

Đo (cache trang `app` mặc định): trang công khai HIT 0 truy vấn; `/_vani/phien` 0–4. Chi phí thật ở trang không cache:
tìm kiếm (luôn BYPASS), lần MISS của danh mục/thương hiệu/sản phẩm, Storefront API, trang tài khoản. Số truy vấn mọi trang
không tăng theo số sản phẩm; nhưng thời gian dựng thẻ sản phẩm tăng mạnh theo số SKU — gần như toàn bộ là PHP (hydrate
model), SQL < 10%.

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 8 | Thẻ sản phẩm: giá trị tuỳ chọn của SKU đọc từ bảng nối, gắn model dùng chung (không eager load nhiều-nhiều: 1.536 → 576 model `OptionValue` cho 24 thẻ × 20 SKU); swatch lập chỉ mục SKU theo giá trị một lần; trang chi tiết không tính `colors` rồi bỏ. Dựng 24 thẻ × 20 SKU: **73 → 44 ms**, số truy vấn giữ nguyên | `Catalog/Application/Products/StorefrontProductQuery` | `ProductCardSummaryTest` (xanh trên code cũ) | ✅ |
| 9 | Trang tài khoản: token phiên xác thực 3 → 1 lần (route lồng `vani.customer-session` + `:required`; controller đọc khách theo id đã nhận diện — `SignedInCustomer` gộp hai method trùng của hai controller); GET tài khoản chạy trong `vani.read-only` (giỏ của khách đọc một lần). Tổng quan tài khoản: −4 truy vấn | `Customer/Http/Middleware/CustomerSession`, `Storefront/Application/SignedInCustomer`, `AccountController`, `AccountSettingsController`, `storefront-web.php` | `AccountPageQueriesTest` (đỏ trên code cũ) | ✅ |
| 10 | PHPStan tồn đọng: `ThemeSettings::fieldSchema` match thiếu nhánh — thêm `default` báo lỗi (không thu hẹp PHPDoc của `FieldDefinition` vì là `#[PluginApi]`) | `Storefront/Application/Theme/ThemeSettings` | test Theme | ✅ |
| 11 | Thẻ sản phẩm còn lại (~44 ms / 24 thẻ × 20 SKU): hydrate `Variant` + gallery, nạp giá trị tuỳ chọn + bản dịch, `summary` | Catalog | — | ⬜ đợt sau nếu cần (đo trên dữ liệu thật trước) |
| 12 | PDP khách đăng nhập khi tắt cache: 41 truy vấn (không trùng tham số) | Storefront | — | ⏸ mặc định cache `app` → HIT |

## Đợt 4 — Admin

Đo mọi trang GET của Admin Core (66 trang danh sách/form + trang chi tiết đơn, đổi trả, bảng giá) ở hai cỡ dữ liệu (2 và 12
sản phẩm/đơn/khách; đơn 2 và 12 dòng): số truy vấn **không đổi** ở mọi trang, 1–34 truy vấn, 1–11 ms; Admin không dùng
prop trì hoãn (đo một request là đủ). Truy vấn trùng còn lại đều nhỏ:

| # | Việc | Trạng thái |
|---|---|---|
| 13 | Danh sách khách: nhóm khách đọc 2 lần trong controller → dùng lại | ✅ `Customer/Http/Controllers/Admin/CustomerController` |
| 14 | PHPStan Core: 3 `array_values` thừa (mảng đã là list lúc chạy: spread vào `array_push`, spread khoá số, sau `usort`) | ✅ `Extension/Application/{Checkout/CheckoutFieldRegistry,Settings/SettingsAdmin,Storefront/AccountPageRegistry}`; PHPStan `modules/`: 0 lỗi |
| 15 | `locations` đọc trên mọi trang Admin (menu Giao hàng chế độ `auto` của Fulfillment) và lặp ở trang kho (StockQueries + LocationRegistry, khác kiểu dữ liệu) | ⏸ không làm: cần contract mới hoặc cache, chỉ 1 truy vấn nhỏ |
| 16 | Chi tiết đơn: `orders` 3 lần, `shipments` 2 lần — panel của Returns/Customer/Fulfillment tự đọc qua contract | ⏸ không làm: gộp cần đổi tham số hook panel |
| 17 | Tạo đổi trả: `orders` 2 lần (controller + `ReturnService::returnable`, method public dùng chung với storefront) | ⏸ không làm: trang ít dùng, 1 truy vấn |
| 18 | Bundle JS: thư viện nặng (`motion`, `swiper`, `photoswipe`, trình soạn thảo) đã tải theo nhu cầu; chunk dùng chung lớn nhất 184 kB | ⏸ phân tích sâu cần công cụ đo bundle (dependency mới — chờ duyệt) |
| 19 | PHPStan plugin còn 8 lỗi (`EInvoice`, `TrackingPixels`) | ⬜ đợt plugin |

## Kiểm thử

`php artisan test --compact modules/Cart modules/Checkout modules/Customer modules/Ordering modules/Storefront custom/plugin`
(1221 pass) · `--testsuite=Architecture` (123 pass) · `--parallel` cả bộ (2738 pass, 3 skip) · PHPStan 9 module thương mại: 0 lỗi.

## Docs cần cập nhật

- Không (hành vi không đổi).

## Kết quả

Đợt 1 (08a0d5d1): bước 1–3. Đợt 2: bước 4. Bước 5–7 không làm (lý do trong bảng).
