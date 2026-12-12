# Rà soát và tối ưu Core thương mại

- Ngày: 2026-12-10 · Yêu cầu: "rà soát lại dự án vanishop/ tiến hành improve, optimize lần lượt từng phần, tập trung từ core ecommerce trước"
- Trạng thái: Xong (đợt 1–6; đợt 7 — render storefront khi không cache, 2026-12-12)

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
| 19 | PHPStan plugin còn 8 lỗi (`EInvoice`, `TrackingPixels`) | ✅ đợt 5 (bước 20) |

## Đợt 5 — Plugin

Đo bật cả 38 plugin trên đường nóng storefront (truy vấn quy về plugin theo backtrace, lượt đầu sau khi làm ấm cache cài đặt):
plugin chỉ thêm 1–8 truy vấn cố định mỗi trang, đều gộp theo tập (trang chủ 27 → 28, tìm kiếm 25 → 27, PDP 20 → 28, giỏ 24 → 27
khi cache cài đặt đã đầy, `/_vani/phien` 18 → 19, checkout 19 → 22), thời gian chênh ≤ 3 ms. Trang Admin/route của plugin:
chạy 579 test plugin kèm bộ dò "cùng câu SQL ≥ 3 lần trong một request" (tạm trong `TestCase`, đã gỡ): phần lớn là listener
queue chạy đồng bộ trong test (đọc lại đơn theo id) — ngoài request ở production.

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 20 | PHPStan plugin 8 → 0: bỏ `??` trên khoá luôn có của `OrderData::recipient` (Core chuẩn hoá chuỗi), bỏ `array_values` trên `ReturnResolved::$lines` (đã là list), `data()` của 3 enricher trả `array` (không bao giờ null), tên dòng hoá đơn đọc tuỳ chọn SKU qua hàm phòng thủ (snapshot JSON). `vani.einvoice` 1.0.1, `vani.tracking-pixels` 1.2.1 | `EInvoice/Application/*`, `TrackingPixels/Infrastructure/*EventsEnricher` | test EInvoice + TrackingPixels (36 pass) | ✅ |
| 21 | Storefront API `GET carts/{cart}` chạy trong `vani.read-only` như `GET /gio-hang` (L93): giỏ đọc 2 → 1, **27 → 26** truy vấn, không còn truy vấn trùng. `POST checkout/{cart}/quote` đã không trùng (25) | `Storefront/Http/routes/storefront-api.php` | `CartPageQueriesTest` (đỏ trên code cũ) | ✅ |
| 22 | GET công khai của Storefront API khi `VANI_PAGE_CACHE=off`: chạy trong phạm vi chỉ đọc + tồn gộp như trang Blade (`PublicPageCache::withSession`); trước đó enricher plugin đọc tồn lại (`stock_levels` 2 → 1 với một enricher; Preorder: tồn 5×, `incoming_stock` 3×) | `Storefront/Http/Middleware/PublicApiCache` | `CartPageQueriesTest` (đỏ trên code cũ) | ✅ |
| 23 | `vani.cost-price`: hook `vani.pricing.bulk.warnings` gọi theo từng SKU → mỗi SKU một truy vấn `plg_cost_prices` (trang Bảng giá tới 500 giá, tóm tắt cả bảng, xem trước tới 2000 SKU). Owner chọn hook theo lô: mới `vani.pricing.bulk.warnings_batch` (cả tập dòng một lượt, bỏ hook theo từng SKU — Core 0.5.205, Extension API 1.98.0), `vani.cost-price` 1.2.0 đọc giá vốn một truy vấn. Đọc giá vốn với 1 → 13 SKU: tổng quan 1 → 13 thành 1 → 1, trang làm việc 3 → 27 thành 3 → 3, xem trước 1 → 13 thành 1 → 1, xem trước giá niêm yết 2 → 14 thành 1 → 1 | `Pricing/Application/{PluginPriceWarnings,PriceListWorkspace,BulkBasePrice,PriceOverview}`, `Pricing/hooks.php`, `CostPrice` | `CostPriceTest` (đỏ trên code cũ) + test nhãn cũ | ✅ |
| 24 | `vani.coupon-code` ví mã (`GET …/x/vani-coupon-code/carts/{cart}/wallet`): route plugin không có phạm vi chỉ đọc → mỗi mã một lượt báo giá nạp lại khuyến mãi + voucher. Owner chọn Core bật cho mọi GET Storefront API của plugin (nhóm `StorefrontRouteMiddleware::$readOnly`, Core 0.5.206, Extension API 1.99.0). Ví 3 mã: **47 → 27** truy vấn, khuyến mãi + voucher 6 → 1 | `Extension/PluginServiceProvider`, `Shared/Http/StorefrontRouteMiddleware`, `StorefrontServiceProvider` | `CouponCodePluginTest` (đỏ trên code cũ) | ✅ |
| 25 | Lưu chiến dịch giá (`vani.pricing-campaign`): danh mục SKU đọc 3 lần (validate, sync plugin, Core `PriceListService`), mỗi lần một lô — 82 truy vấn/lần lưu | — | — | ⏸ không làm: trang Admin ít dùng, không tăng theo số sản phẩm |
| 26 | Hạng loyalty (`PUT tiers`): `exists` + tìm theo từng hạng | — | — | ⏸ không làm: số hạng nhỏ, cố định |

## Đợt 6 — Theme `vani-base`

Đo (4 và 24 sản phẩm, controller dựng mới mỗi lần đo): view của theme **không truy vấn DB** ở mọi trang; render Blade 3–8 ms/trang
(trang chủ 7,4 · tìm kiếm 8,1 → 13,7 ms với 24 thẻ · PDP 4,7 · giỏ 3,9 · checkout 3,3); thẻ sản phẩm ~0,28 ms/thẻ (thẻ + nhãn + giá),
cache `app` HIT < 1 ms. Gói trình duyệt (`npm run build`, `public/build/manifest.json`): JS ban đầu 44,9 kB / **15,1 kB gz**, CSS 93 kB /
**17,5 kB gz**; swiper/photoswipe/motion tải theo nhu cầu; ảnh đầu trang `eager` + `fetchpriority="high"` (PDP, lưới trang chủ/danh
sách), lưới dưới màn hình lazy; script dạng module. Không có view/JS bị bỏ quên.

| # | Việc | Trạng thái |
|---|---|---|
| 27 | Tắt cache trang (`off`): `LayoutComposer` dựng giỏ mini mỗi trang (15 truy vấn trang chủ/tìm kiếm khi giỏ có hàng) — `SharedPageData` không nhớ ở chế độ `off` | ⏸ đúng thiết kế (`off` = mọi thứ mới); mặc định `app` nhớ theo phiên bản giỏ |
| 28 | Menu tài khoản (`AccountMenuDropdown.vue`) tải Vue + floating-ui **59,8 kB gz** ngay khi mở trang tài khoản, kể cả desktop. Owner chọn viết lại không dùng Vue: nút + danh sách render sẵn ở Blade, JS thuần trong `header.js` (mở/đóng, bấm ra ngoài, Escape trả focus), kiểu dropdown điện thoại trong CSS theme. Trang tài khoản: **−59,8 kB gz** JS; `app.js` giữ 14,4 kB gz; chưa có JS thì danh sách vẫn hiện (trước: chỉ hiện sau khi Vue mount) | ✅ `tests/Browser/AccountMenuTest.php` (xanh trên bản Vue cũ và bản mới; ảnh chụp điện thoại giống nhau) |
| 29 | Island biến thể PDP (Vue, 49,1 kB gz) | ✅ đã tải khi khách chạm bộ chọn (pointerdown/focus/keydown), không ở lúc mở trang |
| 30 | `app.js` gộp cart/checkout/session/listing (14,4 kB gz mọi trang) | ⏸ không tách: tiết kiệm ~3 kB gz đổi lấy request thêm |

## Đợt 7 — Render storefront khi không cache

Đo `VANI_PAGE_CACHE=off`, MySQL thật, mọi plugin bật, app khởi tạo mới mỗi lượt (opcache bật), trung vị 20–40 lượt; HTML
từng trang trước/sau so byte giống hệt (trừ token CSRF). Thời gian xử lý request, không tính boot.

| Trang | Trước | Sau | Truy vấn |
|---|---|---|---|
| `/` | 86,1 ms | 68,6 ms (−20%) | 53 → 48 |
| `/danh-muc` | 49,7 ms | 38,1 ms (−23%) | 42 → 33 |
| `/danh-muc/dam` | 60,3 ms | 50,0 ms (−17%) | 56 → 52 |
| `/danh-muc/ao?sort=price_asc` | 52,3 ms | 43,7 ms (−16%) | 46 → 43 |
| `/bo-suu-tap/thu-dong-2026` | 53,8 ms | 44,9 ms (−17%) | 58 → 56 |
| `/thuong-hieu` | 19,3 ms | 17,9 ms (−7%) | 12 → 12 |
| `/thuong-hieu/vani-studio` | 69,5 ms | 58,0 ms (−17%) | 45 → 42 |
| `/tim-kiem?q=dam` | 57,7 ms | 48,0 ms (−17%) | 53 → 50 |
| `/san-pham/dam-lua-dang-suong-dsc6767` | 50,9 ms | 42,4 ms (−17%) | 57 → 57 |
| `/san-pham/ao-so-mi-lua-co-duc-dsc6826` | 64,1 ms | 53,0 ms (−17%) | 79 → 79 |
| `/tai-khoan/dang-nhap` | 21,0 ms | 19,1 ms (−9%) | 11 → 11 |
| `/tra-cuu-don` | 18,6 ms | 17,0 ms (−9%) | 11 → 11 |

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 31 | `PDO::ATTR_EMULATE_PREPARES` cho `mysql`, `mysql_report`: một vòng mạng mỗi truy vấn thay vì prepare + execute — áp cho mọi trang, Admin, queue | `config/database.php` | group `concurrency`, `mysql` + cả bộ trên MySQL (so với tắt emulate) | ✅ |
| 32 | Ảnh đọc qua một nơi (`MediaModels`): gallery thẻ/trang sản phẩm, tra theo id, theo checksum (`resized()`). Trang chủ: truy vấn `media` 11 → 6. Trần 2.000 ảnh để sitemap/queue không giữ cả catalog | `Catalog/Application/Media/{MediaModels,EloquentMediaUrls}`, `StorefrontProductQuery` | `ProductCardSummaryTest` (đỏ trên code cũ) | ✅ |
| 33 | Trang tất cả danh mục, trang chủ chưa cấu hình, trang 410: sản phẩm gợi ý lấy bằng `forFilters` — không đếm tổng, không tính bộ lọc rồi bỏ | `Storefront/Application/CatalogScreens` | `ListingFiltersTest` (đỏ trên code cũ) | ✅ |
| 34 | Trang danh sách: loại tuỳ chọn lọc được đọc một lần cho số đếm và cấu hình; loại ô màu không nạp giá trị | `Catalog/Application/{StorefrontCatalog,Search/FacetSettings}` | `ListingFiltersTest` (đỏ trên code cũ) | ✅ |
| 35 | Dựng URL ảnh: kích thước theo nhóm nhớ trong request, định dạng (plugin `ImageFormat`) tra một lần mỗi `srcset`, thuộc tính model đọc một lần mỗi ảnh. Không nhớ định dạng cả request: bật/tắt plugin giữa chừng sẽ cũ (`MediaWebpPluginTest`) | `Catalog/Application/Media/{ImageCache,ImageSizes}` | test ảnh hiện có | ✅ |
| 36 | `PageBlocks::render` dựng danh sách loại khối một lần; `StoreLocale::default` không đọc thêm `app.fallback_locale` | `Storefront/Application/PageBlocks`, `Shared/Support/StoreLocale` | test hiện có | ✅ |
| 37 | Slug danh mục → id mỗi khối một truy vấn (trang chủ 4) | — | — | ⏸ không làm: ~0,2 ms/truy vấn; tra qua cây danh mục làm API danh sách (không có menu) đọc thêm |

## Đợt 8 — Trang sản phẩm có combo khi không cache

Đo như đợt 7, hai lượt xen kẽ cũ/mới; HTML 12 trang giống hệt (trừ token CSRF). Trang chủ và các trang còn lại không đổi.

| Trang | Truy vấn | Thời gian |
|---|---|---|
| `/san-pham/ao-so-mi-lua-co-duc-dsc6826` (có combo) | 79 → 71 | 52,3 → 49,4 ms (−5%) |
| `/san-pham/dam-lua-dang-suong-dsc6767` | 57 → 54 | 42,2 → 41,2 ms (−2%) |
| `/danh-muc/dam`, `/bo-suu-tap/thu-dong-2026`, `/tim-kiem?q=dam` | −3 | trong sai số đo |

| # | Việc | File | Test | Trạng thái |
|---|---|---|---|---|
| 38 | Phạm vi chỉ đọc (`ReadOnlyRequest`): mỗi SKU tra giá một lần theo thời điểm + nhóm khách + khách; hook `vani.service.pricing.prices` chỉ nhận SKU chưa tra. Ngoài phạm vi (giỏ, đặt hàng) luôn tra mới | `Pricing/Application/StrategyPriceResolver` | `PriceResolutionTest` (đỏ trên code cũ) | ✅ |
| 39 | Trang chi tiết đọc mới thương hiệu, loại, giá trị tuỳ chọn rồi ghi vào bộ nhớ của request cho thẻ combo/liên kết | `Catalog/Application/Products/StorefrontProductQuery` | `ProductCardSummaryTest` (đỏ trên code cũ) | ✅ |
| 40 | `VariantDirectory` đọc hàng loạt: 9 → 6 truy vấn (trục + thứ tự giá trị; giá trị SKU + mã loại). 98 SKU: 1,8 → 1,5 ms; kết quả so với bản cũ giống hệt ở `vi`, `en` | `Catalog/Application/Products/EloquentVariantDirectory` | test hiện có | ✅ |
| 41 | 8 loại truy vấn còn lặp 2 lần (tồn, giá, quan hệ sản phẩm): lượt sau là SKU/sản phẩm **khác** (món kia của combo). Gộp cần combo khai báo trước sản phẩm của nó cho Core | — | — | ⏸ cần điểm mở rộng mới |

## Kiểm thử

`php artisan test --compact modules/Cart modules/Checkout modules/Customer modules/Ordering modules/Storefront custom/plugin`
(1221 pass) · `--testsuite=Architecture` (123 pass) · `--parallel` cả bộ (2738 pass, 3 skip) · PHPStan 9 module thương mại: 0 lỗi.
Đợt 5: `--parallel` cả bộ 2751 (2748 pass, 3 skip) · Architecture 123 pass · PHPStan `modules custom/plugin`: 0 lỗi.
Đợt 8: `--parallel` cả bộ 2781 (2778 pass, 3 skip) · Architecture 125 pass · PHPStan Catalog, Pricing: 0 lỗi.

## Docs cần cập nhật

- Không (hành vi không đổi). Đợt 5: `docs/05-plugin/plugin-catalog.md` cập nhật version `vani.einvoice`, `vani.tracking-pixels`.

## Kết quả

Đợt 1 (08a0d5d1): bước 1–3. Đợt 2: bước 4. Bước 5–7 không làm (lý do trong bảng).
