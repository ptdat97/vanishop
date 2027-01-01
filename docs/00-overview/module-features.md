# Tính năng theo module

> Trạng thái: **Implemented** — tài liệu mô tả code, đối chiếu ngày 2026-12-26, Core `0.5.248`. Liệt kê **tính năng người dùng thấy được** của 17 module trong `modules/`: màn hình Admin, trang/endpoint storefront, lệnh Artisan, job theo lịch và phản ứng với event của module khác. Contract, bảng sở hữu và bất biến nằm ở `modules/<Tên>/README.md`; nghiệp vụ chi tiết ở tài liệu domain được dẫn link trong từng mục. Mức hoàn thiện tổng hợp: [status](status.md).

## Cách đọc và đếm lại

| Số liệu | Giá trị | Lệnh đếm lại |
|---|---|---|
| Module Core | 17 | `ls modules` hoặc `config/modules.php` |
| Route (không tính vendor, gồm 178 route của plugin, 37 plugin đang bật; cửa hàng bật cả `vi` và `en`) | 740 | `php artisan route:list --except-vendor --json` |
| Route thuộc module Core | 557 | nhóm theo namespace `Modules\<Tên>\` của `action` |
| Job theo lịch | 57 (gồm backup, metrics, 16 job của plugin) | `php artisan schedule:list` |
| Plugin trong `custom/plugin-base/` (hệ thống) và `custom/plugin/` (tuỳ chọn) | 6 + 33 | `php artisan vani:plugin:list` |

- "Admin" = trang Inertia dưới `/{đường dẫn Admin}` (mặc định `admin`, đổi được — [ADR-020](../19-adr/ADR-020-admin-path-no-2fa.md)). Đường dẫn ghi tương đối, bỏ tiền tố `admin/`.
- "Storefront" = cặp trang Blade SSR (tiếng Việt, và `/en` khi cửa hàng bật tiếng Anh) + endpoint `/api/storefront/v1` dùng chung use-case ([ADR-044](../19-adr/ADR-044-storefront-api-first.md)). Route storefront do module **Storefront** khai báo, nghiệp vụ nằm ở module được ghi trong cột.
- Giờ chạy lịch trong bảng là UTC như trong code (giờ Việt Nam = +7).
- Tính năng của plugin (CMS, wishlist, combo, lookbook, kho nhiều nơi…) **không** nằm ở đây — xem [plugin-catalog](../05-plugin/plugin-catalog.md).

## Bản đồ nhanh

| Vòng | Module | Tính năng chính | Admin | Storefront / API | Tài liệu |
|---|---|---|---|---|---|
| 0 | Shared | Tiền, idempotency, số thứ tự, page cache; cửa hàng, thị trường và tỷ giá, cấu hình namespace (gộp Tenancy, [ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)) | (qua Extension → Cài đặt) | `GET /store` | [money](../02-architecture/money.md) |
| 0 | Identity | Nhân viên, vai trò, đăng nhập Admin, bộ lọc lưu sẵn, nhật ký thao tác | 38 route | — | [security](../15-security/security.md) |
| 0 | Extension | Plugin, hook, cài đặt, thị trường, báo cáo, widget | 34 route | — | [extension-model](../04-extension/extension-model.md) |
| 1 | Catalog | Sản phẩm, biến thể, danh mục, bộ sưu tập, media | 86 route | sản phẩm, danh mục, thương hiệu, tìm kiếm | [catalog-pricing](../03-domains/catalog-pricing.md) |
| 1 | Pricing | Bảng giá, giá hàng loạt, hạn mức giá | 24 route | giá thành viên | [catalog-pricing](../03-domains/catalog-pricing.md) |
| 1 | Inventory | Tồn kho, giữ hàng, phiếu nhập, kiểm kê | 30 route | tồn bán được trên PDP | [inventory](../08-inventory/inventory.md) |
| 1 | Promotion | Khuyến mãi, mã giảm giá, chiến dịch | 17 route | áp mã vào giỏ | [promotion](../03-domains/promotion.md) |
| 1 | Cart | Giỏ theo token, gộp giỏ, link giỏ dựng sẵn, giỏ bỏ quên | — | giỏ hàng | [cart-checkout](../03-domains/cart-checkout.md) |
| 1 | Checkout | Báo giá, đặt hàng idempotent, đơn thay thế | — | thanh toán | [cart-checkout](../03-domains/cart-checkout.md) |
| 1 | Customer | Tài khoản, địa chỉ, consent, nhóm, gộp/ẩn danh | 10 route | 30 endpoint `auth`/`me` + trang tài khoản | [customer](../03-domains/customer.md) |
| 1 | Ordering | Đơn hàng, máy trạng thái, xác nhận, sửa đơn trước khi giao, huỷ, in phiếu | 27 route | xem/huỷ/tra cứu đơn | [order](../09-order/order.md) |
| 1 | Payment | Khoản thanh toán, callback cổng, hoàn tiền, đối soát | 13 route | thanh toán lại, trạng thái | [payment](../10-payment/payment.md) |
| 1 | Fulfillment | Vận đơn, đẩy lên hãng, webhook, phí hãng | 16 route | webhook hãng | [fulfillment](../09-order/fulfillment.md) |
| 1 | Returns | Đổi/trả, duyệt, nhận hàng, hoàn tiền, đổi hàng | 16 route | gửi/huỷ yêu cầu, ảnh | [order §7](../09-order/order.md#7-returns-rma) |
| 1 | Notification | Mẫu tin, gửi bất đồng bộ, nhật ký, gửi lại tin lỗi, email thử | 7 route | — | [notification](../03-domains/notification.md) |
| 1 | Integration | Outbox/inbox, event feed, webhook, API v1 (đóng băng) | 3 route | 5 endpoint `/api/integration/v1` | [integration-platform](../11-integration/integration-platform.md) |
| 1 | Storefront | Trang SSR, theme, menu, Builder trang chủ, SEO, page cache | 18 route | 190 route (SSR `vi` + `en`, 49 endpoint API) | [storefront](../14-storefront/storefront.md) |

## Vòng 0 — Microkernel

### Shared

| Nhóm | Tính năng |
|---|---|
| Kiểu dữ liệu | `Money` (số nguyên minor unit, không float — R16), ngữ cảnh request/actor (`CurrentContext`), số thứ tự (`number_sequences`, dùng cho số đơn) |
| Idempotency | `IdempotencyStore` lưu response theo key; cùng key khác body → xung đột. Dùng cho đặt hàng, gửi đổi/trả |
| Page cache | Gắn tag theo trang, tăng version tag theo lô (`BatchedPageCacheInvalidator`) |
| Điểm mở rộng trung lập thị trường | `PhoneNumberPolicy`, `AddressDirectory`, `AlertChannel` (plugin `vani.phone-vn`, `vani.provinces-vn` lấp chỗ) |
| Lệnh / lịch | `model:prune` (03:30, dọn dữ liệu quá hạn của mọi model đã khai), `vani:cache:prune-durable` (mỗi giờ), `vani:page-cache:invalidate` (mỗi phút) |

Cửa hàng và cấu hình (gộp từ Tenancy):

- Một cửa hàng, một người bán.
- `Settings` đọc cấu hình theo namespace (core + plugin), mặc định ở `config/vanishop.php`; giao diện sửa nằm ở Extension → Cài đặt.
- Thị trường (nước giao tới, tiền tệ, ngôn ngữ) và tỷ giá ([ADR-061](../19-adr/ADR-061-cross-border-markets.md)); giao diện sửa ở Extension → Cài đặt → Thị trường.
- Storefront đọc hồ sơ cửa hàng và thị trường đang xem qua `GET /api/storefront/v1/store`.

### Identity

| Nhóm | Tính năng | Route / lệnh |
|---|---|---|
| Đăng nhập Admin | Đăng nhập/đăng xuất, quên & đặt lại mật khẩu, nhận lời mời | `login`, `quen-mat-khau`, `dat-lai-mat-khau/{token}`, `loi-moi/{token}` |
| Hồ sơ nhân viên | Sửa hồ sơ, đổi mật khẩu, chọn ngôn ngữ Admin | `ho-so`, `ho-so/mat-khau`, `ngon-ngu` |
| Nhân viên | Mời, sửa, khoá/mở khoá, gửi lại lời mời | `staff`, `staff/{staff}/lock|unlock|resend-invite` |
| Vai trò (RBAC) | CRUD vai trò, vai trò mẫu cho 4 team, quyền theo nhóm/plugin, quyền `customers.pii` che liên hệ khách | `staff/roles` |
| Bảo mật | Đổi đường dẫn Admin | `security/admin-path`, `vani:admin-path` |
| Bộ lọc lưu sẵn | Mỗi nhân viên lưu, mở lại, xoá bộ lọc của các danh sách Admin | `bo-loc` |
| Nhật ký thao tác | Màn chỉ đọc, lọc theo người, hành động, đối tượng, ngày; bảng chỉ thêm; lưu trữ dòng cũ sang `audit_logs_archive` | `audit`, `vani:audit:archive` (21:30 hằng ngày) |
| Khởi tạo | Tạo Owner, đặt lại mật khẩu nhân viên từ CLI | `vani:staff:create-owner`, `vani:staff:reset-password` |

### Extension

| Nhóm | Tính năng | Route / lệnh |
|---|---|---|
| Quản lý plugin | Danh sách, chi tiết, cài/bật/tắt/nâng cấp/gỡ, thao tác hàng loạt (cả nâng cấp), trang cài đặt plugin (secret mã hoá), icon | `plugins`, `plugins/{plugin}/install|enable|disable|upgrade|uninstall|settings`, `plugins/bulk` |
| CLI plugin | Cài, bật, tắt, gỡ, nâng cấp, seed, cache manifest, chẩn đoán, liệt kê hook, kiểm tra sức khoẻ | `vani:plugin:*`, `vani:flows`, `vani:install` |
| Cài đặt | "Cài đặt hệ thống" theo nhóm (nơi duy nhất đặt cấu hình kinh doanh, vận hành); khoá storefront ngoài (cấu hình plugin ở trang plugin `plugins/{plugin}/settings`) | `settings`, `settings/{group}`, `settings/storefront-keys/{id}` |
| Thị trường | Thêm, sửa, xoá thị trường với tiền tệ bất kỳ; chọn thị trường ưu tiên theo ngôn ngữ; nhập tỷ giá | `settings/markets*` |
| Bộ nhớ đệm | Trạng thái cache; làm mới một trang, từng loại trang, từng phần dữ liệu; áp dụng thay đổi đang chờ; xoá toàn bộ | `settings/cache`, `settings/cache/page`, `settings/cache/parts`, `settings/cache/pending`, `settings/cache/clear` |
| Báo cáo | Khung báo cáo do plugin cung cấp (`ReportProvider`), xem + xuất file | `reports`, `reports/{key}`, `reports/{key}/export` |
| Mở rộng Admin | Nút hành động/công cụ của plugin trên tài nguyên Core, widget dashboard, menu Admin, trang tài khoản khách của plugin | `extensions/{resource}/actions|tools/{plugin}/{key}` |
| Tác vụ vận hành | Danh sách tác vụ do Core/plugin khai báo (dựng lại chỉ mục, sửa số đang giữ, sao lưu và diễn tập khôi phục, chẩn đoán plugin…), chạy tay, xem lần chạy, cảnh báo khi hàng đợi bận | `operations`, `operations/run`, `operations/{task}` |
| Việc nền bị lỗi | Việc trong hàng đợi đã hết lần thử: xem lỗi, chạy lại, bỏ khỏi danh sách | `operations/failed-jobs`, `operations/failed-jobs/retry|dismiss` |
| An toàn | Circuit breaker khi plugin lỗi, plugin không tương thích `requires.*` không được nạp, xả dần plugin bị tắt | `vani:plugin:health` (15 phút), `vani:plugin:finish-draining` (5 phút) |

## Vòng 1 — Commerce Core

### Catalog

| Nhóm | Tính năng | Route Admin (`catalog/…`, `media/…`) |
|---|---|---|
| Sản phẩm | CRUD, nhân bản, sửa hàng loạt (trạng thái, phân loại, trường), xoá hàng loạt, lấy danh sách id theo bộ lọc | `products`, `products/bulk-*`, `products/{product}/duplicate`, `products/ids` |
| Biến thể | 1–3 trục tuỳ chọn (option type/value), đổi sản phẩm đơn ⇄ có biến thể giữ id SKU; SKU đã có dữ liệu không xoá được | `option-types`, `option-types/{id}/values` |
| Ảnh & video | Ảnh theo biến thể (tải lên, chọn từ thư viện, sao chép, sắp xếp), gán ảnh, video sản phẩm (driver plugin, ví dụ YouTube) | `products/{product}/variants/{variant}/images*`, `products/{product}/videos*` |
| Set bán một SKU | Thẻ "Set gồm các món": tìm món, gợi ý SKU theo cỡ/màu, giá tự tính theo món ([ADR-059](../19-adr/ADR-059-set-sku-components.md)) | `products/{product}/set`, `products/{product}/set/candidates` |
| Liên kết sản phẩm | Loại liên kết (mua kèm, tương tự…), nhóm sản phẩm liên kết | `link-types`, `products/{product}/links` |
| Phân loại | Danh mục (cây, đa ngôn ngữ), thương hiệu, thuộc tính + giá trị, bộ sưu tập thủ công/tự động theo điều kiện (xem trước) | `categories`, `brands`, `attributes`, `collections`, `collections/preview` |
| Bộ lọc storefront | Chọn thuộc tính/tuỳ chọn làm facet | `filters` |
| Từ đồng nghĩa | Nhóm từ cùng nghĩa cho tìm kiếm trên cửa hàng | `search`, `search/synonyms` |
| Xuất xứ và dữ liệu hải quan | Nước xuất xứ hiện ở trang sản phẩm; mã HS, mô tả hàng cho đơn quốc tế; điền hàng loạt hoặc bằng file sản phẩm | `products/bulk-customs` |
| Nhập/xuất | Xuất file sản phẩm (gồm các món của set); nhập file lớn chạy nền theo lô, xem tiến độ lần chạy | `products/export`, `products/import`, `products/import/runs/{run}` |
| Thư viện media | Thư mục, tải lên, đổi tên, di chuyển, xoá, điểm lấy nét, ảnh poster video, kích thước ảnh + xoá cache | `media`, `media/folders*`, `media/items*`, `media/sizes*` |
| Storefront | Danh sách có facet (màu, thuộc tính, thương hiệu), PDP, danh mục, thương hiệu, bộ sưu tập, gợi ý tìm kiếm (SQL), ghi lượt xem | `GET /products`, `/products/{slug}`, `/categories*`, `/brands*`, `/collections/{slug}`, `/search/suggestions`, `POST /products/views` |
| Ảnh động | Sinh ảnh theo kích thước khi được gọi, cache trên đĩa | `GET cache/media/{shard}/{checksum}-{size}.{ext}`, `vani:media:cache` |
| Read model | `product_listing` + `product_facet_values` cho listing/facet; dựng lại toàn bộ | `vani:catalog:rebuild-listing` |
| Beacon lượt xem | Lọc trùng cùng người xem 30 phút, chỉ mẫu đang bán → event `ProductViewed`; đếm và thống kê ở plugin `vani.product-views` (0.5.183) | `POST /api/storefront/v1/products/views` |
| Beacon từ khoá | Lọc trùng 30 phút, bỏ email và số điện thoại → event `ProductsSearched`; thống kê ở plugin `vani.search-terms` | `POST /api/storefront/v1/search/terms` |
| Phản ứng event | `ProductUpdated`/`ProductArchived`/`PriceChanged`/`AvailabilityChanged` → xếp hàng xoá page cache (tồn: chỉ SKU có thể đổi nhãn còn hàng) | — |

### Pricing

| Nhóm | Tính năng | Route Admin (`pricing/…`) |
|---|---|---|
| Giá niêm yết | Một bảng `base` cho mọi SKU; sửa giá theo sản phẩm; áp giá hàng loạt có xem trước | `base-prices/{productId}`, `base-prices/bulk(/preview)` |
| Bảng giá | Bảng sale/thành viên theo lịch + ưu tiên; CRUD, ngừng, thêm/bớt sản phẩm, ứng viên, sửa giá trong bảng, tạo bảng hàng loạt từ sản phẩm (xem trước) | `price-lists*` |
| Nhập/xuất | Xuất/nhập file giá của một bảng; xem trước giá cũ/mới rồi mới ghi | `price-lists/{id}/export|import(/{token})` |
| Lịch sử | Nhật ký đổi giá (`price_history`) | `history` |
| Hạn mức giá | Giới hạn số lượng mua theo giá (`PriceQuotas`), trả lượt khi huỷ đơn/huỷ dòng | — |
| Storefront | Giá thành viên cho khách đăng nhập | `GET /me/prices` |
| Giải thích giá | Vì sao SKU đang có giá này: bảng giá thắng, các bảng đã xét, bảng bị loại; theo khách thường hoặc nhóm khách. Nút ở trang sản phẩm | `pricing/explain` |
| Lịch | Tính lại giá set, đồng bộ giá niêm yết và giá bán vào chỉ mục (03:10); tính lại giá bán khi qua mốc lịch bảng giá (mỗi phút) | `vani:pricing:sync-list-prices`, `vani:pricing:sync-sale-prices` |
| Phản ứng event | `PriceChanged` → đồng bộ giá niêm yết và giá bán; `ProductDuplicated` → chép giá; `PriceChanged`/`ProductUpdated` → tính lại giá set; `ProductListingProjected` → chỉ mục giá, giá bán. Hạn mức do Ordering trả trong transaction huỷ đơn | — |

### Inventory

| Nhóm | Tính năng | Route Admin (`inventory/…`) |
|---|---|---|
| Tồn kho | Lưới tồn theo SKU, đổi tồn một dòng/theo lô/hàng loạt, đặt kho mặc định, sửa theo kho | `stock`, `stock/batch|bulk`, `stock/default-location`, `stock/location/{location}` |
| Nhập/xuất tồn | Xuất file, nhập file chạy nền, xem lần chạy | `stock/export`, `stock/import(/{token})`, `stock/runs/{run}` |
| Phiếu nhập | Tạo nháp (dán dữ liệu để phân tích), sửa, huỷ, nhập kho — cộng tồn đúng một lần | `receipts*`, `receipts/parse`, `receipts/{id}/receive|cancel` |
| Kiểm kê | Phiên kiểm, ghi số đếm theo dòng, áp chênh lệch (giữ hàng bán trong lúc đếm), huỷ | `counts*`, `counts/{id}/lines`, `counts/{id}/apply|cancel` |
| Thẻ kho | Sổ biến động `stock_movements` (chỉ thêm) của một SKU: lọc theo kho, loại biến động, phân trang | `movements` |
| Đối soát | Xem kết quả đối soát tồn nội bộ | `reconciliations*`, `vani:inventory:verify` (20:30) |
| Giữ hàng | Giữ atomic khi đặt hàng, nhả khi hết hạn, chốt khi rời kho | `vani:inventory:release-expired` (mỗi phút) |
| Báo hàng sắp hết | Mỗi giờ gửi nhân viên một email gộp SKU vừa sắp hết hoặc hết hàng | `vani:inventory:notice-low-stock` |
| Đặt trước / hàng đang về | `Backorders`, `IncomingStock` cho plugin (ví dụ `vani.preorder`) | — |
| Khác | Tạo kho mặc định, đồng bộ chỉ mục lưới tồn | `vani:inventory:ensure-location`, `vani:inventory:sync-stock-grid` |
| Phản ứng event | `AvailabilityChanged`/`ProductListingProjected` → cập nhật tồn trên listing và chỉ mục lưới tồn | — |

Kho nhiều nơi và chuyển kho (`/inventory/locations`, `/inventory/transfers`) là plugin `vani.warehouse` ([ADR-042](../19-adr/ADR-042-inventory-warehouse-plugins.md)); Inventory chỉ giữ event `StockTransfer*`.

### Promotion

| Nhóm | Tính năng | Route Admin (`promotion/…`) |
|---|---|---|
| Khuyến mãi | CRUD; hành động có sẵn: giảm % / số tiền theo đơn hoặc theo sản phẩm; luật và hành động thêm bằng plugin (`vani.promotion-rules`) | `promotions*` |
| Mã giảm giá | Tạo/sửa voucher của một khuyến mãi, giới hạn lượt tổng/theo mã/theo khách | `promotions/{id}/vouchers*` |
| Chiến dịch | Khuyến mãi + bảng giá chạy chung lịch; bật, dừng | `campaigns*`, `campaigns/{id}/activate|stop` |
| Engine | Trần giảm (VN 50%, tính chung với giảm từ bảng giá), không làm giá âm, giải thích vì sao mã không áp được | — |
| Storefront | Áp/bỏ mã trên giỏ | `PUT /carts/{cart}/vouchers`, `POST gio-hang/ma-giam-gia` |
| Phản ứng event | `CustomerMerged` → gộp lượt dùng mã | — |

### Cart

| Nhóm | Tính năng | Route / lệnh |
|---|---|---|
| Giỏ hàng | Tạo giỏ theo token (`X-Vani-Cart-Token`), thêm/sửa/xoá dòng, chọn dòng để thanh toán, tuỳ chọn dòng do plugin chuẩn hoá | `POST /carts`, `/carts/{cart}/lines*`, `PUT /carts/{cart}/selection`; Blade `gio-hang*` |
| Link giỏ dựng sẵn | Nhân viên chọn món và mã giảm giá, gửi khách link; khách xem rồi tự thêm vào giỏ | Admin `storefront/cart-links*`; `GET /cart-link`, `POST /carts/{cart}/link`; Blade `gio-hang/link` |
| Đổi thị trường | Giỏ tính lại giá theo tiền tệ của nơi giao, báo món chưa bán ở đó | `PUT /carts/{cart}/market` |
| Gộp giỏ | Gộp giỏ khách vãng lai vào giỏ tài khoản khi đăng nhập | `POST /auth/login` (`cart_id`), `GET /me/cart` |
| Giỏ bỏ quên | Phát `CartAbandoned` (plugin `vani.abandoned-cart` gửi nhắc) | `vani:cart:detect-abandoned` (5 phút) |
| Dọn dẹp | Xoá giỏ cũ | `model:prune` (03:30, `Cart` là `MassPrunable`) |

### Checkout

| Nhóm | Tính năng | Route |
|---|---|---|
| Báo giá | Pipeline tổng tiền: tạm tính → khuyến mãi → phí giao → thuế → chặn; phương thức giao/thanh toán khả dụng | `POST /checkout/{cart}/quote` |
| Đặt hàng | Idempotent theo `Idempotency-Key`; giữ hàng + tạo đơn + ghi lượt mã trong một transaction; khách xác nhận lại khi tổng đổi; trả `payment.action` | `POST /checkout/{cart}/orders`; Blade `thanh-toan` |
| Đơn thay thế | Tạo đơn đổi hàng từ yêu cầu đổi/trả (`ReplacementOrders`) | gọi từ Returns |
| Điểm mở rộng | `CheckoutValidator`, `ShippingRateProvider`, `TaxCalculator`, `TotalsCalculator` (plugin phí giao, VAT…) | — |
| Phản ứng event | Không có: nhả hàng, trả lượt mã và suất giá do Ordering làm ngay trong transaction huỷ đơn | — |

### Customer

| Nhóm | Tính năng | Route |
|---|---|---|
| Đăng ký/đăng nhập | Đăng ký email qua link xác minh, đăng nhập email + mật khẩu, quên/đặt lại mật khẩu, đăng nhập mạng xã hội qua `AuthProvider` của plugin, đăng xuất | `/auth/*`; Blade `tai-khoan/dang-ky|dang-nhap|quen-mat-khau…` |
| Hồ sơ | Xem/sửa hồ sơ, đổi mật khẩu, gửi lại email xác minh | `GET/PATCH /me`, `PUT /me/password`, `POST /me/email/verification` |
| Sổ địa chỉ | CRUD, đặt mặc định | `/me/addresses*`; Blade `tai-khoan/dia-chi*` |
| Consent | Bật/tắt nhận tin theo kênh × mục đích, huỷ nhận tin bằng link | `/me/consents`; Blade `tai-khoan/nhan-tin`, `huy-nhan-tin/{customer}/{channel}` |
| Điều khoản khi mở tài khoản | Hỏi khách đồng ý tài liệu do plugin khai, ghi phiên bản khách đồng ý | `RegistrationConsent`; `vani.cms`: Admin → Nội dung → Chính sách |
| Quyền dữ liệu | Xuất dữ liệu cá nhân gồm cả phần của module và plugin đang bật (khách tải ở trang hồ sơ, nhân viên xuất ở trang khách), tự xoá tài khoản (mật khẩu hoặc mã một lần; kiểm tra đơn đang mở) | `GET /me/export`, `/me/delete*`; Blade `tai-khoan/tai-du-lieu`, `tai-khoan/xoa*`; Admin `customers/{customer}/export` |
| Admin | Danh sách (lọc theo nhóm, tag, hành vi mua), chi tiết, gộp tài khoản, ẩn danh, ghi chú CSKH, gán nhóm/nhãn, CRUD nhóm khách | `customers*`, `customer-groups*` |
| Phản ứng event | `OrderPlaced`/`OrderCancelled`/`OrderLinesCancelled` → tính lại số liệu khách; `OrderPlaced` → nhớ ngôn ngữ ưa dùng | — |

### Ordering

| Nhóm | Tính năng | Route Admin (`orders/…`) |
|---|---|---|
| Danh sách đơn | Lọc theo trạng thái/thanh toán, tìm số đơn hoặc SĐT, hàng đợi công việc ("Cần xác nhận"…), nhãn rủi ro | `orders` |
| Lệnh từng đơn | Xác nhận, huỷ có lý do, huỷ một phần dòng, hoàn tất, ghi chú, đổi địa chỉ và số điện thoại trước khi giao, đổi size/màu dòng trước khi giao (L41), sửa phí giao, thêm hàng và đổi sang mẫu khác trước khi giao (L117), đổi trạng thái (ghi đè có kiểm soát), hành động trạng thái của plugin, gửi xác nhận qua kênh | `orders/{order}/confirm|cancel|cancel-lines|complete|notes|shipping-address|phone|change-variant|shipping-fee|lines|lines/{line}/replace|status|status-actions/{code}|confirmation/{channel}` |
| Hàng loạt | Xác nhận, đổi trạng thái, gửi xác nhận, nhận việc | `orders/bulk-confirm|bulk-status|bulk-confirmation/{channel}|bulk-work` |
| In & xuất | In phiếu giao (mẫu do plugin thay được), xuất file đơn (quyền `orders.export`) | `orders/print`, `orders/export` |
| Storefront | Xem đơn bằng token, tra cứu số đơn + SĐT (thông tin bị che), huỷ đơn, xác nhận đã nhận hàng, lịch sử đơn của tài khoản | `/orders/{order}`, `/orders/track`, `/orders/{order}/cancel|received`, `/me/orders*`; Blade `don-hang/{order}`, `tra-cuu-don`, `tai-khoan/don-hang*` |
| Máy trạng thái | 4 chiều trạng thái (đơn, thanh toán, giao hàng, đổi trả), `order_events` chỉ thêm, snapshot dòng/giá/địa chỉ | — |

### Payment

| Nhóm | Tính năng | Route |
|---|---|---|
| Khoản thanh toán | Danh sách; thu tiền khoản đã uỷ quyền, ghi nhận đã thu COD, xác nhận đã nhận chuyển khoản | `payment/payments`, `payments/{payment}/capture|collect|confirm` |
| Hoàn tiền | Tạo hoàn tiền (≤ số đã thu), đánh dấu đã chuyển trả, chi trả qua kênh plugin (`RefundPayout`); tuỳ chọn người khác duyệt trước khi hoàn | `payments/{payment}/refunds`, `refunds/{refund}/approve|reject|complete`, `refunds/{refund}/payout/{channel}` |
| Đối soát lệch | Số tiền lệch không ghi nhận mà vào sổ đối soát; xử lý từng dòng/hàng loạt | `reconciliation/{entry}/resolve`, `reconciliation/bulk-resolve` |
| Cổng thanh toán | Callback/IPN chung, Return URL chung; cổng là plugin (COD, chuyển khoản) | `api/payments/{gateway}/callback`, `_vani/payments/{gateway}/return` |
| Storefront | Xem trạng thái, thanh toán lại đơn chưa trả, đổi chuyển khoản sang trả khi nhận hàng | `GET /payments/{payment}`, `POST /orders/{order}/payment/retry`, `POST /orders/{order}/payment/cod`; Blade `don-hang/{order}/thanh-toan`, `don-hang/{order}/tra-khi-nhan-hang` |
| Lịch | Huỷ khoản quá hạn (mỗi phút), tra cứu trạng thái cổng (mỗi phút), xử lý hoàn tiền đang chờ (5 phút), gửi lại lệnh thu/huỷ khoản giữ tiền (5 phút), so khoản đã thu với cổng (21:00) | `vani:payment:expire|reconcile|refunds|authorizations|verify` |
| Phản ứng event | `OrderCancellationRecorded`, `OrderAmountChangeRecorded` (trong transaction của đơn) → tất toán, đổi số phải thu; `ShipmentStatusChanged` → thu khoản đã uỷ quyền khi hàng rời kho. COD: Fulfillment gọi `Payments::collectCod` khi giao xong | — |

### Fulfillment

| Nhóm | Tính năng | Route |
|---|---|---|
| Vận đơn | Danh sách, tạo, tách kiện, huỷ, đổi trạng thái thủ công từng vận đơn hoặc hàng loạt (chọn nhiều, dán mã vận đơn) | `fulfillment/shipments`, `shipments/{id}/split|cancel|status`, `shipments/bulk-status` |
| Đẩy lên hãng | Đặt chỗ, đẩy từng vận đơn/hàng loạt, tạo hàng loạt, bàn giao shipper hàng loạt (mặc định thủ công — ADR-046) | `shipments/{id}/book|push`, `shipments/bulk-create|bulk-push|bulk-hand-over` |
| Mã vận đơn | Nhập mã theo file cho hãng không có API (xem trước rồi ghi), xuất danh sách | `shipments/import-tracking(/{token})`, `shipments/export` |
| Webhook hãng | Nhận trạng thái, chỉ đi tiến (webhook cũ không làm lùi) | `api/shipping/{carrier}/webhook` |
| Phí hãng | Ghi và sửa phí hãng theo kiện, sửa tay trên trang đơn. Nhập bảng kê COD: plugin `vani.cod-statement` | `shipments/{id}/carrier-fee` |
| Lấy hàng trả | Gọi hãng lấy hàng trả (`ReturnPickup`) cho Returns | — |
| Lịch | Hoàn tất đơn đã giao hết và hết hạn đổi trả (mỗi giờ) | `vani:orders:complete-delivered` |
| Phản ứng event | `OrderConfirmed` → tạo vận đơn nháp; `OrderCancellationRecorded` (huỷ cả đơn hoặc một phần) → huỷ, dựng lại vận đơn; `OrderAmountChangeRecorded`, `OrderLineVariantChanged` → dựng lại vận đơn; `OrderRecipientChangeRecorded` → từ chối khi vận đơn đã đặt ở hãng; `OrderStatusOverridden` → tất toán | — |

### Returns

| Nhóm | Tính năng | Route |
|---|---|---|
| Khách gửi yêu cầu | Chọn dòng đã giao trong hạn, lý do, ảnh; huỷ; báo đã gửi hàng về (token đơn + `Idempotency-Key`) | `POST /orders/{order}/returns`, `…/returns/{return}/cancel|photos|shipped`; Blade `don-hang/{order}/doi-tra*` |
| CSKH tạo hộ | Tạo yêu cầu từ trang đơn, không giới hạn ngày | `returns/returns/create/{order}` |
| Xử lý | Duyệt/từ chối/chuyển trạng thái, gọi hãng lấy hàng, nhận hàng ghi tình trạng (bán được → nhập lại kho), hoàn tất bằng hoàn tiền hoặc đơn thay thế; thao tác hàng loạt (duyệt, nhận hàng có xem trước) | `returns/{return}/transition|pickup|receive|resolve`, `returns/bulk-approve|bulk-receive` |
| Tiền hoàn | Từ thành tiền dòng đã phân bổ giảm giá, không hoàn phí giao; phí ship trả hàng và bên chịu | — |
| Lý do | CRUD lý do, cờ "lỗi do cửa hàng" | `returns/reasons*` |
| Ảnh đính kèm | Phục vụ ảnh có kiểm soát; xoá ảnh cũ theo hạn, xoá ảnh của khách bị ẩn danh | `_vani/doi-tra/anh/{attachment}`, `vani:returns:purge-attachments` (20:45) |
| Điểm mở rộng | `ReturnPolicy` (mặc định `days_window`, plugin có thể tự duyệt) | — |

### Notification

| Nhóm | Tính năng | Route Admin (`notifications/…`) |
|---|---|---|
| Mẫu tin | CRUD mẫu theo loại × kênh × ngôn ngữ | `templates*` |
| Kênh gửi | Bảng sự kiện × kênh bật/tắt; gửi mọi kênh hoặc lần lượt theo thứ tự ưu tiên có kênh dự phòng; khung giờ gửi tin quảng cáo | `channels*` |
| Nhật ký | Xem tin đã gửi/lỗi, gửi lại tin lỗi | `logs`, `logs/resend` |
| Email | Gửi email thử theo cấu hình SMTP trong Cài đặt | `mail/test` |
| Gửi | Bất đồng bộ, idempotent theo key; tin marketing cần consent; kênh ngoài email là plugin (`vani.zalo-zns`) | — |
| Lịch | Dọn nhật ký cũ (03:30) | `model:prune` (`NotificationLog` là `MassPrunable`) |
| Phản ứng event | `OrderPlaced`, `OrderCancelled`, `ShipmentStatusChanged`, `PaymentInstructed`, `PaymentCaptured`, `RefundCompleted`, `ReturnRequested`, `ReturnStatusChanged` và các event sửa đơn → gửi tin cho khách; `OrderPlaced`, `ReturnRequested`, `RefundAwaitingPayout`, `StockRanLow` → báo nhân viên qua email | — |

### Integration (đóng băng tăng trưởng)

| Nhóm | Tính năng | Route / lệnh |
|---|---|---|
| Integration API v1 | Event feed, danh sách/chi tiết đơn, xác nhận đã nhận đơn, ghi mức tồn | `GET /api/integration/v1/events`, `/orders*`, `POST /orders/{number}/acknowledgements`, `PUT /inventory/levels` |
| Outbox/inbox | Ghi event nghiệp vụ, gửi webhook HMAC có circuit breaker, xử lý inbox idempotent | `vani:integration:dispatch`, `vani:integration:process-inbox` (mỗi phút) |
| Admin | Tình trạng tích hợp, phát lại event, nối lại subscription bị dừng | `integration`, `integration/replay`, `integration/subscriptions/{id}/resume` |
| Vận hành | Tạo client/key, đăng ký webhook, đối soát đơn (mỗi giờ), dọn dữ liệu (21:10) | `vani:integration:client|webhook|replay|reconcile-orders|prune` |
| Phản ứng event | Lắng nghe event domain và ghi vào feed (`PublishDomainEvents`) | — |

### Storefront

| Nhóm | Tính năng | Route |
|---|---|---|
| Trang SSR | Trang chủ, danh mục, sản phẩm, bộ sưu tập, thương hiệu, tìm kiếm, giỏ, thanh toán, đơn, tra cứu đơn, tài khoản (URL tiếng Việt — ADR-038) | `/`, `danh-muc*`, `san-pham/{slug}`, `bo-suu-tap*`, `thuong-hieu*`, `tim-kiem`, `gio-hang*`, `thanh-toan`, `don-hang*`, `tra-cuu-don`, `tai-khoan*` |
| API cho storefront | Cặp endpoint cho mọi tính năng trên, dữ liệu trang chủ, menu, địa giới theo nước, hồ sơ cửa hàng | `GET /pages/home`, `/menus/{location}`, `/address/{country}/regions(/{region}/cities)`, `/store` |
| Theme | Chọn/cấu hình theme | Admin `storefront/theme-settings` |
| Menu | Sửa nháp, xuất bản, bỏ nháp, khôi phục phiên bản, chọn liên kết theo loại, kiểu mega-menu có banner ảnh | Admin `storefront/menus*` |
| Builder trang chủ | Cơ chế Builder của Core; lưới sản phẩm, lưới thương hiệu, banner, văn bản và các khối nội dung của plugin (`vani.storefront-extras`…); nháp/xuất bản/khôi phục | Admin `storefront/builder/home*` |
| SEO | Sitemap theo trang, robots, alternate, chia sẻ | `sitemap.xml`, `sitemap/{page}.xml`, `robots.txt` |
| Bán ra nước ngoài | Ô "Giao đến" và ngôn ngữ, giá theo tiền tệ của thị trường, ô địa chỉ theo nước ([storefront](../14-storefront/storefront.md)) | cookie `vani_ship_to`, header `X-Vani-Market` (API) |
| Page cache | Cache trang theo tag, xoá thủ công, liệt kê tag | Admin `storefront/page-cache/clear`, `vani:page-cache:tags` |
| Khác | Xem trước chế độ bảo trì, phiên khách (`_vani/phien`) | Admin `storefront/maintenance-preview` |
| Phản ứng event | `SettingChanged` → xoá page cache liên quan | — |

## Luồng event giữa các module

Chỉ liệt kê listener đăng ký trong `*ServiceProvider.php` của Core (lệnh: `grep -n "listen(" modules/*/*ServiceProvider.php`). Plugin nghe thêm qua hook/manifest, xem [extension-point-catalog](../04-extension/extension-point-catalog.md).

| Event (phát từ) | Module nghe → việc làm |
|---|---|
| `OrderPlaced` (Ordering) | Customer → số liệu khách, ngôn ngữ ưa dùng · Notification → tin đặt hàng |
| `OrderConfirmed` (Ordering) | Fulfillment → tạo vận đơn nháp |
| `OrderCancellationRecorded` (Ordering, trong transaction huỷ đơn hoặc huỷ một phần) | Fulfillment → huỷ hoặc dựng lại vận đơn · Payment → tất toán. Nhả hàng, trả lượt mã và hạn mức giá: Ordering tự làm cùng transaction |
| `OrderCancelled` (Ordering) | Customer → số liệu · Notification → tin huỷ |
| `OrderLinesCancelled` (Ordering) | Customer → số liệu · Notification → tin đơn được sửa |
| `OrderLineVariantChanged` (Ordering) | Fulfillment → dựng lại vận đơn · Notification → tin đơn được sửa |
| `OrderAmountChangeRecorded` (Ordering, trong transaction sửa đơn) | Payment → đổi số phải thu, thu thêm hoặc hoàn · Fulfillment → dựng lại vận đơn khi tiền thu hộ đổi |
| `OrderRecipientChangeRecorded` (Ordering, trong transaction sửa đơn) | Fulfillment → từ chối đổi số điện thoại, địa chỉ khi vận đơn đã đặt ở hãng |
| `LateTransferRecorded` (Payment, trong transaction xác nhận tiền) | Fulfillment → dựng lại vận đơn thu hộ 0 đ, từ chối khi vận đơn đã đặt ở hãng |
| `OrderAmountChanged` (Ordering) | Customer → số liệu · Notification → tin đơn được sửa |
| `OrderStatusOverridden` (Ordering) | Fulfillment → tất toán theo trạng thái mới |
| `ShipmentStatusChanged` (Fulfillment) | Payment → thu khoản uỷ quyền · Notification → tin giao hàng |
| `PaymentCaptured`, `RefundCompleted` (Payment) | Notification → tin đã nhận tiền, đã hoàn tiền |
| `ReturnRequested`, `ReturnStatusChanged` (Returns) | Notification → tin từng bước đổi/trả |
| `PriceChanged` (Pricing) | Pricing → đồng bộ giá niêm yết, tính lại giá set · Catalog → xoá page cache |
| `ProductListingProjected` (Catalog) | Pricing → chỉ mục giá · Inventory → tồn trên listing, lưới tồn |
| `AvailabilityChanged` (Inventory) | Inventory → listing, lưới tồn, tồn của set · Catalog → xoá page cache |
| `CustomerMerged` / `CustomerAnonymized` (Customer) | Promotion → gộp lượt mã · Returns → xoá ảnh đính kèm · Payment → xoá tài khoản nhận tiền hoàn · Notification → chuyển nhật ký gửi tin, xoá người nhận và nội dung |
| `SettingChanged` (Shared) | Catalog → khai báo media trong cài đặt · Storefront → xoá page cache |

## Giới hạn hiện tại

Phần cửa hàng còn cần: [status](status.md#việc-còn-mở). Store credit, nhãn trả hàng của hãng: [không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật); Admin API v1 đang đóng băng.
