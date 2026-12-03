---
name: vani-api-development
description: "Add or change VaniShop HTTP API surface: Storefront API v1 (/api/storefront/v1, routes storefront-api.php), Integration API (integration-api.php, outbound/inbound payload schemas), admin JSON endpoints and webhooks. Use when adding endpoints or fields, changing response shapes, pairing a storefront Blade action with its API endpoint, or touching docs/api OpenAPI and JSON schemas. Covers contract snapshots, versioning, idempotency and endpoint tests."
---

# Phát triển API

Tài liệu gốc: [api](../../../docs/06-api/api.md) (quy ước §2, versioning §6, kiểm thử §7), [ADR-044 API-first](../../../docs/19-adr/ADR-044-storefront-api-first.md), OpenAPI `docs/api/openapi/*.json`, schema `docs/api/schemas/`. Luật theo đường dẫn: `.ai/rules/http-api.md`.

## 1. Phân loại

| Nhóm | Route | Xác thực | Hợp đồng khoá bằng |
|---|---|---|---|
| Storefront API v1 | `modules/{Storefront,Customer}/Http/routes/storefront-api.php`, plugin `Http/routes/storefront-api.php` | Khách / token / phiên cùng nguồn | `storefront-api.snapshot`, `storefront-v1.json` |
| Integration API | `modules/Integration/Http/routes/integration-api.php` | Scope của client | `integration-v1.json`, `PayloadSchemaTest`, `IntegrationApiContractTest` |
| Webhook | `*/Http/routes/webhooks.php` | Chữ ký | Contract test của gateway/carrier |
| JSON cho Admin | route admin | Permission (`Gate`) | Feature test |

## 2. Thiết kế endpoint

- Có endpoint tương tự chưa? `php artisan route:list --path=api/storefront/v1`. Mở rộng endpoint sẵn có bằng trường tuỳ chọn trước khi thêm endpoint mới.
- Logic ở Application (Presenter/DTO dựng mảng response, vd. `Storefront\Application\*Presenter`); controller mỏng; không trả model, không API Resource.
- Đầu vào: FormRequest. Có trang Blade làm cùng việc → **cùng FormRequest, cùng service** (`StorefrontApiFirstTest` có bảng cặp Blade ↔ API — cập nhật bảng đó khi thêm cặp).
- Quy ước: `snake_case`, tiền là object, `public_id`, phân trang `meta`, mã lỗi theo api §2, `X-Correlation-Id`.
- Tạo tài nguyên: `Idempotency-Key` (`IdempotencyStore`). Cache trang: GET công khai cho khách vãng lai đi qua cache theo tag — dữ liệu cá nhân không được lọt vào.
- `v1` chỉ thêm tuỳ chọn; phá vỡ → `v2` song song.

## 3. Hợp đồng

Theo `.ai/workflows/contract-changes.md`: tăng `vanishop.version`, mục CHANGELOG-extension, cập nhật OpenAPI/schema, `VANI_UPDATE_API_SNAPSHOT=1` rồi xem diff snapshot.

## 4. Kiểm thử

Mỗi endpoint: thành công (kiểm shape JSON), validation (422 + mã lỗi), xác thực/quyền (401/403), idempotency (gửi lặp cùng key trả cùng kết quả, không tạo hai lần), không lộ ID tự tăng. Chạy test của module + `--testsuite=Architecture`.
