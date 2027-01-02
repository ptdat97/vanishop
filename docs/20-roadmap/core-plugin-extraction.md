# Kế hoạch tách capability khỏi Core và plugin bổ sung (2026-12)

> Trạng thái: **Partially Implemented** — T0–T6, N2, N3, khung N5 và điểm mở rộng của N7 đã xong; còn nhà cung cấp hoá đơn (N5) và plugin khắc tên/gói quà (N7). Lập 2026-12-09, đối chiếu Core `0.5.181`, extension API `1.77.0`. Nguồn: đợt rà soát tuân thủ [02-architecture](../02-architecture/overview.md) cùng ngày (arch test 123/123 pass). Tiêu chí vào Core hay làm plugin: [commerce-kernel §2](../02-architecture/commerce-kernel.md#2-tiêu-chí-vào-core-hay-làm-plugin). **Owner duyệt 2026-12-09**: làm T0 → T1 → T2; T3 làm sau; T4 để sau go-live SME; N1 không làm. **Owner đổi 2026-12-30**: làm ngay T4 và T6; `Integration` ở lại Core (§5).

## 0. Nguyên tắc chung

- Giữ nguyên bất biến và extension point hiện có ([commerce-kernel §3.2, §8](../02-architecture/commerce-kernel.md)). Không tách các hạng mục đã xác nhận giữ trong Core (§5).
- Thiếu extension point thì **thêm vào Core trước**, theo [commerce-kernel §9](../02-architecture/commerce-kernel.md#9-khi-core-thiếu-extension-point): contract/event/hook, catalog, implementation tham chiếu, contract test (R26).
- Không phá Storefront API đang dùng (vanishop-nextjs là client hợp đồng — [ADR-054](../19-adr/ADR-054-headless-contract-client.md)): field/endpoint giữ nguyên hoặc qua một bản deprecated trước.
- (Quy trình lúc lập kế hoạch; từ [ADR-055](../19-adr/ADR-055-laravel-first-simplification.md) giai đoạn dev không tăng version.) Mỗi hạng mục = một commit trên `main`: tăng `config/vanishop.php` `version` (và `extension_api` nếu `plugin-api.snapshot` đổi), mục [CHANGELOG-extension](../04-extension/CHANGELOG-extension.md), sinh lại snapshot (`VANI_UPDATE_API_SNAPSHOT=1`), cập nhật [status](../00-overview/status.md), checklist clean-room trong commit message.
- Kiểm tra mỗi bước: `php artisan test --compact --testsuite=Architecture`, test feature của module/plugin bị chạm, contract test của tag liên quan, `vendor/bin/pint --dirty`.

## 1. Tổng quan

| # | Hạng mục | Loại | Ưu tiên | Phụ thuộc |
|---|---|---|---|---|
| T0 ✅ | Sửa tài liệu kiến trúc lệch code | Tài liệu | Ngay | — |
| T1 ✅ | Một ngưỡng "sắp hết hàng" cho Core và `vani.scarcity-signals` | EP mới + sửa ranh giới | Cao | — |
| T2 ✅ | Đếm lượt xem sản phẩm → plugin `vani.product-views` | Tách | Cao | — |
| T3 ✅ | Block `hero`, `rich_text` → `vani.storefront-extras` (bundled) | Tách + EP | Trung bình | — |
| T4 ✅ | Nhập bảng kê COD → plugin `vani.cod-statement` | Tách + EP | Owner, 2026-12-30 | — |
| T5 ✅ | Thống kê từ khoá khách tìm → plugin `vani.search-terms` | Tách | Owner, 2026-12-26 | — |
| T6 ✅ | In hoá đơn thương mại xuất khẩu → plugin `vani.commercial-invoice` | Tách + EP | Owner, 2026-12-30 | — |
| N2–N7 | Plugin tính năng mới (N1 bỏ) | Plugin (+ EP) | Theo bảng §4 | Một số cần EP trước |

Đề xuất trong lần rà soát đã **bỏ** sau khi kiểm tra kỹ (xem §6): chuyển "từ khoá tìm kiếm nổi bật" và link mạng xã hội sang `vani.store-contents`; bỏ trạng thái `low_stock` khỏi Storefront API.

## 2. Việc dọn tài liệu (T0)

Sửa theo code (R24), không đổi version Core:

| Tài liệu | Sửa |
|---|---|
| [bounded-contexts §1](../02-architecture/bounded-contexts.md) | Shared: bỏ "địa giới hành chính VN" (đã ở `vani.provinces-vn`). Payment: bỏ "COD, chuyển khoản thủ công" (plugin hệ thống). Dòng Content: ghi thêm `vani.store-contents` |
| [bounded-contexts §2](../02-architecture/bounded-contexts.md) | Đưa Integration ra khỏi ô "Kernel nền tảng" — Integration là vòng 1 ([commerce-kernel §1.1](../02-architecture/commerce-kernel.md)) |
| [bounded-contexts §4](../02-architecture/bounded-contexts.md) | Mẫu cấu trúc module theo code thật: bỏ `Application/Commands`, `Queries`, `Repositories`, `Http/Resources`; dẫn sang [.ai/conventions/backend.md](../../.ai/conventions/backend.md) |
| [extension-point-catalog §7](../04-extension/extension-point-catalog.md) | Xoá dòng `DashboardWidget` (Implemented 0.3.12); kiểm tra lại dòng `FulfillmentMethod (pickup)` |
| Đối soát COD | Thống nhất: lúc đó ở Core (Fulfillment `CodStatement`), sau tách ở T4 — ghi ở cả bounded-contexts và plugin-catalog |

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

### T2. Đếm lượt xem → `vani.product-views` ✅ (Core 0.5.183)

**Vì sao.** Không phải bất biến, không phải khung, không phải mặc định bắt buộc (tiêu chí §2 không thoả). Trước đây ở Core: `ProductViewCounter`, bảng `product_view_stats`, lệnh `vani:catalog:flush-views`, contract `ProductViewStatistics`, cột "lượt xem" ở danh sách sản phẩm Admin.

**Giữ trong Core.** Endpoint `POST /api/storefront/v1/products/views` (hợp đồng không đổi), xác định người xem (`viewer_id`/phiên/IP — tin cậy proxy BFF thuộc bảo mật bề mặt), **lọc trùng 30 phút và kiểm tra mẫu đang bán** (contract giữa module `ProductViewRecorder`), luôn trả 204. Event `ProductViewed` thêm `#[PluginApi]`.

**Đã làm khác kế hoạch ban đầu:**
- Không thêm event `ProductPageViewed` mang `viewerKey`: dùng lại `ProductViewed` (đã có nghĩa "một lượt xem được tính"), lọc trùng ở lại Core — định danh người xem không ra khỏi Core, event không đổi nghĩa.
- Không qua bản deprecated: `ProductViewStatistics` là contract giữa module, `ProductViewed` chưa mở cho plugin, không nơi nào khác dùng — gỡ ngay (R38).
- Không chép dữ liệu `product_view_stats`: plugin không được đọc bảng Core, và chưa go-live nên chỉ có dữ liệu thử. Core xoá bảng bằng migration.
- Chưa công bố contract đếm cho `vani.reports` — thêm khi báo cáo cần.

**Plugin `vani.product-views` 1.0.0 (kind `analytics`, không bundled):** nghe `ProductViewed`, đếm trong cache, `vani:product-views:flush` mỗi phút (`--compact` 04:40), bảng `plg_product_views_stats`, `adminColumn('product', 'views', …)`.

**Kết quả:** tắt plugin → beacon vẫn 204, không đếm, không cột; test lọc trùng/proxy ở `modules/Storefront/Tests/Feature/ProductViewsTest.php` (theo event), test đếm/gộp/cột Admin ở plugin.

### T3. Block `hero` và `rich_text` → `vani.storefront-extras` ✅ (Core 0.5.184)

**Đã làm khác kế hoạch ban đầu:**
- `StorefrontBlockConfig` (experimental) đặt tên `validateConfig()` / `normalizeConfig()`; `normalizeConfig()` cũng chạy khi mở trình biên tập.
- `RichTextRenderer` chuyển vào plugin cùng khối `rich_text`: Core không còn nơi nào dùng (plugin không được dùng class `Application` của Core).
- Không thêm setting hay slot banner cho trang "tất cả danh mục": theme Blade đã không dùng ảnh này, nên `CatalogScreens` chỉ bỏ `bannerImage`/`bannerImageSrcset`. Client headless lấy khối `hero` của `GET /pages/home` (mã loại giữ nguyên).
- Schema dữ liệu khối chuyển vào `openapi.json` của plugin (`block.hero`, `block.rich_text`); vanishop-nextjs cần đồng bộ API lại.
- Không làm test snapshot HTML trên `DemoSeeder`: test HTTP của Builder/Storefront API dùng lại mã `hero`/`rich_text` với plugin bundled bật sẵn, contract test khối chuyển sang plugin.


**Vì sao.** Banner và nội dung chữ là content; [commerce-kernel §1.1](../02-architecture/commerce-kernel.md) giao nội dung cho plugin, và `vani.storefront-extras` đã có video hero, slideshow, lưới banner, nội dung Markdown. Core khi đó giữ `product_grid`, `brand_grid`; 2026-12-27 Owner duyệt dồn nốt về `vani.storefront-extras` vì plugin luôn có sẵn và `product_grid` trùng Nhóm sản phẩm.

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

### T4. Nhập bảng kê COD → `vani.cod-statement` ✅ (2026-12-30)

**Lý do tách.** Cùng mẫu với `vani.bank-statement`. Phần đọc file mang đặc thù thị trường và từng hãng (tên cột tiếng Việt "phí ship", "cước phí"…). Core giữ sổ `Reconciliations`, COD và phí hãng theo vận đơn, `collectCod`, sửa phí bằng tay.

**Điểm mở rộng đã thêm:** `ShipmentReader::byTrackingNumbers`, contract `ShipmentFees` (`record` chỉ ghi lần đầu, `adjust` có nhật ký), `Reconciliations::SOURCE_CARRIER_COD`.

**Kết quả:** plugin bổ sung ở repo `vanishop-plugins`, có trong danh sách mở bán của `VANI_INSTALL_PLUGINS`. Lối vào là tab **Đối soát COD** của mục Giao hàng. Tắt plugin: dòng đã đối soát, phí đã ghi và tuổi COD vẫn đúng.

### T5. Thống kê từ khoá khách tìm → `vani.search-terms` ✅ (2026-12-26)

**Lý do tách.** Cùng mẫu với T2: chỉ đếm để xem, bán hàng không cần. Core giữ endpoint `POST /search/terms`, lọc trùng 30 phút, bỏ email và số điện thoại, đếm số sản phẩm, rồi phát `ProductsSearched` (`term`, `results`). Từ đồng nghĩa ở lại Core vì nằm trong câu tìm kiếm sản phẩm.

**Kết quả:** plugin giữ bảng `plg_search_terms_daily`, tab Admin qua `adminMenuTab('catalog', …)`, lệnh `vani:search-terms:prune`. Tắt plugin: beacon vẫn 204, không đếm. Không chép dữ liệu cũ (chưa go-live).

### T6. In hoá đơn thương mại xuất khẩu → `vani.commercial-invoice` ✅ (2026-12-30)

**Lý do tách.** Chứng từ chỉ dùng cho đơn quốc tế. Core giữ mã HS, xuất xứ, mô tả hải quan của SKU và bản chụp trên dòng đơn: Pricing dùng để chặn giá ngoại tệ khi SKU thiếu dữ liệu.

**Điểm mở rộng đã thêm:** `OrderLineData::$customs` (bản chụp hải quan của dòng), `link.new_tab` ở slot `vani.admin.order.sidebar`; mở `Markets`, `Data\Market`, `AddressLines` cho plugin.

**Kết quả:** plugin tuỳ chọn, không tự bật. Người gửi (`exporter`) thành cấu hình của plugin; giá trị cũ ở Cài đặt → Đơn hàng phải nhập lại. Tắt plugin: trang đơn không còn thẻ hoá đơn thương mại, dữ liệu hải quan vẫn được chụp.

## 4. Plugin tính năng mới

| # | Plugin | Giá trị | Extension point cần | Trạng thái EP | Thời điểm |
|---|---|---|---|---|---|
| N1 | `vani.url-redirects` | Chuyển hướng 301 URL cũ khi chuyển từ site cũ, giữ SEO; Admin nhập CSV, đếm lượt trúng | Hook storefront khi không tìm thấy trang (`vani.storefront.not_found`, trả URL chuyển hướng) — chạy trước khi render 404, không chạm trang có cache | **Thiếu** — thêm vào Storefront | Không cần (Owner, 2026-12-09) |
| N2 ✅ | `vani.back-in-stock` | Khách đăng ký nhận tin khi size/màu có hàng lại | Event `AvailabilityChanged` (Inventory, đã có), `AvailabilityReader`, `NotificationCatalog`/`Notifier`, slot PDP, `storefrontRoutes` | Đủ — đã đối chiếu (đặc tả `vanishop-plugins/BackInStock/SPEC.md` §6) | Xong 2026-12-24 |
| N3 ✅ | `vani.product-reviews` | Đánh giá có ảnh, chỉ khách đã mua; sao trên thẻ sản phẩm; `aggregateRating` trong JSON-LD | Kiểm tra "đã mua variant/sản phẩm" qua `OrderReader`; `StorefrontEnricher`; hook bổ sung dữ liệu cấu trúc SEO | Đã kiểm 2026-12-09 — thiếu 2 điểm R1, R2, đã thêm vào Core 2026-12-25 (đặc tả `vanishop-plugins/ProductReviews/SPEC.md` §7) | Xong 2026-12-25 |
| N4 ⛔ | `vani.feed-export` | Feed Google Merchant / Meta / TikTok | `CatalogReader`, `schedule()` | — | Không làm (Owner, 2026-12-25) |
| N5 ✔ duyệt (khung trước) | `vani.einvoice` + nhà cung cấp | Hoá đơn điện tử | `checkoutFields()`, event đơn/đổi trả; plugin công bố `EInvoiceProvider` | Thiếu → đã thêm 0.5.186 (C1–C5, đặc tả `vanishop-plugins/EInvoice/SPEC.md`); khung `vani.einvoice` 1.0.0 xong 0.5.187 | Khung: xong. Nhà cung cấp: khi Owner chọn |
| N6 | Khách đăng nhập bằng Google, Facebook, Zalo | Đăng nhập nhanh, không phải nhớ mật khẩu | `AuthProvider` (Core đã có `SocialLogin`) | Chưa đủ, xem ghi chú dưới bảng | Dự kiến (Owner, 2027-01-02); chưa có lịch |
| N7 ✔ duyệt — EP ✅ 0.5.185 | Khắc tên / gói quà | Phụ thu theo tuỳ chọn dòng | `FeeProvider` ([extension-point-catalog](../04-extension/extension-point-catalog.md)) | Đủ (0.5.185) | Plugin: khi có nhu cầu |

**N6 cần thêm trước khi viết đặc tả** (đối chiếu code 2027-01-02):

- Giao diện Blade chưa có nút đăng nhập mạng xã hội; Core mới có Storefront API `/auth/social*`.
- Core chỉ mở tài khoản mới khi nhà cung cấp trả **email đã xác minh**; SĐT đã xác minh chỉ ghép được vào khách đang có. Nhà cung cấp không trả email thì khách mới nhận lỗi `customer.social_email_required`. Cần kiểm tài liệu từng nhà cung cấp xem trả những gì, và chốt bước hỏi, xác minh email khi thiếu.
- Plugin chỉ đặt `emailVerified` khi nhà cung cấp thật sự xác nhận, vì Core ghép tài khoản theo email đó.

**Quyết định của Owner (2026-12-09):**
- N2, N3, N4, N6: đưa vào kế hoạch làm. **Cập nhật 2026-12-25: không làm N4 và N6** ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8); **2027-01-02: dự kiến làm lại N6** (mục 11). Mỗi plugin viết đặc tả trong `custom/plugin/<Tên>/SPEC.md` trước khi code. N3 kiểm 2 điểm mở rộng (`OrderReader` "đã mua", hook dữ liệu cấu trúc SEO) trước khi viết đặc tả.
- N5: làm khung trước: plugin `vani.einvoice` công bố `EInvoiceProvider`, chưa có nhà cung cấp cụ thể. Plugin nhà cung cấp làm khi Owner chọn được nhà cung cấp.
- N7: thêm điểm mở rộng "dòng phí trong totals" vào Core ngay, sau đó làm plugin khắc tên / gói quà. **EP xong 0.5.185** (`FeeProvider`): khuyến mãi không giảm vào phí, mặc định không hoàn phí khi trả hàng, phí cả đơn theo thuế suất chung (Owner duyệt 3 mặc định 2026-12-09). Còn: plugin khắc tên / gói quà (đặc tả trước).

**N3 — kết quả kiểm extension point (2026-12-09):**

| Điểm | Kết quả | Chi tiết |
|---|---|---|
| "Khách đã mua" | **Đủ**, không cần sửa Core | Plugin ghi sổ "đã nhận hàng" riêng (`plg_…_purchases`) khi có `OrderDelivered` (đọc dòng bằng `OrderReader::linesOf`, mẫu bằng `VariantDirectory::productIdsOf`). Đơn trước khi cài plugin: lệnh nạp lại duyệt `OrderReader::changedSince` (theo trang) lấy đơn `fulfillmentStatus = delivered`. Gộp khách: `CustomerMerged`. Không kiểm trực tiếp mỗi lần vì `OrderReader` không đọc trạng thái nhiều đơn một lượt (`find()` từng đơn). |
| Dữ liệu cấu trúc SEO | **Thiếu** (R1) | JSON-LD `Product` dựng cứng trong `Storefront\Application\Seo\StructuredData::product()`, không có hook. Blade và Storefront API (`seo.json_ld`) dùng chung nguồn này. Nếu plugin in thêm một khối `Product` riêng qua slot, trang có hai thực thể `Product` và client headless không nhận được. |
| Ảnh khách tải lên (thêm, ngoài 2 điểm) | **Thiếu** (R2) | Đánh giá có ảnh hiện công khai. Pipeline ảnh của Core (`MediaLibrary`: chống trùng, thu nhỏ, bỏ EXIF/vị trí GPS khi phục vụ) chỉ dùng trong `Catalog`; `MediaDirectory` không có hàm lưu ảnh. Nếu plugin tự lưu file thì phải chép lại phần bỏ EXIF/thu nhỏ, hoặc để lộ vị trí GPS trong ảnh của khách. |

Đề xuất sửa Core ([plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core)):

| # | Đề xuất (tổng quát) | Nếu không sửa thì sao |
|---|---|---|
| R1 | Hook filter `vani.storefront.structured_data.product` (args: mảng schema.org `Product` trước khi mã hoá, `product` = `ProductViews::detail`), gọi trong `StructuredData::product()`. Plugin thêm `aggregateRating`, `review`… Áp dụng cho cả Blade và `seo.json_ld` của API. Cache trang: plugin xoá tag `product:{id}` khi dữ liệu đổi (`PageCacheInvalidator`, đã có). | Không có sao đánh giá trên Google, hoặc JSON-LD trùng `Product` (Google có thể bỏ qua/báo lỗi) và headless thiếu |
| R2 | Contract `MediaUploads` (Catalog, `#[PluginApi]`): `store(UploadedFile $file, string $source): MediaData`. Lưu vào thư mục hệ thống ẩn khỏi thư viện ảnh mặc định của Admin (vd. `_uploads/<plugin>`), kiểm loại/dung lượng theo cấu hình, chống trùng như thư viện. `discard(int $mediaId)`: xoá nếu không còn nơi dùng. URL lấy qua `MediaUrls` (đã bỏ EXIF, có thu nhỏ, WebP nếu bật). Dùng lại được cho hỏi đáp sản phẩm, ảnh khách mặc (UGC). | Plugin tự lưu và phục vụ ảnh: chép logic xử lý ảnh của Core, hoặc lộ GPS/EXIF của khách |

Cổng ví (`vani.momo`, `vani.zalopay`), `vani.loyalty`, `vani.store-omnichannel` giữ theo [plugin-catalog](../05-plugin/plugin-catalog.md); không lặp lại ở đây.

Mỗi plugin mới: đặc tả trong `custom/plugin/<Tên>/SPEC.md` (plugin tuỳ chọn) hoặc `docs/05-plugin/specs/` (plugin hệ thống, plugin chưa có mã) trước khi code, manifest `requires.vanishop` + `requires.extension_api`, contract test nếu công bố contract, khoá dịch `vi` + `en`.

## 5. Xác nhận giữ trong Core

Đã đối chiếu tiêu chí §2, **không** tách:

| Nhóm | Hạng mục | Tiêu chí |
|---|---|---|
| Bất biến | Reservation/ATS, `BackorderService` + `IncomingStock` (ADR-047), `PriceQuotaService` (kiểm tra trong transaction checkout), `PromotionClawback`, `OrderTransitions`, totals pipeline, idempotency, outbox | 1 |
| Khung | `CampaignService` (dùng bởi `vani.pricing-campaign`), `ReconciliationLedger`, `OrderRiskService`, `CustomerNotes`, `SocialLogin`, `MemberPrices`, `LinkRegistry`, Builder, Menus, SEO | 2 |
| Mặc định trung lập | `NoTax`, `international`, `manual`, `mail`, `email` OTP, `days_window`, `reserved_locations`, action `percent_off_*`/`amount_off*` | 3 |
| Kết nối ngoài | Module `Integration` (Owner, 2026-12-30). Tách ra chỉ bớt khoảng 4.000 dòng không module nào phụ thuộc, nhưng khi mở rộng (nối ERP, kho ngoài, sàn đối tác) phải dựng lại outbox, ký webhook và quyền của client | 1–2 |
| Vận hành cốt lõi | Import/export sản phẩm, tồn, bảng giá; kiểm kê; phân khúc khách (Pricing chọn bảng giá thành viên); chế độ bảo trì | 1–2 |

## 6. Đề xuất đã bỏ

| Đề xuất | Lý do bỏ |
|---|---|
| "Từ khoá tìm kiếm nổi bật" → `vani.store-contents` | `popular_searches` nằm trong `storefront-api.snapshot` và client headless đã sinh kiểu; tách phải phá hợp đồng hoặc thêm slot ô tìm kiếm — chi phí lớn hơn lợi ích |
| Link mạng xã hội → plugin | Là thông tin liên hệ của cửa hàng (Tenancy/StoreProfile), không phải nghiệp vụ |
| Bỏ `low_stock` khỏi Storefront API | Là trạng thái tồn trung lập trong enum đã khoá; vấn đề thật là hai ngưỡng — xử lý ở T1 |

## 7. Quyết định của Owner (2026-12-09)

1. Duyệt kế hoạch; làm T0 rồi T1, rồi T2, mỗi mục một commit.
2. T4: tách sau go-live SME. Đổi 2026-12-30: tách ngay, cùng T6.
3. T3 ✅ (0.5.184): `vani.storefront-extras` thành bundled (tự bật khi cài mới).
4. N1 (`vani.url-redirects`): không cần — bỏ khỏi đợt go-live.

## 8. Promotion: rà soát và tối ưu Core (2026-12-12)

Đối chiếu Core `0.5.237`, extension API `1.102.0`. Cơ chế: [promotion](../03-domains/promotion.md).

### 8.1 Ranh giới: không tách thêm

| Thành phần | Kết luận | Tiêu chí ([commerce-kernel §2](../02-architecture/commerce-kernel.md#2-tiêu-chí-vào-core-hay-làm-plugin)) |
|---|---|---|
| Engine, giá sàn, stacking, lượt dùng, ngân sách, voucher | Giữ trong Core | Bất biến trong transaction đặt hàng |
| `CampaignService`, `ManagedPromotions`, `Vouchers` | Giữ trong Core | Khung, `vani.pricing-campaign`, `vani.bundles`, `vani.coupon-code` dùng |
| Action `percent_off*`, `amount_off*` | Giữ trong Core | Mặc định trung lập |
| Rule (`in_brands`, `in_products`…), `buy_x_get_y`, `free_shipping` | Đã ở plugin | — |

Core không chứa mã rule hay action nào của plugin.

### 8.2 Đã làm

| # | Vấn đề | Cách sửa | Kết quả |
|---|---|---|---|
| P1 ✅ | Mỗi lượt đánh giá đọc mọi khuyến mãi còn `active`, gồm cả đã kết thúc; request chỉ đọc còn đọc mọi khuyến mãi cần mã | Lọc thời gian ở SQL; khuyến mãi của mã lấy từ voucher đã đọc; tra rule một lần mỗi lượt | Xem số đo bên dưới |
| P2 ✅ | `PromotionEvaluator` 670 dòng gồm chọn khuyến mãi, tính giảm và ghi lượt dùng | Tách `PromotionCandidates`, `PromotionUsageLedger`; contract `PromotionEngine` không đổi | Engine còn 486 dòng |
| P3 ✅ | Admin → Khuyến mãi hiện toàn bộ, trong khi mỗi coupon của `vani.coupon-code` là một khuyến mãi | Phân trang 30/50/100 dòng, tìm theo tên hoặc đầu mã giảm giá | — |
| P4 ✅ | Admin → Campaign: mỗi campaign một truy vấn đếm bảng giá | Đếm trong truy vấn danh sách | Số truy vấn không tăng theo số campaign |
| P5 ✅ | Tài liệu Promotion lệch code (độc quyền chặn phí giao, ví dụ rule cũ) | Sửa theo code | — |

Số đo P1, trung vị 15 lượt `PromotionEngine::evaluate` trên SQLite của bộ test, giỏ 5 dòng và một mã, mỗi khuyến mãi một rule. Luôn 4 truy vấn, trước và sau:

| Dữ liệu (kèm 5 khuyến mãi tự động đang chạy) | Trước | Sau |
|---|---|---|
| Không có khuyến mãi cũ | 0,9 ms | 1,0 ms |
| 300 đã kết thúc | 10,0 ms | 1,0 ms |
| 300 đã kết thúc + 300 cần mã, request chỉ đọc | 17,3 ms | 1,0 ms |

### 8.3 Owner quyết 2026-12-12 (Core `0.5.238`, extension API `1.103.0`)

| # | Vấn đề | Quyết định |
|---|---|---|
| Q1 ✅ | Admin sửa khuyến mãi làm đổi số tiền thu hồi của đơn đã đặt: khách bớt hàng thì `recheck` dùng cấu hình hiện tại. Đơn 500.000đ giảm 10%, sau đó Admin sửa mức giảm và điều kiện: khách bớt một món phải trả 300.000đ thay vì 270.000đ | Tính theo lúc đặt: lưu `promotion_usages.recheck_config` cho mọi khuyến mãi tiền hàng. Đơn đặt trước đó dùng cấu hình hiện tại |
| Q1b ✅ | Admin đổi trần giảm giá cũng làm đổi số tiền thu hồi của đơn đã đặt | Theo trần lúc đặt (Core `0.5.242`): lưu `max_discount_bp` trong `recheck_config`. Đơn đặt trước đó dùng trần hiện tại |
| Q2 ✅ | `percent_off` và `percent_off_product` tính giống hệt nhau | Gỡ hẳn `percent_off`; migration chuyển khuyến mãi đã lưu sang `percent_off_product`, `vani.coupon-code` 0.1.16 dùng loại mới |
