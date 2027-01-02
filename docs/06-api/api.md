# API

> Trạng thái: **Partially Implemented**. Storefront API và Integration API có route đang hoạt động; Admin API vẫn là thiết kế. Các bảng dưới đây mô tả hợp đồng hiện có, không phải toàn bộ API surface. Quyết định: [ADR-010](../19-adr/ADR-010-api-versioning.md), [ADR-014](../19-adr/ADR-014-idempotency.md).

## 1. Ba nhóm API

| Nhóm | Prefix | Người dùng | Xác thực |
|---|---|---|---|
| **Storefront API** | `/api/storefront/v1` | Web storefront (phần động), mobile app, Zalo Mini App | Một cửa hàng: **không** cần header kênh ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)); header tuỳ chọn `X-Vani-Source` (`web`/`app`/`zalo`) ghi nguồn đơn; ngôn ngữ mặc định `vi`, đổi bằng header `X-Vani-Locale` (`vi`/`en`), **không** theo `Accept-Language` của trình duyệt; khách đăng nhập dùng Customer Bearer token hoặc session cookie |
| **Admin API** | `/api/admin/v1` | Công cụ nội bộ, POS, script vận hành (Admin UI dùng Inertia qua route web, **không** cần API này) | Chưa triển khai; Admin hiện xác thực qua guard `staff` và web session |
| **Integration API** | `/api/integration/v1` và `/api/integrations/{system}/webhooks` | Integration Client (ERP/POS khi được cấu hình), đối tác | Client credentials (API key + secret, HMAC chữ ký), IP allowlist tuỳ hệ thống |

Hợp đồng **OpenAPI 3.1**: Storefront API ở [`docs/api/openapi/storefront-v1.json`](../api/openapi/storefront-v1.json) — cả request (tham số path/query, header `X-Vani-Locale`/`X-Vani-Source`/`Idempotency-Key`, `requestBody` theo luật validate thật; từ 0.5.151) lẫn response (schema `docs/api/schemas/storefront/*.json`). `StorefrontApiContractTest` kiểm response thật khớp schema và khoá đầu vào route validate khớp đầu vào OpenAPI khai báo (ADR-044), Integration API ở [`docs/api/openapi/integration-v1.json`](../api/openapi/integration-v1.json). Admin API chưa triển khai.

**Client ngoài dùng một file duy nhất:** `custom/plugin/api/storefront-v1.json` (repo `vanishop-plugins`), gồm Storefront API của Core và mọi plugin, không có `$ref` ra ngoài. File do `php artisan vani:api:spec` ghép, không sửa tay ([ADR-065](../19-adr/ADR-065-unified-storefront-api.md)). Cách plugin đóng góp: [plugin-system §10b](../05-plugin/plugin-system.md#10b-storefront-api-first-cho-plugin-adr-044).

## 2. Quy ước chung

- JSON, `snake_case`, UTF-8. Thời gian ISO-8601 theo múi giờ cửa hàng, có offset (`2026-09-28T10:15:00+07:00`); client tự định dạng hiển thị. Map theo khoá (id → giá trị) luôn là object, rỗng là `{}`.
- Hợp đồng Storefront API bị khoá bằng `tests/Architecture/storefront-api.snapshot`: đổi trường/thao tác phải cập nhật snapshot và ghi [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md); tăng version Core khi phát hành ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)).
- **Tiền** trả về dạng object: `{ "amount": 1250000, "currency": "VND", "formatted": "1.250.000 ₫" }`.
- ID theo loại tài nguyên (Owner chốt 2026-12-04, gap G12 của `vanishop-nextjs`): tài nguyên gắn với khách hoặc giao dịch — giỏ, đơn, khoản thanh toán, yêu cầu đổi trả, khách — dùng `public_id` (ULID, chuỗi 26 ký tự), **không** lộ ID tự tăng vì đoán được số lượng và dò được. Dữ liệu catalog công khai (sản phẩm, biến thể, giá trị tuỳ chọn, ảnh, danh mục, thương hiệu) và mục con chỉ truy cập được qua tài nguyên cha đã có quyền (dòng giỏ, dòng đơn, địa chỉ trong sổ địa chỉ của khách) dùng ID số. Kiểu từng trường theo schema trong `docs/api/schemas/storefront/`.
- Phân trang: **Storefront API** dùng `?page=&per_page=` → `{ data: [...], meta: { page, per_page, total } }`; **Integration API** (feed) dùng cursor `?cursor=...&limit=` → `meta.next_cursor`.
- **Cache (0.5.102, [ADR-051](../19-adr/ADR-051-tagged-page-cache.md) đợt 4):** GET `categories`, `brands`, `collections`, `collections/{slug}`, `products`, `products/{slug}`, `store`, `menus/{location}`, `pages/home` của **khách vãng lai** dùng chung cache trang (cùng tag, xoá theo lô ~1 phút). Có `Authorization` hoặc khách đăng nhập qua phiên cùng nguồn thì không dùng bản chung (`X-Vani-Cache: BYPASS`). Response có `ETag`; gửi `If-None-Match` khớp → `304`. Giá công khai: `Cache-Control: private, no-cache` — trình duyệt giữ bản cũ nhưng luôn hỏi lại, không đổi thì nhận `304`; ẩn giá hoặc phản hồi riêng của khách: `private, no-store`. `Vary: Accept-Encoding, X-Vani-Locale, X-Vani-Market`. Chế độ `cdn`: `Cache-Control: public, s-maxage` + `Cache-Tag` chỉ khi giá công khai. Không cache: `search/suggestions`, `products?q=`, giỏ, đơn, `me/*`.
- Lọc/sắp xếp của Storefront API theo tham số riêng từng endpoint (vd. `/products?brand=…&sort=price_asc`), không dùng cú pháp `filter[…]`.
- Response là mảng do Presenter/DTO của Application layer dựng (`Storefront\Application\*Presenter`, `ProductViews`), không trả model thô; không dùng Eloquent API Resource.
- **Storefront API-first** ([ADR-044](../19-adr/ADR-044-storefront-api-first.md)): mọi tính năng storefront có endpoint ở đây; storefront Blade là một cách dùng cùng use-case (in-process).
- **Storefront ngoài (G35/G36):** Ở chế độ Headless, URL storefront ngoài trong Admin → Cài đặt → Giao diện (origin công khai, vd. `https://shop.example.vn`) → mọi URL tuyệt đối của route `storefront.*` mà VaniShop sinh ra — trường `url` trong API (menu, khối trang chủ, gợi ý tìm kiếm, CMS, lookbook…), link trong email (xác minh, đặt lại mật khẩu, nhắc giỏ, wishlist…; huỷ nhận tin mặc định `<storefront>/huy-nhan-tin/{token}`), chuyển hướng sau thanh toán, sitemap — dùng origin này với **cùng đường dẫn** như Blade (`/san-pham/{slug}`, `/danh-muc/{slug}`, `/don-hang/{order}`, `/tai-khoan/…`, `/p/<plugin>/…`). Storefront ngoài phải phục vụ các đường dẫn đó. Chế độ Headless tắt trang Blade: mọi route web `storefront.*` (của Core và plugin) trả `404`; Storefront API, Admin, Integration API, callback/IPN, webhook giữ nguyên.
- Mọi response có header `X-Correlation-Id` ([observability](../16-observability/observability.md)).
- Versioning theo URL (`v1`); thay đổi phá vỡ → `v2`, giữ `v1` tối thiểu 6 tháng.
- **Idempotency**: request tạo tài nguyên (đặt hàng, yêu cầu đổi/trả, hoàn tiền, tạo shipment) nhận header `Idempotency-Key`; lưu kết quả 24h.
- Rate limit: storefront theo IP, admin theo nhân viên, mỗi thao tác một bộ đếm (`throttle:<số>,<phút>,<tên>` hoặc limiter có tên — G50); integration theo client. Máy chủ storefront ngoài gửi `X-Vani-Storefront-Key` khi đọc dữ liệu công khai dùng chung. `GET/HEAD` thuộc route cho phép, không kèm token hoặc cookie phiên, dùng hạn mức riêng của khóa (`VANI_RATE_STOREFRONT_TRUSTED`). Khoá thiếu hoặc sai dùng hạn mức IP. Beacon `POST /products/views` chấp nhận `viewer_id` từ phiên cùng nguồn hoặc proxy BFF chuyên dụng. Xem [cấu hình production](../18-operations/production.md#2-biến-môi-trường-production).
- **Authorization:** Integration dùng scope của client, allowlist và ownership dữ liệu; Admin dùng permission. Staff hiện không có RBAC theo `location` (ADR-028); không coi location scope là capability đã triển khai.

### Ảnh desktop và mobile

Các nội dung cho phép chọn ảnh mobile có thể trả `responsive_image` với nguồn `desktop` và nguồn `mobile` tuỳ chọn. Mỗi nguồn có `url`, `srcset`, `width` và `height`. Client dùng ảnh desktop làm mặc định. Vani Base dùng nguồn mobile dưới 768 px. Các khoá ảnh đã công bố trước đây vẫn dùng được. Định dạng dùng chung nằm trong [schema ảnh responsive](../api/schemas/storefront/responsive-image.v1.json). Menu cung cấp `image_mobile_url` cho ảnh điều hướng mobile.

### Định dạng lỗi

```json
{
  "error": {
    "code": "inventory.insufficient_stock",
    "message": "Sản phẩm Áo sơ mi lụa (M) chỉ còn 1.",
    "details": [{ "field": "lines.0.quantity", "available": 1 }],
    "correlation_id": "01J9Z8..."
  }
}
```

Mã lỗi dạng `<module>.<lý_do>` (lỗi HTTP chung: `http.<status>`, validation: `validation.failed` kèm `details[{field, messages}]`, chưa đăng nhập: `auth.unauthenticated`, máy chủ bận vì tranh chấp khoá dữ liệu (deadlock/chờ khoá quá hạn sau khi đã thử lại): `server.busy` — HTTP 503 kèm `Retry-After`, gửi lại an toàn với cùng `Idempotency-Key`; lỗi máy chủ: `server.error`), ổn định để client xử lý; `message` theo locale của request. Lỗi HTTP do framework sinh (model không tìm thấy, route không tồn tại, sai phương thức, không có quyền, quá tần suất, hết phiên, bảo trì) dùng câu chung `shared::errors` theo locale, kể cả khi `APP_DEBUG=true` (0.5.170, G11) — không lộ tên class hay câu mặc định tiếng Anh; thông điệp ứng dụng tự đặt (`abort(404, '…')`) được giữ; `server.error` không lộ chi tiết khi `APP_DEBUG=false`. Header của lỗi HTTP được giữ (`Retry-After` khi 429, `Allow` khi 405). **Implemented** (`Modules\Shared\Http\ApiErrorRenderer`, test `tests/Feature/ApiErrorContractTest`). Lỗi nghiệp vụ kế thừa `Modules\Shared\Domain\BusinessRuleViolation` (mã, HTTP status, `details` an toàn — không lộ số tồn chính xác).

## 3. Storefront API: endpoint chính

Danh sách endpoint, đầu vào, trường trả về và mã lỗi: [storefront-endpoints](storefront-endpoints.generated.md), sinh từ OpenAPI bằng `php artisan vani:docs:api`. Mô tả nghiệp vụ của một endpoint viết ở `description` của thao tác trong [OpenAPI](../api/openapi/storefront-v1.json), không viết ở đây. API của plugin: `openapi.json` trong thư mục plugin; bản ghép đủ cho client ở §1.

**Nguồn của định danh.** Mỗi tham số trên đường dẫn, trường `*_id`, `token`, `code` trong OpenAPI có `x-vani-source`: response nào cho giá trị đó, ví dụ `GET /carts/{cart}#/data/lines/*/id`, hoặc `external: <lý do>` khi khách tự có. Thiếu hoặc trỏ tới trường không tồn tại thì `StorefrontApiSourcesTest` đỏ.

**Màn hình ghép (0.5.167).** Một số trang Blade ghép từ nhiều endpoint ở trên, không có endpoint riêng; Blade lấy qua `Storefront\Application\CatalogScreens`, storefront ngoài ghép cùng cách (số sản phẩm gợi ý `CatalogScreens::SUGGESTED` = 8):
- Trang chủ khi `GET /pages/home` trả `meta.configured = false`: `GET /categories` + `GET /brands` + `GET /products?per_page=8`.
- Trang tất cả danh mục: cây `GET /categories` (làm phẳng, kèm tên danh mục cha), `GET /products?per_page=8`. Banner đầu trang do giao diện tự dựng; client muốn dùng ảnh có thể lấy khối `hero` đầu tiên trong `GET /pages/home` (khối của plugin hệ thống `vani.storefront-extras` từ 0.5.184 — có thể không có).
- Trang tất cả bộ sưu tập: `GET /collections` (bộ sưu tập đang hiện theo thứ tự ở Admin, tối đa 200: tên, mô tả dạng văn bản thuần, ảnh bìa 800px), `GET /products?per_page=8`.
- Trang tất cả thương hiệu: `GET /brands` (nhóm theo chữ cái đầu ở phía client, như `BrandIndex`), `GET /products?per_page=8`.
- Sản phẩm ngừng bán (`410 storefront.product_discontinued`): `GET /products?category={details.category_slug}&per_page=8`.

Tìm trang catalog theo slug (sản phẩm, danh mục, thương hiệu) đi qua một `CatalogPageResolver` cho cả hai kênh: có trang / slug đã đổi (Blade 301, API `storefront.slug_moved`) / ngừng bán (Blade 410, API `storefront.product_discontinued`) / không có (404).

Webhook hãng vận chuyển: `POST /api/shipping/{carrier}/webhook` (hãng xác minh chữ ký; trùng/cũ không làm lùi trạng thái; rate limit 600/phút/IP). **Implemented**.

## 4. Admin API: nhóm tài nguyên

Admin UI (Inertia) dùng route web + controller cùng Application layer. Admin API phục vụ POS, công cụ nội bộ, script vận hành.

| Nhóm | Tài nguyên |
|---|---|
| Catalog | `brands`, `products`, `variants`, `categories`, `collections`, `attributes`, `media`, `imports` |
| Pricing | `price-lists`, `prices` |
| Inventory | `locations`, `stock-levels` (đọc + `adjustments` có lý do), `transfers`, `reconciliations` |
| Order | `orders` (+ `transitions`, `notes`, `shipments`, `refunds`), `returns` |
| Customer | `customers` (+ `merge`, `consents`), `customer-groups` |
| Cửa hàng | `store` (thông tin cửa hàng), `settings`; brand nằm ở Catalog: `brands` |
| Promotion | `promotions`, `vouchers` (+ `generate`) |
| Plugin | `plugins` (+ `enable`, `disable`, `settings`) |
| Integration | `integration/clients`, `integration/keys`, `integration/subscriptions`, `integration/messages` (xem/replay), `integration/mappings` |
| Identity | `staff`, `roles`, `audit-logs` |

Plugin thêm tài nguyên riêng dưới `/api/admin/v1/plugins/{code}/…`.

Mọi endpoint Admin kiểm tra **Policy** + permission của nhân viên ([security](../15-security/security.md)).

## 5. Integration API

### 5.1 Nhận vào (inbound)

| Method | Path | Nguồn | Nội dung |
|---|---|---|---|
| * | `/api/integration/v1/*` | Integration Client | Đọc/ghi đơn, fulfillment, tồn, mã hàng, giá, đổi trả — danh sách đầy đủ ở [integration-platform §4](../11-integration/integration-platform.md) |
| POST | `/api/integrations/{plugin}/…` | Dịch vụ có connector plugin (cổng TT, hãng VC, sàn) | Webhook/IPN do plugin đăng ký qua `webhookRoutes()`; xác thực chữ ký theo từng dịch vụ rồi lưu inbox |

Envelope chuẩn cho message nội bộ/đối tác:

```json
{
  "event_id": "c1f3c7a2-...",
  "event_type": "inventory.adjusted",
  "schema_version": "1",
  "occurred_at": "2026-09-28T10:15:00+07:00",
  "source": "erp",
  "correlation_id": "01J9Z8Q4M3T6W7X8Y9Z0A1B2C3",
  "data": { "location_code": "WH-HN-01", "sku": "LM24FW-SH012-IVR-M", "on_hand": 42, "version": 18233 }
}
```

Chữ ký: header `X-Vani-Signature: t=<unix>,v1=<hex(hmac_sha256(secret, t + "." + body))>`; từ chối nếu lệch thời gian > 5 phút. Cho phép nhiều `v1=` trong một header (xoay vòng secret).

**Hợp đồng công khai (0.3.26):** [OpenAPI 3.1 `docs/api/openapi/integration-v1.json`](../api/openapi/integration-v1.json). File này mô tả xác thực, scope, giới hạn tần suất, idempotency, cursor, từng endpoint và schema phản hồi (`docs/api/schemas/integration/*.json`, gồm `error.v1.json`). `IntegrationApiContractTest` kiểm tra route thật trùng OpenAPI và phản hồi thật (thành công và lỗi) khớp schema.

Request tới `/api/integration/v1` (Implemented, slice 11) dùng cùng định dạng nhưng ký trên `METHOD + "." + path?query + "." + body` (ví dụ `GET./api/integration/v1/orders?limit=50.`) để chữ ký gắn với đúng endpoint, kèm header `X-Vani-Key-Id: <key_id>`. Lỗi: `401 integration.unauthenticated`, `403 integration.ip_not_allowed`, `403 integration.insufficient_scope`, `403 not_data_owner`, `404 integration.order_not_found`, `400 integration.idempotency_key_required`, `409 integration.reference_conflict` / `idempotency.conflict` / `idempotency.in_progress`, `422 validation.failed`, `429 http.429`. `PUT /inventory/levels` trả kết quả từng dòng: `applied`, `unchanged`, `stale_update`, `sku_not_found`.

### 5.2 Gửi ra (outbound)

- Payload canonical có version (`vanishop.order.v1`), connector dịch sang định dạng đích.
- VaniShop gửi webhook cho đối tác cùng envelope + chữ ký, retry theo outbox.

## 6. Versioning

- URL version cho cả ba nhóm (`/v1`). Trong cùng version chỉ được thêm field/endpoint tuỳ chọn.
- Thay đổi phá vỡ → `v2`, chạy song song `v1` ít nhất 6 tháng; response `v1` có header `Deprecation` và `Sunset`.
- Payload canonical của integration có `schema_version` riêng, độc lập với URL version.

## 7. Kiểm thử API

- Mỗi endpoint có Feature test (Pest) cho: thành công, validation, phân quyền, idempotency (nếu có).
- Contract test cho Integration API: payload event khớp JSON Schema từng `event_type` (`PayloadSchemaTest`); route và phản hồi khớp OpenAPI (`IntegrationApiContractTest`).
