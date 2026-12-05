---
paths:
  - 'modules/*/Http/**'
  - 'docs/api/**'
---

# HTTP and API

## Controller mỏng
Authorize → validate → gọi Application → trả response. Không query trong controller (R9/D4). Validate inline hay FormRequest: theo controller đang sửa; hành động có cả Blade và Storefront API phải dùng **cùng một FormRequest và cùng service** (AF1, L45 — `StorefrontApiFirstTest`). Dữ liệu trang Blade GET tính trong presenter/service mà controller API cũng dùng, không tính riêng trong controller web; khoá mới khai nguồn ở `STOREFRONT_VIEW_DATA` (AF3, 0.5.168).

## Storefront API v1
Route ở `modules/*/Http/routes/storefront-api.php`. JSON `snake_case`, tiền là object `{amount, currency, formatted}`, ID: giỏ/đơn/thanh toán/đổi trả/khách dùng `public_id` (ULID), catalog và mục con của tài nguyên đã có quyền dùng ID số (`docs/06-api/api.md` §2), phân trang `meta.page/per_page/total`, lỗi theo `docs/06-api/api.md` §2. Response do Presenter/DTO của Application dựng, không trả model, không API Resource. Trong `v1` chỉ thêm trường/endpoint tuỳ chọn. Đổi bề mặt → tăng `vanishop.version`, CHANGELOG-extension, `storefront-api.snapshot`, `docs/api/openapi/storefront-v1.json`.

## Idempotency và rate limit
Request tạo tài nguyên (đặt hàng, đổi/trả, hoàn tiền, vận đơn) nhận `Idempotency-Key` (ADR-014). Giữ rate limiter sẵn có (`Modules\Shared\Http\RateLimits`), không tự đặt mới.

## Integration API
Route `modules/Integration/Http/routes/integration-api.php`; quyền theo scope của client. Payload event khớp `docs/api/schemas/` (`PayloadSchemaTest`), route khớp `docs/api/openapi/integration-v1.json` (`IntegrationApiContractTest`).

## Test mỗi endpoint
Thành công, validation, quyền (401/403), idempotency nếu có.
