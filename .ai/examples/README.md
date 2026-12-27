# Ví dụ thật trong repo

Bắt chước các file này thay vì viết theo trí nhớ. Chỉ dẫn đường dẫn — không chép code (code là nguồn sự thật, bản chép sẽ lỗi thời).

## Core module

| Muốn làm | Xem | Điểm cần học |
|---|---|---|
| Thao tác hàng loạt trên Admin (chọn nhiều hoặc dán mã) | `modules/Fulfillment/Application/BulkShipmentStatus.php`, `ShipmentController::bulkStatus`, `modules/Fulfillment/resources/js/Pages/Shipments/Index.vue` | Gọi lại service đơn lẻ (không viết luồng song song), khoá idempotency ổn định, bỏ qua và báo lại mục không làm được, giới hạn số lượng |
| Controller Admin mỏng + trang Inertia | `modules/Fulfillment/Http/Controllers/Admin/ShipmentController.php` (`index`, `bulkHandOver`) + `Application/AdminQueries.php` | `Gate::authorize`, query ở `AdminQueries`, flash bằng khoá dịch, cờ quyền trong props |
| State machine trong Domain | `modules/Fulfillment/Domain/ShipmentStatus.php` (`canMoveTo`) | Enum thuần, không framework |
| Hook chặn có lý do | `modules/Ordering/hooks.php`, dùng: `custom/plugin/CodRiskGuard/CodRiskGuardServiceProvider.php` (`onValidate('vani.order.before_confirm')`) | Hook khai báo trong registry; plugin trả lỗi, Core quyết định |
| Bộ contract test cho extension point | `modules/Payment/Testing/PaymentGatewayContract.php`, `modules/Fulfillment/Testing/ShippingCarrierContract.php` | `define()` chạy được cho mọi implementation |
| Cặp Blade ↔ Storefront API dùng chung đầu vào | `modules/Storefront/Http/Controllers/{Web,Api}/CartController.php` + `Http/Requests/CartLineRequest.php` | R37/AF1: một FormRequest, một service |
| Idempotency trên API | `modules/Storefront/Http/Controllers/Api/CheckoutController.php` → `modules/Checkout/Application/CheckoutService.php` | Controller đọc header `Idempotency-Key`, service dùng `IdempotencyStore` |
| README module (bảng sở hữu) | `modules/Fulfillment/README.md` | D5: liệt kê đủ bảng |

## Plugin

| Muốn làm | Xem | Điểm cần học |
|---|---|---|
| Plugin nhỏ (một hook + cấu hình) | `custom/plugin/CodRiskGuard/` | Manifest, provider, `Resources/lang`, test feature |
| Plugin nghiệp vụ đủ lớp (Admin, Storefront API, bảng riêng, schema) | `custom/plugin/Bundles/` | `Http/routes/{admin,pages,storefront-api}.php`, `openapi.json`, `schemas/`, bảng `plg_*`, `hooks.php` cho plugin khác |
| Plugin implement contract Core + chạy contract test | `custom/plugin-base/BankTransfer/Tests/Feature/BankTransferPluginTest.php`, `custom/plugin/Bundles/Tests/Feature/BundleContractsTest.php` | `…Contract::define(...)` |
| Đề xuất sửa Core khi thiếu điểm mở rộng | Ví dụ `vani.bundles` trong [plugin-system §10a](../../docs/05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core) | Bảng đề xuất, Core trước plugin sau |
| Ghi CHANGELOG khi đổi API | Các mục đầu [CHANGELOG-extension](../../docs/04-extension/CHANGELOG-extension.md) | Version, phá vỡ, "Plugin cần cập nhật" |

## Test

| Muốn làm | Xem |
|---|---|
| Feature test luồng nghiệp vụ Admin (thành công, bỏ qua, validation, 403) | `modules/Fulfillment/Tests/Feature/FulfillmentFlowTest.php` (các test `bulk-push`, `bulk-hand-over`, `bulk-status`) |
| Concurrency trên MySQL | `tests/Concurrency/ReservationConcurrencyTest.php`, `CheckoutConcurrencyTest.php` |
| Arch test dạng `it()` quét mã nguồn | `tests/Architecture/ModuleBoundaryTest.php` |
| Browser test Admin | `tests/Browser/` |
