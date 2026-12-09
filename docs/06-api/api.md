# API

> Trạng thái: **Partially Implemented**. Storefront API và Integration API có route đang hoạt động; Admin API vẫn là thiết kế. Các bảng dưới đây mô tả hợp đồng hiện có, không phải toàn bộ API surface. Quyết định: [ADR-010](../19-adr/ADR-010-api-versioning.md), [ADR-014](../19-adr/ADR-014-idempotency.md).

## 1. Ba nhóm API

| Nhóm | Prefix | Người dùng | Xác thực |
|---|---|---|---|
| **Storefront API** | `/api/storefront/v1` | Web storefront (phần động), mobile app, Zalo Mini App | Một cửa hàng: **không** cần header kênh ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)); header tuỳ chọn `X-Vani-Source` (`web`/`app`/`zalo`) ghi nguồn đơn; ngôn ngữ mặc định `vi`, đổi bằng header `X-Vani-Locale` (`vi`/`en`), **không** theo `Accept-Language` của trình duyệt; khách đăng nhập dùng Customer Bearer token hoặc session cookie |
| **Admin API** | `/api/admin/v1` | Công cụ nội bộ, POS, script vận hành (Admin UI dùng Inertia qua route web, **không** cần API này) | Chưa triển khai; Admin hiện xác thực qua guard `staff` và web session |
| **Integration API** | `/api/integration/v1` và `/api/integrations/{system}/webhooks` | Integration Client (ERP/POS khi được cấu hình), đối tác | Client credentials (API key + secret, HMAC chữ ký), IP allowlist tuỳ hệ thống |

Hợp đồng **OpenAPI 3.1**: Storefront API ở [`docs/api/openapi/storefront-v1.json`](../api/openapi/storefront-v1.json) — cả request (tham số path/query, header `X-Vani-Locale`/`X-Vani-Source`/`Idempotency-Key`, `requestBody` theo luật validate thật; từ 0.5.151) lẫn response (schema `docs/api/schemas/storefront/*.json`). `StorefrontApiContractTest` kiểm response thật khớp schema và khoá đầu vào route validate khớp đầu vào OpenAPI khai báo (ADR-044), Integration API ở [`docs/api/openapi/integration-v1.json`](../api/openapi/integration-v1.json). Admin API chưa triển khai.

## 2. Quy ước chung

- JSON, `snake_case`, UTF-8. Thời gian ISO-8601 theo múi giờ cửa hàng, có offset (`2026-09-28T10:15:00+07:00`); client tự định dạng hiển thị. Map theo khoá (id → giá trị) luôn là object, rỗng là `{}`.
- Hợp đồng Storefront API bị khoá bằng `tests/Architecture/storefront-api.snapshot`: đổi trường/thao tác phải tăng version Core và ghi [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md).
- **Tiền** trả về dạng object: `{ "amount": 1250000, "currency": "VND", "formatted": "1.250.000 ₫" }`.
- ID theo loại tài nguyên (Owner chốt 2026-12-04, gap G12 của `vanishop-nextjs`): tài nguyên gắn với khách hoặc giao dịch — giỏ, đơn, khoản thanh toán, yêu cầu đổi trả, khách — dùng `public_id` (ULID, chuỗi 26 ký tự), **không** lộ ID tự tăng vì đoán được số lượng và dò được. Dữ liệu catalog công khai (sản phẩm, biến thể, giá trị tuỳ chọn, ảnh, danh mục, thương hiệu) và mục con chỉ truy cập được qua tài nguyên cha đã có quyền (dòng giỏ, dòng đơn, địa chỉ trong sổ địa chỉ của khách) dùng ID số. Kiểu từng trường theo schema trong `docs/api/schemas/storefront/`.
- Phân trang: **Storefront API** dùng `?page=&per_page=` → `{ data: [...], meta: { page, per_page, total } }`; **Integration API** (feed) dùng cursor `?cursor=...&limit=` → `meta.next_cursor`.
- **Cache (0.5.102, [ADR-051](../19-adr/ADR-051-tagged-page-cache.md) đợt 4):** GET `categories`, `brands`, `collections/{slug}`, `products`, `products/{slug}`, `store`, `menus/{location}`, `pages/home` của **khách vãng lai** dùng chung cache trang (cùng tag, xoá theo lô ~1 phút). Có `Authorization` hoặc khách đăng nhập qua phiên cùng nguồn thì không dùng bản chung (`X-Vani-Cache: BYPASS`). Response có `ETag`; gửi `If-None-Match` khớp → `304`. `Vary: Accept-Encoding, X-Vani-Locale`. Chế độ `cdn`: `Cache-Control: public, s-maxage` + `Cache-Tag` chỉ khi giá công khai. Không cache: `search/suggestions`, `products?q=`, giỏ, đơn, `me/*`.
- Lọc/sắp xếp của Storefront API theo tham số riêng từng endpoint (vd. `/products?brand=…&sort=price_asc`), không dùng cú pháp `filter[…]`.
- Response là mảng do Presenter/DTO của Application layer dựng (`Storefront\Application\*Presenter`, `ProductViews`), không trả model thô; không dùng Eloquent API Resource.
- **Storefront API-first** ([ADR-044](../19-adr/ADR-044-storefront-api-first.md)): mọi tính năng storefront có endpoint ở đây; storefront Blade là một cách dùng cùng use-case (in-process).
- **Storefront ngoài (G35/G36):** Ở chế độ Headless, URL storefront ngoài trong Admin → Cài đặt → Giao diện (origin công khai, vd. `https://shop.example.vn`) → mọi URL tuyệt đối của route `storefront.*` mà VaniShop sinh ra — trường `url` trong API (menu, khối trang chủ, gợi ý tìm kiếm, CMS, lookbook…), link trong email (xác minh, đặt lại mật khẩu, nhắc giỏ, wishlist…; huỷ nhận tin mặc định `<storefront>/huy-nhan-tin/{token}`), chuyển hướng sau thanh toán, sitemap — dùng origin này với **cùng đường dẫn** như Blade (`/san-pham/{slug}`, `/danh-muc/{slug}`, `/don-hang/{order}`, `/tai-khoan/…`, `/p/<plugin>/…`). Storefront ngoài phải phục vụ các đường dẫn đó. Chế độ Headless tắt trang Blade: mọi route web `storefront.*` (của Core và plugin) trả `404`; Storefront API, Admin, Integration API, callback/IPN, webhook giữ nguyên.
- Mọi response có header `X-Correlation-Id` ([observability](../16-observability/observability.md)).
- Versioning theo URL (`v1`); thay đổi phá vỡ → `v2`, giữ `v1` tối thiểu 6 tháng.
- **Idempotency**: request tạo tài nguyên (đặt hàng, yêu cầu đổi/trả, hoàn tiền, tạo shipment) nhận header `Idempotency-Key`; lưu kết quả 24h.
- Rate limit: storefront theo IP; admin theo nhân viên; integration theo client. Máy chủ storefront ngoài gửi `X-Vani-Storefront-Key` khi đọc dữ liệu công khai dùng chung. `GET/HEAD` thuộc route cho phép, không kèm token hoặc cookie phiên, dùng hạn mức riêng của khóa (`VANI_RATE_STOREFRONT_TRUSTED`). Khoá thiếu hoặc sai dùng hạn mức IP. Beacon `POST /products/views` chấp nhận `viewer_id` từ phiên cùng nguồn hoặc proxy BFF chuyên dụng. Xem [cấu hình production](../18-operations/production.md#2-biến-môi-trường-production).
- **Authorization:** Integration dùng scope của client, allowlist và ownership dữ liệu; Admin dùng permission. Staff hiện không có RBAC theo `location` (ADR-028); không coi location scope là capability đã triển khai.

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

| Method | Path | Mô tả |
|---|---|---|
| GET | `/store` | "Vỏ" cửa hàng (0.4.13, [ADR-044](../19-adr/ADR-044-storefront-api-first.md)): `name`, `locale{current, default, supported[]}`, `currency` (quy tắc định dạng giống server: `currency`, `symbol`, `exponent`, `thousands_separator`, `decimal_separator`, `compact_units` — khoá snake_case từ 0.5.153), `prices{visibility: public|members, hidden}` (giá có bị ẩn với người đang xem), `guest_checkout`, `popular_searches[]`, `menu_locations[{code, label, depth}]`, `theme.settings` (đầu/chân trang theo ngôn ngữ), `plugins` (plugin đang bật có mặt trên storefront → cài đặt công khai của plugin, `{}` khi không công khai gì; không có khoá = plugin tắt — 0.5.156, G19), `account_pages[{plugin, key, label, order}]` (mục plugin thêm vào menu tài khoản, plugin đang bật, nhãn theo ngôn ngữ — 0.5.163, G3). **Implemented** |
| GET | `/store/theme-settings/schema` | JSON Schema (draft 2020-12) của `theme.settings` cho theme đang bật, sinh từ `settings` trong theme.json: nhóm → trường, nhãn (`title`), gợi ý (`description`), kiểu, `maxLength`, `format` `uri`/`email`, `enum`. `{theme, schema}`; theme không khai báo cài đặt → `theme: null` (0.5.171, G10). **Implemented** |
| GET | `/menus/{location}` | Menu đã xuất bản của vị trí theme khai báo: `[{label, url, badge, image_url, children[]}]` (link đã giải theo ngôn ngữ, mục hết hạn/ẩn bị bỏ). Chưa xuất bản → `data: []`, `meta.published: false`; vị trí lạ → 404. **Implemented** (0.4.13) |
| GET | `/robots` | `text/plain`, quy tắc robots dùng chung với Blade, sitemap nằm trên origin storefront. |
| GET | `/sitemap` | `application/xml`, sitemap hoặc sitemap index. `?page=2` đọc phần thứ hai; `default_locale_only=1` công bố chỉ ngôn ngữ mặc định. |
| GET | `/pages/home` | Trang chủ dựng bằng khối: `[{type, data}]` theo thứ tự Admin sắp — `data` giống dữ liệu view của khối trên Blade (HTML đã làm sạch dạng chuỗi, vd. `bodyHtml`; sản phẩm như thẻ của `/products`). Khối của plugin có luôn. Chưa cấu hình → `data: null`, `meta.configured: false`. Schema theo loại khối (0.5.172, G15): khối Core ở `docs/api/schemas/storefront/blocks/<type>.v1.json` (`components.schemas["block.<type>"]` của OpenAPI); khối plugin ở `components.schemas["block.<type>"]` trong `openapi.json` của plugin. `home.json` dùng `oneOf` theo `type`, khối không phải của Core đi nhánh mặc định — client gặp loại không biết thì bỏ qua. Khoá của dữ liệu khối giữ như dữ liệu view (có khoá camelCase, vd. `imageUrl`). **Implemented** (0.4.13) |
| GET | `/categories`, `/categories/{slug}` | Cây danh mục của cửa hàng; `/categories/{slug}` có `breadcrumb[{id, slug, name}]` từ gốc (0.3.66). Slug đã đổi ở Admin → `404` `storefront.slug_moved` với `details.slug` = slug hiện tại; client chuyển hướng 301 như trang Blade (0.5.155, G16). **Implemented** `/categories/{slug}` có `seo{title, description, image, json_ld[], breadcrumb[{label, url}]}` dựng sẵn như trang Blade (0.5.166, `SeoPresenter`): tiêu đề/mô tả/ảnh có dự phòng, các khối JSON-LD để in nguyên, breadcrumb có Trang chủ (mục cuối `url` null). |
| GET | `/collections/{slug}` | Tên, mô tả và slug theo locale của bộ sưu tập đang hiển thị (thủ công hoặc membership được cập nhật tự động theo rule Catalog hiện có). Không có khối nội dung riêng: trang Blade và client dựng từ tên, mô tả, ảnh bìa và lưới sản phẩm. Dùng `data.slug` để lọc sản phẩm qua `/products?collection=`. **Implemented** (0.5.70) Có `seo{title, description, image, json_ld[], breadcrumb[{label, url}]}` dựng sẵn như trang Blade (0.5.166, `SeoPresenter`): tiêu đề/mô tả/ảnh có dự phòng, các khối JSON-LD để in nguyên, breadcrumb có Trang chủ (mục cuối `url` null). |
| GET | `/brands`, `/brands/{slug}` | Danh sách brand đang hiện, chi tiết brand (logo, `logo_srcset`, mô tả, `meta_title`, `meta_description`). Slug đã đổi ở Admin → `404` `storefront.slug_moved` với `details.slug` = slug hiện tại; client chuyển hướng 301 như trang Blade (0.5.155, G16). **Implemented**; brand là thuộc tính Catalog, không phải data scope `/brands/{slug}` có `seo{title, description, image, json_ld[], breadcrumb[{label, url}]}` dựng sẵn như trang Blade (0.5.166, `SeoPresenter`): tiêu đề/mô tả/ảnh có dự phòng, các khối JSON-LD để in nguyên, breadcrumb có Trang chủ (mục cuối `url` null). |
| GET | `/products?q=&category=&collection=&brand=urbanx,lumiere&opt[color]=white,black&opt[size]=S,M&price_min=&price_max=&attr[material]=silk&sort=newest|code|price_asc|price_desc&page=&per_page=` | Danh sách/tìm kiếm + facet (`meta.facets.options` — theo loại tuỳ chọn lọc được, ADR-045: loại ô màu lọc theo nhóm màu, loại khác theo mã giá trị, sản phẩm khớp khi có SKU đang bán mang giá trị đó; `meta.facets.attributes`, `meta.facets.brands`, `meta.facets.price`; giá là giá niêm yết, đơn vị nhỏ nhất). Trong một nhóm lọc là OR, giữa các nhóm là AND. **Implemented** |
| GET | `/products?ids=12,7,30` | Thẻ sản phẩm theo id sản phẩm (tối đa 30, giữ thứ tự, chỉ sản phẩm đang hiển thị; bỏ qua bộ lọc khác, `meta.facets = null`). **Implemented** 0.3.43 |
| GET | `/products/{slug}` | Chi tiết sản phẩm: tên, mô tả, hướng dẫn bảo quản, SEO, breadcrumb (`id`, `slug`, `name`; 0.3.43 thêm `id`), thương hiệu (`id`, `slug`, `name`), thuộc tính spec, màu + ảnh. **Implemented**, gồm `variants[].price`, `variants[].available`, `variants[].low_stock`, `price` (khoảng giá), `in_stock`. Danh sách `/products` có `price` và `in_stock`. Thẻ có thêm `hover_image {url, srcset}` khi có ảnh thứ hai (0.5.177). Không trả số tồn chính xác. 0.3.50: `price_hidden` (bool) — cửa hàng ẩn giá với khách chưa đăng nhập (`storefront.price_visibility = members`) thì khách không gửi Bearer nhận `price: null`, `variants[].price: null`, `price_hidden: true`; giỏ/checkout trả 403 `storefront.sign_in_to_view_prices`. Gửi Bearer token sai trên `/products` → 401 Slug cũ → `404` `storefront.slug_moved` (`details.slug`); sản phẩm ngừng bán (kể cả mở bằng slug cũ) → `410` `storefront.product_discontinued` với `details{name, category_slug}` để gợi ý qua `/products?category=` — cùng kết quả với trang Blade 301/410 (0.5.155, G16). Dữ liệu plugin (StorefrontEnricher) ở `extensions.<plugin id>` của sản phẩm, thẻ sản phẩm, giỏ và đơn. Có `seo{title, description, image, json_ld[], breadcrumb[{label, url}]}` dựng sẵn như trang Blade (0.5.166, `SeoPresenter`): tiêu đề/mô tả/ảnh có dự phòng, các khối JSON-LD để in nguyên, breadcrumb có Trang chủ (mục cuối `url` null). |
| GET | `/catalog/products/{slug}/store-availability?province=` | *Designed* — chưa có route: tồn theo cửa hàng (mức độ, không số chính xác) |
| GET | `/search/suggestions?q=&limit=` | Gợi ý khi gõ (0.3.71): `q` ≥ 2 ký tự → `products[{id, slug, name, image_url, url}]` (tối đa `limit`, mặc định 5, không giá), `categories[{id, slug, name, url}]`, `brands[{slug, name, logo_url, url}]` (tối đa 3 mỗi loại, không phân biệt dấu), `search_url`. **Implemented** |
| POST | `/carts` | Tạo giỏ → `201`, `data` (giỏ) + `meta.token` (chỉ trả một lần). Rate limit 30/phút/IP. **Implemented** |
| GET | `/carts/{id}` | Xem giỏ: dòng (sản phẩm, `unit_price`, `compare_at`, `price_when_added`, `line_total`, `issues[]` ∈ `unavailable`/`insufficient_stock`/`price_changed`), `subtotal`, `item_count`, `checkout_ready`. Header `X-Vani-Cart-Token` bắt buộc. **Implemented** (totals đầy đủ: slice 6) Lệnh xem (và `GET /me/cart`) có `discount_summary{code, discount, total}|null` = tóm tắt giảm giá trang giỏ (mã đang gắn hoặc null = giảm tự động; tạm tính sau giảm, chưa gồm phí giao) — 0.5.166, cùng `CartVoucher::summary()` với Blade; lệnh sửa giỏ không trả khoá này. Từ 0.5.193 lệnh xem (và báo giá) có thêm `promotion_hints[]{name, target ∈ merchandise/shipping, shortfall, message}` — khuyến mãi tự động suýt đạt — và `shipping_discount` (phần phí giao được khuyến mãi giảm), nguồn của thanh tiến độ freeship. |
| POST/PATCH/DELETE | `/carts/{id}/lines[/{lineId}]` | Thêm (`variant_id`, `quantity`, cộng dồn nếu đã có; hoặc cả bộ `items[{variant_id, quantity}]` tối đa 10 món — tất cả hoặc không món nào, như Blade, 0.5.169 G39) / đặt số lượng (0 = xoá) / xoá dòng. **Implemented**. Lỗi: `cart.not_found` 404, `cart.line_not_found` 404, `cart.closed` 409, `cart.insufficient_stock` 409, `cart.variant_unavailable` 422, `cart.quantity_limit` 422, `cart.too_many_lines` 422, `cart.line_rejected` 422 (plugin) |
| PUT | `/carts/{id}/selection` | Chọn dòng để thanh toán (0.3.64): `mode` = `only` (mặc định, chỉ đúng các dòng này) / `select` / `deselect`, `line_ids[]` (tối đa 100; rỗng + `only` = bỏ chọn hết). Giỏ trả `lines[].selected`, `selected_subtotal`, `selected_count`; `checkout_ready` chỉ xét dòng đã chọn. Thêm dòng với `buy_now: true` = mua ngay (chỉ chọn dòng vừa thêm). Lỗi: `cart.line_not_found` 404. Checkout `quote`/`orders` chỉ lấy dòng đã chọn; dòng chưa chọn ở lại giỏ. **Implemented** |
| PUT | `/carts/{id}/vouchers` | Đặt mã giảm giá của giỏ (0.4.8, [ADR-044](../19-adr/ADR-044-storefront-api-first.md)): `voucher_codes[]` (tối đa 5, mỗi mã ≤ 64 ký tự) thay toàn bộ danh sách, rỗng = bỏ mã. Chỉ lưu mã đang dùng được; mã bị từ chối trả ở `meta.rejected_vouchers[{code, reason}]` (không phải lỗi). Giỏ có `voucher_codes`. **Implemented** |
| POST | `/checkout/{cartId}/quote` | Tính tổng (không ghi gì) trên mã giảm giá của giỏ: body tuỳ chọn `shipping_method`, `shipping_address` (không nhận `voucher_codes` từ 0.4.8). Trả dòng (giảm giá phân bổ), `adjustments`, `rejected_vouchers[{code, reason}]` (mã trên giỏ không còn dùng được), `shipping`, `shipping_options`, `payment_methods`, `subtotal`, `discount`, `shipping_fee`, `tax_included`, `total`, `cart_ready`, `extra_fields[{plugin, key, label, type, required, max, options[{value, label}], help}]` (trường plugin khai báo bằng `checkoutFields()`, nhãn theo ngôn ngữ — 0.5.159, G25). Nếu chọn phương thức giao, `shipping.fee` và `shipping_fee` là phí sau ưu đãi phí giao; `shipping_options[].fee` là cước báo trước ưu đãi; `adjustments` ghi riêng khoản giảm phí giao (`meta.target = shipping` trên đơn). `discount` chỉ là giảm tiền hàng. **Implemented** (thay cho `/shipping-options`, `/payment-methods` — [ADR-023](../19-adr/ADR-023-stateless-checkout.md); ưu đãi phí giao qua Extension API 1.58.0) |
| POST | `/checkout/{cartId}/orders` | Đặt hàng. Header `Idempotency-Key` (8–128 ký tự, bắt buộc) + `X-Vani-Cart-Token`; body `contact{full_name, phone, email?}`, `shipping_address{province_code, province_name, ward_code, ward_name, street_line}`, `shipping_method`, `payment_method`, `note`, `expected_total` (bắt buộc), `marketing_email?`, `extra?` (trường bổ sung của plugin `{plugin: {trường: giá trị}}`; trường có trong `quote.extra_fields` được Core kiểm, lỗi ở `details.issues[].field` = `extra.<plugin>.<key>`); mã giảm giá lấy từ giỏ. `201` → `{id, number, order_status, payment_status, total, item_count, access_token}` (`total` có `formatted` từ 0.5.157); gửi lại cùng key → cùng phản hồi + header `Idempotent-Replayed: true`. Lỗi: `checkout.invalid` 422 (`details.issues[{code, field, message}]`), `checkout.totals_changed` 409, `inventory.insufficient_stock` 409, `promotion.voucher_exhausted` 409, `cart.closed` 409, `idempotency.conflict` / `idempotency.in_progress` 409. Rate limit 20/phút/IP. Phản hồi có `payment` (schema `payment.v1`, `null` khi đơn không cần thanh toán): `{id, method, status, amount, expires_at, action{type: none|redirect|qr|instructions, url, qr, instructions, instruction_labels}, error, order}`, `amount` có `formatted` (0.5.157); `instruction_labels` = nhãn của từng khoá `instructions` theo ngôn ngữ của request, khoá ngoài bộ chuẩn `PaymentInitiation::INSTRUCTION_KEYS` có nhãn là chính khoá (0.5.158, G24); `action` lấy lại mỗi lần (kể cả khi gửi lại cùng key), không lưu trong idempotency. **Implemented** Mã giảm giá không dùng được không chặn đặt hàng: bị bỏ và trả ở `meta.dropped_vouchers[{code, reason}]` (ADR-044, 0.4.7) |
| GET | `/payments/{id}` | Trạng thái thanh toán cho trang kết quả khi khách quay về từ cổng (chỉ đọc; ghi nhận tiền chỉ qua callback). **Implemented** |
| GET | `/payments/{gateway}/return` | Return URL gửi cổng khi có URL storefront ngoài (0.5.164, G1): trình duyệt khách quay về đây, cổng đọc tham số (`HandlesReturn`), rồi `302` (thân rỗng) về `<storefront>/don-hang/{order}?thanh-toan=paid\|pending\|failed`; không xác định được giao dịch → `<storefront>/?thanh-toan=unknown`. Không ghi nhận tiền. Không cấu hình URL → Return URL là trang Blade `/_vani/payments/{gateway}/return` như cũ. **Implemented** |
| GET | `/orders/track?number=&phone=` | Tra cứu đơn không cần đăng nhập: trạng thái (`status{code, label}` tính từ 4 chiều), dòng hàng, tổng, mốc thời gian; tên/SĐT/địa chỉ bị che. Rate limit 10/phút/IP. **Implemented** |
| GET | `/orders/{id}` | Chi tiết đơn đầy đủ. Header `X-Vani-Order-Token` (= `access_token` trong phản hồi đặt hàng). Có `payment` = khoản thanh toán mới nhất của đơn (cùng dạng phản hồi đặt hàng, `action` lấy lại mỗi lần; `null` khi không có) — client tải lại trang đơn vẫn hiện QR/hướng dẫn (0.5.157, G21). `/me/orders/{id}` cũng vậy; danh sách đơn không có. **Implemented** Có `cancellation_reasons[{code, label}]` khi `can_cancel` (rỗng khi không) — gửi `code` làm `reason_code` khi huỷ (0.5.166). |
| POST | `/orders/{id}/cancel` | Khách huỷ đơn (`reason`), khi hàng chưa rời kho. Lỗi `order.cannot_cancel` 409. **Implemented** |

Đơn (`/orders/track`, `/orders/{id}`) có `shipments[{carrier, service, tracking_number, status, events[{status, description, at}]}]`.

Quyền của `/orders/{id}*` (0.5.165, G38): header `X-Vani-Order-Token`, **hoặc** khách đăng nhập là chủ đơn (Bearer / phiên cùng nguồn), như trang đơn Blade. Không có quyền → `404` (không lộ đơn tồn tại); Bearer sai/hết hạn → `401`. `/me/orders*` giữ nguyên.

**Màn hình ghép (0.5.167).** Một số trang Blade ghép từ nhiều endpoint ở trên, không có endpoint riêng; Blade lấy qua `Storefront\Application\CatalogScreens`, storefront ngoài ghép cùng cách (số sản phẩm gợi ý `CatalogScreens::SUGGESTED` = 8):
- Trang chủ khi `GET /pages/home` trả `meta.configured = false`: `GET /categories` + `GET /brands` + `GET /products?per_page=8`.
- Trang tất cả danh mục: cây `GET /categories` (làm phẳng, kèm tên danh mục cha), `GET /products?per_page=8`. Banner đầu trang do giao diện tự dựng; client muốn dùng ảnh có thể lấy khối `hero` đầu tiên trong `GET /pages/home` (khối của plugin hệ thống `vani.storefront-extras` từ 0.5.184 — có thể không có).
- Sản phẩm ngừng bán (`410 storefront.product_discontinued`): `GET /products?category={details.category_slug}&per_page=8`.

Tìm trang catalog theo slug (sản phẩm, danh mục, thương hiệu) đi qua một `CatalogPageResolver` cho cả hai kênh: có trang / slug đã đổi (Blade 301, API `storefront.slug_moved`) / ngừng bán (Blade 410, API `storefront.product_discontinued`) / không có (404).

Webhook hãng vận chuyển: `POST /api/shipping/{carrier}/webhook` (hãng xác minh chữ ký; trùng/cũ không làm lùi trạng thái; rate limit 600/phút/IP). **Implemented**.
| POST | `/auth/register` (`full_name`, `phone`, `email`, `password`, `password_confirmation`), `/auth/register/verify` (`token` email, `device?`, `cart_id?` + `X-Vani-Cart-Token`), `/auth/register/verify-otp` (`phone`, `code`), `/auth/login` (`email`, `password`, `device?`, `cart_id?`), `/auth/password/forgot` (`email` → luôn `202`), `/auth/password/reset` (`token`, `password`, `password_confirmation` → `204`, thu hồi mọi phiên), `/auth/logout` | Đăng ký trả `201` + phiên khi tự chấp nhận; cấu hình xác minh email/OTP trả `202` với trạng thái tương ứng. Xác minh email bằng token hoặc OTP qua plugin `OtpSender` (0.5.114). Đăng nhập mặc định bằng email + mật khẩu (0.5.12); trả `data` (khách) + `meta.token` (Bearer, một lần — [ADR-024](../19-adr/ADR-024-customer-api-token.md)). Lỗi `customer.email_taken`/`customer.phone_taken` 409, lỗi xác minh/đặt lại mật khẩu 422, `customer.invalid_credentials` 401, `customer.too_many_attempts` 429, `customer.unauthenticated` 401. Gửi `cart_id` mà giỏ không tồn tại/sai token/đã đóng → `404 cart.not_found`, kiểm trước khi tạo phiên (0.5.162: không sinh token, không tiêu mã/link). Đăng nhập OTP theo SĐT là plugin `vani.phone-otp-login` (`POST /x/vani-phone-otp-login/otp/request|verify`, OpenAPI của plugin; `verify` nhận `cart_id` + `X-Vani-Cart-Token` để gộp giỏ như `/auth/login` — 0.5.161). Rate limit 20/phút/IP. **Implemented** |
| GET/PATCH | `/me` (+ `PUT /me/password`, `GET /me/export`, `POST /me/delete` nhập lại `password` hoặc `code` — mã một lần từ `POST /me/delete/code` gửi qua email trên hồ sơ (thư riêng cho việc xoá tài khoản) hoặc SMS/ZNS của plugin khi chưa có email (0.5.96); không có kênh gửi → `customer.otp_unavailable`; chặn khi còn đơn/đổi trả đang mở), `/me/addresses` (CRUD, tối đa 20), `/me/consents` (`PUT {channel, purpose, granted}`), `/me/orders` (+ `/{id}`, `/{id}/cancel`), `/me/cart` | Tài khoản, Customer Bearer token hoặc session cookie. **Implemented**. Giỏ/checkout nhận diện khách đăng nhập, không cần `X-Vani-Cart-Token` |
| POST | `/auth/unsubscribe` (`token`) | Huỷ nhận tin marketing bằng token trong link email khi đặt `VANI_CUSTOMER_UNSUBSCRIBE_URL=<storefront>/…/{token}` (trống → link về trang Blade có chữ ký). Không đăng nhập, không hết hạn; client hỏi lại khách trước khi gọi. `200 {channel}`; token sai → `422 customer.unsubscribe_invalid`. Rate limit 20/phút/IP (0.5.163, G34). **Implemented** |
| GET | `/me/prices?variant_ids[]=&product_ids[]=` | Giá riêng của khách đăng nhập cho trang dựng sẵn/cache chung (trang công khai luôn hiện giá chung; `/products` gửi Bearer cũng chỉ trả giá chung). `group` = tên nhóm khách. `prices` = map id biến thể → tiền `{amount, currency, formatted}`, chỉ biến thể có giá theo nhóm **thấp hơn** giá chung, xử lý tối đa 100 id. `products` = map id sản phẩm → khoảng giá (dạng `price` của thẻ sản phẩm), chỉ khi `store.prices.visibility = members` — trang dựng bản ẩn giá điền giá sau khi khách đăng nhập. Map rỗng là `{}`. `Cache-Control: private, no-store`. Schema `responses/member-prices.json` (0.5.162, G33). **Implemented** |
| GET / POST | `/auth/social`, `/auth/social/{provider}/start` (`redirect_uri` trong `VANI_AUTH_REDIRECT_URIS`), `/auth/social/{provider}/complete` (`state`, `params{}`, `device?`, `cart_id?` + `X-Vani-Cart-Token`) | Đăng nhập mạng xã hội qua `AuthProvider` của plugin. `GET /auth/social` → `data[{code, label}]` (`[]` khi không bật nhà cung cấp nào). `start` → `data{url, state}`: chuyển khách tới `url`, giữ `state` (10 phút, một lần). `complete` → như `/auth/login` (gộp giỏ, `meta.cart_id`). Schema `responses/social-providers.json`, `social-start.json` (0.5.162, G32). **Implemented** |
| GET/POST/DELETE | `/x/vani-wishlist/ids`, `/x/vani-wishlist/items` (+ `/merge`, `/{product}`) | Danh sách yêu thích (plugin `vani.wishlist`, OpenAPI của plugin). Tích điểm (`vani.loyalty`) chưa có plugin. |
| GET | `/orders/{id}/returns/form` | (0.5.165, G37) Dữ liệu form đổi/trả, cùng trang đơn Blade (`ReturnFormPresenter`): `lines[{id, name, variant, image_url, returnable, exchange_options[{variant_id, label, available}]}]` (đổi size/màu cùng mẫu, còn hàng hay không), `reasons[{code, label}]` (lý do đang bật, theo ngôn ngữ), `deadline`; `data: null` khi không còn gì đổi/trả được. `returns[].status_label` là nhãn trạng thái. **Implemented** |
| POST | `/orders/{id}/returns` | Khách gửi yêu cầu đổi/trả (`resolution` = `refund`/`exchange` tuỳ chọn — bỏ trống thì suy ra từ việc có `exchange_variant_id`; đổi hàng thì **mọi** dòng phải có `exchange_variant_id`, lỗi `validation.failed` ở `lines` (0.4.10, cùng luật với form Blade — ADR-044); `lines[{order_line_id, quantity, exchange_variant_id?}]`, `reason_code` ∈ `vanishop.returns.reasons`, `note`), header `X-Vani-Order-Token` + `Idempotency-Key` (8–128 ký tự, bắt buộc). Gửi lại cùng key/body trả lại response đã lưu + `Idempotent-Replayed: true`; cùng key khác body → `idempotency.conflict` 409. Có `exchange_variant_id` cho mọi dòng = **đổi hàng** (0.3.32, [order §7.1](../09-order/order.md)). Lỗi `return.not_eligible` (chưa giao / quá hạn / đơn thay thế chỉ đổi cùng mẫu), `return.quantity_exceeded`, `return.exchange_invalid`. Đơn trả về có `returns[]` (thêm `resolution` refund/exchange) và `returnable{lines{order_line_id: số còn trả được}, deadline}`; `lines[].variant_id` (2026-10-08). **Implemented** |
| — | `/orders/{id}/returns` + `photos[]` | (0.3.81) Gửi yêu cầu đổi trả dạng `multipart/form-data` kèm tối đa 5 ảnh JPEG/PNG/WebP ≤ 5 MB; `returns[].attachments[{id, url}]` (link có chữ ký 30 phút). **Implemented** |
| POST | `/orders/{id}/returns/{returnId}/cancel` | Khách huỷ yêu cầu còn chờ duyệt. **Implemented** |
| POST | `/orders/{id}/received` | Khách xác nhận đã nhận hàng (0.3.78): đơn đã giao hết, hoặc đang giao quá `confirm_receipt_after_days` ngày (`receipt.can_confirm`). Body `waive_returns` (không đổi trả đơn này — chặn yêu cầu đổi trả mới). Bật `ordering.complete_on_customer_confirm` + đã giao hết + (bỏ quyền đổi trả hoặc quá hạn) → đơn hoàn tất ngay. Lỗi `order.cannot_confirm_receipt` 409. **Implemented** |
| POST | `/orders/{id}/payment/retry` | Thanh toán lại (0.3.75): đơn online chưa trả, còn hạn → khoản thanh toán kèm `action` mới (`retryable`). Body `gateway` tuỳ chọn (đổi sang cổng online khác). Lỗi: `payment.gateway_unavailable` 422 (COD/chuyển khoản/cổng tắt), `payment.expired` 409, `payment.invalid_state` 409 (đã trả). Header `X-Vani-Order-Token`. **Implemented** |
| POST | `/orders/{id}/returns/{returnId}/shipped` | Khách báo đã gửi hàng về (0.3.74): yêu cầu đã duyệt → `in_transit`, body `tracking_number` tuỳ chọn (≤ 64). Trạng thái khác → `return.transition_invalid` 409. `reason_code` khi gửi yêu cầu phải là lý do đang bật (Admin → Đổi trả → Lý do đổi trả). **Implemented** |
| POST | `/orders/{id}/returns/{returnId}/photos` | Khách gửi thêm ảnh (0.5.30): multipart `photos[]` (jpg/png/webp, ≤ 5 MB/ảnh, tổng ≤ 5 ảnh mỗi yêu cầu), chỉ khi `returns[].can_add_photos` (chờ duyệt/đã duyệt). Trả đơn |
| — | (không có `/me/returns`) | Khách đăng nhập gửi đổi trả qua `/orders/{id}/returns` bằng Bearer của chủ đơn thay cho `X-Vani-Order-Token` (0.5.165, G38). |
| GET | `/address/provinces`, `/address/provinces/{code}/wards` | Địa giới hành chính (khi có `AddressDirectory`, vd. `vani.provinces-vn`). **Implemented** (0.3.11) |
| GET | `/x/vani-cms/pages/{slug}`, `/x/vani-cms/posts`, `/x/vani-cms/posts/{slug}` | Nội dung (plugin `vani.cms`). **Implemented** (0.3.14); menu tuỳ biến: chưa |
| GET | `/x/vani-bundles/bundles?product=` | Combo đang chạy chứa sản phẩm (tối đa 3), như khung "Mua trọn bộ" ở PDP (vani.bundles 1.5.4, G20). **Implemented** |
| — | ~~`/store` → `plugins.vani.shipping-flat-rate`~~ | **Bỏ** (Core 0.5.193, shipping-flat-rate 1.3.0): ngưỡng miễn phí giao là điều kiện khuyến mãi; dùng `promotion_hints`/`shipping_discount` của giỏ và báo giá. |
| GET | `/x/vani-tracking-pixels/config` | Đo lường (vani.tracking-pixels 1.2.0, G41): `config` (in vào `<script type="application/json" id="vani-tracking-config">`, null khi chưa cấu hình mã), `script_url` (`tracking.js` dùng chung với Blade), `consent_text`. Dữ liệu sự kiện dạng GA4 ở `extensions.vani.tracking-pixels` của sản phẩm (`view_item`), thẻ sản phẩm (`item`), giỏ (`begin_checkout`), đơn (`purchase`, `event_id` khớp sự kiện gửi từ máy chủ); đẩy vào `window.vaniTrackingQueue`. Không có khoá bí mật. **Implemented** |

## 4. Admin API: nhóm tài nguyên

Admin UI (Inertia) dùng route web + controller cùng Application layer. Admin API phục vụ POS, công cụ nội bộ, script vận hành.

| Nhóm | Tài nguyên |
|---|---|
| Catalog | `brands`, `products`, `variants`, `categories`, `collections`, `attributes`, `media`, `imports` |
| Pricing | `price-lists`, `prices` |
| Inventory | `locations`, `stock-levels` (đọc + `adjustments` có lý do), `transfers`, `reconciliations` |
| Order | `orders` (+ `transitions`, `notes`, `shipments`, `refunds`), `returns` |
| Customer | `customers` (+ `merge`, `consents`), `customer-groups` |
| Cửa hàng | `store` (thông tin cửa hàng + pháp nhân vận hành), `settings`; brand nằm ở Catalog: `brands` |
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
