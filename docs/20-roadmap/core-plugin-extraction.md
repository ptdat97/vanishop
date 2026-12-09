# Kế hoạch tách capability khỏi Core và plugin bổ sung (2026-12)

> Trạng thái: **Planned** — lập 2026-12-09, đối chiếu Core `0.5.181`, extension API `1.77.0`. Nguồn: đợt rà soát tuân thủ [02-architecture](../02-architecture/overview.md) cùng ngày (arch test 123/123 pass). Tiêu chí vào Core hay làm plugin: [commerce-kernel §2](../02-architecture/commerce-kernel.md#2-tiêu-chí-vào-core-hay-làm-plugin). **Owner duyệt 2026-12-09**: làm T0 → T1; T4 để sau go-live SME.

## 0. Nguyên tắc chung

- Giữ nguyên bất biến và extension point hiện có ([commerce-kernel §3.2, §8](../02-architecture/commerce-kernel.md)). Không tách các hạng mục đã xác nhận giữ trong Core (§5).
- Thiếu extension point thì **thêm vào Core trước**, theo [commerce-kernel §9](../02-architecture/commerce-kernel.md#9-khi-core-thiếu-extension-point): contract/event/hook, catalog, implementation tham chiếu, contract test (R26).
- Không phá Storefront API đang dùng (vanishop-nextjs là client hợp đồng — [ADR-054](../19-adr/ADR-054-headless-contract-client.md)): field/endpoint giữ nguyên hoặc qua một bản deprecated trước.
- Mỗi hạng mục = một commit trên `main`: tăng `config/vanishop.php` `version` (và `extension_api` nếu `plugin-api.snapshot` đổi), mục [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md), sinh lại snapshot (`VANI_UPDATE_API_SNAPSHOT=1`), cập nhật [status](../00-overview/status.md), checklist clean-room trong commit message.
- Kiểm tra mỗi bước: `php artisan test --compact --testsuite=Architecture`, test feature của module/plugin bị chạm, contract test của tag liên quan, `vendor/bin/pint --dirty`.

## 1. Tổng quan

| # | Hạng mục | Loại | Ưu tiên | Phụ thuộc |
|---|---|---|---|---|
| T0 ✅ | Sửa tài liệu kiến trúc lệch code | Tài liệu | Ngay | — |
| T1 ✅ | Một ngưỡng "sắp hết hàng" cho Core và `vani.scarcity-signals` | EP mới + sửa ranh giới | Cao | — |
| T2 | Đếm lượt xem sản phẩm → plugin `vani.product-views` | Tách | Cao | — |
| T3 | Block `hero`, `rich_text` → `vani.storefront-extras` | Tách + EP | Trung bình | — |
| T4 | Nhập bảng kê COD → plugin `vani.cod-statement` | Tách + EP | Sau go-live SME (Owner, 2026-12-09) | Go-live SME |
| N1–N7 | Plugin tính năng mới | Plugin (+ EP) | Theo bảng §4 | Một số cần EP trước |

Đề xuất trong lần rà soát đã **bỏ** sau khi kiểm tra kỹ (xem §6): chuyển "từ khoá tìm kiếm nổi bật" và link mạng xã hội sang `vani.store-contents`; bỏ trạng thái `low_stock` khỏi Storefront API.

## 2. Việc dọn tài liệu (T0)

Sửa theo code (R24), không đổi version Core:

| Tài liệu | Sửa |
|---|---|
| [bounded-contexts §1](../02-architecture/bounded-contexts.md) | Shared: bỏ "địa giới hành chính VN" (đã ở `vani.provinces-vn`). Payment: bỏ "COD, chuyển khoản thủ công" (plugin hệ thống). Dòng Content: ghi thêm `vani.store-contents` |
| [bounded-contexts §2](../02-architecture/bounded-contexts.md) | Đưa Integration ra khỏi ô "Kernel nền tảng" — Integration là vòng 1 ([commerce-kernel §1.1](../02-architecture/commerce-kernel.md)) |
| [bounded-contexts §4](../02-architecture/bounded-contexts.md) | Mẫu cấu trúc module theo code thật: bỏ `Application/Commands`, `Queries`, `Repositories`, `Http/Resources`; dẫn sang [.ai/conventions/backend.md](../../.ai/conventions/backend.md) |
| [extension-point-catalog §7](../04-extension/extension-point-catalog.md) | Xoá dòng `DashboardWidget` (Implemented 0.3.12); kiểm tra lại dòng `FulfillmentMethod (pickup)` |
| Đối soát COD | Thống nhất: hiện ở Core (Fulfillment `CodStatement`), dự kiến tách sau go-live (T4) — ghi ở cả bounded-contexts và plugin-catalog |

Done: không còn mâu thuẫn trên; arch test `AgentGuidelinesTest` pass.

## 3. Tách capability

### T1. Một ngưỡng "sắp hết hàng"

**Vấn đề.** Có hai ngưỡng độc lập: Core `inventory.low_stock_threshold` (mặc định 3) quyết định `availability_status = low_stock` trong Storefront API và nhãn "Sắp hết hàng" của theme; `vani.scarcity-signals` có `low_stock_threshold` riêng (mặc định 5, có ngưỡng theo danh mục) cho nhãn "Sắp hết"/"Chỉ còn N". Một sản phẩm có thể hiện hai trạng thái trái nhau. Ngoài ra [ProductViews.php:195](../../modules/Storefront/Application/ProductViews.php) đọc thẳng setting của Inventory và tự đặt mặc định, không qua [LowStockThreshold](../../modules/Inventory/Application/LowStockThreshold.php).

**Giữ trong Core.** Giá trị `low_stock` của `availability_status` (trạng thái tồn trung lập, đã khoá trong `storefront-api.snapshot`) và cảnh báo tồn thấp trong Admin.

**Thay đổi Core (Inventory, Storefront):**
1. Contract `Modules\Inventory\Contracts\LowStockThresholds` (`#[PluginApi]`): `forProducts(array $productIds): array<int, int>` — ngưỡng theo sản phẩm.
2. Hook filter `vani.inventory.low_stock_threshold` (khai báo trong `modules/Inventory/hooks.php`): nhận ngưỡng mặc định + `productId` + `categoryIds`, trả `int`; plugin thu hẹp hoặc nới theo danh mục. Kiểm kiểu, lỗi listener → dùng mặc định.
3. `LowStockThreshold` implement contract; `ProductViews`, `StockGrid`, `ProductListStock`, `StockDashboardTasks` dùng chung contract. Xoá đọc setting trực tiếp trong Storefront.
4. Contract test cho hook; catalog + CHANGELOG (minor).

**Thay đổi plugin `vani.scarcity-signals` (major của plugin):**
- Bỏ setting `low_stock_threshold`; `threshold_overrides` (theo danh mục) cung cấp qua hook ở bước 2.
- Nhãn "Sắp hết"/"Chỉ còn N" dùng `availability_status`/ngưỡng từ Core.
- Migration settings: nếu giá trị cũ của plugin khác mặc định Core, ghi chú trong CHANGELOG plugin để Owner chọn lại ngưỡng ở Cài đặt (không tự ghi đè setting Core).

**Done:** cùng một variant, Storefront API, theme và badge của plugin cho cùng một kết luận; test feature Storefront + plugin cho trường hợp có ngưỡng theo danh mục.

### T2. Đếm lượt xem → `vani.product-views`

**Vì sao.** Không phải bất biến, không phải khung, không phải mặc định bắt buộc (tiêu chí §2 không thoả). Hiện ở Core: `ProductViewCounter`, bảng `product_view_stats`, lệnh `vani:catalog:flush-views` (mỗi phút), contract `ProductViewStatistics`, cột "lượt xem" ở danh sách sản phẩm Admin.

**Giữ trong Core.** Endpoint `POST /api/storefront/v1/products/views` (đã trong `storefront-api.snapshot`, theme và vanishop-nextjs đang gọi), phần xác định người xem (`viewer_id`/phiên/IP — logic tin cậy proxy BFF thuộc bảo mật bề mặt), luôn trả 204.

**Thay đổi Core (Catalog, Storefront):**
1. Event mới `Modules\Catalog\Events\ProductPageViewed(productId, viewerKey, customerId)` — phát mỗi beacon hợp lệ, sản phẩm đang hiển thị, **không ghi DB**. Không phát sau commit (không có transaction).
2. `ProductViewController` phát event thay cho gọi `ProductViewStatistics`.
3. `ProductViewStatistics`, event `ProductViewed`: đánh dấu deprecated ở bản này, gỡ ở bản sau (deprecation log, [ADR-048](../19-adr/ADR-048-extension-api-version.md)).
4. Gỡ cột lượt xem khỏi `Admin/ProductController@index`; gỡ `ProductViewCounter`, `FlushViewsCommand`, lịch chạy.
5. Bảng `product_view_stats`: Core **không** xoá ở bản này. Bản gỡ contract (bước 3) thêm migration xoá bảng, sau khi plugin đã chép dữ liệu.

**Plugin `vani.product-views` (kind `analytics`, không bundled):**
- Nghe `ProductPageViewed`: lọc trùng theo `viewerKey` + `DEDUPE_MINUTES`, đếm trong cache, `schedule()` mỗi phút ghi xuống `plg_product_views_stats`, gộp dữ liệu giờ > 30 ngày theo ngày — giữ nguyên hành vi hiện tại.
- Migration cài đặt: nếu `product_view_stats` tồn tại thì chép sang bảng của plugin.
- `adminColumn('products', 'views', …)` thay cột cũ; quyền xem như Catalog.
- Công bố contract `Plugin\ProductViews\Contracts\ProductViewCounts` cho `vani.reports` (cột lượt xem/chuyển đổi) — `vani.reports` khai `requires.plugins` tuỳ chọn hoặc kiểm tra plugin bật.

**Done:** tắt plugin → beacon vẫn 204, không lỗi, không cột; bật → số liệu cũ còn nguyên; test dedupe chuyển sang plugin; `ProductViewsTest` của Storefront chỉ còn test endpoint + event.

### T3. Block `hero` và `rich_text` → `vani.storefront-extras`

**Vì sao.** Banner và nội dung chữ là content; [commerce-kernel §1.1](../02-architecture/commerce-kernel.md) giao nội dung cho plugin, và `vani.storefront-extras` đã có video hero, slideshow, lưới banner, nội dung Markdown. Core giữ `product_grid`, `brand_grid` (dữ liệu catalog).

**Rào cản đã kiểm tra.**
- [PageBlocks.php:140-147](../../modules/Storefront/Application/PageBlocks.php) xử lý riêng `RichTextBlock` (giới hạn độ dài, chuẩn hoá HTML) — Core đang biết một block cụ thể.
- [CatalogScreens.php:63](../../modules/Storefront/Application/CatalogScreens.php) lấy ảnh block `hero` đầu tiên của trang chủ làm banner trang "tất cả danh mục".
- Block có `type` lạ được bỏ qua khi render (PageBlocks dòng 237–239), nên tắt plugin chỉ ẩn block, không lỗi.

**Thay đổi Core (Storefront):**
1. Interface tuỳ chọn `StorefrontBlockConfig` (`#[PluginApi]`): `normalize(array $config): array` + `validate(array $config): array<string, string>` (lỗi theo khoá). `PageBlocks` gọi cho mọi block implement nó; bỏ nhánh `instanceof RichTextBlock`. `RichTextRenderer` giữ trong Core như tiện ích (trường `rich_text` của Builder/theme settings là kiểu field trung lập).
2. Banner trang "tất cả danh mục": đổi sang setting theme hoặc slot `vani.storefront.catalog.categories_banner`, để `vani.store-contents` (đã sở hữu banner danh mục/thương hiệu/bộ sưu tập) cung cấp.
3. Gỡ `HeroBlock`, `RichTextBlock` khỏi tag `StorefrontBlock` của Core; chuyển nhãn dịch sang plugin.

**Plugin `vani.storefront-extras`:**
- Thêm `hero`, `rich_text` với **đúng mã type cũ** để dữ liệu Builder đã lưu dùng tiếp.
- Đổi thành `bundled: true` (cài mới vẫn có trang chủ đầy đủ); Owner vẫn tắt được.

**Done:** trang chủ đã lưu render giống trước (test snapshot HTML trên `DemoSeeder`); tắt plugin → block bị ẩn, trang không lỗi; Core không còn tên class block cụ thể trong `PageBlocks`.

### T4. Nhập bảng kê COD → `vani.cod-statement` (sau go-live SME)

**Lý do tách.** Cùng mẫu với `vani.bank-statement` (đã là plugin, dùng `Reconciliations` + `Payments`). Phần phân tích file mang đặc thù thị trường (alias cột tiếng Việt "phí ship", "cước phí"…) và mỗi hãng một định dạng — không trung lập. Core giữ sổ `Reconciliations`, COD theo vận đơn, `collectCod`.

**Thời điểm.** [go-live-sme §1](go-live-sme.md) dựa vào chức năng này lúc mở bán; tách ngay thêm rủi ro mà không thêm tính năng. **Owner chốt 2026-12-09: làm sau khi mở bán SME.**

**Extension point Core cần trước (Fulfillment, Payment):**
1. `ShipmentReader::byTrackingNumbers(array $codes): array` — trả id, đơn, trạng thái, `cod_amount`, `actual_carrier_fee`.
2. Contract ghi phí hãng theo kiện: `ShipmentFees::recordCarrierFee(int $shipmentId, int $fee): bool` (chỉ ghi khi chưa có — giữ quy tắc hiện tại).
3. Hằng nguồn đối soát chuyển vào contract (vd. `Reconciliations::SOURCE_CARRIER_COD`) để `EloquentDeliveryStatistics::codAging` không phụ thuộc class sẽ bị gỡ.

**Plugin `vani.cod-statement` (bundled):** xem trước/áp dụng, token, hàng đợi "Đối soát lệch", route Admin qua `adminTool`; test chuyển từ `CodStatementTest`.

**Done:** kết quả đối soát trùng khớp trước/sau trên cùng file mẫu; arch test xác nhận Fulfillment không còn đọc file bảng kê.

## 4. Plugin tính năng mới

| # | Plugin | Giá trị | Extension point cần | Trạng thái EP | Thời điểm |
|---|---|---|---|---|---|
| N1 | `vani.url-redirects` | Chuyển hướng 301 URL cũ khi chuyển từ site cũ, giữ SEO; Admin nhập CSV, đếm lượt trúng | Hook storefront khi không tìm thấy trang (`vani.storefront.not_found`, trả URL chuyển hướng) — chạy trước khi render 404, không chạm trang có cache | **Thiếu** — thêm vào Storefront | Trước go-live nếu có site cũ |
| N2 | `vani.back-in-stock` | Khách đăng ký nhận tin khi size/màu có hàng lại | Event `AvailabilityChanged` (Inventory, đã có), `NotificationCatalog`, slot PDP | Đủ | Sau go-live |
| N3 | `vani.product-reviews` | Đánh giá có ảnh, chỉ khách đã mua; sao trên thẻ sản phẩm; `aggregateRating` trong JSON-LD | Kiểm tra "đã mua variant/sản phẩm" qua `OrderReader`; `StorefrontEnricher`; hook bổ sung dữ liệu cấu trúc SEO | Cần kiểm tra 2 điểm sau | Sau go-live |
| N4 | `vani.feed-export` | Feed Google Merchant / Meta / TikTok | `CatalogReader`, `schedule()` | Đủ (đã trong plugin-catalog, P2) | Khi chạy quảng cáo |
| N5 | `vani.einvoice` + nhà cung cấp | Hoá đơn điện tử | `checkoutFields()`, event đơn/đổi trả; plugin công bố `EInvoiceProvider` | Đủ (plugin-catalog P2) | Khi có nhà cung cấp |
| N6 | Nhà cung cấp cho `SocialLogin` (Google, Zalo…) | Đăng nhập nhanh | Auth provider registry (Core đã có `SocialLogin`) | Đủ | Sau go-live |
| N7 | Khắc tên / gói quà | Phụ thu theo tuỳ chọn dòng | Dòng phí trong totals ([extension-point-catalog §7](../04-extension/extension-point-catalog.md)) | **Thiếu** | Khi có nhu cầu |

Hãng vận chuyển (`vani.ghtk`, `vani.ghn`…), cổng ví (`vani.momo`, `vani.zalopay`), `vani.loyalty`, `vani.store-omnichannel` giữ theo [plugin-catalog](../05-plugin/plugin-catalog.md); không lặp lại ở đây.

Mỗi plugin mới: đặc tả trong `docs/05-plugin/specs/` trước khi code, manifest `requires.vanishop` + `requires.extension_api`, contract test nếu công bố contract, khoá dịch `vi` + `en`.

## 5. Xác nhận giữ trong Core

Đã đối chiếu tiêu chí §2, **không** tách:

| Nhóm | Hạng mục | Tiêu chí |
|---|---|---|
| Bất biến | Reservation/ATS, `BackorderService` + `IncomingStock` (ADR-047), `PriceQuotaService` (kiểm tra trong transaction checkout), `PromotionClawback`, `OrderTransitions`, totals pipeline, idempotency, outbox | 1 |
| Khung | `CampaignService` (dùng bởi `vani.pricing-campaign`), `ReconciliationLedger`, `OrderRiskService`, `CustomerNotes`, `SocialLogin`, `PhoneOtpLogin`, `ReturnPickup`, `MemberPrices`, `LinkRegistry`, Builder, Menus, SEO | 2 |
| Mặc định trung lập | `NoTax`, `international`, `manual`, `mail`, `email` OTP, `days_window`, `reserved_locations`, action `percent_off`/`amount_off` | 3 |
| Vận hành cốt lõi | Import/export sản phẩm, tồn, bảng giá; kiểm kê; phân khúc khách (Pricing chọn bảng giá thành viên); chế độ bảo trì | 1–2 |

## 6. Đề xuất đã bỏ

| Đề xuất | Lý do bỏ |
|---|---|
| "Từ khoá tìm kiếm nổi bật" → `vani.store-contents` | `popular_searches` nằm trong `storefront-api.snapshot` và client headless đã sinh kiểu; tách phải phá hợp đồng hoặc thêm slot ô tìm kiếm — chi phí lớn hơn lợi ích |
| Link mạng xã hội → plugin | Là thông tin liên hệ của cửa hàng (Tenancy/StoreProfile), không phải nghiệp vụ |
| Bỏ `low_stock` khỏi Storefront API | Là trạng thái tồn trung lập trong enum đã khoá; vấn đề thật là hai ngưỡng — xử lý ở T1 |

## 7. Quyết định của Owner (2026-12-09)

1. Duyệt kế hoạch; làm T0 rồi T1, mỗi mục một commit.
2. T4: tách sau go-live SME.
3. Chưa quyết: T2, T3 (thứ tự sau T1; `vani.storefront-extras` bundled hay không), N1 (chuyển hướng URL cũ trước mở bán).
