# Changelog — public API cho plugin

Ghi mọi thay đổi của extension point public: `Modules\*\Contracts`, `Modules\*\Events`, `PluginServiceProvider`, hook trong `hooks.php`, registry. Nguồn đối chiếu tự động: `tests/Architecture/public-api.snapshot` (test đỏ khi API đổi mà snapshot chưa cập nhật). Chính sách: [extension-model §5](extension-model.md).

> **Giai đoạn dev ([R38](../01-principles/architecture-rules.md), [ADR-048 — sửa đổi 2026-11-20](../19-adr/ADR-048-extension-api-version.md)): nâng cấp Core trước, không cần giữ tương thích ngược với plugin hiện có — plugin cập nhật sau.** Mục có thay đổi phá vỡ ghi thêm **"Plugin cần cập nhật"**; đợt cập nhật plugin ghi lại plugin đã sửa.

Plugin khai báo `requires.vanishop` theo Composer semver. Ở giai đoạn `0.x`, tăng số giữa (`0.1` → `0.2`) được coi là **có thể phá vỡ**, nên `^0.1` không nhận Core `0.2.x`.

## Chưa phát hành

Giai đoạn dev ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)): thay đổi hợp đồng ghi ở đây, không tăng `vanishop.version`, `extension_api` hay version plugin. Khi phát hành, mục này thành mục version ([contract-changes — Phát hành](../../.ai/workflows/contract-changes.md#phát-hành)).

- **Mới — đặt hàng kiểm đúng giỏ khách đã xem.** `CartView::$version`, `CheckoutQuote::$cartVersion`, `CheckoutRequest::$cartVersion` (tham số cuối, mặc định null), `CheckoutRejected::cartChanged()`. Storefront API: báo giá có `cart_version`; `POST /checkout/{cart}/orders` nhận `cart_version`, giỏ đổi từ lúc báo giá → 409 `checkout.cart_changed`. Client ngoài nên gửi; bỏ trống thì giữ hành vi cũ. Theme tự viết trang thanh toán: thêm ô ẩn `cart_version` cạnh `expected_total`. Plugin không phải sửa.
- **Mới, thử nghiệm — nhãn và thông báo chung `StorefrontDisplay`** ([ADR-065](../19-adr/ADR-065-unified-storefront-api.md), cách dùng: [plugin-system §10b](../05-plugin/plugin-system.md#10b-storefront-api-first-cho-plugin-adr-044)): plugin trả `Badge`, `Notice`; Storefront API có `badges[]` ở thẻ và trang sản phẩm, `notices[]` ở trang sản phẩm và giỏ, luôn là mảng. Theme `vani-base` in bằng `partials/badges`, `partials/notices`. Slot `plp.card_badges`, `pdp.badges`, `pdp.after_price`, `pdp.add_to_cart_fields` giữ nguyên. Plugin không bắt buộc sửa; plugin chỉ thêm nhãn hoặc câu chữ nên chuyển để client ngoài cũng hiện. Đã chuyển: `vani.storefront-extras`, `vani.scarcity-signals`, `vani.pricing-campaign` (nhãn), `vani.loyalty`, `vani.preorder`; dữ liệu `extensions` của các plugin này không đổi.
- **Phá vỡ — client thấy tên tính năng, không thấy plugin id** ([ADR-065](../19-adr/ADR-065-unified-storefront-api.md), cách khai: [plugin-system §10b](../05-plugin/plugin-system.md#10b-storefront-api-first-cho-plugin-adr-044)):
  - Manifest thêm `storefront: {feature, refreshes}`. Trùng tên với plugin đã cài thì báo `feature_conflict`.
  - Đường dẫn `/x/<slug>/…` thành `/<tính năng>/…`; đường dẫn cũ trả 404. Tên route giữ nguyên.
  - Khoá `extensions`, `extra` ở checkout và lỗi của nó đổi từ plugin id sang tên tính năng. `CheckoutRequest::$extra` mà hook nhận vẫn theo plugin id.
  - `GET /store`: `plugins` thành `features`; `account_pages[]` có `feature`, `url`, bỏ `plugin`. `quote.extra_fields[]` có `feature` thay `plugin`.
  - Webhook làm mới cache gửi `resources` (đoạn đầu đường dẫn) thay `tags`.
  - Tuỳ chọn dòng `lines[].options` (giỏ, báo giá, đơn, xuất dữ liệu) và `options` khi thêm vào giỏ theo tên tính năng; lỗi `cart.option_*` có `details.feature` thay `plugin`. `quote.fees[].source` thành `feature`. `sections[].code` của `GET /me/export` là tên tính năng. Dữ liệu lưu, webhook đơn hàng và Admin vẫn theo plugin id.
  - `options` của `POST /carts/{cart}/lines` nay có trong OpenAPI.
  - Mới: `PluginServiceProvider::feature()`, `PluginDirectory::byFeature()`, `byPlugin()`.
  - **Plugin cần cập nhật:** plugin có `StorefrontEnricher`, `storefrontRoutes()`, `storefrontSettings()`, `checkoutFields()`, `accountPage()` hoặc slot đọc `extensions`; ô nhập `options[<plugin id>][…]` đổi thành `options[<tính năng>][…]`. Khai `storefront.feature`, sửa chỗ đọc `extensions[<plugin id>]` và JS gọi `/x/…`. Chưa khai thì plugin vẫn chạy với plugin id. 19 plugin trong repo đã chuyển.
- **Mới — một tài liệu Storefront API cho Core và plugin** ([ADR-065](../19-adr/ADR-065-unified-storefront-api.md)): `php artisan vani:api:spec <file>` ghép `openapi.json` của mọi plugin vào OpenAPI của Core. Repo `vanishop-plugins` commit bản đầy đủ ở `api/storefront-v1.json`. Đường dẫn và response không đổi. Plugin không cần sửa; plugin đổi `openapi.json` hoặc `schemas/` thì chạy lại lệnh trên.
- **Đổi luật test — chữ trong `openapi.json` của plugin** ([plugin-system §10b](../05-plugin/plugin-system.md#10b-storefront-api-first-cho-plugin-adr-044)): mô tả đưa vào tài liệu chung không được nhắc tới plugin, plugin id hay `/_vani/*`. Response không đổi. **Plugin cần cập nhật:** chỉ khi `StorefrontApiSourcesTest` báo; plugin trong repo đã đạt.
- **Mới — nguồn dữ liệu cho client chỉ dùng HTTP** ([plugin-system §10b](../05-plugin/plugin-system.md#10b-storefront-api-first-cho-plugin-adr-044)): định danh trong OpenAPI có `x-vani-source`; plugin khai `storefront_slots`, `private_settings` trong `Tests/architecture.php`. Bảng endpoint sinh từ OpenAPI bằng `vani:docs:api`. Không đổi đường dẫn hay response. **Plugin cần cập nhật:** plugin có `openapi.json`, slot `vani.storefront.*` hoặc cài đặt. Plugin trong repo đã khai.
- **Mới — Storefront API, dòng giỏ có `product.id`:** `lines[].product.id` ở mọi phản hồi trả giỏ, để storefront ngoài gọi được API cần `product_ids` (ví dụ `GET /recommendations/addons`). `vani.recommendation` công bố thêm `product_recently_viewed` trong `GET /store`. Plugin không cần sửa.
- **Mới — Storefront API, link trang CMS:** `GET /store` có `extensions.content` gồm `header_links`, `footer_links` (`label`, `url`), cùng dữ liệu slot `header.nav` và `footer.columns` của Blade. Không có trang nào được đánh dấu thì không có khoá. Sửa lỗi kèm theo: trang, bài viết, chuyên mục vừa tạo nay làm mới menu và sitemap ở lô xoá cache kế tiếp, trước đây phải chờ cache hết hạn. Plugin không cần sửa.
- **Đổi hành vi — CSS storefront chỉ còn `font-normal` và `font-semibold`** ([storefront](../14-storefront/storefront.md)): font chỉ có 400 và 600, `font-medium` trước đây hiện như 400. **Plugin cần cập nhật:** đổi `font-medium`, `font-bold` thành `font-semibold`, hoặc bỏ nếu không cần nhấn. Plugin trong repo đã sửa.
- **Mới, tuỳ chọn — `suffix` của `<x-vani::product-card-label>`**: phần ngắn nối sau dấu "·", luôn hiện đủ. Nhãn nay luôn một dòng, `text` dài bị rút gọn bằng dấu ba chấm; đưa số liệu cần đọc đủ vào `suffix` thay vì nối vào `text`. Dùng: `vani.pricing-campaign`.
- **Đổi hành vi — giao diện `vani-base`** ([storefront](../14-storefront/storefront.md)): CSS tách thành `css/parts/*.css`, tên lớp `vani-*` giữ nguyên. `vani-button-secondary` cao 48px như nút chính; ô chọn và nút chọn mặc định 18px; khối con trực tiếp của slot trên trang thanh toán bị bỏ lề trên/dưới. Plugin không cần sửa.
- **Mới — vị trí menu `search`** ([storefront §4](../14-storefront/storefront.md)): liên kết nhanh ở khung tìm kiếm của `vani-base`; `$shell['menus']['search']`, `GET /menus/search`. Plugin không cần sửa.
- **Mới, tuỳ chọn — banner và chữ huy hiệu của menu** ([storefront §4](../14-storefront/storefront.md)): `theme.json` `menus.<vị trí>.banners` (số banner tối đa của mỗi mục cấp 1, không cần mega-menu); `GET /menus/{location}` thêm `badge_label` và trả `banners` cả ở mục không phải mega-menu. Plugin không cần sửa.
- **Phá vỡ — gỡ `CarrierAssignment` và `ReturnPickup`** ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 11): bỏ tag `vani.fulfillment.carrier_assignments`, `CarrierAssignmentContext`, `CarrierChoice`, `CarrierAssignmentContract`, `ReturnPickupData`, contract giữa module `ReturnPickups`, route Admin `returns.returns.pickup`. Không plugin nào dùng nên plugin không cần sửa.
- **Phá vỡ — cách nhập giá bán** ([catalog-pricing §6.1](../03-domains/catalog-pricing.md)): `TaxCalculator` thêm method bắt buộc `priceEntryRateBp()` (0 = nhân viên nhập giá đã gồm thuế). Mới: `FieldDefinition::sellingPrice()` (thuộc tính `$sellingPrice`) cho trường tiền là giá bán, và component Admin `PriceInput.vue`; giá trị gửi lên luôn đã gồm thuế. **Plugin cần cập nhật:** mọi `TaxCalculator`; trang plugin có ô giá bán nên dùng `PriceInput`. Plugin đã cập nhật: `vani.tax-vn-vat` (thêm cài đặt `price_entry`), `vani.pricing-campaign`.
- **Phá vỡ — thuế của phí giao** ([cart-checkout §2](../03-domains/cart-checkout.md)): `TaxCalculator` thêm method bắt buộc `shippingRateBp()`; `ShippingOption` thêm `$taxRateBp`, `withTaxRate()`, `tax()`; `PriceBreakdown::$shippingTaxRateBp`. `tax_amount` của đơn và `tax_included` của Storefront API gồm cả thuế phí giao; tổng khách trả không đổi. **Plugin cần cập nhật:** mọi `TaxCalculator`. Plugin đã cập nhật: `vani.tax-vn-vat` (thêm `shipping_rate_bp`), `vani.einvoice` (đọc thuế suất từ đơn, bỏ cài đặt `shipping_tax_rate_bp`). Chạy migration.
- **Mới + đổi hành vi — slot chân trang:** thêm `vani.storefront.footer.before_bottom` (trong footer, ngay trên dòng bản quyền). `vani.storefront.layout.footer.after` chuyển vào partial footer của theme nên **không còn in ở trang thanh toán**; các trang khác vẫn ngay sau footer. Plugin đã cập nhật: `vani.compliance-vn`.
- **Đổi hành vi — menu Admin có nhóm `customers`** (Danh sách khách hàng, Nhóm khách hàng), thay cho mục `customers` có tab. Plugin thêm trang vào đây bằng `adminMenu(..., group: 'customers')`; `adminMenuTab('customers', …)` vẫn chạy nhưng thanh tab chỉ có tab của plugin. Plugin hiện có không cần sửa.
- **Mới, tuỳ chọn — `SettingDefinition::$permission`** ([security §2](../15-security/security.md)): quyền phải có thêm để sửa một ô cấu hình, ngoài quyền của nhóm hay plugin. Core dùng cho `customer.staff_view_all` (mọi nhân viên có `customers.view`, mặc định tắt). Plugin không cần sửa.
- **Mới + đổi hành vi — cache trang chỉ xoá phần khách thấy đổi** ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md)): `AvailabilityChanged::$plentiful` (SKU vẫn trên ngưỡng sắp hết, mặc định rỗng); với các SKU này Core không xoá `product:{id}`, chỉ xoá `stock:{id}` (`PageCacheTags::STOCK`). `SharedPageData::remember()` có ghi tag trong closure thì chỉ tính lại khi tag đó bị xoá. **Plugin cần cập nhật:** nội dung cache được mà dựa vào **số tồn** (không phải nhãn còn hàng) ghi thêm `PageCacheTags::STOCK.$productId`; closure của `SharedPageData` đã ghi tag thì phải ghi **đủ** tag của dữ liệu nó đọc, ở bên trong closure. Đã cập nhật: Bundles, CouponCode, PricingCampaign.
- **Mới, chỉ giữa module — `Shared\Contracts\CacheGroups`** và `Data\CacheGroup`: module khai phần cache nhân viên làm mới riêng được ở Admin → Cài đặt → Bộ nhớ đệm; thêm quyền `settings.cache` (`SettingPermissions::CACHE`). Mỗi trang đã cache có thêm tag `pages:{loại}` và `path:{băm}`; trang `cacheable` của plugin thuộc loại `content`. Plugin không cần sửa ([production §14](../18-operations/production.md#làm-mới-bộ-nhớ-đệm-trong-admin)).
- **Đổi hành vi — plugin đang tắt:** `managedUrl()` của bảng giá, khuyến mãi, campaign trả null nên Admin mở trang của Core thay vì màn hình 404 của plugin. Luật số điện thoại đã chọn mà plugin tắt: không ghi log mỗi request, `vani:plugin:doctor` báo `phone_policy_inactive`. Hợp đồng không đổi, plugin không cần sửa.
- **Đổi hành vi — chỉ production gửi tin thật** ([notification §2](../03-domains/notification.md#2-luồng-gửi)): khi `vanishop.live_delivery` tắt (mặc định ngoài production), Core không gọi `NotificationChannel` ngoài email và bỏ `OtpSender` của plugin. Bật bằng `VANI_LIVE_DELIVERY=true`. Hợp đồng không đổi, plugin không cần sửa.
- **Mới — khách đổi chuyển khoản sang trả khi nhận hàng** ([payment §4.1](../10-payment/payment.md#41-đổi-chuyển-khoản-sang-trả-khi-nhận-hàng)): `Payments::switchToCod()`, `PaymentView::$switchableToCod`; Storefront API `POST /orders/{order}/payment/cod` và trường `payment.switchable_to_cod`. `OrderData::$paymentMethod` có thể đổi sau khi đặt, nên plugin đọc từ đơn mỗi lần dùng. `Payments::confirmManually()` nhận thêm khoản chuyển khoản đã bị thay bằng COD. Filter `vani.checkout.payment_methods` không chạy ở bước này. Chỉ giữa module: `OrderTransitions::setPaymentMethod()`, event `LateTransferRecorded`. Plugin không cần sửa.
- **Mới, chỉ giữa module — `Notification\Contracts\MailLayout`:** khung HTML của email do Storefront cung cấp, dùng cho xem trước mẫu tin ở Admin ([notification §6](../03-domains/notification.md)). Plugin không cần sửa.
- **Mới, tuỳ chọn — ảnh món trong email** ([notification §2](../03-domains/notification.md)): `NotificationRequest::$itemImages` (dòng danh sách trong nội dung => URL ảnh) và `OrderLineData::$imageUrl` (ảnh lúc đặt). **Plugin cần cập nhật:** filter `vani.service.notification.request` tạo lại `NotificationRequest` phải truyền tiếp `itemImages`, không thì email mất ảnh. Plugin đã cập nhật: `vani.loyalty`.
- **Phá vỡ — bỏ trường `bundled` của manifest** ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)): plugin trong `custom/plugin-base` là plugin hệ thống, tự cài; plugin trong `custom/plugin` cài theo `VANI_INSTALL_PLUGINS`. Mã doctor `bundled_not_installed` thành `system_not_installed`. Cửa hàng mới ở Việt Nam phải ghi bốn plugin thị trường vào danh sách. Plugin đã cập nhật: `vani.tax-vn-vat`, `vani.provinces-vn`, `vani.phone-vn`, `vani.compliance-vn`, `vani.cod-statement`.
- **Phá vỡ — tách nhập bảng kê COD và hoá đơn thương mại ra plugin** ([T4, T6](../20-roadmap/core-plugin-extraction.md)): `vani.cod-statement` và `vani.commercial-invoice`. Core gỡ route `admin.fulfillment.cod-statements.*`, `admin.orders.orders.commercial-invoice`, `OrderSettings::EXPORTER` và setting `fulfillment.cod_statement_columns`. Cửa hàng nhập lại người gửi trong cấu hình của plugin. Plugin khác không cần sửa.
- **Mới, thử nghiệm — phục vụ hai plugin trên:** contract `Fulfillment\Contracts\ShipmentFees`; `ShipmentReader::byTrackingNumbers()`; hằng `Reconciliations::SOURCE_CARRIER_COD`; `OrderLineData::$customs`; `link.new_tab` của slot `vani.admin.order.sidebar`. Mở cho plugin: `Shared\Contracts\Markets`, `Data\Market`, `Support\AddressLines`, `Support\DurableCache`.
- **Phá vỡ — `vani.recommendation` rút gọn:** chỉ còn "Gợi ý mua kèm" trong giỏ (lấy từ sản phẩm liên kết) và "Đã xem gần đây"; nhóm liên kết ở trang sản phẩm do Core hiện. Bỏ khối `recommendation_trending`, `recommendation_for_you` (khối đã lưu bị ẩn), báo cáo, quyền `recommendation.view`, ba bảng `plg_recommendation_*` (bản cài cũ tự xoá bảng) và Storefront API `GET products/{id}`, `GET for-you`, `POST events`. Storefront ngoài bỏ các lời gọi này, đọc `links` ở `GET /products/{slug}`; `GET addons` và cài đặt trong `GET /store` giữ nguyên.
- **Mới — event `ProductCreated`, `ProductUpdated`** (`Catalog\Events`, `#[PluginApi]` thử nghiệm): plugin nghe được, thay cho hook `vani.product.after_save` đã gỡ (ADR-055 §4). Phát sau commit. Plugin không cần sửa.
- **Phá vỡ, chỉ giữa module — gỡ hợp đồng không ai gọi** ([rà soát lần 2](../20-roadmap/architecture-simplification.md#10-rà-soát-lần-2-2026-12-30)): `CatalogImporter` (kèm `ProductImport`, `ImportedProduct`), `Mappings` (kèm `MappingMissing` và bảng `integration_mappings`), `PriceImporter`, `StockImporter`, `ShipmentBooking`. Không hợp đồng nào mở cho plugin nên plugin không cần sửa.
- **Đổi hành vi — hoàn tiền hai bước (mặc định tắt):** cửa hàng bật thì `Payments::refund()` và `refundOrder()` chỉ tạo yêu cầu chờ duyệt; `RefundCreated`, `RefundAwaitingPayout` và `RefundCompleted` chỉ phát sau khi có người duyệt. Khoản hoàn do hệ thống tạo (huỷ đơn, sửa đơn, tiền trùng) không đổi. Thêm quyền `payments.approve_refund`, lỗi `payment.refund_self_approval`, `payment.refund_decided`. Plugin không cần sửa ([payment §5.1](../10-payment/payment.md#51-hoàn-tiền-hai-bước)).
- **Mới — Storefront API `GET /me/returns`:** yêu cầu đổi/trả của khách đăng nhập từ mọi đơn, mới nhất trước, có phân trang. `returns[]` của đơn thêm `order {id, number}`; hai nơi dùng chung schema `return.v1.json`. Contract nội bộ thêm `CustomerOrders::references()` và `Returns::ofOrders()`. Plugin không cần sửa.
- **Mới — `Storefront\Contracts\MenuLinks`** (`#[PluginApi]`, chỉ đọc): `shownAt($location)` trả các `LinkTarget` đang hiện ở một vị trí menu. `vani.cms` dùng để báo trang chính sách thiếu link. Plugin khác không cần sửa.
- **Đổi hành vi — `vani.cms`, chính sách khi mở tài khoản:** đã công bố phiên bản thì `GET /store` → `registration_consent.documents[]` trả tên và link của bản đã công bố (`/trang/{slug}/v{số}`), không phải trang đang hiện. Thêm Storefront API `GET /x/vani-cms/pages/{slug}/versions/{number}`. Storefront ngoài tự vẽ trang chính sách thì dùng endpoint này.
- **Mới — `Cart\Contracts\AbandonedCarts`** (`#[PluginApi]`, chỉ đọc): `isStillAbandoned($cartPublicId, $lastActivityAt)` nhận nguyên hai giá trị của event `CartAbandoned`; `false` khi khách đã sửa giỏ, bỏ hết hàng hoặc đặt đơn. Plugin đã cập nhật: `vani.abandoned-cart`.
- **Mới — `Notification\Contracts\RelevanceCheck`** (`#[PluginApi]`, kèm `Data\PendingNotification`) và tham số tuỳ chọn `NotificationType::$relevance`: bên tạo tin kiểm lại điều kiện ngay trước mỗi lần gửi, nên tin giữ qua đêm không còn đúng thì bị bỏ qua (`notification.outdated`) ở mọi kênh. Loại tin không khai thì gửi như trước. **Plugin nên cập nhật:** plugin gửi tin quảng cáo theo trạng thái (giỏ, tồn, giá, điểm).
- **Đổi hành vi — email:** mọi email chỉ có chữ, kể cả của plugin (`Mail::raw`, mẫu tin kênh `mail`), được Core thêm bản HTML theo giao diện cửa hàng lúc gửi; bản chữ giữ nguyên ([notification §2](../03-domains/notification.md)). Plugin tự gửi HTML thì không đổi. Plugin không cần sửa.
- **Phá vỡ — nơi đặt plugin thị trường Việt Nam ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)):** `vani.compliance-vn`, `vani.phone-vn`, `vani.provinces-vn`, `vani.tax-vn-vat` chuyển từ `custom/plugin-base` sang `custom/plugin` (repo `vanishop-plugins`); id, namespace, cấu hình và `bundled` giữ nguyên. Plugin khác không cần sửa. **Khi deploy:** lấy hai repo cùng lúc, chạy `composer dump-autoload` và `php artisan optimize`. Cài Core không có `vanishop-plugins` thì không có VAT và danh mục tỉnh/phường.
- **Đổi hành vi — `Storefront\Contracts\SharedPageData`:** khi `VANI_PAGE_CACHE=off`, dữ liệu dùng chung an toàn được ghi nhớ trong cùng request để tránh tính/query lặp; không đọc hoặc ghi store cache giữa các request. Giá trị đánh dấu `uncacheable` tiếp tục được tính lại. Plugin không cần sửa.

- **Mới — `Catalog\Contracts\ProductLinks`** (`#[PluginApi]`): `forProducts($productIds)` trả liên kết sản phẩm nhân viên nhập theo mã loại, đọc theo lô. Plugin không cần sửa.
- **Đổi hành vi — theme gửi lượt xem trang sản phẩm:** `vani-base` tự gọi `POST /products/views` (`[data-vani-product-view]`), nên `vani.product-views` đếm được khi không có plugin nào khác. Plugin không gửi beacon này nữa. Storefront ngoài không đổi.
- **Phá vỡ — `vani.storefront-extras`:** bỏ khối `extras_markdown`, trùng với `rich_text`; khối đã lưu với mã này bị ẩn. `rich_text` xuất ảnh Thư viện theo cỡ `storefront-extras.content`, bỏ ảnh ngoài Thư viện và không còn đọc tài liệu JSON của trình soạn thảo cũ. Storefront ngoài bỏ schema `block.extras_markdown`.
- **Phá vỡ — `vani.storefront-extras`:** bỏ khối `extras_bestsellers` (dùng `extras_product_rail` với `source: bestsellers`, thêm `days` 7/30/90), `extras_banner_grid` (dùng `extras_story_grid`), `extras_category_grid` (dùng `extras_category_tiles`) và cỡ ảnh `storefront-extras.category.*`. Khối đã lưu với các mã này bị ẩn. Storefront ngoài bỏ ba schema tương ứng.
- **Đổi hành vi — Core không còn khối trang chủ:** `product_grid` chuyển sang `vani.storefront-extras`, giữ nguyên type và khóa cấu hình `source`, `slug`, `limit`; thêm `layout` với mặc định `grid`. `brand_grid` cũng chuyển sang plugin, giữ mã và dữ liệu. Core bỏ schema `blocks/product_grid.v1.json`, `blocks/brand_grid.v1.json`, view `theme::blocks.*`; schema `GET /pages/home` chỉ còn vỏ `{type, data}`. Các block cũ tiếp tục được plugin render khi đang bật.
- **Đổi hành vi — trang chủ:** không khối nào đã lưu còn dùng được (vd. plugin của khối đã tắt) thì hiện trang mặc định; `GET /pages/home` trả `data: null`, `configured: false`.
- **Mới — `Storefront\Contracts\BlockLayout`** (`#[PluginApi]`): trường `layout` chung (`rail`, `grid`, `mosaic`) cho khối nhiều mục; theme vẽ bằng partial `product-set`, `image-tiles`. `extras_product_tabs`, `pricing_campaign` thêm `layout`; mặc định giữ cách vẽ hiện có.
- **Theme:** sản phẩm liên kết ở trang sản phẩm chuyển từ lưới sang dải trượt. Khối trang chủ dùng chung khoảng cách và partial `section-heading`.
- **Mới — `vani.storefront-extras`:** `extras_product_rail`, `extras_category_tiles`, `extras_collection_rail`, `extras_story_grid` có `layout`: `rail`, `grid`, `mosaic`. Storefront ngoài chưa hỗ trợ một giá trị thì giữ cách vẽ hiện có.
- **Theme:** partial `image-tile`, `image-tiles` và lớp `vani-tile`, `vani-mosaic`, `vani-rail-wide`, `vani-bleed` thay các lớp `extras-*` và `lookbook-*` cùng tác dụng. **Plugin cần cập nhật:** `vani.lookbook`, `vani.pricing-campaign` (đã sửa).
- **Theme:** `vani:content-updated` gắn lại dải trượt `[data-vani-rail]` trong vùng vừa thay.
- **`vani.recommendation` 0.1.0 thay `vani.recently-viewed`:** gỡ plugin cũ, bật plugin mới, đặt lại `recent_on_cart`, `recent_on_cart_limit` nếu đã đổi khỏi mặc định. Lịch sử xem của khách giữ nguyên. Storefront ngoài đọc hai cài đặt này ở `plugins["vani.recommendation"]` của `GET /store`.
- **Phá vỡ — nơi đặt plugin ([ADR-063](../19-adr/ADR-063-optional-plugins-separate.md)):** 10 plugin hệ thống (`bundled`) chuyển từ `custom/plugin` sang `custom/plugin-base`, 29 plugin tuỳ chọn ở lại `custom/plugin`, nay là repo riêng `vanishop-plugins` (Core bỏ qua thư mục này); namespace, id, bảng và cấu hình giữ nguyên. `vanishop.plugins.path` (`VANI_PLUGINS_PATH`) thay bằng `vanishop.plugins.paths` (`VANI_PLUGINS_PATHS`, phân tách bằng dấu phẩy). **Khi deploy:** chạy `composer dump-autoload` và `php artisan optimize` (cache plugin giữ đường dẫn cũ).
- `vani:install` dừng trước migrate khi plugin đang bật thiếu mã nguồn, và dựng cache nạp plugin nên không còn báo nhầm `required_extension_missing` ở thư mục release mới. `vani:production:check` không đạt khi bản build thiếu trang Admin (`Resources/js/Pages`, `AdminEditors`) của plugin có trong mã nguồn. `scripts/ci/deploy-gate.sh` kiểm cả `vanishop-plugins`.
- **Tác vụ vận hành:** thêm `backup.monitor`, `backup.clean`, `backup.drill`, `plugins.health`, `plugins.doctor`, `plugins.finish-draining`, `notifications.release-marketing`, `customers.prune-tokens`, `inventory.repair-reserved` và `search-terms.prune` (`vani.search-terms`). Chạy ngay `customers.replay`, `loyalty.replay` xét 90 ngày. Mọi lệnh Core chạy theo lịch phải khai `OperationTask` (test ở `OperationTasksTest`). Hợp đồng không đổi; plugin không cần sửa.
- **Mới — bổ sung cho storefront ngoài (G54–G58 của vanishop-nextjs), chỉ thêm, plugin không cần sửa:**
  - `GET/PATCH /me` và `POST /me/phone/verify` có `can_verify_phone`: số chưa xác minh và cửa hàng có kênh gửi mã tới số đó.
  - `GET /store` → `extensions["vani.compliance-vn"].moit_badge`: URL ảnh biểu tượng của Bộ Công Thương, có khi đã chọn ảnh và nhập link.
  - `StorefrontApiContract::assertRoutesDocumented()` nhận `post` multipart có `_method` cố định là cách gửi ảnh của `patch`/`put` cùng path. OpenAPI của `vani.product-reviews` khai `POST /reviews/{review}` theo cách này; route không đổi.
- **`vani.lookbook`:** khối `lookbook_latest` thêm `style` `mosaic` và `rail`; ở hai kiểu này mỗi lookbook có `responsive_image`. Storefront ngoài chưa hỗ trợ thì coi như `card`. Plugin không cần sửa.
- **Đổi hành vi — thứ tự menu Admin:** `$order` của `adminMenu()` chỉ xếp mục trong nhóm; nhóm đứng ở thứ tự đã khai cho nhóm. Trước đây một mục có số nhỏ kéo cả nhóm lên (`vani.zalo-zns` với nhóm Hệ thống). Plugin không cần sửa.
- **Core trung lập thị trường, luật từng nước là plugin** ([ADR-062](../19-adr/ADR-062-market-neutral-core.md)):
  - **Mới — `Shared\Contracts\SettingDefaults`** (tag `vani.settings.defaults`): plugin đặt mặc định cho cài đặt `core` theo nước của cửa hàng. `Settings::get()` trả giá trị Admin → mặc định này → mặc định của Core. Bộ test `SettingDefaultsContract`.
  - **Mới — `Customer\Contracts\RegistrationConsent`** (tag `vani.customer.registration_consent`) và `Data\ConsentRequirement`: tài liệu khách phải đồng ý khi mở tài khoản. Bộ test `RegistrationConsentContract`. Contract giữa module: `CustomerSessions::registrationConsent($locale)`.
  - **Đổi hành vi — Core không còn mặc định của Việt Nam:** mức giảm tối đa (`DiscountCap::DEFAULT_PERCENT` = 100) và giờ gửi tin quảng cáo (khoá mới `notification.marketing_hours`) không giới hạn khi không plugin nào đặt; `vani.compliance-vn` đặt 50% và 07:00–22:00.
  - **Đổi hành vi — Storefront API:** `GET /store` thêm `registration_consent`; `accept_terms` ở `POST /auth/register` chỉ bắt buộc khi trường đó khác null; `consent_history[].policy_version` là chuỗi. `theme.settings.footer` bỏ `company_name`, `company_address`, `legal_representative`, `registration_*`, `moit_*`; đọc ở `plugins["vani.compliance-vn"]`. Layout bỏ `$shell['legal']`.
  - **Phá vỡ — địa chỉ một khuôn cho mọi nước:** `region_code`, `region`, `city_code`, `city` thay `province_code`, `province_name`, `ward_code`, `ward_name` ở địa chỉ đơn, sổ địa chỉ, `CheckoutRequest`, `CarrierAssignmentContext`, payload `vanishop.order.v1` và Storefront API; đơn luôn đủ bảy trường, trường không dùng là chuỗi rỗng. `AddressDirectory`: `regions()`, `cities()`, `region()`, `city()` thay `provinces()`, `wards()`, `province()`, `ward()`; thêm `labels()`, `usesPostalCode()`. `PaymentContext`: `regionCode`, `cityCode`. `LocationData`: `regionCode`. Contract giữa module: thêm `ShippingAddresses::format()`, bỏ `Countries::addressFormat()`.
  - **Phá vỡ — Storefront API:** `GET /address/{country}/regions`, `/address/{country}/regions/{region}/cities` thay `/address/provinces`, `/address/provinces/{code}/wards`, thêm `meta.labels`; `market.options[]` ở `GET /store` có `directory`, `postal_code` thay `international`. **Plugin cần cập nhật:** plugin đọc địa chỉ đơn hoặc cài đặt `AddressDirectory`; trong repo đã cập nhật.
  - **Phá vỡ — bỏ** `Storefront\Contracts\LinkContent`, `LinkResolver::contents()`, `Customer\Contracts\PolicyVersions`, `Data\PolicyVersionData`, `CustomerRejected::policyEmpty()`, `policyUnchanged()`. Màn Chính sách và phiên bản chuyển sang `vani.cms`, nay là plugin hệ thống. Plugin trong repo đã cập nhật.
- **Mới — `Customer\Contracts\PersonalDataProvider` (tag `vani.customer.personal_data`, L161):** module và plugin góp dữ liệu mình giữ vào bản sao dữ liệu cá nhân của khách: `code()`, `label()`, `entries(customerId)` trả `Customer\Contracts\Data\PersonalDataEntry` (`item`, `content`, `at`). File Excel và `GET /me/export` (`sections[]`: `code`, `label`, `entries[]`) dùng chung. Không phá vỡ. **Plugin lưu dữ liệu gắn với khách nên khai**, cùng chỗ đang nghe `CustomerAnonymized`. Bộ contract test `PersonalDataProviderContract`.
- **Đổi hành vi — tin quảng cáo có khung giờ gửi:** tin `NotificationRequest::MARKETING` tới lượt gửi ngoài khung giờ của cửa hàng được giữ lại và gửi khi tới giờ. `Notifier::notify()` vẫn trả kênh đã nhận tin, kể cả khi tin đang chờ. Plugin phải khai đúng `category`; không cần sửa code.
- **Xuất xứ ở trang sản phẩm** (nhãn hàng hoá, NĐ 43/2017 và 111/2021): chi tiết sản phẩm ở Storefront API thêm `origin_country` (`{code, name}` hoặc null). Ô nước xuất xứ trong Admin và cột trong file sản phẩm có cả khi cửa hàng chỉ bán trong nước. Plugin không cần sửa.
- **Trang đơn đủ nội dung đã xác nhận lúc đặt** (Điều 12 Luật Thương mại điện tử 2025): đơn ở Storefront API thêm `payment_method_label` (null khi cổng đã tắt); theme hiện phương thức thanh toán và `tax_included`. `Payments::methodLabel($code)` (`#[PluginApi]`): tên cổng theo mã. Plugin tự cài đặt `Payments` phải thêm hàm; trong repo không có.
- **Đổi hành vi — mở tài khoản phải đồng ý điều khoản** (khoản 4 Điều 11 Luật Thương mại điện tử 2025): Storefront API `POST /auth/register` bắt buộc `accept_terms: true`; `POST /auth/phone/login` và `POST /auth/social/{provider}/complete` nhận `accept_terms`, thiếu khi phải mở tài khoản mới → `422 customer.terms_required`. Client ngoài phải thêm ô đồng ý. Contract giữa module: `CustomerSessions::register()` thêm `$acceptTerms`, `loginWithCode()` thêm `$acceptTerms`, `$ip`; `CustomerRejected::termsRequired()`. `ConsentChanged` có thể mang `account` + `terms`. Plugin trong repo không cần sửa.
- **Trường `media` trong `settings` của theme.json** nay dùng được: Admin chọn từ Thư viện ảnh, `theme.settings` ở Storefront API trả URL ảnh thay vì id.
- **`DemoContent::links()`** thêm khoá quy ước `terms`, `payment`, `shipping`, `complaints`. Plugin không cần sửa.
- **`vani.storefront-extras`:** API chi tiết sản phẩm có thêm `extensions["vani.storefront-extras"].bestseller` như ở thẻ; trang sản phẩm hiện nhãn "Bán chạy" ở slot `vani.storefront.pdp.badges`.
- **Mới — event `Catalog\Events\ProductsSearched`** (`#[PluginApi]`: `term`, `results`): khách mở trang kết quả tìm kiếm, đã lọc trùng, không kèm người tìm. Thống kê từ khoá rời Core sang plugin mới `vani.search-terms` 0.1.0 (Admin → Sản phẩm → Từ khoá khách tìm); Core xoá bảng `search_term_daily` và lệnh `vani:catalog:prune-search-terms`. `POST /search/terms` không đổi.
- **Mới — file dữ liệu cá nhân của khách:** contract giữa module `CustomerAccounts::personalDataFile($customerId)`; `GET /me/export` thêm `contact` và `note` ở mỗi đơn. Quyền mới `customers.export`. Plugin không cần sửa.
- **Mới — loại lý do khi trừ tồn:** `StockJournal::reductions($from, $to)` (`#[PluginApi]`) cộng số tồn giảm ngoài bán hàng theo SKU và loại (`damaged`, `lost`, `sample`, `count`, `other`); dòng của `movements()` thêm `cause`. `POST` trừ tồn trong Admin bắt buộc `cause`. `vani.reports` thêm báo cáo Hao hụt tồn kho (`stock-loss`). Plugin tự cài đặt `StockJournal` phải thêm hàm mới; trong repo không có.
- **Mới — đếm từ khoá khách tìm:** Storefront API `POST /search/terms` (`q`, `viewer_id`; luôn 204). Storefront ngoài nên gửi sau khi trang kết quả hiện. Contract giữa module `Catalog\Contracts\SearchTermRecorder`. Tìm kiếm và gợi ý nay áp dụng từ đồng nghĩa của cửa hàng. Plugin không cần sửa.
- **Mới — báo nhân viên việc đang chờ qua email:** loại tin `staff_return_requested`, `staff_refund_waiting`, `staff_low_stock`. Event giữa module, chưa mở cho plugin: `Payment\Events\RefundAwaitingPayout` (khoản hoàn phải do nhân viên tự chuyển, kể cả khi cổng hoàn lỗi) và `Inventory\Events\StockRanLow` (SKU vừa sắp hết hoặc hết hàng, gộp theo lượt quét). Plugin không cần sửa.
- **Mới — chọn cách gửi tin khi có nhiều kênh:** cửa hàng chọn gửi mọi kênh (mặc định, như trước) hoặc lần lượt theo thứ tự ưu tiên có kênh dự phòng. `NotificationChannel::send()` trả `permanent` thì tin sang kênh kế tiếp ngay, `retryable` thì sau hai lần, nên kênh phải phân biệt đúng hai loại lỗi. `Notifier::notify()` chỉ trả kênh đã xếp hàng, không gồm kênh chờ. Interface tuỳ chọn `Notification\Contracts\NamedChannel` cho tên kênh hiện trong Admin. Mẫu bị tắt trong Admin thì loại tin không quay về mẫu mặc định của plugin nữa.
- **Mới — event `Payment\Events\PaymentInstructed` (`#[PluginApi]`, sau commit):** khoản tiền vừa có hướng dẫn cho khách tự trả (`PaymentInitiation::$instructions` khác rỗng). Có thể phát lại cho cùng khoản, chống trùng theo `paymentPublicId`. Tin `payment_request` nay tự gửi theo event này; `order_placed` thêm biến `payment_note`, `order_cancelled` thêm `cancel_reason`. Mẫu kênh khác email cần thêm biến nếu muốn dùng.
- **Mới — event `Ordering\Events\UndeliveredLinesSettled` (`#[PluginApi]`, sau commit):** phát một lần khi nhân viên chốt đơn theo phần đã giao, sau `OrderLinesCancelled` và `OrderAmountChanged` của lần đó (hai event này vẫn phát như trước). Loại tin mới `order_settled`, `shipment_part_delivered`; `shipment_delivered` nay chỉ gửi khi mọi món đã tới khách. Tin vận đơn thêm biến `shipment_items`, `package_note`, `remaining_note`. Kênh khác email cần tạo mẫu cho hai loại tin mới.
- **Đổi hành vi — đổi/trả phía khách:** trạng thái đơn cho khách thêm mã `partially_returned` (trước gộp vào `returned`); `GET /orders/{order}/returns/form` trả `data: null` khi đã quá hạn đổi trả; loại tin mới `return_resolved` khi yêu cầu trả hàng hoàn tất mà không có tiền hoàn.
- **Đổi hành vi — một kiện giao, một kiện hoàn về:** đơn là `partially_shipped` (trước: `shipped`) cho tới khi nhân viên chốt theo phần đã giao, sau đó là `delivered`. Lần chốt phát `OrderLinesCancelled` (nguyên nhân `shop`) khi hàng đã rời kho, và `OrderAmountChanged` nếu bỏ phí giao. `orders.delivery_issue` thêm giá trị `returned`; `OrderActionRejected` thêm mã `order.cannot_cancel_undelivered`. Contract giữa module: thêm `Ordering\Contracts\UndeliveredLines`. Plugin trong repo không cần sửa.
- **Mới — `Checkout\Contracts\DiscountAllowance` (`#[PluginApi]`):** `remaining(TotalsLine)` trả số tiền dòng còn giảm thêm được trước khi chốt chặn cắt. Plugin giảm giá qua `TotalsCalculator` hoặc `vani.service.checkout.totals` và có trừ của khách thứ gì (điểm, số dư) nên đọc trước; `vani.loyalty` dùng.
- **Đổi hành vi — trừ tồn theo từng kiện:** kiện rời kho thì xuất phần hàng giữ của kiện đó (trước: khi mọi kiện đã rời kho), nên một đơn tách kiện có thể phát `StockCommitted` nhiều lần. Đơn còn hàng chưa nằm trong vận đơn hiệu lực (một kiện đã huỷ) dừng ở `partially_shipped`; `createForOrder()` tạo vận đơn cho phần thiếu và `SourcingRequest` chỉ mang phần đó. Contract giữa module: thêm `InventoryReservation::commitQuantities()`. Plugin trong repo không cần sửa.
- **Đổi hành vi — không xác nhận đơn trả trước chưa nhận tiền:** `OrderActions::confirm()` ném `OrderActionRejected` (`order.status_change_blocked`) khi đơn còn `unpaid`/`failed` và tổng lớn hơn 0. Ghi nhận đã thu qua `Payments` thì đơn tự xác nhận. Trong repo chỉ `vani.cod` xác nhận đơn, và chỉ đơn COD: không phải sửa.
- **Phá vỡ — tác vụ vận hành còn hai loại chạy:** `OperationTask::$run` nhận `RUN_NOW` (chạy luôn trong request Admin, tối đa 30 giây) hoặc `RUN_BACKGROUND` (chạy ngầm trên queue `bulk`, tối đa 600 giây, nay là mặc định). Bỏ `RUN_QUEUE`, `runsInBackground()`; thêm `RUN_TYPES` và `unlimited` (chạy ngầm không giới hạn thời gian, trước đây là `RUN_BACKGROUND`, chỉ cho tác vụ không có lịch). **Plugin cần cập nhật** nếu khai `RUN_QUEUE` (bỏ tham số) hoặc cần tiến trình không giới hạn thời gian (`unlimited: true`); trong repo không có.
- **Mới — sửa phí giao trước khi giao (L117):** event `Ordering\Events\OrderAmountChanged` (`#[PluginApi]`, sau commit: `changeId`, `kind` = `shipping_fee`, `fromTotal`, `toTotal`, `difference()`). `OrderData::$dueOnDelivery` = tiền người giao phải thu; `OrderDetail::$amounts['due_on_delivery']` và Storefront API `GET /orders/{id}` thêm `due_on_delivery`. `OrderTransitions::setSupplementDue()`, `PaymentRejected::noCollectOnDelivery()`.
- **Đổi hành vi — đơn đã trả vẫn có thể còn tiền thu khi giao (L117):** `cod_amount` của vận đơn có thể lớn hơn 0 khi `paymentStatus` là `paid`; đơn có thể có hai khoản đã thu mà không phải trả trùng, mỗi khoản một `PaymentCaptured`. `Payments::refundOrder()` chia qua các khoản khi không khoản nào đủ. Plugin tự tính tiền thu hộ từ `cod_pending` phải đọc `dueOnDelivery`; không plugin nào trong repo cần sửa.

- **Mới — thêm hàng trước khi giao (L117):** `OrderAmountChanged::$kind` có thêm `lines_added`; hằng `SHIPPING_FEE`, `LINES_ADDED` và `changesLines()`. `OrderActionRejected` thêm `cannotAddLines`, `invalidAddedLines`, `addedLineOutOfStock`, `addedLinesOverQuota`. Contract nội bộ `Ordering\Contracts\LinePricing` (Checkout hiện thực). Plugin giữ số liệu theo dòng hàng của đơn phải nghe event này khi `changesLines()`; `vani.loyalty` đã sửa.
- **Mới — tin báo khách khi đơn bị sửa (L117):** loại tin `order_updated` (biến `change`, `items`, `total_note`, `payment_note`) kèm mẫu email vi/en; kênh SMS/ZNS cần tạo mẫu mới gửi. `OrderLineVariantChanged` thêm `changeId` (tham số cuối, bắt buộc); plugin chỉ nghe event thì không cần sửa.
- **Mới — đổi sang mẫu khác trước khi giao (L117):** `OrderAmountChanged::$kind` có thêm `line_replaced` (hằng `LINE_REPLACED`), `changesLines()` trả `true`; `difference()` có thể bằng 0. `OrderActionRejected` thêm `cannotReplaceLine`, `invalidReplacement`. `OrderReader::replacements()`: các lần đổi mẫu của đơn (dòng, số lượng, tiền đổi đi, tiền mẫu mới, ưu đãi thu hồi). Plugin giữ số liệu theo dòng hàng phải xử lý cả dòng cũ bớt số lượng; `vani.loyalty` đã sửa.
- **Phá vỡ — `PriceQuotas::release()`, `move()` (L117):** nhận `QuotaLine` (có `priceListCode`) thay cho variant và số lượng, vì một đơn nay có thể có hai dòng cùng SKU ở hai bảng giá: chỉ hoàn hoặc chuyển suất của đúng bảng giá dòng đó đã dùng. **Plugin cần cập nhật** nếu tự cài đặt hoặc gọi hai hàm này; trong repo không có.

- **Mới — sửa số điện thoại của đơn (L144):** `OrderData::$recipient['phone']` có thể đổi trước khi hàng rời kho mà `customerId` giữ nguyên, nên plugin phải đọc từ đơn mỗi lần dùng, không giữ bản sao. `OrderActionRejected::cannotChangePhone()`. Giữa module: event trong transaction `OrderRecipientChangeRecorded`, `FulfillmentRejected::recipientAlreadyBooked()`. Plugin trong repo không cần sửa.

- **Đổi hành vi — đổi địa chỉ khi vận đơn đã đặt ở hãng (L148):** bị từ chối (`FulfillmentRejected::recipientAlreadyBooked()`), trước đây lưu được mà hãng vẫn giữ địa chỉ cũ. Plugin hãng không cần tự cập nhật địa chỉ.
- **Sửa — che địa chỉ trong lịch sử đơn (L147):** `OrderDetail::$events` của người không có `customers.pii` che số nhà trong sự kiện `address_changed`. Plugin không cần sửa.

- **Phá vỡ — gỡ `Shared\Contracts\LegalEntityDirectory` và bảng `legal_entities` (L146):** không nơi nào dùng. Contract giữa module, không thuộc API plugin; plugin trong repo không cần sửa.

- **Phá vỡ — gỡ tính năng nhân viên tạo đơn hộ ([ADR-033](../19-adr/ADR-033-out-of-scope.md)):** bỏ route `admin.orders.new*`; không đơn mới nào có `OrderData::$source` = `admin`, đơn cũ giữ nguyên. **Plugin cần cập nhật** nếu dẫn link tới route này; `vani.workflow` đã bỏ lựa chọn nguồn "Nhân viên tạo".
- **Phá vỡ — gỡ kết nối ngoài ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8):** gỡ plugin `vani.vietqr`, `vani.vnpay`, `vani.zalo-zns`, `vani.phone-otp-login`, `vani.carrier-routing`; gỡ contract `Customer\Contracts\PhoneOtpLogin` và `OtpPurpose::Login`. Extension point khác giữ nguyên. **Trước khi cập nhật code** ở nơi đang bật các plugin này: `vani:plugin:disable <id>` rồi `vani:plugin:uninstall <id> --purge`. **Plugin cần cập nhật** nếu dùng `PhoneOtpLogin`; trong repo không có. `vani.workflow`: điều kiện phương thức thanh toán bỏ VietQR, VNPay; lựa chọn "Chuyển khoản" nay dùng đúng mã `manual_bank_transfer` (trước là `bank_transfer`, không bao giờ khớp đơn), quy tắc đã lưu mã cũ phải chọn lại.
- **Thêm lại plugin `vani.zalo-zns` (viết lại):** kênh `zns` của Notification và `OtpSender`; token lưu mã hoá trong DB, kết nối OAuth ở Admin, đồng bộ mẫu tin, webhook. Không đổi hợp đồng Core. Bỏ cấu hình cũ `api_base`, `oauth_base`, `refresh_token`, `cache_store`, `otp_param`.
- **Phá vỡ — khung mã một lần chuyển từ Customer sang Shared:** `OtpSender`, `OtpDeliveryFailed`, `OtpPurpose`, `OtpSenderContract` nay ở `Modules\Shared\…`; `CustomerContact` thành `Shared\Contracts\Data\OtpRecipient`; `OtpSender::TAG` = `vani.otp.senders`; `send()` trả mã tin của nhà cung cấp (`?string`). `OtpPurpose` thêm `Login`, `VerifyPhone`. Bảng `customer_otps` bị xoá, thay bằng `otp_challenges`. **Plugin cần cập nhật** nếu có kênh gửi mã; `vani.zalo-zns` đã sửa. Giữa module: `OneTimeCodes`, `OtpSenders`, `OtpRejected`.
- **Mới — khách đăng nhập bằng mã gửi tới SĐT:** `CustomerSessions::phoneLoginEnabled()`, `requestLoginCode()`, `loginWithCode()`; `CustomerAccounts::canVerifyPhone()`, `requestPhoneCode()`, `verifyPhone()`; `CustomerData::$phoneVerified`. Storefront API thêm `POST /auth/phone/code`, `/auth/phone/login`, `/me/phone/code`, `/me/phone/verify`; `store.v1` thêm `phone_login`, `customer.v1` thêm `phone_verified`.
- **Mới — nhân viên đăng nhập Admin bằng mã gửi tới SĐT:** kênh `OtpSender` nhận thêm yêu cầu của nhân viên (`OtpPurpose::Login`, `VerifyPhone`), `OtpRecipient` chỉ có số điện thoại. Giữa module: `OneTimeCodes::issueQuietly()`, bỏ `OtpRequest::$challengeId`. Plugin không cần sửa.
- **Mới — tên hành động ở màn Nhật ký thao tác (L155):** plugin gọi `AuditLogger::record()` khai tên trong `Resources/lang/{vi,en}/audit.php` (`actions`, `subjects`, `fields`; [security §3](../15-security/security.md#3-audit-log)); thiếu thì màn hiện nguyên mã. `vani.loyalty`, `vani.warehouse`, `vani.workflow` đã khai. Quyền mới `audit.view`. Giữa module: contract `Identity\Contracts\AuditSubjects`, DTO `AuditSubject` (không phải `#[PluginApi]`).
- **Mới — tin thanh toán, hoàn tiền, đổi/trả gửi khách:** 7 loại tin Core `payment_request` (chỉ chép tay), `payment_received`, `refund_completed`, `return_requested`, `return_approved`, `return_received`, `return_rejected` kèm mẫu email vi/en ([notification §3](../03-domains/notification.md#3-loại-tin-của-core)); kênh SMS/ZNS cần tạo mẫu mới gửi. Giữa module: event `Returns\Events\ReturnStatusChanged`, không thuộc API plugin. Plugin trong repo không cần sửa.
- **Mới — nút chép nội dung ở trang đơn (L151):** `actions` của slot `vani.admin.order.sidebar` nhận `copy` (chuỗi) thay cho `url`: bấm thì chép vào bộ nhớ tạm, không gọi máy chủ. Filter `vani.service.notification.request` nay chạy cả khi trang đơn dựng tin cho nhân viên chép, nên listener không được ghi dữ liệu. Plugin trong repo không cần sửa.
- **Mới — ảnh mã QR thanh toán (L154):** Storefront API `payment.v1` thêm `action.qr_image` (bắt buộc, có thể `null`): ảnh dùng thẳng cho thẻ `img`, máy chủ vẽ từ `qr` (PNG dạng `data:`) hoặc chính link ảnh của cổng. `PaymentInitiation::$qrPayload` đi kèm được với `INSTRUCTIONS`; cổng chỉ cần trả nội dung mã, không tự vẽ ảnh. `vani.bank-transfer` thêm cấu hình `bank_code`. Plugin không cần sửa.
- **Mới — báo nhân viên có đơn mới (L153):** loại tin Core `staff_order_placed` kèm mẫu email vi/en, đi qua `Notifier` và hook `vani.service.notification.request` như các tin khác nhưng người nhận là nhân viên (`Recipient` chỉ có email). Plugin không cần sửa.
- **Mới — tài khoản nhận tiền hoàn (L152):** Storefront API `POST /orders/{order}/returns` nhận thêm `refund_account` tuỳ chọn (`bank_name`, `account_number`, `account_holder`), `GET /orders/{order}/returns/form` thêm `refund_account_needed`. Contract nội bộ `Payment\Contracts\RefundAccounts`, DTO `RefundAccountData` (không phải `#[PluginApi]`). `RefundData` cho plugin `RefundPayout` không đổi. Plugin không cần sửa.
- **Mới — kết quả thao tác hàng loạt cho plugin (L104):** `Modules\Shared\Http\BulkResult` thêm vào class hỗ trợ plugin được dùng (`PLUGIN_PUBLIC_SUPPORT`): `skip($nhãn, $lý_do, $url)` cho từng mục bị bỏ qua rồi `flash($redirect, $câu_tóm_tắt)`; Admin tự mở hộp kết quả gom theo lý do. Plugin không cần sửa.

- **Mới — trường checkout hiện theo ô tích:** `FieldDefinition::onlyWhen('<khoá bool>')` (thuộc tính `showWhen`); báo giá trả `extra_fields[].show_when` (string hoặc null). Trường chỉ hiện, chỉ bắt buộc và chỉ được kiểm khi khách tích ô đó. Client tự dựng ô nhập phải đọc `show_when` trước khi áp `required`. Chỉ có hiệu lực ở checkout, form Admin bỏ qua. Plugin không cần sửa.

- **Đổi hành vi — cửa hàng không bật danh mục địa giới hay luật số điện thoại riêng:** `ShippingAddresses::missing()` ở nước của cửa hàng không có danh mục chỉ đòi `province_name`, `ward_name`, `street_line` (trước: đòi cả mã); đơn nhập tay để trống `province_code`, `ward_code` (trước: slug của tên). `PhoneNumberPolicy` đã chọn không bật thì Core nhận số trong nước bằng `vanishop.locale.calling_code` (trước: từ chối `0912…`). Plugin chia theo mã tỉnh cần `vani.provinces-vn`; plugin không cần sửa.

- **Sửa — slot storefront:** view plugin ném lỗi không còn làm hỏng cả trang; `$errors` có sẵn cho view của slot ở trang lỗi (trước: `@error` trong slot làm trang 404 rơi về trang lỗi mặc định).

- **Mới — hook `vani.storefront.structured_data.product` và contract `MediaUploads`:** plugin thêm khoá vào JSON-LD `Product` (khoá Core dựng giữ nguyên); plugin lưu ảnh khách gửi qua `Catalog\Contracts\MediaUploads` (`store`, `discard`), ảnh nằm ở `_uploads/<plugin id>` và không hiện trong Thư viện ảnh. Implementation mới chạy `MediaUploadsContract`. Plugin không cần sửa.

- **Phá vỡ — theme, trình chiếu (L140):** `.vani-carousel` chạy bằng cuộn của trình duyệt, không tải Swiper. HTML mới: `.vani-carousel[data-interval]` > `.vani-carousel-track[data-carousel-track]` > slide; bỏ `swiper`, `swiper-wrapper`, `swiper-slide`, `data-carousel` (JSON), `[data-carousel-pagination]`. Gỡ gói `swiper` và `window.vaniLoadVendor('swiper')`; plugin cần Swiper thì tự đóng gói. **Plugin cần cập nhật** nếu tự in `.vani-carousel`; trong repo chỉ có `vani.storefront-extras`, đã sửa.

- **Mới — `sku` trong ô màu của thẻ sản phẩm:** `colors[]` (`product-card.v1`, `ProductCards`) thêm `sku`: SKU đang bán đầu tiên của màu, null khi màu chưa có SKU đang bán. Client nối `?sku=` để mở trang chi tiết đúng màu.

- **Mới — `CatalogLookup::collectionCovers()`:** ảnh bìa của bộ sưu tập đang hiển thị theo id, là cặp id media (máy tính, điện thoại) đưa vào `ContentImages::resolve()`.

- **Đổi — SKU chưa bán ở thị trường đang xem (G49):** Storefront API `variants[].availability` và `inventory.availability_status` thêm `not_in_market`: khách xem bằng tiền tệ khác tiền tệ cửa hàng và SKU chưa có giá ở tiền tệ đó (trước: `out_of_stock`). Theme ghi "Chưa bán ở nơi giao đang chọn" thay cho "Hết hàng". Plugin chỉ xét `out_of_stock` (vd. `vani.back-in-stock`) không cần sửa; client coi mọi giá trị khác `out_of_stock` là mua được thì phải thêm giá trị này.

- **Mới — trạng thái trên thẻ sản phẩm (G51):** thẻ (`product-card.v1`, `ProductCards`) thêm `availability_status`: `in_stock`, `out_of_stock`, `not_in_market` hoặc null. `not_in_market` = chưa SKU nào có giá ở thị trường đang xem; theme ghi "Chưa bán ở nơi giao đang chọn" thay cho "Hết hàng". `in_stock` giữ nguyên. Không có mức `low_stock` (chỉ ở trang chi tiết).

- **Mới — `StorefrontEnricher` resource `quote`, thanh tiến độ miễn phí giao trên API (G52):** báo giá thanh toán nhận `extensions.<plugin id>` như giỏ; ở lệnh xem giỏ, enricher `cart` đọc được `promotion_hints`, `shipping_discount`. `vani.promotion-rules` công bố `free_shipping_progress{remaining, percent, achieved, message, color}` cho giỏ và báo giá, theo cài đặt Admin; slot Blade in cùng dữ liệu. Plugin không cần sửa.

- **Mới — bộ ô địa chỉ theo nước trong `GET /store` (G48):** `market.options[]` thêm `international`, `region_required`, `postal_code_required`, cùng nguồn `Countries::addressFormat()` với form Blade.

- **Mới — ngôn ngữ của nội dung trên API (G53):** `x/vani-cms` (trang, chuyên mục, chi tiết bài viết) và `x/vani-lookbook` (chi tiết) thêm `slugs` (ngôn ngữ → slug) và `locales` (ngôn ngữ đã dịch), cùng nghĩa với sản phẩm và danh mục, để storefront ngoài dựng hreflang và `noindex` bản chưa dịch.

- **Sửa — hạn mức dùng chung (G50):** `throttle:<số>,<số>` không tiền tố đếm chung theo IP cho mọi route, nên xem sản phẩm hoặc mở ví voucher làm khách bị 429 khi huỷ đơn, thanh toán lại. Route công khai của Core, `vani.coupon-code`, `vani.wishlist` nay có tiền tố riêng, số lần cho phép không đổi. **Plugin cần cập nhật:** route viết `throttle:10,1,<tên>`; arch test bắt trường hợp thiếu. Route Admin của Core cũng có tiền tố riêng (trước: tìm kiếm nhiều có thể chặn đổi mật khẩu); arch test kiểm cả route Admin của plugin.

- **Đổi hành vi — mẫu tin mặc định theo ngôn ngữ người nhận (L137):** `NotificationType::$defaults` là khoá dịch thì dịch theo `Recipient::$locale` khi tiêu đề và nội dung đều có bản dịch, thiếu thì cả tin theo ngôn ngữ mặc định của cửa hàng (trước: luôn ngôn ngữ mặc định). Mẫu trong Admin → Thông báo vẫn thắng. Plugin không cần sửa.

- **Mới — bộ lọc lưu sẵn theo nhân viên (L116):** `@admin/Components/ListFilterBar.vue` tự hiện bộ lọc nhân viên đã lưu và nút lưu; plugin dùng component này không cần sửa. Prop tuỳ chọn `canLeave: () => Promise<boolean>` để hỏi trước khi mở bộ lọc khác.

- **Mới — bật ngôn ngữ ở Admin ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) §2):** cài đặt `core.locale.enabled.<mã>`; `VANI_LOCALES` chỉ còn là giá trị lúc mới cài. `StoreLocale::supported()` gọi trong `boot()` của plugin trả mọi ngôn ngữ đã cài (để khai route, cấu hình), lúc chạy trả ngôn ngữ đang bật. Plugin không cần sửa.

- **Mới — thêm thị trường và tiền tệ ở Admin ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) §1):** `Money` nhận mọi tiền tệ ISO 4217 (trước: VND, USD). Plugin không được giả định ngoại tệ là USD hay có 2 chữ số lẻ. `MarketSetup` (giữa module) thêm `create()`, `prefer()`, `delete()`, `save()` nhận thêm tiền tệ và ngôn ngữ. **Đổi (Admin):** prop chung `app.currencies` là `{exponents, symbols}`; trang vẫn dùng `useMoneyRules()`, `MoneyInput`, `MoneyText` như cũ.

- **Mới — plugin đọc nước đang bán ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 4):** `Shared\Contracts\StoreCountries::all()` (experimental) trả mã nước, tên và tiền tệ, gồm cả thị trường chưa bật.

- **Mới — bản dịch của `vani.cms` (L1):** trang, bài viết, chuyên mục có bản dịch và đường dẫn theo ngôn ngữ (bảng `plg_cms_translations`). Storefront API `x/vani-cms` trả chữ, `slug`, `url` theo `X-Vani-Locale`; mở được bằng cả đường dẫn gốc lẫn đường dẫn bản dịch.

- **Mới — tiền trong tin gửi khách ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 4):** `MoneyFormatter::format()` nhận thêm `$locale`; tin gửi từ job truyền ngôn ngữ người nhận để có `$66.00` thay cho `66,00 $` (đã sửa `vani.abandoned-cart`). Biến mẫu tin `import_duties_note` cho `order_placed`, `shipment_shipped`, rỗng với đơn trong nước. Trong mẫu tin, dòng chỉ có một biến rỗng thì bỏ cả dòng.

- **Mới — thuế đơn quốc tế ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 4):** cài đặt `core.tax.international_calculator` (mặc định `none`) chọn `TaxCalculator` cho đơn ở tiền tệ khác tiền tệ cửa hàng; `core.tax.calculator` chỉ còn áp cho đơn ở tiền tệ cửa hàng. Storefront API `quote.v1`, `order.v1` thêm `import_duties_excluded`: `true` thì giao diện phải báo khách trả thuế nhập khẩu.

- **Mới — dữ liệu hải quan ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 4):** contract giữa module `Catalog\Contracts\CustomsDirectory`. **Đổi:** `PriceResolver` không trả giá ở tiền tệ khác tiền tệ cửa hàng cho SKU thiếu mã HS, xuất xứ, mô tả hải quan hoặc khối lượng. Dòng đơn quốc tế có `meta.customs` (`hs_code`, `origin_country`, `description`, `weight_gram`).

- **Mới — plugin đọc tiền tệ ([ADR-061](../19-adr/ADR-061-cross-border-markets.md)):** `Shared\Contracts\StoreCurrencies` (experimental): `current()` là tiền tệ khách đang xem, `all()` là các tiền tệ cửa hàng bán. **Đổi (plugin dùng contract này):** `vani.coupon-code` có tiền tệ cho từng mã (`plg_coupons.currency_code`, mã đang có nhận tiền tệ cửa hàng) và chỉ hiện mã dùng được cho tiền tệ khách đang mua; `vani.pricing-campaign` không hiện chiến dịch khi khách xem bằng tiền tệ khác tiền tệ cửa hàng.

- **Đổi — đơn khác tiền tệ cửa hàng trong plugin có số tiền ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 3):** `vani.shipping-flat-rate` không báo phí, `vani.loyalty` không tích và không tiêu điểm, `vani.einvoice` không tự lập hoá đơn (nhân viên vẫn lập được), điều kiện tổng đơn của `vani.workflow` không đạt, `vani.tracking-pixels` tính số lẻ theo tiền tệ của giỏ. **Mới (giữa module):** `Returns::exchangeable()`; đơn quốc tế gửi yêu cầu đổi hàng bị từ chối với `return.exchange_invalid`, `reason = international`; dữ liệu form đổi trả của `vani-base` thêm `exchangeable`. **Mới (Admin):** shared prop `app.currencies`; `MoneyText`, `MoneyInput` nhận prop `currency`; `@admin/money` thêm `provideCurrency()`, `useMoney()` và `useMoneyRules()` nhận mã tiền tệ.

- **Đổi — form địa chỉ theo nước ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 3):** `theme::pages.checkout` nhận `$address`, `theme::pages.account.address-form` nhận `$format` (`AddressOptions::form()`) thay cho `$provinces`, `$wards`. Nước khác nước cửa hàng có ô `city`, `region`, `postal_code` và không có ô tỉnh/phường. **Plugin cần cập nhật:** JS gắn vào `[data-province-select]` phải chịu được khi ô đó vắng mặt.

- **Mới — khuyến mãi theo tiền tệ ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 3):** `Promotion\Contracts\MonetaryPromotionConfig`; `ManagedPromotion::$currencyCode`; lý do từ chối mã `currency_mismatch` (`VoucherRejection::CURRENCY_MISMATCH`). **Plugin cần cập nhật:** action hoặc rule có số tiền trong cấu hình phải implement `MonetaryPromotionConfig`, nếu không số tiền đó áp nhầm cho đơn ở tiền tệ khác. Đã sửa `vani.promotion-rules`. Khuyến mãi đang có được gắn tiền tệ cửa hàng, kể cả combo và mã phần trăm: muốn áp cho mọi tiền tệ thì mở ra và lưu lại.

- **Mới — giỏ đổi thị trường ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 3):** Storefront API `PUT /carts/{id}/market`; `issues[]` của dòng giỏ thêm `not_in_market` (luôn đi cùng `unavailable`). **Đổi (giữa module):** `Cart\Contracts\Carts` thêm `useCurrency()`, `revision()` nhận thêm mã tiền tệ; `forCustomer()`, `customerCartKey()` chuyển giỏ đang mở sang tiền tệ được yêu cầu. Giỏ trên website tính lại theo thị trường đang xem.

- **Phá vỡ — địa chỉ có quốc gia ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 2):** `AddressDirectory` thêm `countryCode()`. **Plugin cần cập nhật:** danh mục địa giới phải khai mã nước; đã sửa `vani.provinces-vn`. **Mới:** địa chỉ (checkout, đơn, sổ địa chỉ, payload `vanishop.order.v1`) có `country_code`; nước khác nước cửa hàng dùng `city`, `region`, `postal_code` và để trống tỉnh/phường, nên plugin đọc `province_name`, `ward_name` phải nhận được chuỗi rỗng. `PaymentContext::$countryCode`. `PhoneNumberPolicy` có mã trùng mã nước được dùng cho số giao tới nước đó. Lỗi checkout mới: `country_unavailable`, `country_currency_mismatch`; sổ địa chỉ: `customer.country_unavailable`.

- **Mới — thị trường trên storefront ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 2):** Storefront API nhận header `X-Vani-Market`; `GET /store` thêm `market`, `currency.symbol_first`; `Vary` thêm `X-Vani-Market`. **Đổi:** `PricingContext::$currencyCode` và `ProductSearchQuery::$currencyCode` để null thì theo thị trường khách đang xem (ngoài storefront vẫn là tiền tệ cửa hàng). `MoneyFormatter`, `vani_date()`, `vani_number()` trên storefront định dạng theo ngôn ngữ trang, nên trang tiếng Anh hiện "1,250,000 ₫" và "Dec 24, 2026". **Plugin cần rà trước khi bật thị trường thứ hai:** nơi dùng `config('vanishop.currency')` cho số tiền trên storefront.

- **Mới — giá theo tiền tệ ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 2):** `ProductSearchQuery::$currencyCode` cho khoảng giá và sắp xếp theo giá. **Đổi (giữa module):** `Catalog\Contracts\ListPrices::setSaleMinimums()` nhận thêm mã tiền tệ. Mỗi tiền tệ một bảng giá niêm yết, mã `base` hoặc `base-<mã tiền tệ>`. Ở bảng giá ngoại tệ, cách tính, cách làm tròn và cảnh báo giá của plugin không được gọi vì so với số tiền ở tiền tệ cửa hàng. `@admin/money` thêm `provideMoney()`, `useMoneyRules()`: `MoneyInput`, `MoneyText` theo tiền tệ của trang.

- **Mới — thị trường và tỷ giá ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 2):** contract giữa module `Shared\Contracts\{Markets,MarketSetup,ExchangeRates}`, quyền `settings.markets`, cột `orders.fx_rate_micros`. Không mở cho plugin, không phá vỡ.

- **Mới — tiền tệ trong giá và cổng thanh toán ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 1):** `PricingContext::$currencyCode` (null = tiền tệ cửa hàng; `PricingStrategy` luôn nhận mã cụ thể, giá trả sai tiền tệ bị loại); `GatewayCapabilities::$currencies` và `acceptsCurrency()` — Core ẩn cổng và từ chối khoản thu khi tiền tệ không khớp. **Plugin cần cập nhật:** cổng nhận tiền tệ khác tiền tệ cửa hàng phải khai `currencies`; không khai thì chỉ nhận tiền tệ cửa hàng. Đã khai `['VND']`: `vani.cod`, `vani.bank-transfer`, `vani.vietqr`, `vani.vnpay`. **Đổi — `OrderStatistics`, `ReturnStatistics`, `OrderReader::customerStats()`, `CampaignUsage::$promotionDiscount`:** tiền chỉ cộng đơn dùng tiền tệ cửa hàng, số đơn và số lượng vẫn đếm đủ; cửa hàng một tiền tệ không đổi số nào.

- **Đổi — giao diện `vani-base`:** ngăn bộ lọc giữ mở sau khi chọn ([storefront.md](../14-storefront/storefront.md)); màu mặc định `--color-gold` đậm hơn (`#8a681f`) để chữ giảm giá đủ tương phản; `theme::partials.cart-page` nhận thêm `$productFrame`. Component mới `<x-theme::footer-section>`: chân trang điện thoại là accordion; plugin có cột ở slot `vani.storefront.footer.columns` nên bọc nội dung bằng component này (đã sửa `vani.cms`). Tìm kiếm là off-canvas toàn màn hình: nút mở dùng `data-vani-drawer-open="vani-search-drawer"` thay `data-vani-modal-open="vani-search-modal"`. Không đổi slot, hook hay route.

- **Đổi — `CapturesLater` (P1-8), chữ ký giữ nguyên:** Core ghi lệnh trước khi gọi `capture()`/`void()` và gửi lại với cùng `idempotencyKey` khi cổng ném lỗi hoặc tiến trình chết giữa chừng (tối đa 5 lần). Cổng phải trả cùng kết quả cho cùng khoá; trả kết quả không thành công nghĩa là từ chối hẳn, Core không gửi lại mà đưa vào "Đối soát lệch".

- **Đổi — `OrderReader::customerStats()` (L134):** `orders_count`, `first_order_at`, `last_order_at` không tính đơn thay thế khi đổi hàng; `total_spent` vẫn cộng tiền khách bù chênh. Muốn biết một đơn có phải đơn đầu tiên thì kiểm thêm `OrderData::$parentOrderId === null`.

- **Mới — `OrderStatistics::exchangeOrders()`, `placedOrderDays(…, cancelled: true)` (L133, L134):** đơn thay thế khi đổi hàng kèm giá vốn; đơn đã huỷ trong kỳ (tính phí hãng của đơn giao thất bại). **Đổi — `totals`, `daily`, `summarize`, `breakdown`:** đơn thay thế khi đổi hàng không còn đếm vào số đơn, số khách, giảm giá; tiền bù chênh vẫn là doanh thu; `breakdown` theo nguồn đơn giữ nguyên. Class tự implement contract phải thêm hàm (không plugin nào trong repo). Plugin đi kèm đã dùng: `vani.reports`.

- **Sửa — `ReturnStatistics::byVariant()`, `byOrders()`:** `refund_amount` là tiền thực hoàn thay cho giá trị hàng trả. Đổi hàng không hoàn tiền thì bằng 0, hoàn ít hơn thì theo số đã hoàn; yêu cầu chưa hoàn tất vẫn là số dự kiến. Trước đây mỗi lần đổi size làm "Lợi nhuận ròng" thấp đi đúng giá bán của món đổi. Chữ ký không đổi; plugin đi kèm hưởng ngay: `vani.reports`.

- **Mới — `Catalog\Contracts\CollectionDirectory::idsForProducts()` (L76):** id các bộ sưu tập đang hiển thị của từng sản phẩm. **Phá vỡ ở `vani.promotion-rules`:** `in_collections` nhận `collection_ids`, `in_brands` nhận `brand_ids`, bỏ `slugs` — đổi slug không còn làm khuyến mãi ngừng áp dụng. **Plugin cần cập nhật:** plugin tạo khuyến mãi với hai rule này gửi id. Đã sửa `vani.coupon-code` (migration tự chuyển mã đã lưu). Khuyến mãi nhập tay ở Admin với `slugs` phải nhập lại bằng id.

- **Mới — `Pricing\Contracts\PriceQuotas::move()` (L117):** chuyển lượt dùng suất giá của đơn sang variant mới khi đổi size/màu; Ordering gọi trong `changeLineVariant`. Plugin tự cài đặt contract này phải thêm hàm (không plugin nào trong repo).

- **Mới — ghi nhớ đăng nhập trên website:** `window.vani.auth.login(email, password, remember = false)`; hằng `CustomerSessions::REMEMBER_COOKIE`, `REMEMBER_DAYS`. `CustomerSignIn::signIn()` không đổi chữ ký; plugin đăng nhập (OTP, mạng xã hội) giữ hành vi cũ, không ghi nhớ. Không phá vỡ.

- **Mới — `Ordering\Contracts\OrderReasonLabels` (tag `vani.ordering.reason_labels`, L132):** plugin khai nhãn cho mã lý do nó ghi vào lịch sử đơn; trang đơn Admin hiện chữ, mã lưu và mã gửi ra ngoài giữ nguyên. Không phá vỡ. Plugin đi kèm đã dùng: `vani.cod`.

- **Đổi — đơn đổi hàng dùng loại tin riêng `exchange_placed`** thay cho `order_placed` (thêm biến `original_order_number`). **Plugin cần cập nhật:** kênh ZNS/SMS muốn báo đơn đổi hàng phải có mẫu cho loại tin này; chưa có mẫu thì kênh đó không gửi.

- **Mới — biến mẫu tin đơn hàng:** `order_url` (mọi loại tin đơn/giao hàng của Core) và `items` (`order_placed`, `exchange_placed`). Kênh của plugin (ZNS, SMS) dùng được trong mẫu. Không phá vỡ.

- **Đổi — `inputClass`/`controlClass` (`@admin/styles`):** rộng 100% chỉ là mặc định; class `w-*` của trang nay có tác dụng từ 640px. **Plugin cần cập nhật:** xem lại ô nhập có khai `w-*` mà trước đây vẫn rộng cả hàng.

- **Đổi — `@admin/Components/DataTable.vue` vẽ thẻ trên điện thoại (L104):** dưới 640px mỗi dòng là một thẻ, nhãn lấy từ `label` của cột (kể cả cột plugin); cột không nhãn là ô thao tác. Trang plugin không phải sửa; cột ô chọn tự vẽ đặt khoá `select`. **Mới — `compactButton` (`@admin/styles`):** nút nhỏ trong dòng, tự cao 40px trên điện thoại.

- **Đổi — `source` của slot `vani.admin.order.timeline` hiện bằng chữ:** `staff`, `customer`, `guest`, `system[:…]`, `carrier`, `gateway`, `integration` được đổi thành nhãn ("Nhân viên", "Hệ thống"…); chữ khác giữ nguyên. Đừng ghi mã module vào `source`: tiêu đề đã nói mục thuộc phần nào. Không phá vỡ. Plugin đi kèm đã sửa: `vani.einvoice` (bỏ `source`).

- **Mới — contract giữa module `Pricing\Contracts\PriceListNames`:** tên bảng giá theo mã, để trang đơn hiện tên thay cho mã. Không mở cho plugin, không phá vỡ.

- **Mới — `Payment\Contracts\Payments::capturedBetween()`, `Fulfillment\Contracts\ShipmentReader::statusChangesBetween()`, `Returns\Contracts\ReturnStatistics::requestedBetween()` (L128), mỗi contract thêm hằng `MAX_BATCH`:** khoản đã thu, lần đổi trạng thái vận đơn, yêu cầu đổi/trả mới trong một khoảng thời gian, đọc theo lô. Dùng để bù khi mất `PaymentCaptured`, `ShipmentStatusChanged`, `ReturnRequested`. Plugin chỉ gọi các contract này không phải sửa; class tự implement thì thêm hàm mới. Plugin đi kèm đã dùng: `vani.workflow` (`vani:workflow:catch-up`).

- **Mới — `Customer\Contracts\CustomerDirectory::registeredBetween()` và `Ordering\Contracts\OrderReader::milestones()` (L128):** khách đăng ký trong một khoảng thời gian; lần gần nhất đơn được xác nhận, giao, hoàn tất, huỷ kèm lý do. Dùng để bù khi mất event. Plugin chỉ gọi hai contract này không phải sửa; class tự implement thì thêm hàm mới. Plugin đi kèm đã dùng: `vani.workflow` (`vani:workflow:catch-up`).

- **Đổi — `CustomerMerged` và `CustomerAnonymized` có thể được phát lại (L125):** `vani:customers:replay` hằng ngày phát lại cho hồ sơ đổi trong 7 ngày qua, `movedOrders` = 0. **Plugin cần cập nhật:** listener phải chạy lại được mà không cộng trùng. Plugin đi kèm đã rà: `vani.loyalty`, `vani.workflow`, `vani.wishlist`.

- **Mới — `PluginServiceProvider::contentSources(array $script, array $connect = [])` (L130):** plugin khai origin HTTPS ngoài cho CSP của storefront; contract giữa module `Extension\Contracts\ContentSources`. Không phá vỡ. Plugin đi kèm đã dùng: `vani.tracking-pixels`.

- **Đổi — event `Inventory\Events\StockAdjusted` có thêm `movementId` và `type` (L129):** `movementId` là mã dòng trong sổ biến động; `type` là `receive` (phiếu nhập, Core đã trừ hàng đang về), `adjust` hoặc `sync`. Listener nhận event không phải sửa; chỗ tự tạo event phải truyền hai tham số mới.

- **Mới — `Inventory\Contracts\StockJournal::increases(int $afterMovementId, int $limit)` (L129):** biến động làm tăng tồn có phát `StockAdjusted`, cũ nhất trước, để bù khi sự kiện bị mất.

- **Sửa — phiếu nhập kho trừ hàng đang về trong cùng transaction (L129):** trước đây trừ sau commit, và khi bật `vani.preorder` thì bị trừ hai lần. **Plugin cần cập nhật:** plugin tự trừ `IncomingStock` theo `StockAdjusted` phải bỏ qua `type = receive`. Plugin đi kèm đã sửa: `vani.preorder`.

- **Mới — `Returns\Contracts\ReturnStatistics::resolvedByOrders(array $orderIds)` (L123):** yêu cầu trả đã hoàn tất theo đơn gốc, cùng dữ liệu với event `ReturnResolved` và thêm `resolved_at`. Không phá vỡ. Plugin đi kèm đã dùng: `vani.loyalty` (`vani:loyalty:replay`).

- **Mới — contract giữa module `Inventory\Contracts\ReservationOwner` (L124):** Ordering cho biết khoá giữ hàng thuộc đơn nào và được nhả hay trừ kho (`HeldOwnerView`, `HeldAction`), dùng cho nút **Nhả hàng** / **Trừ kho** ở màn Đối soát tồn kho. Thêm cột `inventory_reconciliation_lines.reservation_keys` (chạy `migrate`); phiên cũ không có nút, lượt rà kế tiếp mới có. Không mở cho plugin, không phá vỡ.

- **Mới — contract giữa module `Inventory\Contracts\HeldReservations` (L124):** `active()` liệt kê khoá còn hàng giữ, `reportOrphans()` ghi phiên đối soát `orphan_holds`. Ordering dùng trong `vani:orders:verify-holds`. Không mở cho plugin, không phá vỡ.

- **Hoàn tiền không mất khi tiến trình chết sau commit (L122):** lệnh hoàn khoản thu trùng/về muộn được ghi cùng transaction với việc ghi nhận tiền, nên listener của `PaymentCaptured` có thể thấy khoản đã ở trạng thái `refunded`. `TracksRefunds`: `vani:payment:refunds` gọi `refund()` cùng khoá idempotency khi cổng chưa từng trả lời lệnh hoàn, chỉ gọi `refundStatus()` sau đó. Chữ ký không đổi, plugin trong repo không phải sửa.

- **Storefront API — mega-menu:** mục cấp 1 ở `GET /menus/{location}` có thêm `display: "mega"` và `banners[]` (`label`, `alt`, `url`, `image{url, srcset, width, height}`) khi cửa hàng chọn kiểu mega-menu; mục kiểu thường không có hai khoá này. `theme.json` nhận `menus.<vị trí>.mega`. Không phá vỡ.

- **Storefront API** thêm `meta.title` tùy chọn cho menu chân trang đã xuất bản tại `GET /menus/{location}`.

- **Mới — event Core `Ordering\Events\OrderCancellationRecorded`** bọc `OrderCancelled|OrderLinesCancelled` và chạy trong transaction. Hủy đơn hoặc hủy dòng ghi tồn, lượt ưu đãi, tất toán cục bộ và vận đơn thủ công cùng commit. Plugin tiếp tục dùng `OrderCancelled` và `OrderLinesCancelled` sau commit với payload hiện tại.

- **Mới — trạng thái sản phẩm trong `VariantData`:** `Catalog\Contracts\Data\VariantData::$productStatus` (`draft`, `active`, `archived`; `$status` vẫn là của riêng SKU). Ô "Hết hàng" / "Sắp hết" ở Tổng quan và bộ lọc cùng tên của trang Tồn kho chỉ tính SKU đang bán của sản phẩm đang bán. Không phá vỡ. Nâng cấp: chạy `php artisan vani:catalog:rebuild-listing` sau `migrate` để điền `stock_grid_index.product_status`.
- **Dữ liệu demo dựng lại:** `DemoSeeder` gọi `DemoContent::seed()` hai lượt — trước khi có khách, đơn và sau đó; chữ ký không đổi, `seed()` phải bỏ qua khi thiếu dữ liệu. `vani.cost-price`, `vani.warehouse`, `vani.wishlist`, `vani.product-views`, `vani.workflow`, `vani.einvoice`, `vani.loyalty` có thêm `Database/<Tên>DemoContent.php`. Mã sản phẩm demo đổi (`VS-D01`, `VS-A03`, `VS-S01`…). Bỏ `VANI_DEMO_IMAGES` (`vanishop.demo.images`): ảnh gắn cố định với mẫu trong `DemoProducts`.
- **Mới — giỏ, báo giá và đơn liệt kê các món của set ([ADR-059](../19-adr/ADR-059-set-sku-components.md)):** Storefront API `lines[].components[]` (`variant_id`, `sku`, `name`, `variant`, `quantity` = số món của cả dòng) ở `cart`, `quote`, `order`; rỗng với SKU thường. Giỏ và báo giá đọc theo khai báo hiện tại, đơn dùng bản chụp lúc đặt. `POST /checkout/{cart}/quote` chạy trong phạm vi chỉ đọc như trang thanh toán. Theme: partial mới `line-components`. Không phá vỡ.
- **Mới — set hỏng một phần khi nhận hàng trả, món của set trong file sản phẩm, huỷ một phần làm mới tồn ([ADR-059](../19-adr/ADR-059-set-sku-components.md), L119–L121):** `AvailabilityChanged` phát cả khi nhả một phần hàng giữ (huỷ một phần, đổi SKU trên đơn). `ReturnView::$lines[].condition` có thêm giá trị `partial`, `components[]` thêm `damaged_quantity`. Giữa module và plugin: `ReturnStatistics::byOrders` thêm `lines[].restocked_bp` (phần giá trị đã về kho, phần vạn); `OrderLineComponent::unitWeights()` là trọng số chia tiền dòng set. File sản phẩm thêm hai cột "Món trong set", "Giảm giá set (%)". `vani.reports`: lợi nhuận ròng trả lại đúng phần giá vốn của món đã về kho. Không phá vỡ; plugin tính giá vốn hàng trả theo `restocked` nên đổi sang `restocked_bp`.
- **Mới — set bán một SKU, đợt 4 ([ADR-059](../19-adr/ADR-059-set-sku-components.md), L118):** `Ordering\Contracts\OrderStatistics::stockUnitSales($from, $to, ?array $productIds = null)` — lượng bán theo hàng trong kho: dòng set tách ra từng món, kèm phần bán trong set và doanh thu chia theo giá niêm yết lúc đặt. `variantSales`, `productDaily`, `topProducts`, `breakdown` vẫn tính theo SKU khách mua. Không phá vỡ; plugin tính tốc độ bán để nhập hàng nên đổi sang hàm mới. `vani.reports`: báo cáo mới **Bán theo món** (`stock-unit-sales`); **Gợi ý nhập lại** và **Hàng bán chậm** tính cả hàng bán trong set.
- **Mới — set bán một SKU, đợt 3 ([ADR-059](../19-adr/ADR-059-set-sku-components.md), L118):** Storefront API `GET /products/{slug}`: `variants[].components[]` (`variant_id`, `product_id`, `sku`, `slug`, `name`, `options`, `quantity`, `image_url`; rỗng với SKU thường, `slug` null khi sản phẩm của món đang ẩn). Giữa module: `Catalog\Contracts\VariantComponents::discounts()`; `SellableVariant::$weightGram` của set không nhập khối lượng là tổng các món. **Đổi hành vi với SKU set:** `StockMovements` ném `StockMovementRejected`, `InventorySync::syncOnHand` trả `Unchanged` và `StockImporter` bỏ qua — set không có tồn riêng. Không phá vỡ; client headless nên in `components`.
- **Mới — set bán một SKU, đợt 2 ([ADR-059](../19-adr/ADR-059-set-sku-components.md), L118):** `OrderLineData::stockQuantities($quantity)` đổi số lượng dòng ra hàng trong kho (set → từng món); `OrderLineComponent::items()` cho hiển thị. `OrderDetail::$lines[]`, `ReturnView::$lines[]` và dữ liệu `PackingSlipTemplate` (`lines[]`) có thêm `components`; `item_count` của phiếu tính set theo món. Storefront API `GET /me/export`: `orders[].lines[].components`. **`SourcingStrategy`:** `SourcingRequest` của đơn có set mang `ReservedLine::$setVariantId`; chỉ phân bổ set cho kho giữ đủ món, `SourcingStrategyContract` kiểm trường hợp này. Plugin mẫu phiếu nên in `components`; plugin đọc `ShipmentView::$lines` để xử lý kho thì đổi ra món bằng `stockQuantities()`.
- **Mới — set bán một SKU, đợt 1 ([ADR-059](../19-adr/ADR-059-set-sku-components.md), L118):** `Ordering\Contracts\Data\OrderLineComponent` (`#[PluginApi]`) và `OrderLineData::$components` — món của dòng set, số lượng trong **một** set; rỗng với SKU thường. `AvailabilityReader::forVariants` trả số bộ bán được cho SKU set. Giữa module: `Catalog\Contracts\VariantComponents`, `Ordering\Contracts\LineComponents`, `OrderLineDraft::$components`, `ReservationLine::$components`, `ReservedLine::$setVariantId`. **Phá vỡ giữa module:** `InventoryReservation::releaseQuantities`/`swapQuantities` nhận `list<ReservationLine>` thay cho mảng `variant_id => số lượng`. Plugin không bị ảnh hưởng; plugin đọc dòng đơn để xử lý kho nên dùng `components` khi khác rỗng.

- **Cache trang — dữ liệu tươi hơn (ADR-051):** hằng mới `Shared\Contracts\PageCacheTags::CATALOG_PRODUCTS` (`catalog:products`): trang quá 200 sản phẩm mang tag này thay cho `catalog:listing`, xoá cùng mọi `product:{id}` (trước đây tồn đổi không xoá các trang này). Sản phẩm rời danh mục/bộ sưu tập/thương hiệu xoá cả trang của nhóm cũ. GET công khai của Storefront API khi giá công khai trả `Cache-Control: private, no-cache` thay cho `no-store` để `ETag`/`304` có tác dụng trên trình duyệt. `vani.cms`: bài viết, trang, mục menu hẹn giờ hiện đúng lúc đăng. Không phá vỡ; plugin tự phát `PageCacheInvalidator::invalidate('product:{id}')` nên kèm `CATALOG_PRODUCTS`.
- **Storefront API — hợp đồng `GET /products/{slug}` khớp dữ liệu thật (vanishop-nextjs G44, G45):** schema `links[]` là `{code, name, products}` (thẻ sản phẩm, như phản hồi từ 0.3.46), bỏ `product_ids` chưa từng có trong phản hồi. `attributes[]` khai `value` (chữ, đúng/sai hoặc danh sách) và thêm `value_label` (câu để in theo ngôn ngữ); trang sản phẩm Blade in `value_label` nên thuộc tính đúng/sai hiện Có/Không thay vì ô trống hoặc `1`. `CatalogReader::productDetail` có thêm `attributes[].value_label`. **Client cần cập nhật:** đọc `links[].products`; nên in `value_label`. Plugin không bị ảnh hưởng.
- **Tài liệu Storefront API (vanishop-nextjs G46):** `POST /checkout/{cart}/quote` ghi rõ `extra` của plugin có thể đổi tổng tiền, phải gửi giống nhau khi tính tổng và khi đặt hàng. Hành vi không đổi.
- **Phá vỡ — hạn mã giảm giá trên Storefront API (vanishop-nextjs G43):** `vani.coupon-code` — `GET /x/vani-coupon-code/carts/{cart}/wallet`, `/mine`, `/products/{product}` trả `expires_at` là thời điểm ISO-8601 giờ cửa hàng (trước là chuỗi hiển thị) và thêm `expires_label` (câu để in theo định dạng của cửa hàng). **Client cần cập nhật:** in `expires_label`. Trang Blade không đổi.
- **Phá vỡ (test) — plugin công bố schema dữ liệu `extensions` (vanishop-nextjs G47):** `openapi.json` khai `components.schemas["extension.<resource>"]`; `Storefront\Testing\StorefrontEnricherContract::define()` đối chiếu dữ liệu với schema ở chế độ đóng và đòi phần tử mẫu phải ra dữ liệu. Dữ liệu trong phản hồi không đổi. **Plugin cần cập nhật:** plugin có `StorefrontEnricher` thêm schema và mẫu có dữ liệu ([plugin-system §10b](../05-plugin/plugin-system.md#10b-storefront-api-first-cho-plugin-adr-044)). Đã cập nhật trong repo: `vani.loyalty`, `vani.preorder`, `vani.scarcity-signals`, `vani.size-chart`, `vani.einvoice`, `vani.tracking-pixels`, `vani.store-contents`.
- **Đối soát phí hãng (L42, Admin — không đổi hợp đồng):** bảng kê COD chọn được cột ở trang xem trước (nhớ theo bộ tiêu đề file, setting `core`/`fulfillment.cod_statement_columns`); kiện hoàn thu hộ 0đ chỉ ghi phí (trạng thái dòng mới `returned`, `returned_no_fee`); phí khác số đã ghi ghi đè khi chọn `overwrite_fees`; route mới `cod-statements/{token}/columns`, `shipments/{id}/carrier-fee` (sửa tay, `payments.confirm`); nhật ký `fulfillment.carrier_fee_adjusted`.
- **Mới — đổi size/màu trên đơn trước khi giao (L41):** event `Ordering\Events\OrderLineVariantChanged` (`#[PluginApi]`, sau commit: `orderId`, `publicId`, `lineId`, `newLineId` — khác `lineId` khi đổi một phần và dòng được tách, `fromVariantId`, `toVariantId`, `quantity`, `reason`, `source`); tổng đơn không đổi. `Inventory\Contracts\InventoryReservation::swapQuantities(string $key, array $release, array $reserve, string $reason)` — nhả và giữ thêm trong một lượt khoá (thiếu hàng → `StockUnavailable`, không nhả gì). Không phá vỡ với plugin chỉ gọi contract; class tự cài `InventoryReservation` (không có trong repo) phải thêm hàm. Admin: nút "Đổi size/màu" trên dòng đơn; Fulfillment dựng lại vận đơn chưa rời kho. Plugin nghe dòng đơn theo `variant_id` (hoá đơn, tích điểm…) nên nghe thêm event này nếu cần SKU mới.
- **Mới — plugin dùng được `Modules\Shared\Http\ListSort` (L100):** thêm vào danh sách hỗ trợ công khai cho plugin (`fromRequest($request, [khoá => cột])`, `apply($query)`, `toArray()` cho prop `sort` của `DataTable`). Không phá vỡ. Plugin đi kèm đã dùng: `vani.coupon-code`, `vani.pricing-campaign`, `vani.bundles` (lọc theo trạng thái, sắp theo cột), `vani.warehouse` (phiếu chuyển lọc theo trạng thái và kho).
- **Mới — tìm mã đã phát (L101):** `Promotion\Contracts\Vouchers::promotionIdsByCode(string $code, int $limit = 100): list<int>` — khuyến mãi có mã bắt đầu bằng chuỗi (chuẩn hoá như khi tạo). Không phá vỡ. Plugin đi kèm: `vani.coupon-code` tìm được mã riêng/mã sinh hàng loạt đã phát; `vani.bundles`, `vani.lookbook` thêm cột `search_name` (migration mới, điền dữ liệu cũ) — tìm theo tên có dấu trong Admin.
- **Mới — `useListQuery(url, { only })` (L102):** danh sách chỉ tải lại các prop đã khai khi lọc/xoá bộ lọc (trang có phần khác cần giữ, vd. form phía trên); trang tự đồng bộ ô lọc theo prop `filters` mới. Plugin đi kèm đã dùng: `vani.loyalty` (sổ điểm có chip bộ lọc và trạng thái không khớp bộ lọc).
- **Mới — thanh lọc và thanh thao tác hàng loạt Admin dùng chung (L99, L111):** `@admin/Components/ListFilterBar.vue` (props `list`, `chips`; sự kiện `submit`, `remove(key)`, `clear` tuỳ chọn) và helper `filterChips`/`extensionChips` trong `@admin/listFilters`; `useListQuery` nhớ URL danh sách, `PageHeader :back-url` không kèm query thì quay về danh sách với bộ lọc vừa xem. Slot `#bulk` của `DataTable` nay là thanh dính đáy dưới bảng, chỉ hiện khi đã chọn (kèm số đã chọn, Bỏ chọn); nút `ExtensionActions` đặt trong slot này. Không phá vỡ: trang plugin dùng `#bulk` không cần sửa; trang plugin tự dựng thanh lọc nên chuyển sang `ListFilterBar`.
- **Mới — tra suất giá theo lô (L103):** `Pricing\Contracts\PriceQuotas::statuses(list<int> $priceListIds): array<int, list<PriceQuotaStatus>>` — suất của nhiều bảng giá trong một truy vấn (bảng giá không có suất vẫn có khoá, giá trị rỗng). Không phá vỡ; plugin đi kèm đã dùng: `vani.pricing-campaign` (danh sách chiến dịch tra một lần cho cả trang).
- **Mới — trang chi tiết Admin ([ADR-039, bổ sung 2026-12-18](../19-adr/ADR-039-admin-ui-reka.md)):** `Ordering\Contracts\OrderStatistics::productDaily(int $productId, $from, $to, $timezone)` (một sản phẩm theo ngày: số đơn, số lượng, doanh thu dòng; như `topProducts`) và `customerMonthly(int $customerId, $from, $to, $timezone)` (đơn của một khách theo tháng, `key` Y-m). `Extension\Contracts\AdminScreen::moduleInsights($resource, $module, Closure(int): list<Metric|Series>, $order)` + `insights($resource, $id)`: thẻ số liệu của module Core trên trang chi tiết của module khác. Slot `vani.admin.order.timeline` nhận thêm `kind` tuỳ chọn (`status`/`payment`/`shipping`/`note`/`other`, thiếu → `other`); Core gửi `day`/`time` (giờ cửa hàng) cho mỗi mục và sự kiện đơn; định dạng mới `vanishop.locale.formats.time`. Admin: component `@admin/Components/ActivityTimeline.vue` (mới nhất trước, nhóm theo ngày, lọc theo loại) cho lịch sử đơn — ô ghi chú nội bộ lên đầu lịch sử; `@admin/Components/Insights/InsightCards.vue` (thẻ số liệu tải sau). Trang sửa sản phẩm có thẻ "Đã bán / Doanh thu 30 ngày" (so 30 ngày trước, sparkline; cần `orders.view`); trang khách thay khối "Thống kê mua" (prop `stats`, gỡ `CustomerStats::of()`) bằng prop tải sau `insights`: tổng chi tiêu, số đơn, giá trị TB mỗi đơn, chi tiêu theo tháng 12 tháng. Không phá vỡ: plugin góp lịch sử nên thêm `kind`; plugin đi kèm đã thêm: `vani.einvoice` (`payment` — hoá đơn lọc chung nhóm Thanh toán).
- **Mới — bảng lệnh Admin Ctrl/⌘ + K và phím tắt ([ADR-039, bổ sung 2026-12-18](../19-adr/ADR-039-admin-ui-reka.md)):** extension point `Extension\Contracts\AdminSearchProvider` (`#[PluginApi]`, tag `vani.admin.search`: `key()`, `label()`, `permission()`, `order()`, `search(string $term, int $limit): list<SearchResult>`) và DTO `Extension\Contracts\Data\SearchResult` (`title`, `url`, `subtitle`); contract test `Extension\Testing\AdminSearchProviderContract`. Core khai nhóm đơn hàng, sản phẩm, khách. `Identity\Contracts\AdminNavigation::visibleTabs()` (tab trang con nhân viên được xem, kèm tên mục menu). Route `GET /admin/search` (`admin.search`), prop chung `urls.search`. Phím tắt cho trang: `@admin/useShortcut(combo, handler, { label, group })` — tự hiện trong danh sách `?`; `FormSaveBar` nhận Ctrl/⌘ + S. Tổng quan tải `widgets` sau (`Inertia::defer`). Không phá vỡ: plugin có thể thêm nhóm tìm kiếm bằng tag.
- **Mới — cài đặt bảng Admin (`@admin/Components/DataTable.vue`):** cột thêm `hidden` (ẩn mặc định) và `hideable: false` (luôn hiện); prop `tableId` (`string | false`) — bảng có `list` tự bật cài đặt với khoá là tên trang Inertia. Nhân viên ẩn/hiện cột (cả cột plugin) và chọn mật độ dòng, lưu theo nhân viên trên trình duyệt; cột đầu cố định khi cuộn ngang. Không phá vỡ: trang plugin không cần sửa.
- **Phá vỡ — biểu đồ Admin và Tổng quan theo kỳ ([ADR-058](../19-adr/ADR-058-admin-charts-bundle-budget.md)):** `Extension\Contracts\DashboardWidget::render(ReportPeriod $period): Metric|Series|Table|Breakdown|Heatmap` (thêm tham số: kỳ nhân viên chọn trên Tổng quan, `?preset=`, mặc định 7 ngày). `Extension\Contracts\Data`: `Metric` thêm `previous` (kỳ trước → ▲/▼ %) và `trend` (sparkline); `Series` thêm `style` (`bar`/`line`/`area`, `Series::STYLES`) và `overlays` (mới `SeriesOverlay`); mới `Breakdown` (biểu đồ vòng) và `Heatmap` (lưới nhiệt); `ReportResult::$chart` nhận `Series|Breakdown|Heatmap`; `ReportPeriod::previous()` (kỳ trước cùng số ngày). `toArray()` của `Metric`/`Series` thêm khoá tương ứng. `DashboardWidgetContract` gọi `render()` với mọi preset. Admin vẽ biểu đồ bằng ECharts nạp lười (dependency mới `echarts`, `vue-echarts`; chỉ `@admin/Components/Charts` được import); bộ chọn kỳ `@admin/Components/Insights/PeriodPicker.vue` dùng chung cho Tổng quan và trang báo cáo. **Plugin có widget cần cập nhật** chữ ký `render`. Plugin đi kèm đã cập nhật: `vani.reports` (widget mới theo kỳ: Doanh thu, Số đơn, Giá trị TB/đơn có so kỳ trước + sparkline, Doanh thu theo ngày chồng kỳ trước, Doanh thu theo thanh toán dạng vòng, Doanh thu theo thứ trong tuần dạng lưới nhiệt; gỡ widget "hôm nay", "30 ngày", "14 ngày"; báo cáo nhóm theo chiều có biểu đồ vòng).
- **Phá vỡ — đặt lại mật khẩu khách dùng Password broker của Laravel:** broker `customers` (`config/auth.php`, provider `customers` → `Customer\Persistence\Models\Customer` nay implement `CanResetPassword`), bảng mới `customer_password_reset_tokens`, lịch `auth:clear-resets customers` 04:25; bỏ token trong `DurableCache` và cấu hình `vanishop.customer.email_auth.reset_ttl_minutes` (`VANI_CUSTOMER_RESET_TTL_MINUTES`) — hạn 60 phút ở broker. `Customer\Contracts\CustomerSessions::resetPassword(string $email, string $token, string $password)` (thêm `$email`). Storefront API `POST /auth/password/reset` bắt buộc thêm `email`; link trong email thêm `?email=` (trang Blade gửi kèm ô ẩn). **Client headless cần cập nhật:** gửi `email` từ link; `VANI_CUSTOMER_RESET_URL` thêm `{email}`. Plugin không bị ảnh hưởng.
- **Phá vỡ — cảnh báo vận hành dùng Laravel Notifications:** mới `Shared\Contracts\AlertNotification` (`#[PluginApi]`, `extends Illuminate\Notifications\Notification`, thuộc tính `alert`, `toMail()`). `vani:alerts:check` gửi on-demand, đồng bộ: `Notification::route('mail', VANI_ALERT_EMAILS)->notifyNow(...)` và mỗi kênh plugin `Notification::route(TênClass::class, code())->notifyNow(...)`; lỗi một kênh vẫn cô lập. `Shared\Contracts\AlertChannel::send(Alert $alert)` đổi thành `send(object $notifiable, AlertNotification $notification)` (custom notification channel của Laravel); gỡ `App\Observability\MailAlertChannel` (email không còn là `AlertChannel`). `AlertChannelContract` gọi theo chữ ký mới. Email cảnh báo dùng `MailMessage` (HTML + text) thay `Mail::raw`; chữ trong email thành khoá dịch `shared::texts.alert.*`. **Plugin có kênh cảnh báo cần cập nhật** chữ ký `send` (đọc `$notification->alert`); plugin đi kèm không có kênh nào.
- **Đổi — dọn dữ liệu cũ bằng `model:prune` của Laravel:** gỡ lệnh `vani:cart:prune` (cả `--days`), `vani:notification:prune`, `vani:idempotency:prune`, `vani:operations:prune`, `vani:workflow:prune` và tác vụ vận hành tương ứng; điều kiện xoá chuyển vào `prunable()` của model `MassPrunable` (`Cart`, `NotificationLog`, `OperationTaskRun`, model mới `Shared\Persistence\Models\IdempotencyKey`, `Plugin\Workflow\Persistence\WorkflowRun`). Một lịch `model:prune` 03:30 (tác vụ "Dọn dữ liệu cũ", `models.prune`) dọn mọi model đã khai: Core module gọi `ModuleServiceProvider::prunableModels()`, plugin gọi **mới** `PluginServiceProvider::prunableModels(list<class-string>)` (chỉ dọn khi plugin đang bật). `Shared\Console\PruneModelsCommand` mở rộng `model:prune` của Laravel: không có `--model`/`--path` thì lấy model đã khai thay vì quét `app/Models`. Dọn Idempotency-Key từ mỗi giờ thành hằng ngày. `PruneLogsCommand::SETTING` → `NotificationLog::RETENTION_SETTING`; gỡ `IdempotencyStore::pruneExpired()`. Giữ `vani:integration:prune` (bảng lớn, xoá theo id, không cần index thời gian) và `vani:cache:prune-durable` (bảng cache, không có model). Plugin có lệnh dọn riêng nên chuyển sang `prunableModels()`.
- **Phá vỡ — phiên khách dùng Laravel Sanctum ([ADR-057](../19-adr/ADR-057-customer-sessions-sanctum.md), thay ADR-024):** dependency mới `laravel/sanctum`; `Customer\Persistence\Models\Customer` dùng `HasApiTokens`, token ở bảng `personal_access_tokens` (morph `customer`), gỡ bảng `customer_tokens` và model `CustomerToken`. `meta.token` của đăng nhập/đăng ký đổi dạng thành `<id>|<chuỗi>` (không còn 64 ký tự). Middleware `vani.customer` dùng guard `sanctum` (Bearer, hoặc token trong phiên web cùng nguồn); lịch mới `sanctum:prune-expired --hours=24` 04:25. Contract `CustomerSessions`/`CustomerAccounts` không đổi chữ ký. **Cần làm:** khách đăng nhập lại (token cũ mất hiệu lực); client headless không giả định độ dài token. Plugin không bị ảnh hưởng.
- **Phá vỡ — xác minh email khách (đổi/thêm email trong hồ sơ) dùng token broker của Laravel:** broker `customer_email_verifications` (bảng mới `customer_email_verification_tokens`, 24 giờ, `auth:clear-resets customer_email_verifications` 04:25), bỏ token trong `DurableCache`. `Customer\Contracts\CustomerSessions::verifyEmail(string $email, string $token)` (thêm `$email`). Storefront API `POST /auth/email/verify` bắt buộc thêm `email`; link trong email thêm `?email=`. **Client headless cần cập nhật:** gửi `email` từ link; `VANI_CUSTOMER_VERIFY_EMAIL_URL` thêm `{email}`. Xác minh khi đăng ký (`/auth/register/verify`) không đổi. Plugin không bị ảnh hưởng.
- **Gỡ — Redis/queue dự phòng ([ADR-056](../19-adr/ADR-056-redis-without-fallback.md), thay ADR-053):** cache `redis` là driver gốc của Laravel (gỡ `Shared\Support\ResilientRedisStore`, `ResilientRedisLock`, `RedisCacheBreaker`, cấu hình `CACHE_REDIS_FALLBACK`/`CACHE_REDIS_RETRY_AFTER`); gỡ queue `failover` (nhiều node đặt `QUEUE_CONNECTION=redis`), lệnh `vani:queue:fallback-work`, cảnh báo `redis.fallback`, `/health` `cache: degraded`, `App\Observability\QueueWait::connection()`/`fallbackConnections()`. Redis/Horizon lỗi thì gián đoạn. Mới `Shared\Support\RedisCacheDatabase::sharesWithDefault()` (chặn nút Xoá cache khi DB cache trùng DB queue/phiên). **Cần cập nhật:** `.env` đang đặt `QUEUE_CONNECTION=failover` đổi thành `redis`. Plugin không bị ảnh hưởng.
- **Mới — định dạng số và ngày cho view (ADR-037, sửa đổi 2026-12-17):** `Shared\Support\MoneyFormatter::number(int $value): string` (số nguyên với dấu nhóm nghìn của cửa hàng); hàm view `vani_number(int $value)` và `vani_date(DateTimeInterface|string|null $at, string $kind = 'date')` (`StoreClock::format`, múi giờ cửa hàng, null → "") trong `modules/helpers.php`. Plugin đi kèm đã bỏ `number_format(…, ',', '.')` và `format('d/m/Y')` ghi cứng: `vani.loyalty` (ngày ở trang điểm của khách nay theo múi giờ cửa hàng), `vani.reports`. `Plugin\Loyalty\Application\AdminPanels::points/signed/note` thành hàm thường (inject class). Không phá vỡ.
- **Mới — tác vụ vận hành (Admin → Hệ thống → Tác vụ vận hành):** contract `Shared\Contracts\OperationTasks::define(OperationTask $task, ?string $pluginId = null)` và DTO `Shared\Contracts\Data\OperationTask` (`#[PluginApi]`: mã, dòng lệnh theo lịch, khoá dịch nhãn/mô tả, nhóm `ORDERS|INVENTORY|CATALOG|CUSTOMERS|INTEGRATION|CLEANUP|MONITORING`, `manualCommand` khi bấm "Chạy ngay", `runnable`, `run` — loại chạy khi bấm "Chạy ngay", `unlimited`; xem mục hai loại chạy ở đầu). Plugin khai bằng `PluginServiceProvider::operationTasks(list<OperationTask>)`; tác vụ chỉ hiện khi plugin bật, lịch vẫn khai bằng `schedule()`. Trang đọc lịch từ scheduler, ghi nhận mọi lượt chạy của lệnh đã khai (lịch, dòng lệnh, chạy ngay qua queue `bulk`) vào bảng `operation_task_states`/`operation_task_runs`; quyền mới `system.operations.run`, xem bằng `system.monitor`; lệnh mới `vani:operations:prune` (04:35). Plugin đi kèm đã khai: `vani.product-views`, `vani.loyalty`, `vani.einvoice`, `vani.workflow`. Không phá vỡ.
- **Đổi hành vi — lọc giá theo giá bán:** `ProductSearchQuery::$priceMin/$priceMax`, sort `price_asc`/`price_desc` và khoảng giá của bộ lọc (`meta.filters[].range`) dùng giá bán thấp nhất khách vãng lai thấy lúc này (gồm sale/chiến dịch đang chạy, `product_listing.sale_price_min`) thay vì giá niêm yết. Storefront API `GET /products?price_min=&price_max=&sort=price_*` và trang danh sách Blade đổi theo; hình dạng phản hồi không đổi. Client headless hiển thị khoảng giá nên hiểu đây là giá bán.
- **Mới:** `Catalog\Contracts\ListPrices::setSaleMinimums(array $minimumByProduct)`: Pricing ghi giá bán thấp nhất khách vãng lai thấy lúc này (giá `PriceResolver` không khách, gồm bảng giá sale/chiến dịch đang chạy và còn suất; chỉ SKU đang bán) vào `product_listing.sale_price_min`. Pricing tính lại khi giá đổi, khi Catalog dựng lại sản phẩm (`ProductListingProjected`), tại mốc lịch bảng giá (lệnh mới `vani:pricing:sync-sale-prices`, mỗi phút) và khi suất giá hết/mở lại. Bộ sưu tập tự động có điều kiện `price` (khoảng giá bán). Implementation khác của `ListPrices` (nếu có) cần thêm hàm này.
- **Phá vỡ — Storefront API:** `POST /checkout/{cart}/orders` bỏ `meta.dropped_vouchers` (luôn rỗng từ 0.5.194, mã hỏng trả `422 checkout.voucher_rejected`); phản hồi chỉ còn `data`. Schema `responses/order-placed.json` cập nhật. **Client cần cập nhật:** headless không đọc `meta.dropped_vouchers`.
- Hook `vani.cart.validate_line` chạy cả khi gộp giỏ lúc đăng nhập, cho dòng nhận thêm hàng ở giỏ đích (`CartLineDraft` mang giỏ đích, số lượng sau gộp); bị chặn thì dòng giữ nguyên, không từ chối đăng nhập. Plugin giới hạn mua mỗi khách không còn bị lách qua gộp giỏ.
- `Promotion\Contracts\Campaigns::sync` từ chối (`ValidationException` ở `promotion_ids`) khuyến mãi do plugin khác quản lý; khuyến mãi của Admin và của chính plugin gọi vẫn gắn được. Campaign Admin không chọn/gắn được khuyến mãi do plugin quản lý.
- **Mới:** `Inventory\Contracts\IncomingStock::reduce(int $variantId, int $quantity)`: trừ nguyên tử số đang về khi hàng về kho (còn ≤ 0 thì xoá), giữ ngày dự kiến và nguồn. `vani.preorder` dùng hàm này thay đọc rồi `set` lại — hai lần nhập kho cùng SKU đồng thời không còn mất lần trừ.
- `Customer\Contracts\CustomerAccounts::setPassword` nhận thêm `?string $keepToken = null`: đổi mật khẩu thu hồi mọi token khác của khách, chỉ giữ token này (null → thu hồi tất cả). `PUT /me/password` giữ phiên đang gọi; các phiên khác nhận 401.
- **Phá vỡ — theme:** `window.vaniLoadVendor('swiper')` trả Swiper rút gọn: lõi + Navigation, Pagination, A11y, Autoplay (JS gzip 44.5 → 27.2 KB), không còn `swiper/bundle`. **Theme con/plugin cần cập nhật** nếu dùng module khác (effect-*, Thumbs, Zoom, Keyboard, FreeMode…): `import { EffectFade } from 'swiper/modules'` kèm CSS tương ứng, truyền `modules: [EffectFade]`.
- **Mới — tab trang con trong Admin:** `Identity\Contracts\AdminNavigation::tab($menuKey, $key, $label, $route, $permission, $order, $pluginId, $routes)` và `tabsFor(?string $routeName)`; prop Inertia chung `navigationTabs` (`{menu, tabs[{key, label, url, current}]}`); layout vẽ thanh tab (`ModuleTabs`) khi mục có ≥ 2 tab và sáng mục sidebar chứa trang. Plugin: `PluginServiceProvider::adminMenuTab()` (khác `adminTab()` — tab trên trang chi tiết). Core khai báo tab cho Sản phẩm (Sản phẩm, Danh mục, Bộ sưu tập, Thương hiệu, Tuỳ chọn biến thể, Thuộc tính, Bộ lọc, Loại liên kết), Kho (Tồn kho, Phiếu nhập, Kiểm kê, Đối soát tồn — trước không có link tới trang này), Giá bán, Khuyến mãi, Đổi trả, Khách hàng, Thông báo, Nhân viên, Thư viện ảnh, Giao diện. Nút chuyển trang con ở đầu trang bị gỡ.
- **Mới — kiểu trường `money`:** `FieldDefinition::TYPES`/`SettingDefinition::TYPES` thêm `money` (số tiền nguyên minor unit, không âm; Admin nhập bằng ô tiền định dạng), `FieldDefinition::money($key, $label, $required, $help, $max)`. Cột giá/giá so sánh của ma trận biến thể (`VariantPriceFields`) chuyển từ `int` sang `money` — plugin đọc `fields()` theo `type` cần xử lý thêm `money` như số nguyên. Plugin đi kèm đã chuyển cấu hình tiền sang `money` (ShippingFlatRate `fee`/`fee_per_extra_kg`, Cod `max_amount`, Loyalty `earn_unit`/`point_value`).
- **Admin UI — ô nhập theo một chuẩn:** `FormField` tự gắn nhãn với ô (bấm nhãn vào ô, trình đọc màn hình đọc nhãn), nối gợi ý/lỗi (`aria-describedby`, `aria-invalid`) và có prop `required` (dấu * đỏ, `aria-required`) — Core và plugin đi kèm đánh dấu mọi ô server bắt buộc; bỏ chữ "(bắt buộc)"/"*" trong nhãn. Component mới `MoneyInput` (nhóm nghìn khi gõ, ký hiệu tiền theo cấu hình, dán kèm ký hiệu vẫn đọc đúng) thay mọi ô số tiền (khuyến mãi, coupon, hoàn tiền, đổi trả, bảng giá, giá nhanh ở danh sách sản phẩm, loyalty, workflow, chiến dịch giá).
- **Admin UI — trang chi tiết/tạo/sửa theo một khuôn:** `PageHeader` thêm `back-url` (mũi tên quay lại danh sách cạnh tiêu đề) và slot `badges` (trạng thái cạnh tiêu đề); component mới `FormSaveBar` (thanh lưu dính đáy: Xoá, nhắc chưa lưu, Lưu). Thanh tab module chỉ hiện ở trang danh sách của tab — `tabsFor()` trả `tabs` rỗng cho trang chi tiết/tạo/sửa (vẫn trả `menu`). Mọi trang chi tiết/form của Core và plugin đi kèm chuyển sang khuôn này: gỡ nút "Danh sách/Quay lại", dòng chữ nhỏ trên tiêu đề (cả trang danh sách), nút Lưu/Xoá rải rác; thao tác trạng thái (khoá nhân viên, huỷ phiếu…) ở đầu trang. Plugin bên ngoài nên theo khuôn (`.ai/rules/admin-ui.md`); trang cũ vẫn chạy.
- **Phá vỡ — Admin UI:** gỡ `CatalogTabs.vue`, `CatalogNavigation` và prop `nav` của trang Catalog (trang nhận `baseUrl`, form sản phẩm thêm `linkTypesUrl`); gỡ `DesignTabs.vue` (nút xoá cache trang thành `ClearPageCacheButton`); gỡ các prop chỉ dùng cho nút chuyển trang (`historyUrl`, `campaignsUrl`, `promotionsUrl`, `reasonsUrl`, `returnsUrl`, `groupsUrl`, `rolesUrl`, `staffUrl`, `sizesUrl`, `links` và `urls.receipts|counts|stock` của Kho). Menu "Thông báo" chuyển từ Marketing sang Hệ thống; mục "Catalog" đổi nhãn thành "Sản phẩm".
- **Phá vỡ — `Inventory\Contracts\StockPageLink`:** bỏ `label()`; Core không còn vẽ nút từ contract này, chỉ dùng `managesLocations()` và `url()`. **Plugin đã cập nhật:** `vani.warehouse` bỏ `TransfersLink`, hai mục menu riêng thành tab dưới Kho (`adminMenuTab`); `vani.cms` (Trang, Bài viết, Chuyên mục) và `vani.workflow` (Luật, Lượt chạy) dùng tab thay nút đầu trang.
- **Gỡ cài đặt `core.fulfillment.admin_menu`** (ADR-043, sửa đổi 2026-12-16): menu Admin "Giao hàng" luôn hiện với nhân viên có quyền `fulfillment.view`, không còn ẩn khi cửa hàng một kho, hãng nhập tay. `FulfillmentSettings::ADMIN_MENU`, `adminMenu()` bị gỡ (class nội bộ, không phải contract).
- **Mới — trang tất cả bộ sưu tập:** `Catalog\Contracts\CollectionPages::listed(string $locale)` (+ `LISTED_LIMIT = 200`) trả bộ sưu tập đang hiện theo thứ tự Admin (`id`, `slug`, `name`, `description` văn bản thuần, `image_url` 800px, `image_srcset`). Storefront API `GET /collections` (schema `responses/collections.json`); trang Blade `storefront.collections` (`/bo-suu-tap`, `/en/collections`, view `theme::pages.collections`, partial `theme::partials.collection-card`), có trong sitemap và `RouteLinkType`. Breadcrumb trang bộ sưu tập (Blade và `seo.breadcrumb` của `GET /collections/{slug}`) thêm cấp "Bộ sưu tập". Slot mới `vani.storefront.collections.header` (args `collections`).
- Trang `/thuong-hieu` có phần đầu mặc định (tiêu đề + giới thiệu) trong slot mới `vani.storefront.brands.header` (args `brandGroups`) và 8 sản phẩm gợi ý; view nhận thêm `suggestedProducts` (`CatalogScreens::brandsIndex`). `vani.store-contents` dựng banner cho hai slot mới.
- **Mới — phân trang danh sách Admin một chuẩn:** `Modules\Shared\Http\ListPage` (thêm vào class hỗ trợ plugin được dùng — `PLUGIN_PUBLIC_SUPPORT`): `perPage($request)` (30/50/100, giá trị lạ về 30 thay vì lỗi 422), `props($paginator)`, `counted()` → `{current, last, from, to, total, per_page, per_page_options}`. `Pagination.vue` nhận `:page`; `DataTable.vue` nhận `:list` (kết quả `useListQuery`) để báo "không có kết quả khớp bộ lọc" + nút Xoá bộ lọc; `useListQuery(url, { keep })` thêm `filtered`/`clear()`. **Phá vỡ — props Admin:** mọi danh sách Core và plugin đi kèm trả dòng là mảng phẳng + `pagination` theo kiểu trên (bỏ `products.data`, `staff.current_page`, `pagination.page/last_page`, `perPageOptions`; lưới tồn tách `variantTotal`); số dòng mặc định thống nhất 30 (trước 20/25/50 tuỳ trang). Mã giảm giá, chiến dịch giá, combo, phiếu chuyển kho, đối soát tồn có phân trang (trước tải hết hoặc chỉ 100 bản ghi mới nhất) và ô tìm theo mã/tên (trừ đối soát). Plugin bên ngoài có trang danh sách nên chuyển sang `ListPage`.
- **Mới:** `Identity\Contracts\StaffRejected::outranks()` (`identity.staff_outranks`): đổi vai trò, khoá, mở khoá nhân viên đang giữ quyền mà người thao tác không có bị từ chối.

- `Catalog\Contracts\ContentImages` phân giải ảnh desktop và mobile theo lô. Theme nhận nguồn mobile tuỳ chọn trên `theme::partials.image`. Storefront API bổ sung `responsive_image` cho ảnh biên tập và `image_mobile_url` cho mục menu, giữ các trường ảnh cũ. StorefrontExtras hỗ trợ cặp ảnh poster cho Video Hero.

- **Đổi cấu hình:** `vanishop.extension_api_stage` (`VANI_EXTENSION_API_STAGE`) → `vanishop.contract_stage` (`VANI_CONTRACT_STAGE`). Ở `dev`, `PluginApiSnapshotTest` và `StorefrontApiSnapshotTest` không bắt tăng version, `PluginVersionTest` bỏ qua.
- **Phá vỡ — bỏ loại hook `action`** (ADR-055 §1): gỡ `Hook::action()`, `HookManager::onAction()`, `PluginServiceProvider::onAction()`, `HookType::Action`. Việc "đã xảy ra" dùng Laravel Event qua `onEvent()`.
- **Mới:** `Shared\Contracts\InTransactionEvent`: event phát trong transaction của thao tác; listener của plugin lỗi thì thao tác rollback (event thường vẫn chỉ ghi log). `Checkout\Events\OrderPlacing` (`PlacedOrder $order`) thay hook `vani.order.after_create`, phát cùng chỗ (sau ghi lượt khuyến mãi, suất giá; trước đóng giỏ). `vani:flows` hiện bước `event OrderPlacing` trong transaction.
- **Phá vỡ — gỡ 15 hook chưa ai đăng ký** (ADR-055 §4): `vani.service.catalog.search`, `vani.service.catalog.products_by_ids`, `vani.service.catalog.product_detail`, `vani.service.catalog.brands`, `vani.service.catalog.brand`, `vani.service.catalog.category_tree`, `vani.service.catalog.suggestions`, `vani.service.checkout.quote`, `vani.service.ordering.order_detail`, `vani.service.payment.view`, `vani.service.returns.view` (dữ liệu hiển thị gắn bằng `StorefrontEnricher` hoặc slot); `vani.product.after_save` (nghe `ProductCreated`/`ProductUpdated`); `vani.service.pricing.prices` (dùng `PricingStrategy`, bảng giá); `vani.order.cancellation_reasons` (lý do huỷ khai ở Admin); `vani.admin.rich_text.editor` (dùng editor `RichTextEditor` đăng ký đầu tiên).
- **Phá vỡ:** `Pricing\Contracts\Data\PriceDecision` bỏ `adjustment`, `withAdjustment()`, `ADJUSTED_BY_PLUGIN`, `ADJUSTED_BY_PLUGIN_CAPPED` (chỉ phục vụ hook giá đã gỡ). Trang đơn Admin và `vani:pricing:explain` bỏ dòng "Plugin đã đổi giá".
- **Plugin đã cập nhật:** `vani.loyalty` trừ điểm bằng `onEvent(OrderPlacing::class, …)` thay `onAction('vani.order.after_create', …)`.
- **Phá vỡ — gộp module `Tenancy` vào `Shared`** (ADR-055 §2): `Modules\Tenancy\…` → `Modules\Shared\…` (`Contracts\Settings`, `Contracts\Data\SettingDefinition`, `Contracts\Data\SettingGroup`, `Contracts\LegalEntityDirectory`, `Events\SettingChanged`); khoá dịch `tenancy::texts.timezone` → `shared::texts.timezone`. Bảng và dữ liệu không đổi. Core còn 17 module. Không giữ alias namespace cũ.
- **Plugin đã cập nhật:** mọi plugin dùng `Settings`, `SettingDefinition`, `SettingGroup` đổi `use` sang `Modules\Shared\…`.

## 0.5.248 — 2026-12-13 · Extension API 1.110.0

Bố cục trang chủ demo do plugin khai báo; seed của dự án không còn ghi tên plugin hay loại khối của plugin.

- **Phá vỡ:** `Extension\Contracts\DemoContent` thêm `homeBlocks(DemoStore $store)`: khối trang chủ demo (`type`, `config`, `position`), chỉ dùng loại khối plugin tự đăng ký. Plugin không có khối trả `[]`. Seed trang chủ bỏ khối có loại chưa đăng ký.
- `vani.storefront-extras` có `Database/StorefrontExtrasDemoContent.php` (trình chiếu, cam kết, lưới banner, tab, bán chạy); `vani.lookbook`, `vani.cms` khai báo khối lookbook, tin tức.
- Khuyến mãi demo "Miễn phí giao đơn từ 500.000 ₫" vẫn là khuyến mãi thường (sửa được ở Admin), tạo khi có loại giảm `free_shipping` thay vì kiểm id plugin.
- **Plugin đã cập nhật** (tăng patch): `vani.cms`, `vani.store-contents`, `vani.bundles`, `vani.lookbook`, `vani.size-chart`, `vani.pricing-campaign`, `vani.coupon-code`, `vani.storefront-extras`.

## 0.5.247 — 2026-12-13 · Extension API 1.109.0

Dữ liệu demo của plugin nằm trong chính plugin. `DemoSeeder` không còn tham chiếu class plugin nào.

- **Mới:** `Extension\Contracts\DemoContent` (tag `vani.demo.content`): `seed(DemoStore $store)` và `links()` (khoá `news`, `lookbook`, `about`, `returns`, `size_guide`, `privacy` để seed menu). Plugin đăng ký khi `runningInConsole() && ! isProduction()`, đặt class ở `Database/<Tên>DemoContent.php`.
- **Mới:** `Extension\Contracts\DemoStore`: sản phẩm, ảnh, danh mục, khách, nhóm khách demo. `DemoSeeder` truyền bản cài đặt; Core không đăng ký binding. Test plugin dùng `Extension\Testing\FakeDemoStore` và chạy `Extension\Testing\DemoContentContract::define()` (seed được, chạy lại không thêm dòng, khoá link đúng quy ước).
- **Phá vỡ:** gỡ `Database\Seeders\Demo\DemoContent` → `Extension\Contracts\DemoContent`; `seed()` nhận `DemoStore`, thay `DemoCatalog::*` bằng `$store->productIds()`, `activeProductIds()`, `productImages()`, `covers()`, `categoryId()`. Gỡ `BundlesSeeder`, `PricingCampaignSeeder`, `CouponCodeSeeder`.
- Arch test: `database/seeders` không dùng `Plugin\`; plugin không dùng `Database\Seeders\`.
- **Plugin đã cập nhật** (tăng patch): `vani.cms`, `vani.store-contents`, `vani.bundles`; seed chuyển vào plugin: `vani.lookbook`, `vani.size-chart`, `vani.pricing-campaign`, `vani.coupon-code`.

## 0.5.246 — 2026-12-12 · Extension API 1.108.0

Bảng danh sách Admin mở trang theo một cách: bấm cả dòng.

- **Mới:** `@admin/Components/DataTable.vue` thêm `rowUrl` (`(row) => string | null`): cả dòng là lối vào trang đích chính. Ctrl/⌘/Shift + bấm hoặc nút giữa chuột mở tab mới; Enter/Space khi dòng đang được chọn bằng bàn phím; `null` = dòng không bấm được. Bôi đen chữ trong dòng để sao chép không mở trang.
- **Quy ước:** `rowClick` chỉ còn cho thao tác tại chỗ (mở hộp sửa, chọn dòng), không `router.visit` (`AdminUiTest` chặn). `Link`/`a` trong ô chỉ dùng cho trang khác trang đích chính, hoặc khi dòng không có một trang đích rõ ràng (vd. thanh toán, vận đơn).
- Danh sách plugin bỏ liên kết "Chi tiết": bấm dòng. Các cột tên/mã không còn là liên kết riêng.
- **Plugin đã cập nhật** (tăng patch): `vani.size-chart`, `vani.cms`, `vani.store-contents`, `vani.workflow`, `vani.lookbook`, `vani.bundles`, `vani.pricing-campaign`, `vani.coupon-code`, `vani.warehouse`.

## 0.5.245 — 2026-12-12 · Extension API 1.107.0

Có lại `vani_route()` và `vani_phone()`, chỉ cho view Blade của theme và plugin ([ADR-037](../19-adr/ADR-037-vani-helpers.md)). HTML, URL và Storefront API không đổi.

- **Mới:** `modules/helpers.php` — file hàm toàn cục duy nhất, danh sách đóng: `vani_route()` (gọi `LocalizedUrls::route()`), `vani_phone()` (gọi `Phones::display()`). Class PHP vẫn dùng `LocalizedUrls` hoặc contract; arch test chặn. Các hàm khác gỡ ở 0.5.244 không quay lại.
- **Phá vỡ:** view Blade không dùng `@use('Modules\Shared\Support\LocalizedUrls')` nữa → `vani_route()`. Trang tài khoản thôi truyền `$phone` và `phone_display` → `vani_phone($customer->phone)`, `vani_phone($address['phone'])`; riêng trang nhập mã đăng ký, `$phone` là số E.164.
- **Plugin đã cập nhật** (tăng patch): `vani.bundles`, `vani.cms`, `vani.lookbook`, `vani.phone-otp-login`, `vani.recently-viewed`, `vani.wishlist`.
- Sau khi cập nhật code phải chạy `composer dump-autoload` (hoặc `composer install`).

## 0.5.244 — 2026-12-12 · Extension API 1.106.0

Gỡ toàn bộ hàm toàn cục `vani_*` ([ADR-037](../19-adr/ADR-037-vani-helpers.md)). HTML, URL, tiền và Storefront API không đổi.

| Phá vỡ: đã gỡ | Dùng thay |
|---|---|
| `vani_route()` | `Shared\Support\LocalizedUrls::route()`; view theme khai `@use('Modules\Shared\Support\LocalizedUrls')` ở đầu file, view plugin nhận URL từ provider/controller |
| `vani_setting()` | `Tenancy\Contracts\Settings::get()` |
| `vani_money()` | `Shared\Support\MoneyFormatter` |
| `vani_asset()` | `$this->asset('a.js')` trong provider; nơi khác `Extension\Contracts\PluginDirectory::asset()` (trả `null` khi không có file) |
| `vani_customer()` | `Storefront\Contracts\CurrentCart::customerId()` |
| `vani_staff()` | `Identity\Contracts\CurrentStaff::id()` |
| `vani_image()`, `vani_media()`, `vani_srcset()`, `vani_product_ratio()` | `Catalog\Contracts\MediaUrls::image()`, `url()`, `srcset()`, `productRatio()` (trả `null` thay chuỗi rỗng) |
| `vani_phone()` | Trang tài khoản nhận sẵn `$phone`; danh sách địa chỉ có `phone_display` |
| `vani_filter()` | Facade `Extension\Facades\Hook::filter()` |
| `vani_link()` | Không có: menu nhận URL tính sẵn |

- **Mới cho plugin:** `PluginServiceProvider::asset()`, `Identity\Contracts\CurrentStaff`; mở `Extension\Contracts\PluginDirectory` và `PluginInfo`.
- **Plugin đã cập nhật** (tăng patch): `vani.bundles`, `vani.cms`, `vani.coupon-code`, `vani.lookbook`, `vani.loyalty`, `vani.phone-otp-login`, `vani.preorder`, `vani.pricing-campaign`, `vani.recently-viewed`, `vani.reports`, `vani.scarcity-signals`, `vani.store-contents`, `vani.storefront-extras`, `vani.tracking-pixels`, `vani.wishlist`.
- **Theme con** ghi đè view của `vani-base` phải đổi `vani_route()`, `vani_phone()` như bảng trên.

## 0.5.243 — 2026-12-12 · Extension API 1.105.0

Gỡ 7 helper không plugin hay theme nào trong repo dùng, để mỗi việc còn một cách làm ([ADR-031](../19-adr/ADR-031-short-hook-syntax-auto-points.md), [ADR-037](../19-adr/ADR-037-vani-helpers.md)).

| Phá vỡ: đã gỡ | Dùng thay |
|---|---|
| `vani_add_filter()`, `vani_add_action()`, `vani_add_slot()` | `$this->onFilter()`, `onAction()`, `onSlot()` trong `PluginServiceProvider` |
| `vani_action()` | Không có: hook do Core phát |
| `vani_locale()` | `app()->getLocale()` |
| `vani_admin_url('x')` | `route('admin.x')` |
| `vani_plugin($id)` | `Extension\Contracts\PluginDirectory::find($id)` |

**Plugin cần cập nhật:** không plugin nào trong repo.

## 0.5.242 — 2026-12-12 · Extension API 1.104.0

Sửa lỗi: Admin hạ trần giảm giá rồi khách bớt hàng trong đơn đã đặt thì đơn bị thu hồi ưu đãi oan. `PromotionEngine::recheck` nay kẹp theo trần lúc đặt: `AppliedPromotion::$recheckConfig` có thêm khoá `max_discount_bp`, lưu ở `promotion_usages.recheck_config`. Đơn đặt trước bản này dùng trần hiện tại. Không migration, plugin không phải sửa.

## 0.5.241 — 2026-12-12 · Extension API 1.104.0

Theme vani-base: toast giữa màn hình, tối ưu chuyển động, giảm CSS. Plugin khai báo được toast. Thuộc tính `data-vani-motion*` không đổi.

- **Mới — `PluginServiceProvider::storefrontToast(key, message, type, duration)`:** plugin khai báo toast bằng khoá dịch; JS của plugin phát sự kiện `vani:toast` với `{ id: '<plugin id>:<key>', params }`, theme hiện toast theo ngôn ngữ trang. Contract `Extension\Contracts\StorefrontToasts`, `$shell['toasts']` cho layout. Tham chiếu: `vani.wishlist`, `vani.coupon-code`. Theme con ghi đè `layouts/app.blade.php` phải in thêm `<script type="application/json" data-vani-toasts>`.
- **Checkout báo toast khi áp, đổi, bỏ mã giảm giá**, cùng câu với trang giỏ. Mã bị từ chối vẫn nhắc tại chỗ. `theme::partials.checkout-summary` nhận thêm `$voucherMessage`.
- **Toast là thành phần riêng** `<x-theme::toast>` + `js/toast.js`: nổi giữa màn hình, trên cả drawer / modal đang mở, mỗi lúc một thông báo. `window.vani.toast.show(message, type, duration)` và `dismiss()` giữ nguyên; thời gian mặc định 5 giây → 3 giây, lỗi / cảnh báo 6 giây; `0` = chỉ đóng bằng nút.
- Toast ở lại trên cùng khi giỏ mini / popup mở hoặc đóng; chuyển tab thì tạm dừng đếm giờ; Esc khi đang focus trong toast chỉ đóng toast.
- **Bảo mật:** `message` của toast là chữ thuần (`textContent`). Trước đây chèn thẳng vào HTML nên nội dung do khách nhập có thể chạy mã (XSS).
- **Phá vỡ:** gỡ partial `theme::partials.toast` (tham số `toasts`, `position`, `class`) và lớp `vani-toast-container`, `vani-toast-top-*`, `vani-toast-bottom-*`. Theme con ghi đè `components/toast.blade.php`.
- **Mọi thông báo kết quả dùng toast:** flash và lỗi `business` của trang, giỏ mini, trang giỏ, mã giảm giá; plugin `vani.wishlist` 1.7.0 (thêm / bỏ / lỗi), `vani.coupon-code` 0.1.18 (áp mã từ ví thành công), `vani.bundles` 1.5.7 (lỗi thêm combo). Lỗi ô nhập và trạng thái đơn giữ tại chỗ.
- Sửa lỗi: lỗi `business` sau khi chuyển trang (vd. thanh toán thất bại, link xác minh email hết hạn) không hiện trên trang không cache CDN — `NotificationComposer` nay đọc cả lỗi này.
- **Phá vỡ:** `theme::partials.notification` bỏ tham số `placeholders`, `templates`, thêm `toast`; gỡ `[data-vani-flash]`, `[data-vani-error-for="business"]` của layout và `[data-vani-cart-error]`.
- **CSS 103 → 77 KB (chưa nén):** Tailwind chỉ quét view và JS của theme, `modules/Storefront`, view / `public/*.js` / `Infrastructure/*.php` của plugin. Class Tailwind viết ở chỗ khác không còn được sinh.
- Sửa lỗi: khách bật "giảm chuyển động" thì toast không bao giờ đóng (chờ `animationend` của hiệu ứng đã tắt). Toast và thông báo nay gỡ khi mọi hiệu ứng xong, hoặc gỡ ngay nếu không có hiệu ứng.
- Hiện dần khi cuộn tới: vị trí ban đầu lấy từ `IntersectionObserver`, không đo từng phần tử; phần tử ngoài màn hình ẩn ngay, không chạy transition thừa.
- Khối `product_grid`, `brand_grid` và trang thương hiệu: `data-vani-motion` chuyển từ khung sang tiêu đề, vì khung và thẻ so le từng mờ chồng lên nhau. Theme con / plugin không đặt `data-vani-motion` trên phần tử chứa `data-vani-motion-stagger`.
- Nền tối của drawer và modal mờ dần; `data-vani-motion-hover` chỉ phóng trên thiết bị có chuột; "giảm chuyển động" tắt cả transition, không chỉ animation.

## 0.5.240 — 2026-12-12 · Extension API 1.103.0

Cấu hình kinh doanh và vận hành chỉ đặt ở Admin → Cài đặt; `.env` chỉ còn cấu hình hệ thống. Mặc định không đổi. Cửa hàng từng đặt các biến dưới đây khác mặc định phải nhập lại ở Admin **trước khi** nâng cấp:

| Nhóm | Biến đã gỡ |
|---|---|
| Giỏ, giá, thuế, thanh toán | `VANI_CART_MAX_LINE_QUANTITY`, `VANI_CART_MAX_LINES`, `VANI_CART_TTL_DAYS`, `VANI_CART_ABANDONED_AFTER_MINUTES`, `VANI_PRICING_STRATEGY`, `VANI_TAX_CALCULATOR`, `VANI_PAYMENT_CAPTURE_ON` |
| Kho, giao hàng | `VANI_INVENTORY_STRATEGY`, `VANI_LOW_STOCK_THRESHOLD`, `VANI_FULFILLMENT_AUTO_CREATE`, `VANI_FULFILLMENT_BOOKING`, `VANI_FULFILLMENT_CARRIER`, `VANI_FULFILLMENT_SOURCING`, `VANI_FULFILLMENT_MENU`, `VANI_FULFILLMENT_DEFAULT_ITEM_GRAM`, `VANI_SHIPPING_FLAT_FEE` |
| Đơn, đổi trả | `VANI_ORDER_NUMBER_PREFIX`, `VANI_RETURN_WINDOW_DAYS`, `VANI_CONFIRM_RECEIPT_AFTER_DAYS`, `VANI_RETURN_POLICY`, `VANI_RETURN_ATTACHMENTS_RETENTION_DAYS` |
| Cửa hàng | `VANI_TIMEZONE`, `VANI_THEME` |

- Cài đặt mới `core.fulfillment.admin_menu` (Kho & giao hàng): luôn hiện, luôn ẩn hoặc tự động hiện menu "Giao hàng"; trước chỉ có biến môi trường.
- Gỡ khoá `vanishop.{cart,pricing,fulfillment,inventory}.*`, `vanishop.payment.capture_on`, `vanishop.returns.{policy,attachments_retention_days}`, `vanishop.storefront.theme`. Code và test dùng `Settings` (`core`).
- Sửa lỗi: ô "Sắp hết hàng" ở Tổng quan ghi ngưỡng theo biến môi trường thay vì ngưỡng đã đặt ở Admin.

**Plugin cần cập nhật:** plugin đọc các khoá `vanishop.*` trên đổi sang `Settings`. `vani.shipping-flat-rate` đã cập nhật trong đợt (1.3.1).

## 0.5.239 — 2026-12-12 · Extension API 1.103.0

Trần giảm giá có một nguồn duy nhất: Admin → Cài đặt → Bán hàng & thuế → "Mức giảm tối đa (%)"; để trống = 50%. Gỡ biến `VANI_PROMOTION_MAX_DISCOUNT_BP` và khoá `vanishop.promotion.max_discount_bp` (nhập nhầm `50` thay cho `5000` từng thành trần 1% mà không báo).

- Cửa hàng đã đặt biến này khác `5000`: nhập lại mức tương ứng (÷ 100) ở Admin. Giữ 50% thì không cần làm gì.
- Phá vỡ (giữa module): `DiscountCap::basisPoints()` nhận `Settings` thay cho giá trị phần trăm. Thêm `DiscountCap::DEFAULT_PERCENT`.

Sửa lỗi: ô `int` ở Admin → Cài đặt kiểm `min`/`max` của `SettingDefinition::$rules` theo giá trị. Trước đây so theo số chữ số: `min:1` nhận `0`, `min:7` từ chối `90`. Áp cho cả cài đặt của plugin.

**Plugin cần cập nhật:** không.

## 0.5.238 — 2026-12-12 · Extension API 1.103.0

Gỡ loại khuyến mãi `percent_off`: tính giống hệt `percent_off_product` nên Admin có hai lựa chọn trùng. Migration chuyển khuyến mãi đã lưu; cấu hình (`basis_points`, `max_amount`) không đổi.

`AppliedPromotion::$recheckConfig` có giá trị với mọi khuyến mãi tiền hàng (trước chỉ với `ContextualPromotionAction` và `OrderPromotionAction`): khách bớt hàng thì `PromotionEngine::recheck` tính theo khuyến mãi lúc đặt, không theo bản Admin sửa sau đó.

- Phá vỡ: `ManagedPromotion` với action `percent_off` bị từ chối.

**Plugin cần cập nhật:** plugin tạo khuyến mãi bằng `percent_off` đổi sang `percent_off_product`. `vani.coupon-code` đã cập nhật trong đợt (0.1.16).

## 0.5.237 — 2026-12-12 · Extension API 1.102.0

Theme `vani-base`: component mới `<x-theme::quantity>` và lớp `vani-quantity`, `vani-quantity-button`, `vani-quantity-input` — trang sản phẩm có nút − / + như trang giỏ; giỏ mini dùng chung lớp. Bộ chọn biến thể: chữ của giá trị dạng nút (S / M / L) nằm giữa ô; bỏ `[data-option-status-name]` (chữ trạng thái ẩn trong từng giá trị) — trạng thái nằm ở `data-option-status` của `<label>` và dòng `[data-variant-status]`. Id nút trang giỏ đổi `qty-less-<id>` / `qty-more-<id>` → `qty-<id>-less` / `qty-<id>-more`. Storefront API không đổi.

**Plugin cần cập nhật:** không.

## 0.5.236 — 2026-12-11 · Extension API 1.102.0

Components hoá UI theme `vani-base` — bước 5, khung popup và trạng thái. Partial `theme::partials.modal`, `theme::partials.drawer`, `theme::partials.empty-state`, `theme::partials.error-state` được **gỡ**, thay bằng component có slot: `<x-theme::modal id title>`, `<x-theme::drawer id title header close-attributes>`, `<x-theme::empty-state message action-url action-label>`, `<x-theme::error-state code title message>` (slot `icon`, slot nút). Nội dung là slot thay cho `contentView` / `contentData`; `dialogClass` / `dataAttributes` thành thuộc tính thường của component. Trạng thái trống gom về lớp `vani-empty-state` (danh sách, trang chủ, danh mục, trang giỏ; giỏ mini giữ bố cục giữa khung); nút phụ trang lỗi dùng `<x-theme::button variant="secondary">`. Markup `<dialog>` giữ nguyên (id, lớp, `aria-labelledby`, nút đóng). Storefront API không đổi.

- Phá vỡ với plugin / theme con còn `@include('theme::partials.modal' | 'drawer' | 'empty-state' | 'error-state', […])`: đổi sang component tương ứng.

**Plugin cần cập nhật:** `vani.size-chart` (đã cập nhật trong đợt, 1.2.7 — popup bảng size dùng `<x-theme::modal>`).

## 0.5.235 — 2026-12-11 · Extension API 1.102.0

Components hoá UI theme `vani-base` — bước 4, thông báo. Component mới `<x-theme::alert>` (`type` success/error/warning/info, `as`, role mặc định theo loại) và lớp `vani-alert`, `vani-alert-{success,error,warning,info}`. Khung thanh toán / chuyển khoản / QR ở trang cảm ơn, lỗi đặt hàng checkout (`[data-checkout-errors]`), thông báo đăng ký, chặn xoá tài khoản, xác nhận đã nhận hàng, lỗi giỏ (`[data-vani-cart-error]`), ô flash / lỗi `business` của `partials.notification` dùng component; `partials.notification-item`, `partials.toast` và toast dựng bằng JS (`window.vani.toast`) dùng chung lớp màu. Gom về một chuẩn: viền nhạt cùng màu, `px-4 py-3`; khung vàng chữ `amber-900`, lỗi checkout / giỏ bỏ viền trái đậm. Không phá vỡ với plugin; Storefront API không đổi.

**Plugin cần cập nhật:** không.

## 0.5.234 — 2026-12-11 · Extension API 1.102.0

Components hoá UI theme `vani-base` — bước 3, khung trang. Component mới `<x-theme::page-title>` (h1 + dòng phụ + slot `actions`) và `<x-theme::account-layout>` (menu tài khoản + nội dung, `narrow` cho trang form). Trang tài khoản, đăng nhập / đăng ký / quên mật khẩu, tra cứu đơn, cảm ơn đặt hàng, thương hiệu, tìm kiếm dùng chúng; gom về một chuẩn: dòng phụ `mt-2 text-sm text-slate-600`, tiêu đề cách nội dung `mb-6`, nút "Thêm địa chỉ" dùng `<x-theme::button variant="outline" size="sm">`. Lớp mới `vani-page-title`, `vani-page-subtitle`. Không phá vỡ với plugin; Storefront API không đổi.

- Trang tài khoản của plugin `vani.wishlist` (1.6.2), `vani.loyalty` (1.0.2), `vani.coupon-code` (0.1.15) dùng `<x-theme::account-layout>` + `<x-theme::page-title>`: cột menu cùng bề rộng với trang Core (12rem, trước là 14rem).

**Plugin cần cập nhật:** không (ba plugin trên đã cập nhật trong đợt).

## 0.5.233 — 2026-12-11 · Extension API 1.102.0

Components hoá UI theme `vani-base` — bước 2, trường form. Component mới `<x-theme::field>` (nhãn, gợi ý, lỗi, slot `aside`), `<x-theme::input|select|textarea>` (tự gắn `aria-invalid`, `aria-describedby` theo lỗi của trường), `<x-theme::checkbox>`, `<x-theme::error>` (lỗi không gắn ô). Mọi form của theme (tài khoản, tra cứu đơn, huỷ đơn, đổi trả, checkout, trường thêm của plugin ở checkout) dùng chúng; gom về một chuẩn: lỗi `<p id="{id}-error" role="alert" class="vani-field-error">` (checkout trước đây chữ nhỏ hơn, không `role`), trường thêm checkout theo kiểu nhãn / ô của checkout, nút xoá tài khoản / huỷ đơn dùng `<x-theme::button variant="danger">`, nút đổi mật khẩu / lưu tuỳ chọn dùng `outline`. Lớp mới `vani-field-label`, `vani-field-label-checkout`, `vani-field-hint`, `vani-field-error`, `vani-button-danger`; `vani-input` / `vani-checkout-input` có `aria-invalid="true"` thì viền đỏ. Không phá vỡ với plugin; Storefront API không đổi.

- id lỗi đổi theo id ô: huỷ đơn `reason-code-error` → `reason_code-error`; lỗi chọn giao hàng / thanh toán có id `shipping_method-error`, `payment_method-error`. Theme con override các trang này nên dùng component để giữ cùng kiểu.

**Plugin cần cập nhật:** không.

## 0.5.232 — 2026-12-11 · Extension API 1.102.0

Components hoá UI theme `vani-base` — bước 1, nút. Storefront đăng ký `Blade::anonymousComponentNamespace('theme::components', 'theme')`: `<x-theme::tên>` là view `theme::components.tên`, theo chuỗi theme (con → cha → base), nên theme con override được từng component. Component đầu tiên `<x-theme::button>` (`variant` default/primary/secondary/outline/link, `size` sm/md/lg, `href`, `type`, `block`); mọi nút trong view của theme dùng component này, gom các biến thể lệch về một chuẩn (đổi hình nhỏ: cỡ chữ, padding một số nút). Lớp mới `vani-button-secondary`, `vani-button-sm`, `vani-button-lg`; nút khoá (`disabled`, `aria-disabled="true"`) mờ chung. Không phá vỡ với plugin; Storefront API không đổi.

- `partials/checkout-button` nhận `size`, `block` thay `class` — theme con gọi partial này với `class` cần đổi.
- Nút "Mua ngay" (`[data-pdp-buy-now]`) dùng `vani-button-secondary`; bỏ rule chữ hoa riêng theo `[data-pdp-buy-now]`.

**Plugin cần cập nhật:** không.

## 0.5.231 — 2026-12-11 · Extension API 1.102.0

Gallery trang sản phẩm (`vani-base`): rê chuột lên **thumbnail** đổi ảnh lớn ngay (chỉ chuột, `pointerType === 'mouse'`; bấm vẫn đổi); desktop (từ `md`) đưa dải thumbnail sang **cột dọc bên trái** ảnh lớn — cao bằng ảnh lớn, cuộn dọc khi nhiều ảnh; di động giữ hàng ngang dưới ảnh. Hoàn nguyên xem trước ảnh khi rê chuột lên giá trị biến thể (0.5.230): `product-variant-island.js`, `product-variants.js` về như 0.5.229 (`mountVariantIsland()` trả `{ choose, reset }`). Không phá vỡ; Storefront API không đổi.

- `pages/product`: ảnh lớn và `[data-gallery-thumbs]` bọc trong hàng `md:flex md:flex-row-reverse` (DOM giữ ảnh lớn trước); `[data-gallery-thumbs]` là khung cột (ẩn khi < 2 ảnh), dải cuộn bên trong (`md:absolute md:inset-0`). Slot `vani.storefront.pdp.gallery_after` vẫn ở dưới gallery. Theme con override trang này cần bọc tương tự.
- `js/product.js`: thumbnail nhận `pointerenter`; giữ thumbnail đang chọn trong khung theo cả chiều dọc.

**Plugin cần cập nhật:** không.

## 0.5.230 — 2026-12-11 · Extension API 1.102.0

Trang sản phẩm (`vani-base`): đổi ảnh khi **rê chuột** lên giá trị biến thể (ô màu, nút) — gallery xem trước ảnh của lựa chọn sẽ có nếu bấm, chưa chọn (không đổi giá, SKU, URL); rời chuột trả về ảnh của lựa chọn hiện tại; bấm vẫn là chọn. Chỉ với chuột (`pointerType === 'mouse'`), màn hình chạm giữ chạm để chọn. Không phá vỡ; Storefront API không đổi.

- `js/product-variant-island.js`: gallery tính bằng Vue — `hovered` (`shallowRef`) + `computed` ảnh (giá trị đang rê, không thì lựa chọn hiện tại, cùng quy tắc `imagesFor`) + `watch` phát `vani:gallery-filter`; `sync()` không còn tự phát ảnh. `mountVariantIsland()` trả thêm `preview(axis, id)`, `endPreview()`.
- `js/product-variants.js`: lắng nghe `pointerover`/`pointerout` trên bộ chọn, xếp hàng tới khi island tải xong như chọn/chọn lại.

**Plugin cần cập nhật:** không.

## 0.5.229 — 2026-12-11 · Extension API 1.102.0

Trang sản phẩm (`vani-base`): nút **Chọn lại** giữa bên phải cụm trục biến thể — bỏ mọi lựa chọn, gỡ `?sku=` khỏi URL, gallery về ảnh chung, giá về khoảng giá; chỉ hiện khi đã chọn ít nhất một giá trị. Không phá vỡ; Storefront API không đổi.

- `partials/variant-picker`: cụm trục bọc trong hàng flex cùng `<button data-variant-reset>`; khoá dịch `theme::product.reset_selection`.
- `js/product-variant-island.js`: `mountVariantIsland()` trả `{ choose, reset }` thay vì hàm `choose` — theme con gọi island trực tiếp cần đổi theo. `js/product-variants.js` xếp hàng thao tác (chọn, chọn lại) tới khi island tải xong.

**Plugin cần cập nhật:** không.

## 0.5.228 — 2026-12-11 · Extension API 1.102.0

Trang sản phẩm đổi ảnh ngay khi chọn một phần tổ hợp (vd. chỉ chọn màu), không cần chọn đủ trục: hiện ảnh riêng của mọi SKU khớp lựa chọn (thứ tự SKU, không trùng); không SKU khớp nào có ảnh riêng hoặc lựa chọn không thu hẹp được ảnh → ảnh chung; đủ trục → ảnh của SKU như trước. Màu chọn sẵn lúc mở trang hiện đúng ảnh của màu ngay ở HTML server trả về. Không phá vỡ; Storefront API không đổi.

- `Storefront\View\VariantSelector::imagesFor()` (mới) tính `initial_images`; mỗi SKU trong dữ liệu bộ chọn (`data-variant-state`) thêm `own_images` (SKU có ảnh riêng, không chỉ nhận ảnh chung).
- `vani-base` `js/product-variant-island.js`: cùng quy tắc khi đổi lựa chọn (sự kiện `vani:gallery-filter` như cũ). Theme con có island riêng nên áp dụng theo.

**Plugin cần cập nhật:** không.

## 0.5.227 — 2026-12-11 · Extension API 1.102.0

Ma trận biến thể (Admin): ảnh nhãn theo sản phẩm có hàng riêng "Ảnh nhãn" dưới mỗi trục ở bước 1 — mỗi giá trị một ô ảnh 48×64 (bấm để chọn từ Thư viện ảnh, "bỏ ảnh" để gỡ), thay nút "+ ảnh" nhỏ trong chip giá trị. Chỉ đổi giao diện; không phá vỡ. Khoá dịch `catalog::admin.variant_matrix_editor.label_images` thêm; `label_image_add`, `label_image_hint` gỡ.

**Plugin cần cập nhật:** không.

## 0.5.226 — 2026-12-11 · Extension API 1.102.0

Gỡ kích thước ảnh có tên `catalog.option_image` (0.5.222) cùng `Catalog\Application\Media\CatalogImageSizes` — Core không còn tự khai `ImageSizeProvider`. Ảnh nhãn biến thể (`options[].values[].label_image_url`) dùng bản thu nhỏ có sẵn: 160px theo tỉ lệ ảnh sản phẩm (như `media.gallery[].thumb_url`). Khoá dịch `catalog::texts.image_sizes.option_image` gỡ. Không phá vỡ; Extension API không đổi.

**Plugin cần cập nhật:** không.

## 0.5.225 — 2026-12-11 · Extension API 1.102.0

Ảnh nhãn chỉ còn một cách gán: theo từng sản phẩm ở ma trận biến thể (0.5.224). Gỡ ảnh nhãn mặc định của giá trị (0.5.223). Nhãn ở bộ chọn = ảnh nhãn của sản phẩm, không có thì theo kiểu hiển thị. Storefront API không đổi hình dạng. Không phá vỡ; Extension API không đổi.

- Migration gỡ cột `option_values.image_media_id` và ghi nhận dùng ảnh owner `catalog.option_value`.
- Admin → Tuỳ chọn biến thể: bỏ ô "Ảnh nhãn" của giá trị; request giá trị không nhận `image_media_id`. Khoá dịch `catalog::admin.taxonomy_option_types.value_image`, `value_image_hint` gỡ.

**Plugin cần cập nhật:** không.

## 0.5.224 — 2026-12-11 · Extension API 1.102.0

Ảnh nhãn thành lớp tuỳ chọn trên mọi kiểu hiển thị, gán **theo từng sản phẩm**: bỏ kiểu hiển thị riêng `image` (0.5.222). Ở bộ chọn biến thể, giá trị hiện bằng ảnh nhãn của sản phẩm → ảnh nhãn mặc định của giá trị (0.5.223) → không có thì theo kiểu của loại (ô màu / nút / thả xuống). Trục thả xuống có ít nhất một ảnh nhãn hiện thành ô. Ảnh vẫn ở kích thước `catalog.option_image`. Phá vỡ nhỏ ở Storefront API (dev, R38).

- `OptionDisplayType::Image` gỡ; migration chuyển loại đang `image` về `button`. Khoá dịch `catalog::labels.option_display.image`, `catalog::admin.taxonomy_option_types.image_display_hint` gỡ.
- Migration `product_option_values.image_media_id`. Ma trận biến thể: nút "+ ảnh" trên từng giá trị (chọn từ Thư viện ảnh), gửi `variants.axes[].labels` (id giá trị => id ảnh; có khoá thì giá trị thiếu bị bỏ ảnh, không có khoá thì giữ). `ProductOptions::syncAxes()` nhận `labels`; ghi nhận dùng ảnh owner `catalog.product`, vai trò `option-labels`. Nhân bản sản phẩm chép ảnh nhãn.
- Ảnh nhãn của giá trị (Admin → Tuỳ chọn biến thể) dùng cho mọi kiểu, là mặc định cho mọi sản phẩm.
- Storefront API v1: `options[].values[].label_image_url` (mới, nullable); `image_url` trở lại luôn là ảnh SKU 400px; `display_type` bỏ `image`.
- `vani-base` `partials/variant-picker`: quyết định theo từng giá trị (`label_image_url`), không theo kiểu `image`.

**Plugin cần cập nhật:** không. Theme con override `variant-picker` dùng `label_image_url` thay cho nhánh `image`.

## 0.5.223 — 2026-12-11 · Extension API 1.102.0

Giá trị của loại tuỳ chọn kiểu `image` nhận **ảnh riêng** chọn từ Thư viện ảnh (Admin → Catalog → Tuỳ chọn biến thể → sửa giá trị → "Ảnh nhãn", tuỳ chọn). Nhãn ở bộ chọn biến thể: ảnh riêng → ảnh đầu tiên của SKU mang giá trị → tên; vẫn ở kích thước `catalog.option_image`. Không phá vỡ; Extension API không đổi.

- Migration `option_values.image_media_id` (nullable). Ghi nhận dùng ảnh owner `catalog.option_value`, vai trò `image` — Thư viện ảnh không xoá ảnh đang dùng; xoá giá trị/loại thì nhả.
- Request giá trị nhận `image_media_id` (phải tồn tại trong `media`); không gửi trường này (thêm nhanh ở ma trận biến thể) thì giữ ảnh đang có.
- Storefront API v1 không đổi hình dạng: `options[].values[].image_url` của trục kiểu `image` ưu tiên ảnh riêng.
- Khoá dịch `catalog::admin.taxonomy_option_types.value_image`, `value_image_hint`; sửa câu `image_display_hint`.

**Plugin cần cập nhật:** không.

## 0.5.222 — 2026-12-11 · Extension API 1.102.0

Kiểu hiển thị loại tuỳ chọn mới `image` (Admin → Catalog → Tuỳ chọn biến thể, cạnh ô màu / nút / thả xuống): bộ chọn biến thể ở trang sản phẩm dùng ảnh đầu tiên của SKU mang giá trị làm nhãn (`options[].values[].image_url`), chưa có ảnh thì hiện tên. Ảnh nhãn resize theo kích thước có tên mới của Core `catalog.option_image` (mặc định 96×128 cắt khung — 2× ô 48×64), nhân viên chỉnh được ở Admin → Thư viện ảnh → Kích thước ảnh. Không phá vỡ; Extension API không đổi.

- `Catalog\Application\Media\CatalogImageSizes` — Core tự khai một `ImageSizeProvider` (tag `vani.catalog.image_sizes`); trục kiểu `image` trả `image_url` ở kích thước này, trục khác giữ 400px.
- `OptionDisplayType::Image`; khoá dịch `catalog::labels.option_display.image`, `catalog::texts.image_sizes.option_image`, `catalog::admin.taxonomy_option_types.image_display_hint`. Lọc ở danh mục theo mã giá trị (như `button`/`dropdown`).
- Storefront API v1: `options[].display_type` (product) và `facets.options[].display_type` (products meta) thêm giá trị `image` — client cần coi giá trị lạ như `button`.
- Ma trận biến thể: trục kiểu `image` được ưu tiên làm trục nhận ảnh (trước trục ô màu); thêm nhanh loại tuỳ chọn có lựa chọn "Ảnh".
- `vani-base` `partials/variant-picker`: nhánh `image` (ô ảnh 48×64, gạch chéo khi hết hàng). Theme con override partial này cần thêm nhánh, nếu không giá trị `image` rơi về kiểu nút.

**Plugin cần cập nhật:** không.

## 0.5.221 — 2026-12-11 · Extension API 1.102.0

Xoá sản phẩm trong Admin (một và hàng loạt) không còn giới hạn bản nháp: xoá được mọi trạng thái khi chưa SKU nào đã phát sinh lịch sử ở bất kỳ nhà cung cấp `VariantUsage` nào (đơn hàng, đổi trả, giỏ, tồn/giữ hàng, bảng giá ngoài niêm yết, plugin). Đã phát sinh → từ chối bằng `RuleViolation` mã `catalog.product_has_history` (409, `details.usages` = mã nhà cung cấp), giữ nguyên sản phẩm và lịch sử; dùng "Ngừng bán". Không phá vỡ. Extension API không đổi.

- `ProductService::deleteDraft()` → `delete()`; `ProductBulkEditor::deleteDrafts()` → `delete()` (bỏ qua sản phẩm đã phát sinh, đếm `skipped`). Nội bộ Core.
- Kiểm tra "đã phát sinh" gom về `Catalog\Application\Products\VariantUsages` (`used`, `usedBy`, `release`), dùng chung cho ma trận biến thể và xoá sản phẩm; `VariantMatrix::usedVariantIds()` gỡ.
- Xoá sản phẩm giờ gọi `VariantUsage::release()` của nhà cung cấp (trước đây xoá bản nháp không gọi): plugin cài `VariantUsage` cần dọn dữ liệu phụ thuộc ở đây.
- Khoá dịch: `catalog::messages.only_draft_deletable` → `product_has_history`; `catalog::admin.products_form.delete_draft_product` → `delete_product`; `catalog::texts.product_controller.delete_draft` → `delete`; thêm `catalog::labels.variant_usage.*`.

**Plugin cần cập nhật:** không, trừ plugin cài `VariantUsage` muốn dọn dữ liệu khi sản phẩm bị xoá (`release()`).

## 0.5.220 — 2026-12-11 · Extension API 1.102.0

Menu di động (`vani-base`): mục cấp 1 không có danh mục con hiện thành dòng link full ngang ở danh sách dưới vùng chia đôi (giữ thứ tự); chỉ mục có con mới là tab ở cột trái, mở sẵn tab đầu. Không mục nào có con → bỏ vùng chia đôi, chỉ còn danh sách. Áp dụng cho cả menu "Di động" và cây danh mục Catalog. Không phá vỡ. Extension API không đổi.

- Partial mới `partials/mobile-category-nav/rows` (`[data-cnav-rows-box]`, `<template data-cnav-template="row">`); vùng chia đôi có `[data-cnav-split]`. Slot `vani.storefront.header.nav` chuyển từ cột phải xuống dưới danh sách dòng.
- Gỡ `<template data-cnav-template="empty">` và khoá dịch `theme::catalog.no_subcategories` (tab luôn có con). Node JS bỏ trường `navigate`.

**Plugin cần cập nhật:** không. Theme con override `mobile-menu-content` cần thêm `data-cnav-split` và `@include` partial `rows`.

## 0.5.219 — 2026-12-11 · Extension API 1.102.0

Menu di động (`vani-base`, `js/mobile-category-nav.js`): luôn mở sẵn mục cấp 1 đầu tiên. Trước đây nếu mục đầu là link thẳng (menu "Di động" có mục cấp 1 không con mà có link) thì mở sẵn mục thứ hai. Mục đầu không có con hiện trạng thái trống + "Xem tất cả"; bấm vào mục đó vẫn mở link như cũ. Không phá vỡ. Extension API không đổi.

**Plugin cần cập nhật:** không.

## 0.5.218 — 2026-12-11 · Extension API 1.102.0

Số điện thoại của khách trong Admin hiện dạng trong nước (0912345678) thay cho E.164. Không phá vỡ. Extension API không đổi. Dữ liệu lưu, Storefront/Integration API, `OrderDetail` và file xuất giữ E.164.

- Admin: danh sách và chi tiết khách (cả sổ địa chỉ), danh sách đơn, thẻ Khách ở chi tiết đơn. Bản che (không có `customers.pii`) vẫn là `091****678`. Link "xem đơn của số này" tìm như trước.
- Phiếu in đóng gói: `orders[].phone` truyền cho view (cả mẫu `PackingSlipTemplate` của plugin) đổi sang dạng trong nước.
- `Shared\Support\Phones::display()` (nội bộ Core) dùng chung cho Admin, `CheckoutForm` và helper `vani_phone()`.

**Plugin cần cập nhật:** không. Mẫu phiếu in của plugin nhận SĐT dạng trong nước.

## 0.5.217 — 2026-12-11 · Extension API 1.102.0

Số điện thoại của khách hiện dạng trong nước (0912345678) thay cho E.164 (+84912345678) ở storefront. Không phá vỡ. Dữ liệu lưu không đổi (E.164).

- Helper mới `vani_phone(?string $phone): string` ([ADR-037](../19-adr/ADR-037-vani-helpers.md)): số lưu E.164 → dạng trong nước theo `PhoneNumberPolicy` của cửa hàng; chuỗi không đọc được giữ nguyên, null → "".
- Theme `vani-base`: tài khoản (dòng dưới tên), hồ sơ, sổ địa chỉ, ô số điện thoại khi sửa địa chỉ, trang nhập mã OTP đăng ký dùng `vani_phone`.
- `Storefront\View\CheckoutForm`: điền sẵn SĐT ở checkout (từ hồ sơ và sổ địa chỉ, cả ô chọn địa chỉ đã lưu) theo dạng trong nước. Gửi đi vẫn được chuẩn hoá về E.164 như trước.

**Plugin cần cập nhật:** không. Theme con / plugin in số điện thoại của khách nên dùng `vani_phone()`.

## 0.5.216 — 2026-12-11 · Extension API 1.101.0

Sửa lỗi trang giỏ: bấm ô chọn dòng / "Chọn tất cả" báo "Line ids (dòng 1) phải là số nguyên." Không phá vỡ. Extension API không đổi.

- Theme `vani-base` `cart.js`: dòng được chọn lấy từ `value` của ô `[data-select-line]` (mã dòng, cũng là giá trị `lines[]` form không JS gửi) thay cho `data-line` — ô chọn mất `data-line` từ đợt giao diện mobile (2026-11-23) nên JS gửi `line_ids: [null]`. Theme con override `partials.cart-page` giữ `value` = mã dòng.

**Plugin cần cập nhật:** không.

## 0.5.215 — 2026-12-11 · Extension API 1.101.0

Checkout áp / bỏ mã giảm giá không tải lại trang (như trang giỏ). Không phá vỡ. Extension API không đổi.

- `CheckoutController@store`: header mới `X-Vani-Checkout-View: voucher` (cùng `action=quote` hoặc `voucher_remove`) — gắn / gỡ mã trong giỏ như đường không JS, trả partial `theme::partials.checkout-quote` (`Cache-Control: private, no-store`); mã bị từ chối hiện `data-voucher-notice`. Đường `X-Vani-Checkout-View: quote` giữ chỉ đọc. Không có JS: không đổi (gửi form, chuyển hướng).
- Theme `vani-base` `checkout.js`: nút "Áp dụng" / "Bỏ" trong popup mã (và ví mã `vani.coupon-code`, vốn bấm nút "Áp dụng") gửi bằng fetch, đóng popup, thay tóm tắt / thanh đáy / `expected_total` tại chỗ, focus về nút mở popup. Lỗi mạng hoặc kiểm tra → gửi form thường.

**Plugin cần cập nhật:** không.

## 0.5.214 — 2026-12-11 · Extension API 1.101.0

Múi giờ cửa hàng đặt được trong Admin. Không phá vỡ.

- **Cấu hình mới `core` · `locale.timezone`** (Admin → Cài đặt → Cửa hàng, ô chọn mọi múi giờ IANA kèm độ lệch): đặt thì thay `vanishop.locale.timezone` (`VANI_TIMEZONE`); để trống thì theo `.env` như trước. Đọc mỗi lần dùng (cấu hình nạp mỗi request/job) — đổi có hiệu lực ngay, kể cả queue worker. Dữ liệu đã lưu (UTC) không đổi. Giá trị lưu không phải múi giờ IANA hợp lệ bị bỏ qua.
- `Shared\Support\StoreClock` (public API): thêm `TIMEZONE_SETTING = 'locale.timezone'` và `useTimezoneSetting(?Closure)` (Tenancy đăng ký nguồn múi giờ; plugin không gọi). `timezone()`, `zone()`, `format()`, `iso()`, `toInput()`, `fromInput()`, `now()` theo múi giờ Admin; `ReportPeriod` theo vì dùng `StoreClock::timezone()`.
- `config/app.php` `schedule_timezone`: mặc định `null` (trước đây `VANI_TIMEZONE`) — Tenancy đặt theo múi giờ cửa hàng khi dựng lịch (mỗi `schedule:run`). `APP_SCHEDULE_TIMEZONE` đặt thì giữ.

**Plugin cần cập nhật:** không. Plugin đọc `config('vanishop.locale.timezone')` trực tiếp nên đổi sang `StoreClock::timezone()` để theo Admin. Trong repo: không có.

## 0.5.213 — 2026-12-11 · Extension API 1.100.0

Lớp badge đếm dùng chung ([plan UI Basecoat bước 8](../../.ai/plans/2026-12-10-ui-basecoat.md)). Giao diện không đổi. Extension API không đổi.

- Theme `vani-base`: lớp mới `vani-badge` (theme và plugin dùng được) — badge đếm tròn, nền màu chính, chữ trắng 12px, cao 20px, rộng tối thiểu 20px; vị trí và màu khác để utility. Dùng cho số món giỏ ở header, số lượng dòng ở tóm tắt checkout (`bg-slate-600`). `vani-bottom-nav-badge` giữ tên.
- Theme `vani-base`: bỏ `.vani-toast-progress` (không nơi nào render từ khi toast tự dựng bằng JS) — 0.5.212 trở về trước vẫn có.
- `vani.wishlist` 1.6.1: badge số yêu thích ở header dùng `vani-badge`.

**Plugin cần cập nhật:** không. Plugin có badge đếm nên dùng `vani-badge`.

## 0.5.212 — 2026-12-11 · Extension API 1.100.0

Menu trang tài khoản (điện thoại) dùng `<details>` ([plan UI Basecoat bước 6](../../.ai/plans/2026-12-10-ui-basecoat.md); Owner chọn `<details>` thay Basecoat `dropdown-menu` ngày 2026-12-11). Extension API không đổi.

- Theme `vani-base`, partial `account-menu`: `[data-vani-account-menu-root]` là `<details>`, nút "Điều hướng tài khoản" là `<summary class="vani-summary">` (trước đây `<button aria-controls="vani-account-menu-dropdown">` do JS hiện). Không JS: thu gọn, bấm vẫn mở / đóng (trước đây không JS thì luôn hiện). Máy tính (≥ `md`) luôn mở bằng `::details-content`; trình duyệt chưa hỗ trợ thì hiện nút và header.js mở sẵn. Thuộc tính `data-enhanced` bỏ.
- `header.js` `mountAccountMenu` chỉ còn: bấm ra ngoài thì đóng, Escape đóng và trả focus về `<summary>`.
- Không dùng Basecoat `dropdown-menu`: là widget `role="menu"` (không hợp danh sách link điều hướng), gắn `aria-hidden` khi đóng (danh sách luôn hiện trên máy tính sẽ bị ẩn khỏi trình đọc màn hình), và link plugin ở slot `vani.storefront.account.menu` phải thêm `role="menuitem"`.

**Plugin cần cập nhật:** không — link qua slot `vani.storefront.account.menu` giữ nguyên. Theme con override `partials.account-menu` nên theo markup mới.

## 0.5.211 — 2026-12-11 · Extension API 1.100.0

Nhóm bộ lọc trang danh sách thu gọn được ([plan UI Basecoat bước 5](../../.ai/plans/2026-12-10-ui-basecoat.md)). Extension API không đổi.

- Theme `vani-base`, partial `listing-filters`: mỗi nhóm `[data-filter]` đổi từ `<section>` sang `<details open>`, tiêu đề `<h2>` nằm trong `<summary class="vani-summary">` kèm mũi tên. Mặc định mở như trước; bấm hoặc Enter / Space trên tiêu đề để thu gọn, không cần JS. Lọc tại chỗ (`listing.js`) giữ các nhóm khách đã thu gọn.
- Lớp mới `vani-summary` (theme và plugin dùng được): `<summary>` dạng hàng, ẩn marker mặc định, `[data-chevron]` bên trong xoay 180° khi `<details>` mở. Nút tóm tắt checkout dùng lớp này.
- Không dùng JS accordion của Basecoat: `<details>` gốc đã đủ phím; accordion chỉ thêm đóng nhóm khác (không muốn) và nhóm bị vô hiệu (không có).

**Plugin cần cập nhật:** không. Nhóm plugin thêm qua slot `vani.storefront.plp.filters` vẫn hiển thị như cũ; muốn thu gọn được thì dùng `<details open>` + `vani-summary`.

## 0.5.210 — 2026-12-11 · Extension API 1.100.0

Tóm tắt đơn ở checkout (điện thoại) dùng `<details>` ([plan UI Basecoat bước 4](../../.ai/plans/2026-12-10-ui-basecoat.md)). Extension API không đổi.

- Theme `vani-base`: khung `[data-checkout-summary-panel]` là `<details>`, nút `[data-checkout-summary-toggle]` (partial `checkout-summary-toggle`) là `<summary>` của nó — bỏ `aria-expanded` / `aria-controls` tự đặt và thuộc tính `data-open`. Không JS: tóm tắt thu gọn, bấm vẫn mở / đóng (trước đây không JS thì luôn hiện). Máy tính luôn mở bằng `::details-content`; trình duyệt chưa hỗ trợ thì hiện nút và checkout.js mở sẵn.
- `checkout.js` bỏ phần tự mở / đóng; còn mở khung khi bấm link `#checkout-summary` ở thanh đáy và khi popup mã giảm giá tự mở.

**Plugin cần cập nhật:** theme con override `pages.checkout` hoặc `partials.checkout-summary-toggle` cần đổi cùng nhau (`<summary>` phải nằm đầu `<details>`). Trong repo: không có.

## 0.5.209 — 2026-12-11 · Extension API 1.100.0

Menu chính máy tính dùng được bằng bàn phím ([plan UI Basecoat bước 3](../../.ai/plans/2026-12-10-ui-basecoat.md), Owner duyệt 2026-12-10). Extension API không đổi.

- Theme `vani-base`, partial `theme::partials.menu`: cấp 1 bọc trong `<div class="navigation-menu">` (lớp móc cho JS Basecoat `navigation-menu`, không có CSS). Mục cấp 1 có con là `<button>` (trước đây là link); link của mục đó nằm đầu panel: "Xem tất cả {tên}" (`theme::catalog.view_all_name`). Panel cấp 2 là `<ul data-popover>`.
- Có JS: rê chuột mở / rời đóng; Enter / Space / mũi tên xuống mở và focus link đầu; mũi tên đi trong panel và giữa các mục cấp 1; Escape đóng, trả focus về nút; `aria-expanded` trên nút. Không JS: panel mở khi rê chuột hoặc focus như trước.
- Thêm package npm `basecoat-css` 1.4.5 (MIT, chỉ JS lõi + `navigation-menu`).

**Plugin cần cập nhật:** theme con override `partials.menu` nên theo markup mới nếu muốn có điều hướng bằng bàn phím. Trong repo: không có.

## 0.5.208 — 2026-12-10 · Extension API 1.100.0

Bỏ cài đặt "Chuyên đề" của theme (Owner duyệt): thanh điều hướng đáy không còn mục Chuyên đề từ 0.5.207 nên cài đặt không còn nơi dùng. Extension API không đổi.

- Theme `vani-base`: bỏ nhóm cài đặt `mobile_nav` (`topics_url`) khỏi theme.json, khoá dịch `theme::catalog.featured`. `GET /store` → `theme.settings` không còn `mobile_nav`; `GET /store/theme-settings/schema` chỉ còn `footer`.
- Layout: `$shell['mobile_topics_url']` bỏ.

**Plugin cần cập nhật:** theme con hoặc client headless đọc `theme.settings.mobile_nav` / `$shell['mobile_topics_url']` bỏ phần đó. Trong repo: không có.

## 0.5.207 — 2026-12-10 · Extension API 1.100.0

Header điện thoại tách khỏi bản máy tính, thêm thanh điều hướng đáy (theme `vani-base`). Không phá vỡ.

- **Mới slot `vani.storefront.bottom_nav.items`** (public): mục bổ sung ở thanh điều hướng cố định đáy màn hình điện thoại (< `md`), trước "Tài khoản". Render không bọc — mỗi mục một `<li class="vani-bottom-nav-tab">` chứa link `.vani-bottom-nav-item` > `.vani-bottom-nav-icon` (icon + `.vani-bottom-nav-badge` tuỳ chọn) và nhãn; class do theme định nghĩa. Không hiện trên trang thanh toán.
- Theme `vani-base`: header có hai bản — máy tính (≥ `md`) giữ bố cục cũ; điện thoại chỉ gồm nút menu · logo · giỏ. Slot `vani.storefront.header.nav` / `header.actions` chỉ hiện ở bản máy tính (trước đây `header.actions` hiện cả trên điện thoại): plugin muốn có mặt trên điện thoại dùng slot mới. Thanh đáy: Tìm kiếm, Giỏ, mục plugin, Tài khoản; thanh điều hướng dưới trong menu di động bỏ (`partials/mobile-category-nav/bottom-nav` → `partials/bottom-nav`).
- `vani.wishlist` 1.6.0: link + số món yêu thích ở thanh đáy điện thoại.

## 0.5.206 — 2026-12-10 · Extension API 1.99.0

Route GET Storefront API của plugin chạy chỉ đọc ([rà soát hiệu năng đợt 5](../../.ai/plans/2026-12-10-core-optimize.md), Owner duyệt 2026-12-10). Đổi hành vi của `storefrontRoutes()`, không đổi chữ ký.

- **GET `/api/storefront/v1/x/{slug}/…` chạy trong phạm vi chỉ đọc** (`ReadOnlyRequest`, như `GET /gio-hang`, `GET /api/storefront/v1/carts/{cart}` — L93): giỏ theo `public_id`, khuyến mãi đang bật, voucher (cả danh sách xem trước — `VoucherPreview`), lượt dùng của khách tra một lần mỗi request. POST/PUT/DELETE đọc mới như cũ. Ví mã của `vani.coupon-code` (3 mã): 47 → 27 truy vấn, khuyến mãi và voucher 6 → 1 lần.
- `Shared\Http\StorefrontRouteMiddleware` thêm nhóm `readOnly` (nội bộ Core, do Storefront cung cấp).

**Plugin cần cập nhật:** không — route GET của plugin trong repo không ghi giỏ/khuyến mãi. Route GET có ghi giỏ hoặc khuyến mãi rồi đọc lại trong cùng request (không nên) phải đổi sang POST.

## 0.5.205 — 2026-12-10 · Extension API 1.98.0

Cảnh báo giá của plugin theo lô ([rà soát hiệu năng đợt 5](../../.ai/plans/2026-12-10-core-optimize.md), Owner duyệt 2026-12-10). Phá vỡ.

- **Mới `vani.pricing.bulk.warnings_batch`** (filter, thay `vani.pricing.bulk.warnings`): `fn (array $warnings, array $rows): array` — `rows` là `list<array{variant_id: int, list_amount: int|null, amount: int, price_list: string}>` cả tập dòng một lượt, trả chỉ số dòng → `list<string>` nhãn (chỉ thêm; dòng không cảnh báo bỏ qua). Core gọi một lần cho trang làm việc bảng giá, tóm tắt bảng giá, xem trước "Áp giá…", xem trước đổi giá niêm yết và tổng quan giá. Trước đây hook gọi theo từng SKU nên plugin đọc dữ liệu theo từng SKU: với `vani.cost-price`, trang Bảng giá 16 + 1 truy vấn mỗi giá đang chạy (tới 500), tóm tắt bảng giá mỗi SKU một truy vấn (tới vài nghìn); nay một truy vấn.
- **Bỏ `vani.pricing.bulk.warnings`** (theo từng SKU). Nhãn không phải chuỗi hoặc rỗng bị bỏ (trước đây tổng quan giá và xem trước đổi giá niêm yết ép thành chuỗi).

**Plugin cần cập nhật:** plugin nghe `vani.pricing.bulk.warnings` chuyển sang `vani.pricing.bulk.warnings_batch`. Trong repo: `vani.cost-price` 1.2.0 (cùng commit).

## 0.5.204 — 2026-12-10 · Extension API 1.97.0

Hai điểm mở rộng còn thiếu khi làm `vani.loyalty` — đặc tả `vanishop-plugins/Loyalty/SPEC.md` §9, Owner duyệt 2026-12-10. Chỉ thêm.

- **K3 — `Checkout\Contracts\Data\TotalsLine` là `#[PluginApi]`.** Hook `vani.service.checkout.totals` đã đưa dòng cho plugin (`TotalsContext::$lines`, `withLines()`) và catalog yêu cầu giảm giá phải phân bổ về dòng (`withDiscount`), nhưng class dòng chưa mở nên plugin không gọi tên được. Không đổi hành vi.
- **K4 — mới `Modules\Shared\Domain\RuleViolation`**: lỗi nghiệp vụ dùng sẵn, `RuleViolation::of(string $code, string $message, int $status = 422, array $details = [])` (mã `<phạm vi>.<lỗi>` chữ thường; status 4xx). Là `BusinessRuleViolation` nên API, form Admin và thao tác `adminAction` hiện đúng thông điệp của plugin (trước đây lỗi riêng của plugin chỉ ra "Thao tác … không thành công", vì plugin không được kế thừa `BusinessRuleViolation`).

**Plugin cần cập nhật:** không. Trong repo: `vani.loyalty` 1.0.0 dùng cả hai.

## 0.5.203 — 2026-12-10 · Extension API 1.96.0

Hai thay đổi Core cho plugin `vani.loyalty` — đặc tả `vanishop-plugins/Loyalty/SPEC.md` §9, Owner duyệt 2026-12-10. Chỉ thêm (trừ một sửa hành vi hiển thị ở K1).

- **K1 — thao tác plugin có ô nhập** (`adminAction(..., fields: [...])`): ô `key, label, required?, placeholder?, max?, options?` hỏi trước khi chạy; Core kiểm (`required`, độ dài, giá trị trong `options`), truyền `handle(int $id, array $values)` (chuỗi đã trim, ô trống = `''`), audit `plugin.action` ghi `values`. Cùng tab của plugin (`adminTab`), plugin có panel đọc + thao tác ngay trên trang chi tiết (khách hàng, đơn) mà không cần slot mới. **Sửa**: `AdminScreen::actions()` nay chỉ trả thao tác nhân viên có quyền (đúng như hợp đồng đã ghi) — trước đây nút hiện cho mọi người và bị chặn 403 khi bấm.
- **K2 — trường checkout theo ngữ cảnh**: `checkoutFields()` nhận closure `fn (CheckoutFieldContext $context): list<FieldDefinition>` — `customerId` (khách đang đăng nhập, null với khách vãng lai) và `Totals`; trả `[]` để ẩn, đặt `help`, giới hạn `int`. Mới: `Checkout\Contracts\Data\CheckoutFieldContext` (`#[PluginApi]`), `Checkout\Contracts\CheckoutFields::for(Totals)` (quote/Blade/Storefront API và `ExtraFieldsValidator` dùng chung; trường bị ẩn không bị kiểm), `FieldDefinition::int(..., ?int $min, ?int $max)` (`minValue`/`maxValue`, rule `min`/`max`). `PluginDirectory::checkoutFields(?object $context = null)`: closure lỗi → bỏ trường của plugin đó, ghi log.
- **Storefront API**: `quote.extra_fields[]` thêm `min` (int); `max` của trường `int` là giá trị lớn nhất. Danh sách có thể khác nhau giữa các lần quote (khách đăng nhập, giỏ) — storefront ngoài dựng lại ô nhập theo mỗi quote. Trang checkout Blade đặt `min`/`max` cho ô số.

**Plugin cần cập nhật:** không — `checkoutFields([...])` tĩnh và `handle(int $id)` vẫn chạy. Storefront ngoài (`vanishop-nextjs`): sinh lại kiểu từ OpenAPI, dùng `min`/`max` cho ô `int`.

## 0.5.202 — 2026-12-10 · Extension API 1.95.0

Gợi ý tag cho ô chọn tag (luật `vani.workflow`). Chỉ thêm.

- **`CustomerSegments::tags(string $search = '', int $limit = 50)`** → `list<array{tag, customers}>`: tag đang gắn cho ít nhất một khách, nhiều khách trước rồi theo tên. `search` được đưa về dạng slug như khi gắn tag (`Khách` → `khach`) rồi lọc chứa; rỗng = mọi tag. `limit` trong 1–200.

**Plugin cần cập nhật:** không. Trong repo: `vani.workflow` 1.1.0 dùng cho ô chọn tag (bước gắn/gỡ tag, điều kiện có/không có tag).

## 0.5.201 — 2026-12-10 · Extension API 1.94.0

Phần còn lại sau `vani.workflow` 1.0. Extension API không đổi.

- **Admin → Thông báo → Mẫu tin nhận `?type=<mã loại tin>`**: mẫu đã có của loại tin (ưu tiên ngôn ngữ mặc định) mở để sửa; chưa có thì form tạo mới điền sẵn kênh và mẫu mặc định khai báo qua `NotificationCatalog::define` (khoá dịch được dịch theo ngôn ngữ mặc định). Mã không có trong danh mục thì bỏ qua. Plugin có loại tin riêng dùng cho liên kết "Sửa nội dung".
- **Hàng đợi `low`** (việc nền ưu tiên thấp, chạy sau `catalog-sync`): thêm vào `config/horizon.php`, `docker/supervisord.conf`, mẫu supervisor ở production §6. Máy chủ cấu hình worker riêng cần thêm `low` vào cuối `--queue=`.

**Plugin cần cập nhật:** không. Trong repo: `vani.workflow` 1.0.1 dùng `?type=` và hàng đợi `low`.

## 0.5.200 — 2026-12-10 · Extension API 1.94.0

Hai thay đổi Core cho plugin `vani.workflow` (tự động hoá theo sự kiện) — spec `vanishop-plugins/Workflow/SPEC.md` §8, Owner duyệt 2026-12-10. Chỉ thêm.

- **C1 — bốn event mở cho plugin** (`#[PluginApi]`, thuộc tính không đổi): `Customer\Events\CustomerRegistered`, `Ordering\Events\OrderConfirmed`, `Payment\Events\PaymentCaptured`, `Returns\Events\ReturnRequested`. Plugin nghe qua `onEvent()` (vd. mã chào mừng khi khách đăng ký, cộng điểm khi đã thanh toán).
- **C2 — mới `Promotion\Contracts\VoucherPromotions`** (`#[PluginApi]`, chỉ đọc): `available(int $now)` — khuyến mãi cần mã đang bật, chưa kết thúc (kể cả chưa bắt đầu), mới nhất trước; `find(int $promotionId, int $now)` — mọi trạng thái, không cần mã/không tồn tại → null. Dữ liệu `Promotion\Contracts\Data\VoucherPromotion` (`id`, `name`, `status`, `startsAt`, `endsAt`, `running`, `usable`, `managedBy`). Phát mã vẫn qua `Vouchers`.

Storefront API không đổi. **Plugin cần cập nhật:** không.

## 0.5.199 — 2026-12-10 · Extension API 1.93.0

Decision trace — phần còn lại của 0.5.198 (Owner duyệt 2026-12-10): khách chưa thấy giải thích, khuyến mãi tự động bị kẹp về 0 không để lại dấu vết, số "đề xuất trước trần" không tính lại khi huỷ một phần.

- **Giải thích cho khách.** Storefront API `POST /checkout/{cart}/quote`: mỗi `adjustments[]` thêm `requested_amount` (Money | null) và `note` (string | null — "Chỉ giảm X (thay vì Y) vì mỗi sản phẩm được giảm tối đa N%…", "Đã thay cho … vì có lợi hơn cho bạn."). `GET /carts/{id}`, `GET /me/cart` và báo giá thêm `skipped_promotions[]{name, reason, message}` (hiện chỉ `discount_cap`; hết ngân sách là thông tin nội bộ, không trả cho khách). Trường tuỳ chọn, schema `cart.v1`, `quote.v1`. Theme `vani-base`: tóm tắt checkout hiện `note` và `skipped_promotions` dưới dòng giảm giá; trang giỏ hiện `skipped_promotions` (`data-pricing-note`).
- **Khuyến mãi tự động bị bỏ qua.** `PromotionResult` thêm `skipped` (list `{promotion_id, name, reason, requested_amount}`) và hằng `SKIPPED_DISCOUNT_CAP` (`discount_cap` — đủ điều kiện nhưng mọi dòng đã chạm trần giảm), `SKIPPED_BUDGET_EXHAUSTED` (`budget_exhausted`). Mã giảm giá bị bỏ qua vẫn ở `rejectedVouchers`. Đơn lưu ở `orders.meta.pricing_trace.skipped_promotions`; `PriceBreakdown::$skippedPromotions` (`toArray(withTrace: true)` → `skipped_promotions`); Admin → chi tiết đơn hiện trong "Vì sao ra giá này".
- **Huỷ một phần.** `AppliedPromotion` thêm `requestedLineDiscounts` (đề xuất theo dòng khi bị kẹp); `OrderLineDraft` thêm `promotionsRequested` → `order_lines.meta.promotions_requested`, cùng mốc `promotions_basis_qty` với `meta.promotions` nên thu nhỏ theo số lượng còn lại. Khuyến mãi bị thu hồi trên dòng khi khách bớt hàng thì bỏ số đề xuất của dòng đó (phần còn lại do kiểm tra lại điều kiện, không còn là "bị kẹp trần"). `PriceBreakdown` → `promotions[].requested_amount` tính theo số lượng hiện tại; đơn đặt ở 0.5.198 giữ số lúc đặt.

**Plugin cần cập nhật:** client headless nên hiện `adjustments[].note` và `skipped_promotions[].message` ở giỏ/checkout. Trong repo: vanishop-nextjs cập nhật cùng đợt.

## 0.5.198 — 2026-12-10 · Extension API 1.92.0

Decision trace — giải thích vì sao ra giá (Owner duyệt 2026-12-10, đánh giá rủi ro sau 0.5.189–0.5.196): giá, khuyến mãi, trần giảm và chốt chặn chồng lên nhau nhưng đơn chỉ ghi kết quả. Ví dụ: mã 30% trên đơn 640.000 ₫ chỉ giảm 150.000 ₫ vì dòng đã sale bị kẹp trần — khách và nhân viên không thấy lý do.

- **Mới `Modules\Pricing\Contracts\Data\PriceDecision`** (`#[PluginApi]`): `strategy`, `reason` (`only_price` | `lowest_price` | `priority_tiebreak` | `order_tiebreak` | `strategy`), `candidates` (mọi mức đã xét theo hạng: `price_list_code`, `type`, `priority`, `amount`, `compare_at`, `outcome` = `selected` | `higher_price` | `lower_priority` | `later_list`), `excluded` (`outside_schedule` | `quota_exhausted`), `adjustment` (`plugin` | `plugin_capped` + giá trước khi đổi); `toArray()`, `fromArray()`, `withAdjustment()`.
- `ResolvedPrice` thêm `?PriceDecision $decision = null` (tham số cuối) và `withDecision()`. Strategy `price_list_priority` điền đủ; strategy plugin không điền thì `PriceResolver` điền `reason = strategy`. Giá đổi qua hook `vani.service.pricing.prices` được ghi `adjustment` (kể cả khi bị kẹp trần); listener dựng lại `ResolvedPrice` cùng giá không làm mất trace.
- `CartLineView` thêm `?PriceDecision $priceDecision`; `TotalsLine` thêm `?PriceDecision $priceDecision`, `?Money $requestedDiscount` (giảm giá trước khi guard 790 cắt) và `withClampedDiscount()`. `withDiscount()` xoá `requestedDiscount`.
- `AppliedPromotion` thêm `?Money $requested` (số action đề xuất khi bị kẹp theo trần giảm/giá sàn) và `displaced` (khuyến mãi bị mã độc quyền thay thế, 0.5.191) + `withDisplaced()`. Adjustment `promotion` của đơn lưu `meta.requested_amount`, `meta.displaced`.
- `OrderLineDraft` thêm `pricingTrace` → `order_lines.meta.pricing_trace` (`price` = `PriceDecision::toArray()`, `guard` = `{requested, allowed}`). Không có migration (cột `meta` JSON sẵn có).
- `PriceBreakdown` thêm `lineTraces`; mỗi phần tử `promotions` thêm `requested_amount`, `displaced`. `toArray()` **giữ nguyên dạng cũ** (payload tích hợp `vanishop.order.v1` không đổi); `toArray(withTrace: true)` thêm `line_traces` và hai khoá khuyến mãi — dùng ở Admin.
- Admin → Đơn hàng → chi tiết: khối gập "Vì sao ra giá này" (lý do, bảng giá đã xét, bảng bị loại, plugin đổi giá, chốt chặn cắt, khuyến mãi bị kẹp/thay thế).
- Lệnh `vani:pricing:explain {sku} [--customer=]`: giải thích giá hiện tại của SKU (chỉ đọc).

Storefront API không đổi. **Plugin cần cập nhật:** không bắt buộc. Strategy/hook giá của plugin nên điền `ResolvedPrice::$decision` để Admin có giải thích chi tiết hơn `strategy`.

## 0.5.197 — 2026-12-09 · Extension API 1.91.0

Đăng ký nói rõ lý do phải xác minh (Owner duyệt): cửa hàng chọn "không xác minh" nhưng email/SĐT trùng hồ sơ khách đã đặt hàng vẫn phải xác minh (bảo vệ lịch sử đơn) — khách chỉ thấy "Bấm vào link trong email…", tưởng cài đặt không có tác dụng.

- `CustomerSessions::register()` trả thêm `reason`: `CustomerSessions::REGISTRATION_REASON_EXISTING_CUSTOMER` (`existing_customer` — email hoặc SĐT đã thuộc hồ sơ khách, ở mọi chế độ) hoặc `REGISTRATION_REASON_SETTING` (`setting`); `registered` → `null`.
- Storefront API `POST /auth/register` 202: `data.reason` (bắt buộc; schema `responses/registration-pending.json`).
- Blade: trang chờ link email và trang nhập mã OTP hiện câu giải thích khi `existing_customer` (`theme::account.verification_sent_existing`, `register_otp_existing`).

**Plugin cần cập nhật:** client headless có thể dùng `data.reason` để giải thích cho khách. Không bắt buộc.

## 0.5.196 — 2026-12-09 · Extension API 1.90.0

Mã giảm giá gọn thành popup (Owner duyệt): ô mã ở giỏ, giỏ mini và checkout chiếm chỗ, ví mã của plugin nằm tách rời.

- Slot mới **`vani.storefront.voucher.picker`** (args: `context` = `cart` | `mini_cart` | `checkout`): trong popup mã giảm giá, sau ô nhập và mã đang dùng. Ở checkout slot nằm trong form đặt hàng (không lồng `<form>`; dùng nút/ô của form như ví mã). Giỏ mini dựng bằng JS nên `<script>` trong slot không chạy.
- Theme `vani-base`: một dòng gọn (`partials.voucher-trigger`: chip mã đang dùng, "Chọn hoặc nhập mã") mở modal (`partials.modal`, `dialog.vani-voucher-dialog`; điện thoại sát đáy). Nội dung: `partials.cart-voucher-dialog` (giỏ, giỏ mini — form `data-cart-voucher-form` như trước) và `partials.checkout-voucher-dialog` (ô `voucher_code`, nút `action=quote`, `voucher_remove`). `dialog[data-vani-modal-autoopen]` tự mở khi tải trang (lỗi mã sau khi gửi form); cart.js mở lại popup khi báo lỗi mã sau khi dựng lại vùng giỏ. Lý do mã bị từ chối ở checkout vẫn hiện ngoài popup (`data-voucher-rejected`). `partials.cart-voucher` nhận thêm `context`.
- `vani.coupon-code` 0.1.14: ví mã chuyển từ `cart.after_summary` / `checkout.order_summary` sang `voucher.picker` (giỏ, checkout; không hiện ở giỏ mini); `requires extension_api ^1.90`.

**Plugin cần cập nhật:** theme con override `partials.cart-voucher` hoặc phần mã giảm giá của `partials.checkout-summary` nên render slot `voucher.picker` (ví mã chỉ còn ở đó). Trong repo: đã cập nhật.

## 0.5.195 — 2026-12-09 · Extension API 1.89.0

Thanh thông báo một nguồn (Owner duyệt): theme và plugin từng có hai thanh độc lập, bật cả hai thì hiện hai thanh chồng nhau.

- `StorefrontEnricher::RESOURCES` thêm **`store`**: vỏ cửa hàng `GET /store` (một phần tử id `store`, nhận dữ liệu đã trình bày của `StoreProfile`). Kết quả nằm ở `extensions.<plugin-id>` của `GET /store`; không plugin nào bổ sung thì không có khoá (schema `store.v1.json`). Dữ liệu phải giống nhau với mọi khách (phản hồi có thể được cache).
- Theme `vani-base`: bỏ nhóm cài đặt `header` (`announcement`, `announcement_url`) khỏi theme.json và khỏi layout; `$shell['announcement']` bỏ. `GET /store` → `theme.settings` không còn `header`; `GET /store/theme-settings/schema` chỉ còn `footer`, `mobile_nav`. Không chuyển dữ liệu cũ: nội dung đã nhập ở dòng của theme cần nhập lại trong cài đặt `vani.store-contents`.
- Schema `category.v1.json`, `brand.v1.json`, `responses/collection.json` khai báo `extensions` (đã trả từ 0.5.181 nhưng thiếu trong schema), để client sinh kiểu đọc được `extensions["vani.store-contents"].banner`.
- `vani.store-contents` 1.2.0: `AnnouncementEnricher` (resource `store`) → `extensions["vani.store-contents"].announcement` = `{lines: list<HTML nội dòng>, pause_ms, fade_ms, bg, fg, until}` khi thanh đang hiện; `requires extension_api ^1.89`.

**Plugin cần cập nhật:** theme con hoặc client headless đọc `theme.settings.header.announcement` chuyển sang `extensions["vani.store-contents"].announcement` của `GET /store`. Trong repo: vanishop-nextjs đã cập nhật.

## 0.5.194 — 2026-12-09 · Extension API 1.88.0

Quy tắc kết hợp mã khuyến mãi (Owner duyệt): luật ở engine khuyến mãi, một nguồn cho Storefront API, Blade, ví mã và đặt hàng.

- Hai loại mã: giảm giá sản phẩm và giảm phí giao (action là `ShippingPromotionAction`) — hằng `VoucherRejection::TYPE_PRODUCT`, `TYPE_SHIPPING`. Mỗi loại tối đa một mã, mỗi đơn tối đa hai mã. Mã cùng loại thứ hai bị từ chối với lý do mới **`duplicate_type`** (`VoucherRejection::DUPLICATE_TYPE`); mã đứng trước giữ chỗ, mã hỏng (không tồn tại, hết hạn, hết lượt…) không giữ chỗ. Không tự thay mã.
- `exclusive` chỉ chặn trong cùng loại: ưu đãi tiền hàng độc quyền (tự động hoặc mã) không còn chặn ưu đãi phí giao (trước đây bước phí giao bị bỏ qua).
- Đặt hàng: mã của giỏ không còn dùng được (sau khi giỏ, địa chỉ, phương thức giao đổi) → **`422 checkout.voucher_rejected`** (`CheckoutRejected::voucherRejected()`, `details.vouchers[{code, reason, hint}]`), không tạo đơn, không tự bỏ mã. `meta.dropped_vouchers` của phản hồi đặt hàng giữ cho tương thích, luôn rỗng. Luồng `checkout.place_order` thêm bước `check_vouchers`.
- `VoucherPreviewResult` thêm `replaces` (mã đang gắn cùng loại mà mã này sẽ thay) — ví mã hiện "Đổi sang mã này".
- Storefront Blade: ô mã ở giỏ/giỏ mini/checkout hiện từng mã đang gắn (nút "Bỏ mã" riêng), thêm mã khi còn chỗ; `POST /gio-hang/ma-giam-gia` nhận `remove`, `replace`; checkout nhận `voucher_remove`, `voucher_replace`. Checkout giữ mã báo giá không nhận và hiện lý do (trước đây bỏ lặng lẽ). JSON giỏ: `voucher.codes[{code, discount}]`, `voucher.can_add`. `vani.cart.applyVoucher(code, replace?)`, `removeVoucher(code?)`.
- `vani.promotion-rules` 0.5.6: `free_shipping` có `max_discount` (giảm tối đa).
- `vani.coupon-code` 0.1.13: kiểu ưu đãi "Giảm phí giao" (`discount_type = shipping` → `free_shipping`, `max_discount`); ví có `replaces`; `requires` `vani.promotion-rules` ^0.5.6.

**Plugin cần cập nhật:** headless/plugin so khớp `reason` nên xử lý `duplicate_type`; client đặt hàng xử lý `checkout.voucher_rejected` (bỏ mã qua `PUT /vouchers` rồi đặt lại) thay cho `meta.dropped_vouchers`. Trong repo: đã cập nhật.

## 0.5.193 — 2026-12-09 · Extension API 1.87.0

Miễn phí giao theo ngưỡng chỉ còn một đường — khuyến mãi (đánh giá kiến trúc giá, điểm 3 — Owner duyệt):

- `PromotionHint` (mới, `#[PluginApi]`): gợi ý khuyến mãi **tự động** suýt đạt — `promotionId`, `name`, `target` (`TARGET_MERCHANDISE`/`TARGET_SHIPPING`), `shortfall`, `message`. `PromotionResult` thêm `$hints` (tham số cuối, mặc định `[]`) và `nearestHint($target)`. Engine điền từ rule có `ExplainsIneligibility` trả `shortfall` dương; khuyến mãi cần mã hoặc đã áp không có gợi ý.
- Storefront API (cộng thêm): `GET /carts/{id}`, `GET /me/cart` và báo giá có `promotion_hints[]` và `shipping_discount`. Trang giỏ Blade truyền hai khoá này trong mảng giỏ của slot `vani.storefront.cart.after`.
- `vani.shipping-flat-rate` 1.3.0: **bỏ** ngưỡng `free_over` (và `VANI_SHIPPING_FREE_OVER`), thanh tiến độ, `extensions["vani.shipping-flat-rate"].free_shipping` của giỏ, dòng ngưỡng ở trang sản phẩm và `GET /store` → `plugins.vani.shipping-flat-rate`. Không chuyển dữ liệu: cửa hàng dùng ngưỡng tạo khuyến mãi tự động `free_shipping` + `min_order_subtotal`; seeder demo tạo sẵn "Miễn phí giao đơn từ 500.000 ₫".
- `vani.promotion-rules` 0.5.5: thanh tiến độ freeship (giỏ, thanh toán; cấu hình `progress_*` như cũ, nay ở namespace `vani.promotion-rules`), đọc `promotion_hints` + `shipping_discount`. `requires.extension_api` ^1.87.

**Plugin cần cập nhật:** headless đọc `extensions["vani.shipping-flat-rate"].free_shipping` hoặc `plugins.vani.shipping-flat-rate` ở `/store` chuyển sang `promotion_hints`/`shipping_discount` (vanishop-nextjs: `freeShippingThreshold()` ở trang sản phẩm). Trong repo: test dựa vào ngưỡng mặc định 500.000 ₫ dùng `CheckoutTestHelpers::freeShipping()` (phí giao 0) hoặc cộng phí giao.

## 0.5.192 — 2026-12-09 · Extension API 1.86.0

Ngưỡng "đơn tối thiểu" thống nhất cơ sở tính (đánh giá kiến trúc giá, điểm 2 — Owner duyệt):

- `PromotionContext` thêm `priorDiscounts` (`array<int, Money>` theo khoá dòng), `priorDiscount()`, `withPriorDiscounts()`: phần đã giảm trên dòng **trước** khuyến mãi đang xét. Engine điền cho từng khuyến mãi (đánh giá, mã không dùng chung tính riêng, `recheck` khi huỷ một phần); lý do từ chối (`ExplainsIneligibility`) dùng cùng ngữ cảnh.
- Ở bước phí giao, Checkout gửi `PromotionLine::$subtotal` = thành tiền **trước** giảm (trước đây đã trừ giảm tiền hàng) và phần đã giảm qua `priorDiscounts` — một nghĩa cho cả hai bước.
- `vani.promotion-rules` 0.5.4: `min_order_subtotal` thêm `basis` (`after_discount` mặc định | `before_discount`). Khuyến mãi đã lưu không có `basis` chuyển sang tính **sau giảm**.
- `vani.coupon-code` 0.1.12: form có "Cách tính đơn tối thiểu" (cột `plg_coupons.min_subtotal_basis`), `requires` `vani.promotion-rules` ^0.5.4.

**Plugin cần cập nhật:** rule plugin đọc `PromotionLine::$subtotal` ở ưu đãi phí giao và muốn số sau giảm phải trừ `$context->priorDiscount($key)`. Trong repo: chỉ `min_order_subtotal`, đã cập nhật.

## 0.5.191 — 2026-12-09 · Extension API 1.85.0

- Engine khuyến mãi: mã **không dùng chung** (`exclusive`, cần mã) bị chặn vì đã có khuyến mãi khác áp được tính riêng; giảm tiền hàng nhiều hơn tổng đang áp thì **thay thế** (có lợi cho khách) — trước đây luôn bị từ chối vì mã của `vani.coupon-code` có priority 0, xét sau khuyến mãi tự động và combo `vani.bundles`.
- `VoucherRejection::$reason` thêm giá trị **`not_combinable`**: mã đủ điều kiện nhưng không dùng chung được với khuyến mãi đang áp. Storefront API (`rejected_vouchers[].reason`, `message`) chỉ thêm giá trị chuỗi; câu `storefront::messages.voucher_rejections.not_combinable`.

**Plugin cần cập nhật:** plugin/headless so khớp `reason` nên xử lý `not_combinable` (không có thì hiện `message`). Trong repo: không cần sửa.

## 0.5.190 — 2026-12-09 · Extension API 1.85.0

Mọi đường giảm giá ngoài engine khuyến mãi giờ cũng chịu trần giảm của cửa hàng (`DiscountCap`, VN 50%):

- **Guard** (`TotalsCalculator` mã `guard`) chuyển từ priority 900 xuống **790** — chạy **trước thuế** (800), nên thuế tính trên số đã kẹp. Ngoài kẹp giảm giá dòng ≤ thành tiền, guard kẹp thêm tổng giảm của dòng (giảm bằng giá so với giá gốc + giảm giá dòng) ≤ trần giảm — cùng công thức trần của engine khuyến mãi — và đưa phí giao âm về 0.
- Hook `vani.service.checkout.totals` vẫn chạy ngay trước guard, nên giờ chạy **trước thuế** (trước đây sau thuế: sửa giảm giá ở hook làm thuế lệch).
- Hook `vani.service.pricing.prices`: Core kẹp kết quả — giá không thấp hơn giá gốc của strategy × (1 − trần), giá gạch không cao hơn giá gốc đó.

**Plugin cần cập nhật:** calculator plugin priority > 790 giờ chạy sau guard (`vani:plugin:doctor` vẫn cảnh báo ngoài 300–399); plugin giảm giá qua hook/calculator quá trần sẽ bị cắt — ưu đãi có điều kiện, lượt, ngân sách nên làm `PromotionRule`/`PromotionAction`. Trong repo: không plugin nào dùng.

## 0.5.189 — 2026-12-09 · Extension API 1.84.0

- **Đổi luật chọn giá** (`Pricing\Domain\PriceSelection`, chiến lược mặc định `price_list_priority`; Owner duyệt trước go-live): **giá thấp nhất** trong các bảng giá khách được hưởng thắng; `priority` chỉ quyết định khi cùng giá; vẫn trùng → id nhỏ hơn. Trước đây bảng `priority` cao thắng kể cả khi đắt hơn — khách thành viên (bảng `member` 20) có thể trả cao hơn khách vãng lai khi đang có sale chung (`sale` 10) rẻ hơn.
- Hệ quả: bảng giá sale/thành viên không còn dùng để **nâng** giá trên giá niêm yết (muốn tăng giá thì sửa giá niêm yết). Giá gốc (giá gạch) giữ quy tắc cũ theo mức thắng.
- Chữ trợ giúp Admin → Bảng giá và `vani.pricing-campaign` 0.1.18 (gợi ý ưu tiên, cảnh báo trùng chiến dịch) nói theo luật mới. Khoá dịch `pricing::admin.price_lists_form.higher_list_wins_when_sku` đổi thành `priority_breaks_ties`.

**Plugin cần cập nhật:** `PricingStrategy` của plugin không đổi; plugin nào giả định "priority cao thắng" khi đọc `ResolvedPrice` cần xem lại (trong repo: không có).

## 0.5.188 — 2026-12-09 · Extension API 1.84.0

- **Slot mới `vani.storefront.categories.header`** (Storefront `hooks.php`): đầu trang tất cả danh mục, args `categories` (`CatalogScreens::categoriesIndex`). Như `plp.header`: plugin trả nội dung thì thay phần đầu mặc định của theme.
- Theme `vani-base`: banner viết cứng ở trang tất cả danh mục và banner mặc định ở trang danh mục / thương hiệu / bộ sưu tập chuyển ra plugin. Phần đầu mặc định còn một partial chung `theme::partials.page-header` (h1 + giới thiệu/mô tả, `data-page-header`); bỏ `theme::partials.listing-header-default` và khoá dịch `theme::catalog.explore_categories`, `theme::catalog.browse_products`.
- `vani.store-contents` 1.1.0 (`requires.extension_api` ^1.84): banner ở cả hai slot dùng một view `catalog-banner` (dữ liệu dựng ở `CatalogBannerView`; marker bằng `$markers` thay cho `HtmlString` trong view); bỏ view `listing-banner`. Banner trang tất cả danh mục có `data-listing-banner data-categories-banner`.

**Plugin/theme cần cập nhật:** theme con hoặc test dựa vào `data-category-banner` / `data-brand-banner` / `data-collection-banner` khi **không** bật `vani.store-contents` → dùng `data-page-header`. Headless (vanishop-nextjs) không đổi: phần đầu trang dựng từ dữ liệu sẵn có.

## 0.5.187 — 2026-12-09 · Extension API 1.83.0

- `OrderLineData` (Ordering\Contracts\Data) thêm `#[PluginApi]` — kiểu trả về của `OrderReader::lines()`/`linesOf()` (đã là API cho plugin) nhưng trước đây thiếu đánh dấu.
- Plugin mới `vani.einvoice` 1.0.0 — khung hoá đơn điện tử (đặc tả `vanishop-plugins/EInvoice/SPEC.md`): ô xuất hoá đơn công ty ở checkout, lập hoá đơn khi giao thành công, hàng đợi phát hành có thử lại, hoá đơn điều chỉnh khi trả hàng, nhà cung cấp `manual`. Extension point của plugin: `Plugin\EInvoice\Contracts\EInvoiceProvider` (tag `vani.einvoice.providers`), contract test `Plugin\EInvoice\Testing\EInvoiceProviderContract`. Storefront API: `GET /orders/{id}` → `extensions["vani.einvoice"]`.

## 0.5.186 — 2026-12-09 · Extension API 1.82.0

Chuẩn bị cho khung hoá đơn điện tử `vani.einvoice` (đặc tả `vanishop-plugins/EInvoice/SPEC.md` §7, N5 — Owner duyệt C1–C5). Chỉ thêm:

- `#[PluginApi]` cho event `OrderCompleted`, `OrderCancelled`, `OrderLinesCancelled` (Ordering) và `ReturnResolved` (Returns).
- Event mới `OrderDelivered` (Ordering, `#[PluginApi]`): phát khi `fulfillment_status` của đơn chuyển sang `delivered`.
- `OrderLineData` thêm `subtotalAmount`, `discountAmount`, `taxRateBp`, `taxAmount` (snapshot theo số lượng hiện tại).
- `PriceBreakdown::$feeLines` (và `pricing.fee_lines` của `vanishop.order.v1`) thêm `tax_rate_bp`.
- `ReturnResolved` thêm `lines` (`order_line_id`, `quantity`, `refund_amount`).

## 0.5.185 — 2026-12-09 · Extension API 1.81.0

- Thêm `FeeProvider` (Checkout\Contracts, experimental, tag `vani.checkout.fees`) và DTO `Fee` ([core-plugin-extraction N7](../20-roadmap/core-plugin-extraction.md)): phí dịch vụ cộng vào tổng đơn — theo dòng (khắc tên, đọc tuỳ chọn `CartLineOption`) hoặc cả đơn (gói quà). Bước `fees` của Core (priority 600) kiểm tra và bỏ phí sai/provider lỗi; khuyến mãi không giảm vào phí; thuế đã gồm theo dòng gắn hoặc thuế suất `TaxCalculator` cho phí cả đơn. Contract test `FeeProviderContract`.
- `TotalsContext` thêm `fees`, `withFees()`, `feesTotal()`; `Totals` thêm `fees`, `feeTotal()` — `grandTotal` = Σ dòng + phí giao + Σ phí. `OrderDraft` thêm `fees` (`OrderFeeDraft`), `OrderDetail` thêm `fees`, `OrderLineData` thêm `refundableFeeAmount`, `PriceBreakdown` thêm `fees`, `feeLines`.
- Ordering: bảng `order_fees`, cột `orders.fee_amount`. Huỷ một phần giảm phí gắn dòng theo tỷ lệ; trả hàng hoàn phí `refundable`.
- Storefront API (chỉ thêm trường): `POST /checkout/{cart}/quote` thêm `fees`, `fees_total`, `lines[].cart_line_id`; `GET /orders/{id}` thêm `fees`, `fees_total`. Hợp đồng `vanishop.order.v1` (Integration API, webhook): `pricing.fees`, `pricing.fee_lines`.
- Admin (chi tiết đơn, tạo đơn) và theme `vani-base` (tóm tắt thanh toán, trang đơn) hiện từng dòng phí.

## 0.5.184 — 2026-12-09 · Extension API 1.80.0

- Khối `hero` và `rich_text` ra khỏi Core ([core-plugin-extraction T3](../20-roadmap/core-plugin-extraction.md)): chuyển sang `vani.storefront-extras` 1.10.0, giữ nguyên mã loại nên bố cục trang chủ đã lưu không đổi. Core chỉ còn `product_grid`, `brand_grid`. Schema dữ liệu khối chuyển từ `docs/api/schemas/storefront/blocks/{hero,rich_text}.v1.json` sang `components.schemas["block.hero"|"block.rich_text"]` trong `openapi.json` của plugin; `responses/home.json` đưa hai loại này vào nhánh khối plugin.
- `vani.storefront-extras` thành **plugin hệ thống** (`bundled`): `vani:install` cài và bật sẵn.
- Thêm `StorefrontBlockConfig` (Storefront\Contracts, experimental): khối cài thêm `validateConfig()` (lỗi theo khoá cấu hình, sau validate theo `fields()`) và `normalizeConfig()` (chuẩn hoá trước khi lưu và khi mở trình biên tập). `PageBlocks` bỏ xử lý riêng cho `rich_text`.
- `CatalogScreens` (trang danh sách danh mục) bỏ `bannerImage`/`bannerImageSrcset` lấy từ khối hero — theme Blade đã không dùng; client headless dựng banner từ khối `hero` của `GET /pages/home`.

**Plugin cần cập nhật:** client headless (vanishop-nextjs) chạy lại đồng bộ API để lấy kiểu `block.hero`/`block.rich_text` từ OpenAPI của plugin.

## 0.5.183 — 2026-12-09 · Extension API 1.79.0

- Thống kê lượt xem sản phẩm ra khỏi Core ([core-plugin-extraction T2](../20-roadmap/core-plugin-extraction.md)): gỡ `ProductViewStatistics`, `ProductViewCounter`, lệnh `vani:catalog:flush-views` và lịch chạy, cột "Lượt xem 30 ngày" trong `Admin/ProductController`; migration xoá bảng `product_view_stats` (chưa go-live — không chép dữ liệu).
- Core giữ beacon `POST /api/storefront/v1/products/views` (không đổi hợp đồng), lọc trùng và kiểm tra mẫu đang bán qua contract giữa module `ProductViewRecorder`; event `ProductViewed` thêm `#[PluginApi]` để plugin nghe.
- Plugin mới `vani.product-views` 1.0.0: đếm trong cache, `vani:product-views:flush` (mỗi phút, `--compact` 04:40), bảng `plg_product_views_stats`, cột Admin qua `adminColumn('product', 'views', …)`.

## 0.5.182 — 2026-12-09 · Extension API 1.78.0

- Thêm `LowStockThresholds` (Inventory\Contracts, experimental) và hook filter `vani.inventory.low_stock_threshold` (`threshold, productId, categories` → int): một ngưỡng "sắp hết hàng" cho Admin, trạng thái `low_stock` của Storefront API và plugin ([core-plugin-extraction T1](../20-roadmap/core-plugin-extraction.md)). Storefront không còn đọc thẳng setting của Inventory. Hành vi Storefront API không đổi khi không có plugin.
- `vani.scarcity-signals` 2.0.0: bỏ cài đặt `low_stock_threshold` riêng (mặc định 5) — dùng ngưỡng chung của Core (Cài đặt → Kho & giao hàng); ngưỡng riêng theo danh mục góp qua hook mới nên `low_stock` của Storefront API khớp với "Chỉ còn N".

**Plugin cần cập nhật:** cửa hàng đã đặt `low_stock_threshold` của `vani.scarcity-signals` khác ngưỡng chung thì đặt lại ở Cài đặt → Kho & giao hàng (giá trị cũ không được tự chép).

## 0.5.181 — 2026-12-08 · Extension API 1.77.0

- `StorefrontEnricher::RESOURCES` thêm `brand`, `category`, `collection` — plugin làm giàu dữ liệu trang thương hiệu/danh mục/bộ sưu tập cho Storefront API (native và headless cùng nguồn). Storefront API `GET /brands/{slug}`, `GET /categories/{slug}`, `GET /collections/{slug}` giờ trả `extensions.<plugin-id>` như trang sản phẩm.
- Plugin mới `vani.store-contents` (chuyển tính năng \"Nội dung thêm\" từ `vani.cms` 1.5): thanh thông báo, hộp ưu đãi, điểm nổi bật sản phẩm và banner đầu trang danh mục — mở rộng banner cho thương hiệu và bộ sưu tập.

## 0.5.180 — 2026-12-08 · Extension API 1.76.0 (không đổi)

- Thêm `CheckoutFieldPolicy` (Checkout\Contracts): kiểu trường và giới hạn `extra` ở checkout do Checkout sở hữu — trước đây nằm ở `Extension\Application\Checkout\CheckoutFieldRegistry`. Plugin khai báo trường qua `checkoutFields()` không đổi.

## 0.5.179 — 2026-12-08 · Extension API 1.76.0

- `MediaUrls::resized()` lấy theo lô các ảnh đã thu nhỏ từ ID thư viện hoặc URL cache theo danh sách preset có tên.
- StorefrontExtras 1.9.7 tự khai báo preset cho từng loại ảnh trong khối trang chủ và dùng chung preset trên Blade và Storefront API.

## 0.5.178 — 2026-12-07 · Extension API 1.75.0

- Storefront API thêm `GET /robots` và `GET /sitemap`, trả văn bản/XML dùng chung với Blade. Sitemap có tham số `page` và `default_locale_only` cho client chỉ hỗ trợ một ngôn ngữ.
- Khi cấu hình webhook headless, cache Laravel phát tag qua job có chữ ký HMAC sau khi ghi dữ liệu. Next.js làm mới nhóm dữ liệu liên quan; TTL tiếp tục dự phòng khi webhook lỗi hoặc chưa cấu hình.

## 0.5.177 — 2026-12-07 · Extension API 1.75.0

- Thẻ sản phẩm trả thêm `hover_image` tùy chọn. Ảnh thứ hai chọn từ ảnh chung trước, rồi tới ảnh SKU đang bán. Theme dùng ảnh này khi rê chuột, giữ cùng tỉ lệ khung.

## 0.5.176 — 2026-12-07 · Extension API 1.75.0

- Cài đặt storefront ngoài yêu cầu toàn quyền cài đặt để đổi origin hoặc chế độ. Production chỉ sinh link storefront ngoài tới origin HTTPS đã duyệt.
- Admin thêm và thu hồi từng khóa storefront, lưu digest SHA-256 và hiển thị lần dùng gần nhất. Khóa chỉ tăng hạn mức cho luồng đọc công khai. Beacon dùng danh sách proxy BFF chuyên dụng để xác minh nguồn định danh trình duyệt.

## 0.5.175 — 2026-12-06 · Extension API 1.75.0

- Admin dùng `RichTextField` cho nội dung Catalog, CMS, Lookbook và Builder. Core cung cấp `RichText` và registry `RichTextEditor`. Plugin mặc định `vani.tiptap-editor` cung cấp editor Vue và tích hợp Thư viện ảnh.
- Các form mô tả danh mục, thương hiệu, bộ sưu tập và các nội dung CMS, Size Chart, Bundles, Coupon Code, Pricing Campaign, Storefront Extras dùng chung editor. API thêm `description_html` tùy chọn cho nội dung có định dạng, song song với `description` dạng văn bản.
- `FieldDefinition::richText()` và `SettingDefinition` loại `rich_text` cho phép plugin chọn editor chung khi khai báo form.
- Plugin có thể đóng góp editor qua `vani.admin.rich_text.editors` và chọn editor đang bật qua bộ lọc `vani.admin.rich_text.editor`. HTML được sanitize tại server. Dữ liệu Markdown và JSON Builder cũ vẫn đọc được. Storefront API giữ `description` và `care_instructions` là văn bản, đồng thời trả `description_html` và `care_instructions_html` tùy chọn khi có định dạng.

## 0.5.174 — 2026-12-06 · Extension API 1.74.0

- `GET /products/{slug}` thêm trường tùy chọn `media.common_image_ids` theo thứ tự ảnh chung, tham chiếu `media.gallery`. SKU chưa có ảnh riêng dùng các ID ảnh chung trong `variants[].media`. API danh sách ưu tiên ảnh chung đầu tiên làm ảnh đại diện.
- Admin chọn và sắp xếp ảnh chung ở trang sản phẩm. PDP Blade hiện ảnh chung khi mở trang và chuyển sang ảnh riêng khi chọn SKU. Link có `?sku=` vẫn mở đúng biến thể.

## 0.5.173 — 2026-12-05 · Extension API 1.74.0 (không đổi)

Trang thanh toán theo bố cục checkout một trang kiểu Shopify (Blade và storefront ngoài); dòng báo giá có ảnh + phân loại (G42 do `vanishop-nextjs` ghi, Owner duyệt 2026-12-05).

- Storefront API: `POST /checkout/{cart}/quote` — `lines[]` thêm `variant_label` (giá trị tuỳ chọn nối " / ") và `image_url` (ảnh SKU), như dòng giỏ. `CheckoutPresenter` dùng chung cho Blade và API.
- Theme `vani-base`: layout nhận `@section('chrome', 'checkout')` — đầu trang tối giản (tên cửa hàng + giỏ), chân trang một dòng; trang thanh toán không hiện slot `vani.storefront.header.*`, `footer.columns`. `pages/checkout` hai cột: form trái (Liên hệ, Địa chỉ, Phương thức vận chuyển, Thanh toán xếp liền khối, nút Đặt hàng + Quay lại giỏ), tóm tắt phải trên nền nhạt (ảnh + huy hiệu số lượng, mã giảm giá, tổng kèm mã tiền tệ). Điện thoại: nút `[data-checkout-summary-toggle]` mở/đóng tóm tắt, thanh đáy giữ nguyên. Nút đặt hàng không còn trong `checkout-summary`. Khoá dịch mới `theme::checkout.{contact, shipping_method, payment, payment_secure, show_summary, hide_summary, return_to_cart, quantity_badge}`.
- **Plugin cần cập nhật**: không. Theme con override `checkout-summary`/`checkout-quote` nên thêm `checkout-summary-toggle` vào `checkout-quote` (checkout.js thay vùng này khi tính lại).

## 0.5.172 — 2026-12-05 · Extension API 1.74.0 (không đổi)

Dữ liệu khối trang chủ có schema theo loại khối (G15 do `vanishop-nextjs` phát hiện), Owner duyệt 2026-12-05. Response không đổi.

- Storefront API: `GET /pages/home` — `responses/home.json` dùng `oneOf` theo `type`: khối Core (`hero`, `product_grid`, `brand_grid`, `rich_text`) theo `docs/api/schemas/storefront/blocks/<type>.v1.json` (cũng ở `components.schemas["block.<type>"]` của OpenAPI); khối khác (plugin) đi nhánh mặc định. Khối plugin khai schema ở `components.schemas["block.<type>"]` trong `openapi.json` của plugin.
- `Storefront\Testing\StorefrontBlockContract::define()` thêm kiểm tra: dữ liệu khối (chuyển như API — `Application\Blocks\BlockJson`, dùng chung với `StoreController::home`) khớp schema của loại khối ở chế độ đóng. **Plugin cần cập nhật**: plugin có khối phải công bố schema (đã cập nhật trong repo, xem dưới).
- Luật G14 của `StorefrontApiContractTest` (mọi mảng có `items`, mọi object có `properties`/`additionalProperties`) quét thêm `schemas/storefront/responses/` và `blocks/`: mô tả `export.json` (`profile`, `addresses`, `orders`) theo dữ liệu thật, mục menu tách `menu-item.v1.json` (đệ quy cho `children`), bỏ `responses/data.json` không còn dùng.
- Test: `JsonSchemaSubset` hỗ trợ `oneOf` (đúng một nhánh) và `not`.

### Plugin đã cập nhật (commit sau, theo 0.5.172) — G15

Công bố schema khối trang chủ; schema mục của danh sách tách file riêng để khối dùng lại (response không đổi).

- `vani.cms` 1.9.14: `block.cms_latest_posts` (`schemas/post-summary.json` tách từ `posts.json`).
- `vani.lookbook` 1.3.8: `block.lookbook_latest` (`schemas/lookbook-summary.json`).
- `vani.pricing-campaign` 0.1.16: `block.pricing_campaign` (`schemas/campaign.json`).
- `vani.bundles` 1.5.5: `block.bundle` (`schemas/bundle.json`).
- `vani.storefront-extras` 1.9.5: `openapi.json` mới (không có route, `paths: {}`) công bố 9 khối `extras_*`.

## 0.5.171 — 2026-12-05 · Extension API 1.74.0 (không đổi)

Cài đặt theme có schema cho storefront ngoài (G10), Owner duyệt 2026-12-05.

- Storefront API: mới `GET /store/theme-settings/schema` → `{theme, schema}`: JSON Schema (draft 2020-12) của `theme.settings` (`GET /store`) sinh từ khai báo `settings` trong theme.json của theme đang bật (`ThemeSettings::jsonSchema()`, cùng section với form Admin và `values()`): nhóm → trường, `title`/`description`, `type` (chuỗi/số/bool/null), `maxLength`, `format` `uri`/`email`, `enum` cho select. Chỉ từ khoá chuẩn. `store.v1.json` trỏ tới endpoint này.
- Test: `JsonSchemaSubset` hỗ trợ `maxLength` và `validateAgainst()` (schema dạng mảng).
- **Plugin cần cập nhật**: không.

## 0.5.170 — 2026-12-05 · Extension API 1.74.0 (không đổi)

Sửa ba gap nhỏ do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- Lỗi API (G11): `ApiErrorRenderer` thay câu tiếng Anh router tự sinh (route không tồn tại → 404, sai phương thức → 405) bằng câu chung `shared::errors` theo locale, kể cả khi `APP_DEBUG=true`. Thông điệp ứng dụng tự đặt (`abort(404, '…')`) vẫn giữ.
- Beacon lượt xem (G18): `POST /products/views` tin `viewer_id` cả khi request đến từ proxy trong `VANI_TRUSTED_PROXIES` hoặc có `X-Vani-Storefront-Key` tin cậy (BFF của storefront headless), không chỉ khi có phiên cùng nguồn. Mới `RateLimits::trustedStorefrontKey()` (dùng chung với hạn mức storefront).
- Tài liệu (G6): `api.md` bỏ các mục không có route (`/search?filter[...]`, `/me/returns` — dùng `/orders/{id}/returns` với Bearer chủ đơn, `/me/loyalty`), `store-availability` ghi *Designed*, wishlist ghi đúng đường `/x/vani-wishlist/*`, collection không có `blocks`.
- **Plugin cần cập nhật**: không.

### Plugin đã cập nhật (commit sau, theo 0.5.170) — G20

Dữ liệu của slot PDP/PLP mà storefront ngoài chưa có, Owner duyệt 2026-12-05. Không đổi Core.

- `vani.bundles` 1.5.4: `GET /x/vani-bundles/bundles?product=<id>` → combo đang chạy chứa sản phẩm (`BundlePresenter::forProduct`, như slot `pdp.after_details`).
- `vani.cms` 1.9.13: `GET /x/vani-cms/category-banners/{category}` → banner đầu trang danh mục (`ExtraContent::banner`, như slot `plp.before_listing`).
- `vani.shipping-flat-rate` 1.2.6: `storefrontSettings(['free_over', 'progress_enabled', 'progress_on_pdp'])`.
- `vani.tracking-pixels` 1.2.0 (G41, Owner duyệt 2026-12-05 — thay bản 1.1.3 chỉ công bố cài đặt): một nguồn cho Blade và storefront ngoài. Dữ liệu sự kiện dạng GA4 qua `StorefrontEnricher` (`extensions.vani.tracking-pixels`: sản phẩm `view_item`, thẻ sản phẩm `item`, giỏ `begin_checkout`, đơn `purchase`); slot Blade đọc cùng dữ liệu. Script inline tách thành asset `tracking.js` (khai `assets: public`), nhận thêm `window.vaniTrackingQueue`. Mới `GET /x/vani-tracking-pixels/config` (`ClientConfig`: cấu hình, URL script, chữ thanh đồng ý). `begin_checkout` của giỏ: `value` = tạm tính phần đã chọn (trang thanh toán Blade vẫn dùng tổng quote).

## 0.5.169 — 2026-12-05 · Extension API 1.74.0 (không đổi)

Storefront ngoài thêm được cả combo một lần (G39) và in được nội dung chiến dịch ưu đãi như Blade (G40). Do `vanishop-nextjs` phát hiện ở N5, Owner duyệt 2026-12-05.

- Storefront API (G39): `POST /carts/{cart}/lines` nhận `items[{variant_id, quantity}]` (1–10 món) → `Carts::addLines`: tất cả hoặc không món nào (một món hết hàng/ngừng bán → lỗi, giỏ giữ nguyên) — cùng `CartLineRequest` và service với `POST /gio-hang` của Blade. `variant_id` thành bắt buộc khi không gửi `items` (OpenAPI bỏ `required: [variant_id]`). Trước đây API cấm `items`.
- Plugin `vani.pricing-campaign` 0.1.15 (G40): chiến dịch có `content_html` (markdown → HTML an toàn, null khi trống); view Blade in trường này thay vì tự chuyển — một nguồn (AF3).
- **Plugin cần cập nhật**: không.

## 0.5.168 — 2026-12-05 · Extension API 1.74.0 (không đổi)

API-first, một nguồn sự thật (đợt 3 đánh giá `modules/Storefront`): khoá lại bằng test. Không đổi hợp đồng.

- Arch test AF3 (`tests/Architecture/StorefrontApiFirstTest.php`): mỗi khoá dữ liệu mà trang Blade GET của Core nhận (`view('theme::pages.…', [...])`, kể cả mảng trải và form dùng chung trong `$this->…()`) phải khai nguồn ở `STOREFRONT_VIEW_DATA` — class mà controller Storefront API cũng dùng (presenter/service), màn hình ghép ghi ở api.md (`CatalogScreens`), hoặc `view-only: <lý do>`. Khoá mới không khai, khoá khai mà view không còn nhận, nguồn không được API dùng → đỏ. Trang Blade của plugin chưa xét (AF2 vẫn bắt có API).
- Tài liệu: R37 ([architecture-rules](../01-principles/architecture-rules.md)), `.ai/architecture/boundaries.md`, `.ai/rules/http-api.md`.
- **Plugin cần cập nhật**: không.

## 0.5.167 — 2026-12-05 · Extension API 1.74.0 (không đổi)

API-first, một nguồn sự thật (đợt 2 đánh giá `modules/Storefront`): gom phần Blade và API còn tính riêng. Không đổi hợp đồng Storefront API.

- Mới `Storefront\Application\CatalogPageResolver` (thay `MovedCatalogPages`) → `CatalogPage` (có trang / `movedTo` / `discontinued` / không có): controller sản phẩm, danh mục, thương hiệu của Blade và API chỉ ánh xạ kết quả sang HTTP (Blade 301/410/404; API `CatalogPage::orFail()` → `storefront.slug_moved`, `storefront.product_discontinued`, 404). Trước đây mỗi controller tự tra slug cũ/ngừng bán.
- Mới `Storefront\Application\CatalogScreens`: trang chủ chưa cấu hình khối, trang tất cả danh mục (banner từ khối `hero`, gợi ý), trang sản phẩm ngừng bán — trước ghép trong controller web. Cách ghép tương ứng từ API ghi ở api.md §3 "Màn hình ghép". Biến view của theme không đổi.
- `OrderPresenter::summary()` thay `AccountController::summaries()` (dòng danh sách đơn trang tài khoản = phép chiếu của đơn trong API).
- **Plugin cần cập nhật**: không.

## 0.5.166 — 2026-12-05 · Extension API 1.74.0 (không đổi)

API-first, một nguồn sự thật (đợt 1 đánh giá `modules/Storefront`): dữ liệu màn hình trước đây chỉ Blade có (tính trong controller web) chuyển vào presenter dùng chung và lộ qua Storefront API. Owner duyệt 2026-12-05.

- Storefront API: `GET /carts/{id}` và `GET /me/cart` thêm `discount_summary{code, discount, total}|null` — tóm tắt giảm giá của trang giỏ (mã đang gắn, null = chỉ giảm tự động; tạm tính sau giảm, chưa gồm phí giao). Chỉ có ở lệnh xem giỏ, không ở lệnh sửa (khoá tuỳ chọn trong `cart.v1.json`). Cùng `CartVoucher::summary()` với `$discountSummary` của Blade; như trang giỏ, mã không còn dùng được bị bỏ khỏi giỏ khi xem.
- Storefront API: đơn (`order.v1.json`) thêm `cancellation_reasons[{code, label}]` (bắt buộc; rỗng khi `can_cancel` false) — lý do huỷ cho khách chọn, cùng danh sách ô chọn trang đơn Blade (`OrderPresenter`).
- Storefront API: `GET /products/{slug}`, `/categories/{slug}`, `/brands/{slug}`, `/collections/{slug}` thêm `seo{title, description, image, json_ld[], breadcrumb[{label, url}]}` (`seo.v1.json`) — tiêu đề/mô tả/ảnh chia sẻ có dự phòng, các khối JSON-LD trang Blade in (`Product`, `BreadcrumbList`), breadcrumb có Trang chủ. Bắt buộc ở sản phẩm và bộ sưu tập; tuỳ chọn trong `category.v1.json`/`brand.v1.json` (cây danh mục, danh sách thương hiệu không có).
- Nội bộ: `PageMeta`, `StructuredData`, `Breadcrumbs` chuyển từ `Modules\Storefront\View` sang `Modules\Storefront\Application\Seo`; mới `SeoPresenter` dựng `$meta`/`$page['meta']`/`$crumbs` cho Blade và `seo` cho API. Biến view của theme không đổi.
- **Plugin cần cập nhật**: không.

## 0.5.165 — 2026-12-05 · Extension API 1.74.0 (không đổi)

Storefront ngoài làm được đủ sau bán như trang đơn Blade: form đổi/trả (G37) và thao tác trên đơn của khách đăng nhập không cần token đơn (G38). Do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- Storefront API (G37): `GET /orders/{order}/returns/form` → `responses/return-form.json` — dòng còn đổi/trả được kèm `exchange_options` (biến thể đang bán cùng mẫu, còn hàng hay không), `reasons[{code, label}]` (lý do đang bật), `deadline`; `data: null` khi không còn gì đổi/trả được. Cùng `ReturnFormPresenter` với Blade (`forApi()`).
- Storefront API (G37): `order.returns[].status_label` — nhãn trạng thái yêu cầu theo ngôn ngữ request (bắt buộc trong schema).
- Storefront API (G38): mọi `/orders/{order}*` (xem, huỷ, form/gửi/huỷ đổi trả, thêm ảnh, báo đã gửi, xác nhận đã nhận, thanh toán lại) nhận `X-Vani-Order-Token` **hoặc** khách đăng nhập là chủ đơn (`vani.customer:optional`: Bearer / phiên cùng nguồn) — trước chỉ nhận token đơn dù OpenAPI khai `customerBearer`. Khai `401` (Bearer sai/hết hạn). Không có quyền vẫn `404`.
- **Plugin cần cập nhật**: không.

## 0.5.164 — 2026-12-05 · Extension API 1.74.0 (không đổi)

Storefront ngoài thay hẳn được Blade: URL gửi khách trỏ về storefront ngoài (G36, gồm G8), có công tắc tắt Blade (G35), cổng thanh toán chuyển hướng trả khách về storefront ngoài (G1). Do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- Mới (G36): `VANI_STOREFRONT_URL` (`vanishop.storefront.url`) — URL tuyệt đối của mọi route `storefront.*` (Core và trang plugin) dùng origin này, cùng đường dẫn: trường `url` trong Storefront API, link trong email (xác minh, đặt lại mật khẩu, nhắc giỏ, wishlist…), chuyển hướng, sitemap. URL tương đối, Admin, API, callback và `url('/…')` giữ host VaniShop. Huỷ nhận tin mặc định `<storefront>/huy-nhan-tin/{token}` (`VANI_CUSTOMER_UNSUBSCRIBE_URL` vẫn ghi đè). `Modules\Shared\Support\StorefrontOrigin`.
- Mới (G35): `VANI_STOREFRONT_MODE=native|headless` (mặc định `native`). `headless`: mọi route web `storefront.*` trả `404` (middleware `StorefrontWebMode` cuối nhóm `web`; route vẫn đăng ký để sinh URL). Admin, Storefront API, Integration API, callback/IPN, webhook giữ nguyên. `vani:security:check` báo lỗi khi `headless` thiếu URL, URL không hợp lệ hoặc không `https://`; `/health` thêm `storefront` (`degraded` khi cấu hình sai).
- Storefront API (G1): `GET /payments/{gateway}/return` — có `VANI_STOREFRONT_URL` thì `PaymentData::$returnUrl` là endpoint này: `HandlesReturn::parseReturn()` như Return URL Blade, rồi `302` (thân rỗng) về `<storefront>/don-hang/{order}?thanh-toan=paid|pending|failed`; không xác định được giao dịch → `<storefront>/?thanh-toan=unknown`. Không ghi nhận tiền. Không đặt URL → Return URL Blade như cũ.
- **Plugin cần cập nhật**: không — plugin sinh URL bằng `route()`/`vani_route()` và cổng dùng `PaymentData::$returnUrl` tự theo.

## 0.5.163 — 2026-12-05 · Extension API 1.74.0 (không đổi)

Storefront ngoài dựng được menu tài khoản có mục của plugin (G3) và nhận link huỷ nhận tin về giao diện của mình (G34). Do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- Storefront API (G3): `GET /store` thêm `account_pages[{plugin, key, label, order}]` — mục `accountPage()` của plugin đang bật, nhãn theo ngôn ngữ của request, không có URL Blade. Dữ liệu của trang lấy qua API `/x/<plugin>` sẵn có.
- `AccountPages::active()` trả thêm `plugin`, `page`, `order` (giữ `key`, `label`, `url`).
- Mới (G34): cấu hình `vanishop.customer.email_auth.unsubscribe_url` (`VANI_CUSTOMER_UNSUBSCRIBE_URL`, có `{token}`) — link huỷ nhận tin trong email marketing trỏ về storefront ngoài; trống → trang Blade có chữ ký như trước (link cũ vẫn dùng được). `POST /auth/unsubscribe {token}` → `200 {channel}`, token sai → `422 customer.unsubscribe_invalid`; không đăng nhập, rate limit như `/auth/*`. `CustomerAccounts::unsubscribeByToken()`. Token không hết hạn; đổi `APP_KEY` thì link dạng token cũ hết dùng.
- **Plugin cần cập nhật**: không.

## 0.5.162 — 2026-12-05 · Extension API 1.74.0

Đăng nhập mạng xã hội và giá thành viên có schema đầy đủ (G32, G33); giỏ gửi kèm đăng nhập được kiểm trước khi tạo phiên; máy chủ storefront ngoài có hạn mức request riêng (G23). Do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- Storefront API (G32): `GET /auth/social` → `responses/social-providers.json` (`data[{code, label}]`), `POST /auth/social/{provider}/start` → `responses/social-start.json` (`data{url, state}`) thay schema chung `data.json`. Dữ liệu không đổi. `StorefrontApiContractTest` gọi đủ ba thao tác social với nhà cung cấp giả (hết danh sách `STOREFRONT_CONTRACT_UNREACHABLE`).
- Storefront API (G33): `responses/member-prices.json` mô tả giá trị của map — `prices` (id biến thể → tiền), `products` (id sản phẩm → khoảng giá như `price` của thẻ sản phẩm). `api.md` thêm dòng `/me/prices` và `/auth/social*`. Dữ liệu không đổi.
- Mới: `CustomerApiSignIn::assertCart(Request, ?cartId)` — kiểm giỏ `cart_id` + `X-Vani-Cart-Token` (giỏ mở, đúng token) mà không đổi gì. `/auth/login`, `/auth/register*`, `/auth/social/{provider}/complete` gọi trước khi tạo phiên: giỏ sai → `404 cart.not_found` mà không sinh token, không tiêu mã OTP/link. Giỏ đã đóng (đã đặt hàng) nay cũng trả `cart.not_found` ở bước này.
- Rate limit (G23): header `X-Vani-Storefront-Key` khớp `VANI_STOREFRONT_KEYS` (phân tách dấu phẩy, mỗi khoá ≥ 32 ký tự) → `throttle:storefront-api` tính theo khoá với `VANI_RATE_STOREFRONT_TRUSTED` (mặc định 3000/phút) thay vì theo IP. Không có/sai khoá → theo IP như cũ. Khoá chỉ đổi hạn mức, không cấp quyền. `Modules\Shared\Http\RateLimits::storefront()`.
- `StorefrontApiContract::assertRoutesDocumented()` đỏ khi thao tác trong `openapi.json` của plugin không khai `429`; hàm mới `undeclaredRateLimits()`. Arch test `StorefrontApiFirstTest` kiểm cả các plugin.
- **Plugin cần cập nhật**: khai `429` (thân `error.v1`) cho mọi thao tác (đợt này: `vani.bundles` 1.5.3, `vani.cms` 1.9.12, `vani.coupon-code` 0.1.10, `vani.lookbook` 1.3.7, `vani.pricing-campaign` 0.1.14, `vani.wishlist` 1.5.8). Plugin có đường đăng nhập qua API gọi `assertCart()` trước khi tạo phiên (đợt này: `vani.phone-otp-login` 1.0.6, `requires.extension_api` `^1.74`).

## 0.5.161 — 2026-12-05 · Extension API 1.73.0

Đăng nhập OTP qua API gộp được giỏ vãng lai như đăng nhập email (gap G30), và lỗi trong `openapi.json` của plugin khai báo thân theo `error.v1` (gap G31). Hai gap do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- Mới: `Modules\Customer\Contracts\CustomerApiSignIn` (`#[PluginApi]` experimental) — bản API của `CustomerSignIn`: `signIn(Request, CustomerData, token, ?cartId)` gộp giỏ vãng lai (`cart_id` + header `X-Vani-Cart-Token`) vào giỏ của khách và trả thân theo `responses/customer-session.json` (`meta.cart_id` khi có giỏ). Giỏ sai/thiếu token → `404 cart.not_found`. `/auth/login`, `/auth/register*`, `/auth/social/{provider}/complete` của Core đi qua cùng contract.
- `docs/api/openapi/storefront-v1.json`: `/auth/login`, `/auth/register`, `/auth/register/verify`, `/auth/register/verify-otp` khai `404` (giỏ `cart_id` không tồn tại hoặc sai token — hành vi sẵn có, trước chưa khai).
- `Modules\Extension\Testing\StorefrontApiContract::assertRoutesDocumented()` đỏ khi mã 4xx/5xx trong `openapi.json` của plugin không có `content.application/json.schema.$ref` tới `docs/api/schemas/integration/error.v1.json`; hàm mới `undeclaredErrorBodies()`. Arch test `StorefrontApiFirstTest` kiểm cả các plugin.
- **Plugin cần cập nhật**: plugin có mã lỗi trong `openapi.json` thêm `content` trỏ tới `error.v1` (đợt này: `vani.cms` 1.9.11, `vani.coupon-code` 0.1.9, `vani.lookbook` 1.3.6, `vani.pricing-campaign` 0.1.13, `vani.wishlist` 1.5.7). Plugin có đường đăng nhập riêng qua API nhận `cart_id` và trả `CustomerApiSignIn::signIn()` (đợt này: `vani.phone-otp-login` 1.0.5, `requires.extension_api` `^1.73`).

## 0.5.160 — 2026-12-05 · Extension API 1.72.0 (không đổi)

Storefront API của plugin nhận khách đăng nhập như Core (gap G28), schema mô tả đủ phản hồi xoá tài khoản và đăng nhập gộp giỏ (G27, G29). Ba gap do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- **Đổi hành vi**: mọi route của `PluginServiceProvider::storefrontRoutes()` có thêm `vani.customer:optional` (như các nhóm route Storefront API của Core). Khách đăng nhập (Bearer hoặc phiên web cùng nguồn) được nhận diện: giỏ của khách (`carts/{cart}` không token) truy cập được; Bearer sai/hết hạn → `401 customer.unauthenticated` (trước đây plugin bỏ qua). Ví voucher của `vani.coupon-code` trước trả `404` cho giỏ của khách đăng nhập.
- Schema `responses/deletion.json`: `blockers[]` = `{type, reference, label}` (G27). `responses/customer-session.json`: `meta.cart_id` khi request gửi `cart_id` (G29). `StorefrontApiContractTest` kiểm cả hai ở chế độ đóng.
- **Plugin cần cập nhật**: không bắt buộc. Plugin tự thêm `vani.customer:optional` có thể bỏ. (`vani.coupon-code` 0.1.8: thêm test giỏ khách đăng nhập, khai `404` cho `wallet` trong `openapi.json`.)

## 0.5.159 — 2026-12-05 · Extension API 1.72.0

Plugin khai báo được trường checkout cho mọi storefront (gap G25), và hợp đồng Storefront API của plugin kiểm ở chế độ đóng (gap G26). Hai gap do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- Mới: `PluginServiceProvider::checkoutFields(list<FieldDefinition>)` — trường khách nhập ở checkout (kiểu string, text, int, bool, select, date; tối đa 20, khoá không trùng). Giá trị gửi trong `extra[<plugin id>][<khoá>]`.
- Mới: `PluginDirectory::checkoutFields()` (chỉ đọc, plugin đang bật). Ghi nhận ở `Modules\Extension\Application\Checkout\CheckoutFieldRegistry`.
- Checkout: `ExtraFieldsValidator` (Core, tag `vani.checkout.validators`) kiểm trường đã khai theo `FieldDefinition::rules()` → `checkout.invalid`, `field` = `extra.<plugin id>.<khoá>`, mã `extra_invalid`. Khoá không khai báo vẫn chuyển tiếp như trước.
- Storefront API: `quote` thêm `extra_fields[{plugin, key, label, type, required, max, options[{value, label}], help}]` (bắt buộc, `[]` khi không có). Trang checkout Blade dựng ô nhập từ cùng khai báo (partial `theme::partials.checkout-extra-fields`, sau slot `address_after`); lỗi gắn đúng ô.
- `Modules\Extension\Testing\StorefrontApiContract::assertResponse()` kiểm ở chế độ đóng: trường response không có trong schema của plugin là lỗi.
- **Plugin cần cập nhật**: plugin có `openapi.json` mà schema thiếu trường thì test đỏ (đợt này: `vani.coupon-code` 0.1.7 thêm `discount.currency` vào `wallet.json`; `vani.cms` 1.9.10 thêm `cover_srcset`, `cover_width`, `cover_height` vào `post.json`, `posts.json`). Plugin đang thêm ô nhập checkout bằng slot nên chuyển sang `checkoutFields()` (hiện không có).

## 0.5.158 — 2026-12-05 · Extension API 1.71.0

Storefront ngoài hiển thị được hướng dẫn thanh toán có nhãn đúng ngôn ngữ (gap G24 do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05). Trước đây chỉ Blade dịch được khoá, và khoá của VietQR (`bank_id`, `content`) không có bản dịch nên trang đơn Blade hiện nguyên khoá dịch.

- Mới: `PaymentInitiation::INSTRUCTION_KEYS` — bộ khoá chuẩn của `instructions` (`bank`, `bank_code`, `account_number`, `account_name`, `amount`, `transfer_content`) có nhãn dịch sẵn (`storefront::payment.*`, thêm `bank_code`). Khoá khác vẫn hiển thị, nhãn là chính khoá.
- Storefront API `payment.v1`: `action.instruction_labels` (bắt buộc; khoá → nhãn theo ngôn ngữ của request, `null` khi không có hướng dẫn). `instructions` không đổi. Trang đơn Blade dùng cùng nhãn.
- **Plugin cần cập nhật**: plugin cổng thanh toán nên dùng khoá chuẩn (đợt này: `vani.vietqr` 0.2.4 đổi `bank_id` → `bank_code`, `content` → `transfer_content`, `requires.extension_api` `^1.71`). Khoản thanh toán VietQR tạo trước đó vẫn giữ khoá cũ, hiển thị với nhãn là chính khoá.

## 0.5.157 — 2026-12-05 · Extension API 1.70.0 (không đổi)

Trang đơn của storefront ngoài hiện lại cách thanh toán sau khi tải lại (gap G21) và mọi số tiền của luồng đặt hàng theo quy ước chung `{amount, currency, formatted}` (gap G22). Hai gap do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05.

- `GET /orders/{order}`, `GET /me/orders/{order}` và các phản hồi một đơn (huỷ, đã nhận, đổi trả) thêm `payment`: khoản thanh toán mới nhất của đơn, cùng schema `payment.v1` với phản hồi đặt hàng (`action` lấy lại mỗi lần), `null` khi đơn không có. Danh sách `/me/orders` không đổi. Trang Blade `/don-hang/{id}` dùng chung `OrderPresenter::detail()`.
- `payment.v1`: `amount` có `formatted` (bắt buộc); `action` cho phép `null`. Phản hồi đặt hàng: `total` có `formatted`, `payment` là `$ref payment.v1` hoặc `null`.
- `Tests\Support\JsonSchemaSubset` và `StorefrontApiContractTest` hỗ trợ `anyOf`.
- **Plugin cần cập nhật**: không.

## 0.5.156 — 2026-12-05 · Extension API 1.70.0

Storefront ngoài biết tính năng plugin nào đang bật (gap G19 do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-05). Blade biết nhờ slot rỗng khi plugin tắt; headless trước đây phải đoán.

- `GET /store` thêm `plugins`: plugin id → cài đặt công khai. Gồm mọi plugin đang bật có mặt trên storefront: gọi `storefrontRoutes()`, `storefrontPages()`, `onSlot('vani.storefront.*')` hoặc đóng góp `StorefrontEnricher`. Schema `store.v1.json`.
- Mới: `PluginServiceProvider::storefrontSettings(array $keys)` — khoá đã khai ở `settings()` được công khai (giá trị hiện hành, chưa đặt → mặc định). Kiểu `secret`/`media` không bao giờ trả ra.
- Mới: `PluginDirectory::storefrontFeatures()` (chỉ đọc). Ghi nhận ở `Modules\Extension\Application\Storefront\StorefrontFeatureRegistry`.
- Cache trang: bật/tắt plugin xoá toàn bộ cache (như trước); đổi cài đặt plugin xoá tag `settings:<plugin id>` mà `/store` tự gắn khi đọc.
- **Plugin cần cập nhật**: không bắt buộc. Plugin muốn cho headless đọc cài đặt hiển thị thì gọi `storefrontSettings()` và nâng `requires.extension_api` lên `^1.70` (đợt này: `vani.recently-viewed`).

## 0.5.155 — 2026-12-04 · Extension API 1.69.0 (không đổi)

Storefront API trả cùng kết quả với trang Blade cho slug cũ và sản phẩm ngừng bán (gap G16), và schema mô tả mọi trường response thật trả (gap G17). Hai gap do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-04.

- **Đổi hành vi (Storefront API v1)**: `GET /products/{slug}`, `/categories/{slug}`, `/brands/{slug}` với slug đã đổi → `404` mã `storefront.slug_moved`, `details.slug` = slug hiện tại (trước: `http.404`). `GET /products/{slug}` của sản phẩm ngừng bán → `410` `storefront.product_discontinued`, `details{name, category_slug}` (trước: `404`). Slug chưa từng có vẫn `http.404`.
- `Modules\Storefront\Application\MovedCatalogPages`: Blade (`Web\ProductController`, `Web\CatalogController`) và API dùng chung để tìm slug hiện tại và sản phẩm ngừng bán. `CatalogPageUnavailable` là lỗi nghiệp vụ của API.
- Schema mô tả các trường đã có trong response: `brand` (`logo_srcset`, `meta_title`, `meta_description`), `category` (`breadcrumb`), `product`/`product-card` (`price.price_list_codes`), `extensions` cấp tài nguyên của `product`, `product-card`, `cart`, `order` (StorefrontEnricher), `quote`/`order` (`lines[].options`), `order` (`lines[].image_url`, `lines[].compare_at`, `shipping_address.province_code/ward_code`, `returns[].reason`), `/me/export` (`consents`, `linked_accounts`, `consent_history`).
- `Tests\Support\JsonSchemaSubset::validate(..., closed: true)`: object có `properties` mà không khai `additionalProperties` thì trường ngoài `properties` là lỗi. `StorefrontApiContractTest` dùng chế độ này cho mọi response. Helper `StorefrontApiContract` của plugin giữ mặc định (không đóng).
- **Plugin cần cập nhật**: không.

## 0.5.154 — 2026-12-04 · Extension API 1.69.0 (không đổi)

Schema response của Storefront API mô tả đủ phần tử (gap G14 do `vanishop-nextjs` phát hiện). Response không đổi.

- `docs/api/schemas/storefront/`: mô tả 19 node trước chỉ ghi `array`/`object` — `products-meta` (`facets.brands`, `facets.attributes`, `filters[].options`, thêm `filters[].range` của bộ lọc giá), `product` (`videos`, `slugs`, `variants[].extensions`), `category` (`children` → `category.v1.json`, `slugs`), `cart` (`lines[].options`), `order` (`shipments[].events`, `returns[].attachments`, `returnable.lines`), `payment`/`order-placed` (`action.instructions` là map chuỗi hoặc null, `error` là chuỗi hoặc null).
- `Tests\Support\JsonSchemaSubset`: `additionalProperties` nhận schema cho giá trị của map (trước chỉ nhận true/false).
- `StorefrontApiContractTest`: mọi node `array` phải có `items`, mọi node `object` phải có `properties` hoặc `additionalProperties`. Ngoại lệ có lý do: `store.v1.json $.theme.settings` (theo theme.json, gap G10).
- **Plugin cần cập nhật**: không.

## 0.5.153 — 2026-12-04 · Extension API 1.69.0 (không đổi)

`GET /store` → `data.currency` theo quy ước JSON `snake_case` của Storefront API (gap G13 do `vanishop-nextjs` phát hiện, Owner duyệt 2026-12-04).

- **Phá vỡ (Storefront API v1)**: `currency.thousandsSeparator` → `thousands_separator`, `decimalSeparator` → `decimal_separator`, `compactUnits` → `compact_units` (schema `store.v1.json`). Đổi ngay trong `v1` vì đang ở giai đoạn dev và chưa có client bên ngoài (ADR-044 §8; `vanishop-nextjs` cập nhật theo). Theme `vani-base` không đọc các khoá này.
- `MoneyFormatter::rules()` giữ camelCase: dùng cho Admin (props Inertia `app.money`, quy ước camelCase của Admin) và plugin. `StoreProfile` đổi khoá khi trả ra API.
- **Plugin cần cập nhật**: không.

## 0.5.152 — 2026-12-04 · Extension API 1.69.0 (không đổi)

Hợp đồng Storefront API của plugin cũng phải khai báo tham số path (tiếp G9 ở 0.5.151).

- `Modules\Extension\Testing\StorefrontApiContract::assertRoutesDocumented()` kiểm thêm: thao tác có `{tham số}` trong path phải khai báo nó trong `parameters` (`in: path`, `required: true`). Hàm mới `undeclaredPathParameters(array $spec)` trả danh sách thao tác thiếu.
- **Plugin cần cập nhật**: `vani.cms` (`GET /pages/{slug}`, `GET /posts/{slug}`), `vani.lookbook` (`GET /lookbooks/{slug}`), `vani.wishlist` (`DELETE /items/{product}`) — khai báo tham số path trong `openapi.json`.

## 0.5.151 — 2026-12-04 · Extension API 1.69.0 (không đổi)

OpenAPI của Storefront API mô tả cả phía request (gap G9 do `vanishop-nextjs` phát hiện — [ADR-054](../19-adr/ADR-054-headless-contract-client.md)). Route, trường và hành vi không đổi.

- `docs/api/openapi/storefront-v1.json`: mọi thao tác khai báo `parameters` — tham số path (kiểu và pattern theo ràng buộc `where` của route), query (`/products`, `/search/suggestions`, `/me/orders`, `/me/prices`, `/orders/track`), header dùng chung `components.parameters` (`X-Vani-Locale`, `X-Vani-Source`, `Idempotency-Key` bắt buộc ở đặt hàng và gửi đổi trả). Thao tác ghi có đầu vào khai báo `requestBody` theo FormRequest/luật validate thật (`components.schemas.CheckoutInput` dùng chung cho `quote` và đặt hàng; `components.requestBodies.Address`). Trước đó: 28/29 thao tác có tham số path không khai báo, không thao tác nào khai báo query/header, 3/34 thao tác ghi có `requestBody`.
- `StorefrontApiContractTest`: thêm kiểm tra mọi `{param}` được khai báo, mọi thao tác nhận `X-Vani-Locale`/`X-Vani-Source`, và **khoá đầu vào route thật sự validate** (ghi qua resolver của Validator khi chạy luồng thật — bắt cả FormRequest lẫn `$request->validate()`) **khớp đầu vào OpenAPI khai báo**. Thêm luật validate mà không cập nhật OpenAPI → đỏ.
- Client headless sinh kiểu từ OpenAPI (vd. `openapi-typescript`) giờ có kiểu cho tham số và thân request.
- **Plugin cần cập nhật**: không. OpenAPI của plugin `vani.cms`, `vani.lookbook`, `vani.wishlist` cũng thiếu khai báo tham số path — sửa ở commit sau.

## 0.5.150 — 2026-12-04 · Extension API 1.69.0

Gỡ điểm mở rộng không ai dùng và trùng cơ chế khác (rà soát Lunar, Owner duyệt 2026-12-04).

- **Phá vỡ**: bỏ `PluginServiceProvider::adminLink()` và `AdminScreen::links()` — nút liên kết của plugin ở đầu trang sửa thương hiệu/danh mục/bộ sưu tập, còn sót sau khi gỡ plugin `vani.catalog-pages`. Trang sửa ba loại đó không còn prop `extensionLinks`; bỏ component Admin `ExtensionLinks` và kiểu `ExtensionLink`.
- **Phá vỡ**: bỏ ba họ điểm mở rộng tự động của [ADR-031](../19-adr/ADR-031-short-hook-syntax-auto-points.md) ([sửa đổi](../19-adr/ADR-031-short-hook-syntax-auto-points.md#sửa-đổi-2026-12-04-owner-rà-soát-cơ-chế-mở-rộng-đối-chiếu-lunar-20-bỏ-mục-2-và-3)): `vani.admin.page.*` (props mọi trang Admin — Vue không hiện prop lạ nên không có tác dụng), `vani.storefront.view.*` (dữ liệu mọi view theme), `vani.api.storefront.*` (body mọi phản hồi Storefront API). Dùng registry `AdminScreen` cho Admin; slot storefront + `StorefrontEnricher` cho storefront/API. Bỏ khai báo hook theo mẫu `<tiền tố>.*` (chỉ phục vụ ba họ này) — mọi hook khai báo đúng tên. Giữ helper `vani_*`.
- Theme `vani-base`: menu danh mục di động (nguồn Storefront API, khi chưa có menu "Di động") không đọc `banner` do plugin thêm vào phản hồi nữa.
- **Plugin cần cập nhật**: không plugin nào trong repo dùng các mục đã bỏ.

## 0.5.149 — 2026-12-04 · Extension API 1.68.0

Một registry cho mọi phần của trang danh sách Admin (rà soát Lunar R4b) + bớt truy vấn trên Danh sách sản phẩm.

- **Phá vỡ (nội bộ Core)**: gỡ slot `vani.admin.order.list_columns`, `order.bulk_actions`, `order.list_tools`, `vani.admin.product.list_columns`, `product.bulk_actions` (internal từ 0.5.146). Module Core góp cột/thao tác hàng loạt/công cụ tải file qua `AdminScreen::moduleColumn/moduleActions/moduleTools`: luôn bật, đứng trước phần của plugin, cột giữ `edit_values`/`urls` (ô sửa nhanh, liên kết theo dòng), thao tác giữ route riêng của module (`fields`, `data`, `preview_url`, `method`). `AdminScreen::columns()` trả thêm `editValues`, `urls`; `actions('bulk')`/`tools()` gồm cả phần của module Core. Danh sách đơn lấy `tools` từ `AdminScreen::tools('order')` — `adminTool` của plugin trên tài nguyên `order` nay cũng hiện. Plugin vẫn dùng `adminColumn`/`adminAction`/`adminTool` như cũ.
- Giữ slot internal `vani.admin.order.payment_methods`: bảng nhãn cổng thanh toán cho bộ lọc, không phải phần mở rộng màn hình; Payment đứng sau Ordering nên Ordering không gọi được contract của Payment.
- Thêm `VariantDirectory::variantIdsOf(list<int> $productIds)`: id biến thể theo sản phẩm, một truy vấn, không dựng `VariantData` (cột giá chỉ cần id).
- **Phá vỡ (nội bộ Core)**: `AdminNavigation::visibleGroups(array $visibleItems)` nhận danh sách mục đã tính — menu Admin tính một lần mỗi request thay vì hai.
- Danh sách sản phẩm Admin (30 dòng): 42 → 31 truy vấn — cột giá không dựng lại biến thể (−8), cột tồn đọc kho và mức tồn một lần cho cả số bán được lẫn ô sửa tồn (`StockGrid::sellableByProduct` nhận dữ liệu đọc sẵn), menu tính một lần.
- **Plugin cần cập nhật**: không (không plugin nào dùng các slot đã gỡ hoặc `visibleGroups`).

## 0.5.148 — 2026-12-04 · Extension API 1.67.0 (không đổi)

Xem plugin đóng góp gì ngoài hook — trước đây trang chi tiết plugin và CLI chỉ liệt kê hook đang nghe, không trả lời được "cổng thanh toán/hãng/thuế này do plugin nào cung cấp", "plugin này thêm cột Admin nào".

- Admin → Plugin → chi tiết: mục "Extension point đóng góp" (`tag → implementation`), "Phần mở rộng màn hình Admin" (`resource.loại: khoá`), "Sự kiện đang nghe" (`onEvent`).
- `vani:plugin:hooks {plugin}`: thêm bảng đóng góp cùng nội dung.
- Một nguồn: `Extension\Application\Plugins\PluginContributions` gom `ScopedExtensions::contributionsOf()`, `AdminExtensions::contributionsOf()`, `PluginEventListeners::eventsOf()` (nội bộ module Extension, không phải API cho plugin).

## 0.5.147 — 2026-12-04 · Extension API 1.67.0 (không đổi)

`vani:flows` cho ba chốt vận hành ([ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md)) — nơi plugin tự động hoá chen vào nhiều nhất:

- `ordering.confirm`: đọc đơn → `vani.order.before_confirm` → transaction chuyển trạng thái → nhật ký → event `OrderConfirmed`.
- `fulfillment.push`: lọc vận đơn có hãng tự đặt → `vani.service.fulfillment.shipment_data` → `vani.fulfillment.before_push` → hàng đợi → job giữ chỗ (transaction ngắn) → gọi hãng ngoài transaction (liệt kê hãng `autoBooking` và plugin sở hữu) → ghi mã vận đơn → event `ShipmentStatusChanged`.
- `returns.approve`: transaction khoá yêu cầu → `vani.service.returns.view` → `vani.returns.before_approve` → chuyển Đã duyệt (cả bốn bước trong transaction).
- Mỗi luồng có test đối chiếu thứ tự hook và phía của transaction với lần chạy thật; helper chung `Modules\Extension\Tests\Feature\FlowTestHelpers` (CheckoutFlowsTest dùng lại).

## 0.5.146 — 2026-12-04 · Extension API 1.67.0

Rà soát cơ chế mở rộng đối chiếu Lunar 2.0 (Owner duyệt 2026-12-04): mỗi việc một cơ chế, công cụ xem luồng khớp luồng chạy thật.

- **Phá vỡ**: bỏ họ hook tự động `vani.event.*` (domain event → hook action, ADR-036 mục 2b — [sửa đổi](../19-adr/ADR-036-service-result-hooks.md)). Nghe domain event chỉ bằng `PluginServiceProvider::onEvent()`: cùng thời điểm (sau commit), chỉ chạy khi plugin bật, lỗi listener được ghi log và bỏ qua, nhận thêm handler dạng class (`handle($event)`).
- **Phá vỡ**: bỏ slot `vani.admin.dashboard.cards` (card chữ trên Tổng quan; không còn listener nào). Ô số liệu/biểu đồ/bảng của plugin dùng `DashboardWidget`; hàng đợi việc dùng `vani.admin.dashboard.tasks`. Trang Tổng quan không còn prop `cards`.
- **Phá vỡ**: `vani.admin.order.list_columns`, `order.bulk_actions`, `order.list_tools`, `order.payment_methods`, `vani.admin.product.list_columns`, `product.bulk_actions` chuyển sang `visibility: internal` — chỉ module Core góp (giá, tồn, vận đơn, nhãn cổng thanh toán). Plugin thêm cột, thao tác hàng loạt, công cụ tải file qua registry `adminColumn`/`adminAction(scope: 'bulk')`/`adminTool` (kiểm quyền, audit, ngắt mạch tập trung); plugin nghe các slot này → `HookNotPublic`. Registry chưa có liên kết theo ô (`urls`), sửa trong ô (`edit_values`) và ô nhập cho thao tác hàng loạt (`fields`) như slot — thêm khi có plugin cần. `order.sidebar`, `order.timeline`, `dashboard.tasks` giữ public.
- `vani:flows`: bước domain event (`FlowStep::event()`, API giữa module) liệt kê plugin nghe bằng `onEvent()` — trước đây bước `vani.event.ordering.order_placed` luôn hiện "chưa có listener" dù `vani.cod` tự xác nhận đơn khi nghe `OrderPlaced`. `PluginEventListeners` là singleton, `owners($event)`.
- Tài liệu theo code: `publishHooks()` (plugin công bố hook, tham chiếu `vani.bundles`) và `adminLink()` vào danh mục; bỏ khỏi danh mục registry `adminApiRoutes()`/`integrationMessageTypes()` (chưa có code, vẫn ở §7), trường manifest `scopes`/`settings_schema` và tệp `settings-schema.json`; bỏ dòng `CustomerDirectory` trùng.
- **Plugin cần cập nhật**: không plugin nào trong repo dùng các mục đã bỏ.

## 0.5.145 — 2026-12-04 · Extension API 1.66.0

Gỡ fallback cho phiên bản cũ theo [R39](../01-principles/architecture-rules.md) (bản nội bộ, không giữ đường lui cho dữ liệu/cấu hình cũ; fallback nghiệp vụ như Redis → DB, chuyển kênh thông báo, circuit breaker, chuyển hướng slug cũ giữ nguyên).

- **Phá vỡ**: bỏ `Storefront\Contracts\NormalizesBlockConfiguration`. Builder lưu và dựng cấu hình khối đúng như đã lưu; khối không còn đọc schema cũ.
- **Phá vỡ**: bỏ hằng deprecated `AdminScreen::RESOURCES` và `ReportPeriod::TIMEZONE`.
- **Phá vỡ**: `StorefrontBlockContract::define($label, $block, $config)` — `$config` là mảng hoặc closure trả mảng (closure chạy trong từng test, dùng khi cấu hình cần id media trong DB).
- Xoá cột `brands.logo_path` và `plg_cms_posts.cover_path` (đã ngừng hiển thị ở 0.5.144).
- Admin: bỏ route `settings/{namespace}` (cấu hình plugin chỉ ở trang plugin); cập nhật tay vận đơn chỉ nhận trạng thái ghi tay (không còn `in_transit`/`out_for_delivery`); bỏ cảnh báo "bảng niêm yết thừa"; khối Hero không còn đọc URL ảnh ngoài; giá đơn cũ không còn đọc `promotion` cũ.
- **Plugin cần cập nhật** (đã cập nhật trong repo): `vani.storefront-extras` 1.9.4 (bỏ đọc cấu hình trước repeater: `image` URL, `slides`/`cells`/`tabs` dạng cũ; video hero chỉ đọc media), `vani.cod` 1.3.6 (bỏ config `auto_confirm`; chưa chọn chế độ = `off`), `vani.cms` 1.9.8 (xoá cột `cover_path`), `vani.zalo-zns` 0.1.4 (bỏ chuyển refresh token khoá cache cũ).

## 0.5.144 — 2026-12-04 · Extension API 1.65.0 (không đổi chữ ký)

Ảnh gốc phục vụ ra ngoài luôn đi qua xử lý ảnh ([catalog §4.1](../03-domains/catalog-pricing.md#41-kích-thước-ảnh-trong-admin)).

- `ImageCache::original()` là hàm "ảnh gốc" dùng chung: file tải lên thu vừa khung `vanishop.media.cache.original` (mặc định 4160 × 6240, không phóng to), nén theo chất lượng cấu hình, bỏ EXIF/GPS (giữ ICC). URL `/cache/media/{ab}/{checksum}-o4160h6240.{ext}`, tạo ở request đầu như bản thu nhỏ; `vani:media:cache --warm` tạo trước. File tải lên giữ nguyên trên disk.
- Đổi kết quả, không đổi chữ ký: `MediaUrls::url()`/`urls()`/`image()` không kèm kích thước (hoặc không có bản phù hợp), `vani_media()` với ảnh, `MediaData::$url` và phần tử cuối của `srcset` trả ảnh gốc đã xử lý thay cho file tải lên. `MediaData::$width`/`$height` là kích thước của ảnh tại `$url`. Video giữ file gốc.
- Mọi bản trong cache bỏ EXIF (`ImageManager` `strip: true`).
- `MediaLibrary::url()` bị bỏ; URL file tải lên chỉ còn `ImageCache::sourceUrl()` cho Core (Admin, chuyển hướng dự phòng khi xử lý ảnh lỗi).
- `tests/Architecture/StorefrontTest`: plugin và theme không tự dựng URL trên disk media (`Storage::`, `/storage/`, `vanishop.media.disk`).
- Bỏ hiển thị ảnh kiểu cũ nằm ngoài Thư viện ảnh: logo thương hiệu `brands.logo_path` (trước 0.3.90) và ảnh bìa CMS 1.0 `cover_path` (`vani.cms` 1.9.7). Cột giữ nguyên dữ liệu; chọn lại ảnh từ thư viện cho thương hiệu/bài viết còn dùng ảnh cũ.

## 0.5.143 — 2026-12-03 · Extension API 1.65.0 (không đổi)

Trang sản phẩm của `vani-base`: bộ chọn biến thể tương tác bằng Vue ([storefront §4c](../14-storefront/storefront.md)).

- `Storefront\View\ProductPage` thêm `$page['variant_state']`: trục và giá trị có SKU đang bán, mọi SKU đang bán với giá trị từng trục, `availability`, `purchasable`, `price_html`, `images` (chỉ số slide). HTML giá mỗi SKU chỉ render một lần cho cả bộ chọn HTML lẫn `variant_state`.
- Theme: `js/product-variants.js` + `ProductVariantPicker.vue`. Vue chỉ tải khi khách chạm vào bộ chọn (trang sản phẩm vẫn trong ngân sách JS mobile 64 KB). Mỗi trục một hàng; giá, mã SKU, trạng thái hàng, nút mua (khoá khi SKU hết hàng), URL `?sku=` và gallery (chỉ ảnh của SKU) theo lựa chọn. Bộ chọn HTML server render giữ nguyên làm bản dùng trước khi Vue tải.
- Theme: sự kiện `vani:gallery-filter` trên `[data-product-gallery]` (`detail.indexes`, `null` = cả gallery); gallery có `[data-gallery-counter]`, `[data-gallery-total]`. `mountLightbox()` nhận thêm `children` (selector liên kết thuộc lightbox).
- Theme con override `pages/product.blade.php`: giữ `[data-variant-picker]` và `script[data-variant-state]` để có bộ chọn tương tác; thiếu thì trang chạy như trước.
- `vani.size-chart` 1.2.5: nút "Chọn size gợi ý" tìm cả ô size của bộ chọn tương tác (`axis[...]`).

## 0.5.142 — 2026-12-03 · Extension API 1.65.0 (không đổi)

Đợt chuẩn hoá plugin theo [plugin-system §10](../05-plugin/plugin-system.md), không đổi hành vi plugin.

- `Modules\Storefront\Testing\StorefrontEnricherContract`: kiểm "kết quả ổn định" so dạng JSON (thứ API trả) thay vì so `===`. Trước đây enricher trả map rỗng dạng `(object) []` (để JSON là `{}`) luôn trượt bộ kit, vì mỗi lần gọi tạo object mới.
- Plugin implement contract Core có bộ contract test nay gọi `…Contract::define()` trong Tests: `vani.cms` (enricher, block, image sizes), `vani.preorder`, `vani.pricing-campaign` (block), `vani.scarcity-signals` (2 enricher), `vani.shipping-flat-rate`, `vani.size-chart`, `vani.zalo-zns` (health check).
- README đặc tả (§10.5) cho `Lookbook`, `PhoneOtpLogin`, `RecentlyViewed`, `ScarcitySignals`, `SizeChart`, `StorefrontExtras`, `Warehouse`, `Wishlist`.
- `tests/Architecture/PluginConventionsTest` khoá các quy tắc trên cùng `strict_types`/`final` và kiểm quyền ở action route Admin của plugin. Hàm quét dùng chung với `ModuleConventionsTest` ở `tests/Architecture/conventions.php`.
- Chỉ đổi Tests và README nên không tăng version plugin.

## 0.5.141 — 2026-12-03 · Extension API 1.65.0 (không đổi)

Đợt bảo trì L97, không đổi hành vi. Type coverage 97,4% → **100%** (`app/`, `modules/`, `custom/plugin/`, test).

- Tham số closure có kiểu:
  - Closure query (`when`, subquery `whereExists`): `Illuminate\Contracts\Database\Query\Builder`. Ràng buộc eager-load gọi `with()`: `Illuminate\Contracts\Database\Eloquent\Builder`.
  - Binding container: `Illuminate\Contracts\Foundation\Application`. Callback `chunk`/`chunkById`: `Illuminate\Support\Collection`.
  - Slot `vani.admin.order.sidebar|timeline`: `OrderDetail`.
  - Giá trị lấy từ mảng, collection hay kết quả hook mà kiểu chỉ có ở PHPDoc (closure tự kiểm `is_string`, `!== null`, ép kiểu): `mixed`, không đổi hành vi.
- `ResilientRedisStore`: các method override có kiểu trả về (`bool`, `int|bool`, `array`, `Lock`; `connection(): object` vì `Redis\Factory` chỉ hứa kiểu trong PHPDoc).
- Plugin tăng patch version: `vani.bundles` 1.5.2, `vani.cms` 1.9.6, `vani.cost-price` 1.1.3, `vani.lookbook` 1.3.4, `vani.pricing-campaign` 0.1.11, `vani.promotion-rules` 0.5.3, `vani.size-chart` 1.2.4, `vani.tracking-pixels` 1.1.2, `vani.vietqr` 0.2.3, `vani.vnpay` 1.1.3, `vani.warehouse` 1.1.5, `vani.wishlist` 1.5.5, `vani.zalo-zns` 0.1.3.

## 0.5.140 — 2026-12-03 · Extension API 1.65.0 (không đổi)

Đợt bảo trì L97, không đổi hành vi. Type coverage 95,5% → 97,4% (đạt cổng CI `--min=97`).

- Hằng còn lại có khai báo kiểu: hằng của interface extension point (`TAG`, …) trong `Contracts/`, hằng có giá trị là biểu thức (`int`), `PaymentInitiation::NONE|REDIRECT|QR|INSTRUCTIONS` (kiểu `InitiationType`). `UPDATED_AT = null` của model giữ nguyên như Eloquent. Plugin khai lại hằng của interface Core phải ghi cùng kiểu.
- Mọi hằng class trong 32 plugin có khai báo kiểu, mỗi plugin tăng patch version (vd. `vani.cms` 1.9.5, `vani.reports` 1.6.2, `vani.wishlist` 1.5.4).

## 0.5.139 — 2026-12-03 · Extension API 1.65.0 (không đổi)

Đợt bảo trì, không đổi hành vi nghiệp vụ.

- Hằng class trong `app/` và `modules/` (kể cả `Contracts/`) có khai báo kiểu (PHP 8.3, Rector `AddTypeToConstRector`). Giá trị không đổi. Plugin khai lại hằng của interface/lớp Core phải ghi cùng kiểu; không plugin nào trong repo làm vậy.
- Closure `where`/`whereHas` trong `app/` và `modules/` có kiểu `Illuminate\Contracts\Database\Query\Builder` (Eloquent và Query Builder đều implement).
- `Shared\Http\ListFilters::retained()`: dựng `listUrl` giữ bộ lọc, phân trang và `ext[...]` của plugin. Đơn hàng và Khách hàng dùng chung, thay hai bản chép tay.
- PHPStan sạch lại (trước đó 6 lỗi trên main); baseline từ 21 xuống 16 mục. `custom/plugin/*/Config` khai là thư mục config cho Larastan (nạp bằng `mergeConfigFrom`, nằm trong `config:cache`).
- Arch test mới `MoneyLedgerTest`: R16 (không cột FLOAT/DOUBLE/DECIMAL trong migration module/plugin) và R17 (không UPDATE/DELETE hàng loạt trên bảng sổ, trừ chuyển sang `*_archive`).

## 0.5.138 — 2026-12-03 · Extension API 1.65.0 (không đổi)

- [ADR-053](../19-adr/ADR-053-redis-with-fallback.md) Redis/Horizon có dự phòng:
  - Driver cache `redis` là `Shared\Support\ResilientRedisStore`.
  - Redis lỗi thì cache, khoá (`withoutOverlapping`, `onOneServer`), RateLimiter và phiên Redis chạy trên store `CACHE_REDIS_FALLBACK` (mặc định `database`; để trống thì dùng store Redis gốc).
  - Cầu dao theo node, thử lại sau `CACHE_REDIS_RETRY_AFTER` giây. Hồi phục thì xoá DB cache Redis (dữ liệu cũ).
  - Kết nối Redis có `REDIS_TIMEOUT` (1 giây) và `REDIS_READ_TIMEOUT` (5 giây).
- Queue `failover` đổi thành `redis → database`, đặt bằng `QUEUE_CONNECTION=failover`.
- Lệnh mới `vani:queue:fallback-work`, scheduler chạy mỗi phút khi queue chính là Redis. Lệnh xử lý job đã rơi sang `database` và job trên Redis khi Horizon không có supervisor nào.
- `horizon:snapshot` chỉ chạy khi queue chính là Redis. Trước đây lệnh chạy cả với queue `database` và lỗi khi máy không có Redis.
- `config/horizon.php` thêm mục môi trường `'*'`. Trước đây `APP_ENV=staging` có master Horizon nhưng không có worker nào.
- `/health` báo cache `degraded` khi Redis lỗi. Thêm cảnh báo `redis.fallback`.
- `vani:security:check` cảnh báo hai cấu hình: cache Redis không có dự phòng; DB cache trùng DB của queue/phiên.
- `App\Observability\QueueWait::connection()`/`fallbackConnections()` hiểu `failover`.
- Docker staging: profile `redis` (Redis 7.4) và `HORIZON_AUTOSTART` ([production §13](../18-operations/production.md#13-staging-và-dev-bằng-docker)).

## 0.5.137 — 2026-12-03 · Extension API 1.65.0 (không đổi)

- Sửa: `php artisan optimize` trên release mới (chưa có `bootstrap/cache/vanishop-plugins.php`) dựng config/route cache trước bước `vanishop-plugins` → route cache thiếu route plugin (trang chủ theme vani-base lỗi 500 `storefront.p.vani-cms.page`), config plugin không gộp. Extension dựng cache plugin khi `optimize` bắt đầu (`CommandStarting`).
- Sửa: `Shared\Support\RouteCache::rebuildIfCached()` (cài/gỡ plugin, đổi đường dẫn Admin khi có route cache) chạy `route:cache` trong tiến trình — lệnh dựng ứng dụng mới và để lại bộ phân giải kết nối/event dispatcher tĩnh của Eloquent trỏ sang ứng dụng đó: phần còn lại của request/lệnh ghi Eloquent trên kết nối khác, ngoài transaction đang mở (DemoSeeder chờ khoá của chính mình). Giữ và trả lại hai giá trị này.
- Staging/dev bằng Docker: `compose.yaml`, `compose.dev.yaml`, `docker/` ([production §13](../18-operations/production.md#13-staging-và-dev-bằng-docker)). Production không đổi (ADR-018).

## 0.5.136 — 2026-12-03 · Extension API 1.65.0 (không đổi)

- `vani:install` cài + bật thêm plugin ở `VANI_INSTALL_PLUGINS` (`vanishop.install.plugins`) sau plugin hệ thống, theo thứ tự phụ thuộc; id không có trong `custom/plugin` → lỗi, không cài gì thêm. `PluginManager::installListed(list<string>)` mới (nội bộ Extension).
- `vani.shipping-flat-rate` 1.2.4: mặc định phí giao và ngưỡng miễn phí đọc `VANI_SHIPPING_FLAT_FEE`, `VANI_SHIPPING_FREE_OVER` (để trống = không miễn phí); không đặt thì giữ 30.000 / 500.000. Admin → Cài đặt vẫn ghi đè.
- `.env.example` ghi cấu hình mở bán SME đã duyệt (go-live-sme O1).

## 0.5.135 — 2026-12-03 · Extension API 1.65.0 (không đổi)

- [ADR-052](../19-adr/ADR-052-sme-load-targets.md) Accepted: cấu hình `vanishop.deployment.web_nodes` (`VANI_WEB_NODES`, mặc định 1). Một node: `vani:security:check` không khuyên Redis cho queue/cache/session, chỉ cảnh báo `QUEUE_CONNECTION=sync`, `CACHE_STORE=array`, `SESSION_DRIVER=array`; `vani:production:check` cảnh báo cache trang chỉ khi store `array`. Nhiều node: giữ các cảnh báo khuyên Redis như trước.
- `vani:production:check --runtime`: kiểm tra `horizon` đổi tên thành `queue_worker`. Queue `redis` vẫn yêu cầu Horizon đang chạy; queue `database` đạt khi không job sẵn sàng nào chờ quá `VANI_ALERT_QUEUE_WAIT` (trước đó mọi queue khác `redis` đều fail, chặn deploy một node). Script deploy đọc khoá `checks.horizon` từ `--json` phải đổi sang `checks.queue_worker`.
- Cảnh báo `queue.wait` đo cả queue `database` (job sẵn sàng lâu nhất chưa worker nhận) qua `App\Observability\QueueWait`; trước đó chỉ chạy với Redis/Horizon nên worker `queue:work` chết không ai được báo.

## 0.5.134 — 2026-12-02 · Extension API 1.65.0 (không đổi)

- `window.vani.request(method, url, data, options)` (theme vani-base) nhận thêm `options`: `as` (`'json'` | `'text'`), `signal`, `timeout`, `headers`, `keepalive`, `redirect`, `csrf: false`; GET nhận `data` làm query string; tự gắn `X-Vani-Locale`. Lỗi HTTP chỉ đọc JSON khi phản hồi là JSON. Không dùng axios (đánh giá: +13–14 KB gzip, gần gấp đôi JS storefront, không hỗ trợ `keepalive`). Hợp đồng: [storefront §5](../14-storefront/storefront.md).
- Theme: checkout (tính lại báo giá), danh sách (lọc/phân trang), gợi ý tìm kiếm, phường/xã, menu danh mục mobile, giá thành viên chuyển sang `request` — chỉ `/_vani/phien` còn gọi `fetch` trực tiếp.
- `vani.wishlist` 1.5.3: thêm/bỏ, gộp danh sách và xem trước của khách vãng lai qua `window.vani.request` — hết phiên (419) tự lấy token mới và thử lại (trước đó hỏng im lặng). `vani.recently-viewed` 1.0.1, `vani.pricing-campaign` 0.1.9: đọc API qua `window.vani.request`. Theme không có `window.vani.request` → plugin bỏ qua phần tải dữ liệu.

## 0.5.133 — 2026-12-02 · Extension API 1.65.0 (không đổi)

- `Cart\Contracts\CartLineUpdater::updateLineWithDetails(CartKey, int $lineId, int $quantity): CartLineUpdate` mới (dữ liệu `CartLineUpdate`: giỏ sau khi đổi, dòng, số lượng trước khi đổi; 0 = xoá dòng như `CartLineRemover`): đổi số lượng trên giỏ Blade không còn dựng giỏ trước khi sửa chỉ để lấy số lượng cũ (§6b L96). `CartLineRemover` (thêm ở 0.5.132, chưa ghi) cũng nằm trong public API.
- Mọi thao tác sửa giỏ (`Carts::addLine`, `updateLine`, `select`…) khoá và kiểm quyền giỏ trong cùng một lần đọc (`FOR UPDATE`): giỏ không tồn tại/sai token trong lúc sửa ném `CartRejected::notFound` (trước đó có thể là `ModelNotFoundException`).
- Giỏ Blade: thêm vào giỏ, đổi số lượng, chọn dòng trả JSON từ giỏ vừa sửa — không đọc lại giỏ của khách và giỏ theo `public_id`.
- `vani.coupon-code` 0.1.5: không đặt hạn cache trang theo mốc mã công khai khi cache trang tắt. `vani.storefront-extras` 1.9.2: bỏ khối "Đã xem" và thanh "Đã xem" ở giỏ (chuyển sang plugin riêng). Hai plugin đổi code mà chưa tăng version.

## 0.5.132 — 2026-12-02 · Extension API 1.65.0

- `Cart\Contracts\Carts::voucherCodes(CartKey): list<string>` mới: mã đang gắn với giỏ, không dựng giỏ (một truy vấn). Đặt hàng (`POST /thanh-toan`) không còn dựng giỏ ngoài khoá: kiểm tra còn giỏ bằng `NativeCart::exists()`, ô mã trống không ghi lại giỏ (§6b L95). **Plugin cần cập nhật** nếu tự cài `Carts` (không có plugin nào trong repo).
- `Order`, `OrderLine`, `Payment` liệt kê `$fillable` thay `$guarded` (không đọc danh sách cột từ CSDL ở mỗi request đặt hàng); cột mới của các bảng này phải thêm vào `$fillable` (có test).

## 0.5.131 — 2026-12-02 · Extension API 1.64.0 (không đổi)

- Trang checkout (`GET /thanh-toan`, middleware `vani.read-only`) và lượt tính lại báo giá (POST `action=quote`) chạy trong `ReadOnlyRequest` (§6b L94): giỏ, khuyến mãi đang bật, voucher tra một lần mỗi request.

## 0.5.130 — 2026-12-02 · Extension API 1.64.0

- `Promotion\Contracts\Data\PromotionContext::VOUCHER_LOOKAHEAD` mới: thuộc tính gợi ý các mã sắp tính thử trong cùng request — engine tra voucher của cả danh sách một lần (ví mã trang giỏ, §6b L93). `Checkout\Contracts\Data\TotalsContext::withAttributes(array)` mới.
- `Shared\Context\ReadOnlyRequest` (nội bộ Core, scoped): phạm vi request chỉ đọc — trang/API GET qua cache trang, `GET /gio-hang`, `/_vani/phien` (middleware `vani.read-only`). Trong phạm vi, giỏ theo `public_id`, khuyến mãi đang bật, voucher theo mã và lượt dùng của khách tra một lần mỗi request.

## 0.5.129 — 2026-12-02 · Extension API 1.63.0

- `Cart\Contracts\Carts::revision(CartKey): ?int` thay `isOpen()` (thêm ở 0.5.127): phiên bản của giỏ còn dùng được (null = không tồn tại, sai token hoặc đã đóng); mọi thay đổi giỏ tăng phiên bản. Một truy vấn, không dựng giỏ. `GET /_vani/phien` nhớ giỏ mini theo phiên bản này (§6b L92). **Plugin cần cập nhật** nếu gọi `isOpen()` hoặc tự cài `Carts` (không có plugin nào trong repo).
- `vani.pricing-campaign` 0.1.8 (cần Extension API ^1.62): chiến dịch công khai đang bật qua `SharedPageData` — mỗi lượt cache trang MISS không tra lại chiến dịch và sản phẩm của chiến dịch.

## 0.5.128 — 2026-12-02 · Extension API 1.62.0

- `Storefront\Contracts\SharedPageData` mới: `remember(string $key, Closure $compute)` — dữ liệu dựng trang công khai giống nhau ở mọi trang (menu, danh sách mã công khai…) tính một lần, các lượt cache trang MISS sau dùng lại tới lượt xoá cache trang kế tiếp, tới mốc `PublicPageExpiry` đặt lúc tính hoặc hết hạn cache trang; tag và mốc ghi lúc tính được ghi lại cho trang dùng lại (§6b L91). Chỉ lưu mảng/giá trị vô hướng (có object → `InvalidArgumentException`). Điều kiện: dữ liệu đổi thì xoá cache trang (vd. `pageCacheModels`).
- `PublicPageExpiry::capture(Request, Closure): array{0: mixed, 1: ?int}` mới: chạy closure với mốc riêng, trả mốc closure đặt.
- `Shared\Support\StoreClock::now()` theo đồng hồ Carbon (`travel()` trong test có tác dụng); kiểu trả vẫn là `DateTimeImmutable`.
- Menu storefront dựng qua `SharedPageData`. `vani.coupon-code` 0.1.4 (cần Extension API ^1.62): danh sách mã công khai và số lượt đã dùng trên trang sản phẩm qua `SharedPageData`; danh mục/bộ sưu tập của sản phẩm chỉ tra khi có mã theo phạm vi đó; bản cache trang sản phẩm hết hạn đúng lúc mã công khai bắt đầu/kết thúc.

## 0.5.127 — 2026-12-02 · Extension API 1.61.0

- `Cart\Contracts\Carts::customerCartKey(int $customerId, string $currencyCode): CartKey` mới: khoá giỏ đang mở của khách hàng (tạo nếu chưa có) mà không dựng giỏ; `Carts::isOpen(CartKey): bool` mới: giỏ còn dùng được (tồn tại, đúng token, đang mở) — một truy vấn. Thêm vào giỏ không còn dựng giỏ hai lần (§6b L90). **Plugin cần cập nhật** nếu tự cài `Carts` (không có plugin nào trong repo).
- `Inventory\Contracts\AvailabilityReader::readOnly(Closure $read): mixed` mới: trong phạm vi chỉ đọc, tồn mỗi SKU tra một lần, lần đọc sau dùng lại. Core bọc lượt render trang/API công khai (GET) — plugin đọc tồn trong lúc dựng trang (nhãn "sắp hết", thẻ liên kết) không tốn thêm truy vấn. Ngoài phạm vi (giỏ, giữ hàng) luôn đọc mới. **Plugin cần cập nhật** nếu tự cài `AvailabilityReader` (không có plugin nào trong repo).

## 0.5.126 — 2026-12-02 · Extension API 1.60.0 (không đổi)

- Các khối còn lại có thẻ sản phẩm cài `PrefetchesProductCards`: `vani.storefront-extras` 1.9.1 (bộ sưu tập nổi bật), `vani.pricing-campaign` 0.1.7 (khối chiến dịch — dùng lại danh sách chiến dịch đã nạp, không thêm truy vấn), `vani.bundles` 1.5.0 (khối combo — một truy vấn nhẹ lấy id sản phẩm của combo). Cả ba cần Extension API ^1.60.

## 0.5.125 — 2026-12-02 · Extension API 1.60.0

- `Storefront\Contracts\PrefetchesProductCards` mới: `StorefrontBlock` có thẻ sản phẩm khai báo trước `productIds(array $config, string $locale): list<int>`; Core dựng thẻ của mọi khối trên trang một lần trước khi gọi `resolve()` (§6b L66). Không bắt buộc — khối không cài vẫn chạy như cũ.
- `ProductCards::productIds(ProductFilters, string $locale): list<int>` mới: id `forFilters()` sẽ hiện; trong lượt dựng trang, `forFilters()` cùng bộ lọc dùng lại kết quả. **Plugin cần cập nhật** nếu tự cài `ProductCards` (không có plugin nào trong repo).
- `Storefront\Testing\StorefrontBlockContract` thêm kiểm tra: khối cài `PrefetchesProductCards` phải khai báo đủ mọi thẻ `resolve()` hiện.
- `vani.storefront-extras` 1.9.0 (cần Extension API ^1.60): khối bán chạy và sản phẩm theo tab khai báo trước sản phẩm; bán chạy chỉ dựng thẻ cho `limit` sản phẩm đầu (trước: 60).

## 0.5.120 — 2026-12-02 · Extension API 1.59.0

- `Shared\Contracts\PageCacheTags::SITEMAP` (`storefront:sitemap`): tag hết hạn sitemap linh hoạt; plugin đổi dữ liệu URL (vd. `vani.cms`) thêm tag này vào lượt vô hiệu hoá cache sau commit.
- `Inventory\Contracts\InventoryReservation::retain(string $key)`: bỏ hạn tự nhả của reservation khi đơn đã thu/giữ tiền; `releaseExpired(string $key)`: chỉ nhả các dòng còn quá hạn (kiểm lại trong khoá).
- Plugin tăng patch vì đổi code đợt chuyển cấu hình sang cài đặt Admin: `vani.bank-transfer`, `vani.cms`, `vani.cod`, `vani.shipping-flat-rate`, `vani.storefront-extras`, `vani.tax-vn-vat`, `vani.vietqr`, `vani.vnpay`, `vani.zalo-zns`.

## Extension API 1.58.0 — 2026-11-29

- `ShippingPromotionAction` dùng tag `vani.promotion.actions` để đề xuất giảm phí của phương thức giao đã chọn. `PromotionContext` nhận thêm phí giao, kết quả giảm tiền hàng và cờ hoãn kiểm tra voucher khi chưa có thông tin giao hàng; `PromotionResult::shippingDiscount()` trả phần giảm phí giao.
- `DescribesPromotionActionConfig` cho phép action đưa ví dụ JSON vào form của Admin. `vani.promotion-rules` dùng contract này cho `buy_x_get_y` và `free_shipping`.
- `TotalsContext` và `Totals` giữ danh sách phương thức giao từ cùng lượt tính cước. Phương thức đã chọn trong báo giá hiển thị phí sau ưu đãi.

## Extension API 1.57.0 — 2026-11-29

- Slot `vani.storefront.plp.card_badges.right` nhận dữ liệu thẻ sản phẩm và đặt nhãn hoặc nút bấm ở góc trên bên phải ảnh. Wishlist dùng slot này cho nút tim trên thẻ.

## Extension API 1.56.0 — 2026-11-29

- Slot `vani.storefront.pdp.badges` nhận dữ liệu `ProductViews::detail` để plugin thêm nhãn dưới tên sản phẩm.

## 0.5.119 — 2026-11-28 · Extension API 1.55.0

- `Pricing\Contracts\ListPriceReader` (`forVariants`, `listId`): giá niêm yết theo variant cho plugin tính giá khuyến mãi của bảng giá mình quản lý (`vani.pricing-campaign`); đổi giá niêm yết → `PriceChanged` của bảng `base`. Owner duyệt 2026-11-28.

## 0.5.118 — 2026-11-28 · Extension API 1.54.0

Đợt 3 B4 — campaign do plugin quản lý:

- `Campaigns::sync(owner, key, ManagedCampaign)`, `remove`, `ids` (experimental) + DTO `ManagedCampaign` (tên, `draft`/`active`/`stopped`, lịch, lịch lặp, khuyến mãi và bảng giá thành viên — gồm bảng giá do chính plugin quản lý). Core ghi lịch + trạng thái xuống thành viên như campaign của Admin; báo cáo `Campaigns::usage` có mã bảng giá của campaign (kể cả bảng giá của plugin).
- `campaigns.managed_by/managed_key/managed_route`. Admin → Campaign: nhãn "Plugin", bấm dòng mở màn hình của plugin; sửa/kích hoạt/dừng/xoá bị chặn (`campaign_managed`).
- `PriceListSchedule::describe(ids)` (giữa module): mã và plugin quản lý của bảng giá.

## 0.5.117 — 2026-11-28 · Extension API 1.53.0

Đợt 3 B3 — suất giá (flash sale N suất, mỗi khách tối đa M):

- Contract mới `Pricing\Contracts\PriceQuotas` (`define`, `status`, `check`, `consume`, `revert`, `release`) + DTO `PriceQuotaRule` (phạm vi `list` / `product` / `variant`, suất tổng, giới hạn mỗi khách), `PriceQuotaStatus`; `QuotaLine`, `QuotaViolation` (giữa module); lỗi `PriceQuotaExceeded` (`pricing.quota_exceeded`, 409).
- Bảng `price_quotas`, `price_quota_customers`, `price_quota_usages`. Hết suất, hoặc khách đã mua đủ giới hạn → mức giá đó không tham gia giải giá (giá về giá thường).
- Checkout: giỏ vượt suất còn lại / giới hạn mỗi khách → chặn đặt đơn (issue `price_quota`, câu báo số còn mua được); trừ suất bằng UPDATE có điều kiện trong transaction đặt hàng (vừa hết → rollback). Huỷ đơn hoàn suất, huỷ một phần hoàn theo số lượng (Pricing nghe `OrderCancelled`, `OrderLinesCancelled`).
- `ManagedPriceList::$quotas` (null = giữ suất hiện có): `ManagedPriceLists::sync` định nghĩa suất; suất cùng phạm vi giữ số đã bán.

## 0.5.116 — 2026-11-28 · Extension API 1.52.0

Đợt 3 B2 — lịch lặp theo tuần (sale cuối tuần, khung giờ vàng):

- Value object `Shared\Domain\Schedule\WeeklySchedule` (tối đa 3 khung: ngày trong tuần + giờ `HH:MM` theo giờ cửa hàng, qua nửa đêm được): `fromArray`, `isValid`, `isOpenAt`, `nextBoundaryAfter`. Rule form `Shared\Http\Rules\WeeklyScheduleRule`, component Admin `@admin/Components/WeeklyScheduleInput.vue`.
- `price_lists.recurrence`, `promotions.recurrence`, `campaigns.recurrence`. Bảng giá ngoài khung không tham gia giải giá (`PriceListPriorityStrategy`); `PriceListSchedule::nextChangeAfter` gồm mốc mở/đóng của lịch lặp (cache trang hết hạn đúng lúc); trạng thái bảng giá mới `outside_window` ("Ngoài khung giờ"). `Promotion::isRunningAt` xét lịch lặp.
- Campaign ghi lịch lặp xuống khuyến mãi và bảng giá thành viên. `PriceListSchedule::schedule(..., ?WeeklySchedule $recurrence = null)` (giữa module).
- `ManagedPriceList::$recurrence`, `ManagedPromotion::$recurrence` (named, mặc định null).
- Admin: ô "Chỉ chạy theo khung giờ trong tuần" ở form bảng giá (trừ giá niêm yết), khuyến mãi, campaign.

## 0.5.115 — 2026-11-28 · Extension API 1.51.0

Đợt 3 của kế hoạch `vani.pricing-campaign` — B1 (Owner duyệt 2026-11-27):

- Contract mới `Pricing\Contracts\ManagedPriceLists` (`sync`, `remove`, `lists`) + DTO `ManagedPriceList` (tên, `sale`/`member`, bật/tắt, giá theo variant, ưu tiên, nhóm khách, lịch, route sửa): plugin đồng bộ bảng giá của mình qua cùng đường ghi với Admin (lịch sử giá, audit, `PriceChanged`, cache trang). Giá thấp hơn mức trần giảm so với giá niêm yết bị từ chối. Mã bảng giá cố định theo (plugin, khoá), vd. `vani-pricing-campaign-7`.
- `price_lists.managed_by/managed_key/managed_route`. Admin → Bảng giá: nhãn "Plugin", bấm dòng mở màn hình của plugin, trang làm việc chỉ xem; sửa/xoá/đổi giá/áp hàng loạt bị chặn. Bảng giá của plugin không hiện ở "Đưa vào bảng giá…" và không gắn được vào Campaign (`PriceListSchedule::schedulable`).

## 0.5.114 — 2026-11-27 · Extension API 1.50.0

Đăng ký tài khoản khách có cài đặt xác minh (Admin → Cài đặt → Bán hàng & thuế → "Xác minh khi khách đăng ký": Không / Email / OTP) — [customer](../03-domains/customer.md).

- **Phá vỡ:** `CustomerSessions::register(email, password, fullName, phone, marketingEmail, ip, device)` — thêm SĐT (bắt buộc), trả `status` (`registered` kèm `session` | `verify_email` | `verify_otp`), `phone`, `channel`. Mới: `CustomerSessions::verifyRegistrationOtp(phone, code, device)`.
- `RegisterRequest` bắt buộc `phone`. `OtpPurpose::Register`. `CustomerRejected::phoneTaken()` (`customer.phone_taken`, 409), `registrationExpired()` (`customer.registration_expired`, 422).
- Storefront API: `POST /auth/register` trả **201** + phiên khi tự chấp nhận (`meta.status = registered`), **202** `data.status` = `verify_email` | `verify_otp`; mới `POST /auth/register/verify-otp`. Blade: ô SĐT ở form đăng ký, trang nhập mã `/tai-khoan/dang-ky/nhap-ma` (`/en/account/register/code`).
- Plugin gửi OTP (`OtpSender`): nhận thêm mục đích `register`; Core chỉ dùng kênh tới được SĐT cho mục đích này (gọi với `CustomerContact` không có email).
- Hồ sơ khách vãng lai trùng email/SĐT chỉ được nhận khi khách đã chứng minh đúng thứ đó (cả ở chế độ "Không").

## 0.5.113 — 2026-11-27 · Extension API 1.49.0

Hai bổ sung cho ví voucher của `vani.coupon-code` (Owner duyệt 2026-11-27):

- `Storefront\Contracts\CurrentCart::customerId()` — khách đang đăng nhập của request storefront (null = vãng lai), cho slot/trang web của plugin.
- `Checkout\Contracts\Data\VoucherPreviewResult::$attached` (named, mặc định false) — mã đang gắn với giỏ.

## 0.5.112 — 2026-11-27 · Extension API 1.48.0

- Storefront API: schema `cart-vouchers.json` và `quote.v1.json` khai báo trường `message` của `rejected_vouchers[]` (đã trả từ 0.5.109, schema thiếu). Không đổi hành vi.

## 0.5.111 — 2026-11-27 · Extension API 1.48.0

- `Storefront\Contracts\CurrentCart::currentKey()` — khoá giỏ của người đang mua trong request web (phiên khách vãng lai hoặc giỏ của khách đăng nhập); null khi chưa có giỏ dùng được, không tạo giỏ. Cho slot/trang web của plugin cần tính trên giỏ (ví voucher `vani.coupon-code`). Owner duyệt 2026-11-27.

## 0.5.110 — 2026-11-27 · Extension API 1.47.0

Hai contract đọc cho `vani.coupon-code` (Owner duyệt 2026-11-27). Không đổi hành vi hiện có.

- `Catalog\Contracts\CategoryDirectory::idsForProducts(productIds)` — id danh mục của từng product kèm mọi danh mục cha, một truy vấn cho cả giỏ (rule `in_categories` của `vani.promotion-rules`).
- `Customer\Contracts\CustomerDirectory` — `search(query)` (SĐT chuẩn hoá / email / tên, khách đang hoạt động), `summaries(ids)`, `customerIds(groupId?, tag?, afterId, limit)` theo lô keyset (phát mã riêng cho nhóm/tag) + DTO `CustomerSummary`.

## 0.5.109 — 2026-11-27 · Extension API 1.46.0

Nâng Promotion cho mã giảm giá của plugin (`vani.coupon-code`, đặc tả `vanishop-plugins/CouponCode/SPEC.md`). **Đổi hành vi:** trần giảm (Cài đặt → Bán hàng & thuế, VN 50%) tính theo **giá gốc** của dòng — dòng đang bán giá sale/thành viên (có giá gạch) đã dùng một phần trần, khuyến mãi chỉ giảm thêm tới trần (trước: tính trên giá đang bán, flash sale −50% + mã −50% = −75%).

- **Lượt dùng mỗi khách:** `promotions.usage_limit_per_customer` (Admin: "Lượt dùng mỗi khách"); bộ đếm `promotion_customer_usages` tăng bằng UPDATE có điều kiện trong `PromotionEngine::recordUsage`, hoàn trong `revertUsage`. Khách vãng lai đếm theo khách Checkout giải từ SĐT lúc đặt đơn. Lý do từ chối mới `customer_limit`; `PromotionUnavailable::customerLimitReached()` (mã lỗi `promotion.customer_limit_reached`).
- **Voucher gán khách:** `vouchers.customer_id`; khách khác hoặc chưa đăng nhập nhận lý do `not_owner`. Contract mới `Promotion\Contracts\Vouchers` (`create`, `generate`, `ofPromotion`, `forCustomer`, `setActive`, `remove`) + DTO `VoucherData`.
- `ManagedPromotion`: thêm `requiresVoucher`, `usageLimitPerCustomer` (named, mặc định như cũ). `ManagedPromotions::usage(owner)` → `ManagedPromotionUsage` (lượt, tổng giảm). Admin → Khuyến mãi hiện danh sách voucher (chỉ xem) của khuyến mãi do plugin quản lý.
- `percent_off`: cấu hình `max_amount` (giảm tối đa, minor unit) — kẹp tổng giảm của khuyến mãi, chia theo tỷ trọng dòng.
- `PromotionLine`: thêm `compareAt`, `priceListCode` (named), `isDiscounted()`, `referenceSubtotal()`. Checkout và kiểm tra lại khi huỷ một phần truyền giá gốc/bảng giá của dòng.
- `VoucherRejection`: thêm `hint`, `shortfall` (PluginApi). Interface tuỳ chọn mới `ExplainsIneligibility` cho rule: giải thích vì sao giỏ chưa đạt (`Ineligibility` — câu cho khách, số tiền còn thiếu); Core gọi khi voucher bị từ chối vì rule đó.
- **Checkout:** contract mới `Checkout\Contracts\VoucherPreview::forCart(CartKey, codes)` → `VoucherPreviewResult` (giảm của mã, tổng giảm của giỏ, lý do) — tính thử từng mã một mình, không đổi mã của giỏ (ví voucher, "chọn mã tốt nhất"). `TotalsContext::withVoucherCodes()`.
- **Storefront API:** `meta.rejected_vouchers[]` (PUT `carts/{cart}/vouchers`) và `rejected_vouchers[]` của quote có thêm `message` (câu cho khách, ưu tiên gợi ý của rule). Câu mới cho `customer_limit`, `not_owner`.

## 0.5.108 — 2026-11-27 · Extension API 1.45.0

Sửa giá, kéo thả Builder và các thao tác Admin nhỏ khác làm mới cache trang **ngay** (trước: chờ lô mỗi phút, hoặc hơn 2 phút khi không có cron). Request web của nhân viên gom ≤ 200 tag thì xoá ngay trước khi gửi response; sửa hàng loạt, job, lệnh, request của khách vẫn theo lô ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md) sửa đổi §4). Không đổi API cho plugin hay hợp đồng Storefront API.

## 0.5.107 — 2026-11-27 · Extension API 1.45.0

Củng cố cache trang theo tình huống vận hành ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md)). Không đổi API cho plugin hay hợp đồng Storefront API.

- Bật/tắt/nâng cấp/gỡ plugin và lệnh deploy (`optimize`, `view:*`, `config:*`, `cache:clear` từ CLI) xoá ngay cache trang.
- Plugin lỗi hoặc đang bị ngắt (circuit breaker) khi render: trang không được lưu.
- Chỉ lưu trang có query thuộc `vanishop.storefront.page_cache.query_params`. **Plugin có trang công khai dùng tham số query riêng** cần thêm tham số vào cấu hình này, nếu không trang có tham số đó không được cache. Tham số theo dõi (`utm_*`…) bị gỡ khỏi request trước khi render.
- Khoá cache phân biệt http/https; API `products?ids=` không lưu.
- Store cache lỗi: trang vẫn phục vụ (`cache_error`). Lô xoá lỗi giữa chừng không mất tag.
- `vani:production:check`: cảnh báo cache trang dùng store `file`/`array`.
- Bản cache trang hết hạn theo mốc `expires_at` đã tính lúc lưu (không chỉ TTL của store); thời gian theo `now()` thống nhất. Đã chạy toàn bộ test với `CACHE_STORE=redis`.

## 0.5.106 — 2026-11-27 · Extension API 1.45.0

Trang giỏ dựng giỏ một lần mỗi request: trang giỏ, xem trước mã giảm giá và báo giá checkout trước đây mỗi nơi dựng lại giỏ (dòng, biến thể, giá, tồn, ảnh) — 3 lần trên dev (71 truy vấn, 54 trùng). `Carts::view()`/`forCustomer()` ghi nhớ giỏ đã dựng theo `lock_version` (mọi thay đổi giỏ đều tăng) + trạng thái + khách + ngôn ngữ + phút; sửa giỏ và khoá giỏ để đặt hàng vẫn dựng mới. Không đổi API cho plugin hay hợp đồng Storefront API.

## 0.5.105 — 2026-11-27 · Extension API 1.45.0

Bớt truy vấn trùng khi trang công khai chưa có cache. Trang chủ dữ liệu demo, store `database`: ngay sau "Xoá cache" 221 → 142 truy vấn (trùng 113 → 6); lượt MISS thường 136 → 123 (trùng 8 → 1). Không đổi API cho plugin hay hợp đồng Storefront API.

- Phiên bản tag cache trang chưa có (sau xoá cache, tag mới): ghi một lần cho cả trang thay cho một `insert` + một `select` mỗi tag.
- Cài đặt: khoá phiên bản cache đọc một lần mỗi request, không mỗi namespace.
- Trong một request: cây danh mục (layout + trang danh mục), giá trị tuỳ chọn kèm bản dịch (các khối sản phẩm), model ảnh (`MediaUrls` và `MediaDirectory` dùng chung) chỉ tra một lần; lưu/xoá danh mục hoặc ảnh thì quên bản đã nhớ.

## 0.5.104 — 2026-11-27 · Extension API 1.45.0

Nút **Xoá cache** ở Admin → Cài đặt (quyền `settings.manage`): xoá store cache mặc định như `cache:clear`, giữ store `durable`, báo CDN xoá toàn bộ cache trang ([operations §5](../18-operations/operations.md)). Không đổi API cho plugin hay hợp đồng Storefront API.

## 0.5.103 — 2026-11-27 · Extension API 1.45.0

Dọn nốt phần cache ([§6b](../20-roadmap/reference-parity-refactor.md) L59, L61, L70). Không đổi API cho plugin hay hợp đồng Storefront API.

- Sitemap, khối bán chạy (`vani.storefront-extras` 1.8.1), menu CMS (`vani.cms` 1.9.1) dùng `Cache::flexible` (phục vụ bản cũ, tính lại nền) — hết hạn không làm nhiều request tính lại cùng lúc.
- Cache plugin đang bật, đường dẫn Admin, kết quả health plugin có hạn 1 ngày thay cho `forever`.
- Test: `TestCase` xoá file cache plugin của môi trường test sau mỗi test (plugin test đã bật không lọt sang test khác).

## 0.5.102 — 2026-11-27 · Extension API 1.45.0

Storefront API dùng chung cache trang ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md) đợt 4, [§6b](../20-roadmap/reference-parity-refactor.md) L60). Không đổi API cho plugin; hợp đồng Storefront API giữ nguyên trường, chỉ thêm header.

- GET `categories`, `brands`, `collections/{slug}`, `products`, `products/{slug}`, `store`, `menus/{location}`, `pages/home`: khách vãng lai nhận bản cache (cùng tag với trang HTML, xoá theo lô ~1 phút), header `X-Vani-Cache`, `ETag` (gửi `If-None-Match` → `304`), `Vary: Accept-Encoding, X-Vani-Locale`. Có `Authorization` hoặc khách đăng nhập qua phiên cùng nguồn: không dùng bản chung.
- `VANI_PAGE_CACHE=cdn`: thêm `Cache-Control: public, s-maxage` + `Cache-Tag` khi giá công khai.
- Plugin enricher trên `product`/`product_card`: dữ liệu trả về được cache cho mọi khách vãng lai — không trả dữ liệu theo khách (đã là quy tắc của trang HTML).

## 0.5.101 — 2026-11-27 · Extension API 1.45.0

Cache trang công khai trong ứng dụng, xoá theo tag ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md) đợt 1–3, [§6b](../20-roadmap/reference-parity-refactor.md) L62–L65). Thêm vào API cho plugin (tăng minor, đều `experimental`).

- **Mặc định đổi:** `VANI_PAGE_CACHE` nhận `app` (mặc định) | `cdn` | `off` (trước là `true`/`false`). `app`: trang công khai chạy **không phiên** ở mọi cửa hàng (trước chỉ khi bật CDN), HTML lưu trong ứng dụng; phần riêng của khách tải bằng JS qua `/_vani/phien`. Quy tắc "view và slot trên trang công khai không đọc phiên" ([storefront §5](../14-storefront/storefront.md)) nay áp dụng cho mọi cửa hàng. `off` giữ hành vi có phiên cũ.
- `Shared\Contracts\PageCacheTags` mới (bộ gom tag của request): `add(...$tags)`, `products($ids)`, `uncacheable($reason)`; hằng `CATALOG_LISTING`, `CATALOG_TAXONOMY`, `EVERYTHING`. Khối/slot hiển thị dữ liệu riêng của plugin ghi tag có tiền tố mã plugin; nội dung phụ thuộc request (vị trí, A/B, giờ thực, cookie) gọi `uncacheable()`.
- `Shared\Contracts\PageCacheInvalidator` mới: `invalidate(...$tags)` (lô kế tiếp, ~1 phút; trong transaction thì sau commit), `invalidateNow(...$tags)`, `flush()`.
- `Shared\Events\PageCacheTagsInvalidated` mới (`tags`, `everything()`): phát sau mỗi lần xoá — plugin CDN (L4) nghe để xoá ở edge.
- `PluginServiceProvider::pageCacheModels(array $models, ?Closure $tags = null)` mới: lưu/xoá bản ghi của các model này thì cache trang hết hiệu lực trong lô kế tiếp (mặc định toàn bộ).
- Core tự ghi tag: `CatalogReader` (sản phẩm, danh mục, bộ sưu tập, thương hiệu, `catalog:listing`, `catalog:taxonomy`), `Settings` (`settings:{namespace}`), Builder (`builder:home`), menu (`menu:{vị trí}`). Plugin đọc dữ liệu Core qua các contract này không cần ghi thêm.
- `PublicPageExpiry::limit()` nay cũng giới hạn hạn của bản cache trong ứng dụng (trước chỉ header CDN).
- Plugin cập nhật: `vani.cms` 1.9.0, `vani.lookbook` 1.3.0, `vani.bundles` 1.4.0, `vani.size-chart` 1.2.0 (cần Extension API ^1.45) khai báo model bằng `pageCacheModels`.

## 0.5.100 — 2026-11-26 · Extension API 1.44.0

Trang chủ chậm, lặp truy vấn: mỗi khối sản phẩm gọi API danh sách đầy đủ (đếm tổng, facet, metadata bộ lọc) rồi nạp lại sản phẩm lần hai để dựng thẻ. Trang chủ dữ liệu demo: 207 → 105 truy vấn, truy vấn trùng hẳn 185 → 2. Thêm vào API cho plugin (tăng minor).

- `CatalogReader::productIds(ProductFilters, string $locale)` mới: chỉ id sản phẩm của trang theo bộ lọc + sắp xếp, cùng thứ tự `searchProducts` — không đếm tổng, không facet, không nạp sản phẩm. Hook `vani.catalog.listing.query` vẫn áp dụng.
- `ProductCards::forFilters(ProductFilters, string $locale)` mới: thẻ sản phẩm theo bộ lọc (tìm id rồi dựng thẻ). Ẩn giá thì bỏ lọc/sắp xếp theo giá như trang danh sách. Khối `product_grid` của Core dùng cách này.
- Trong một request: danh sách kho giao online (`OnlineLocations`, lưu/xoá kho thì tra lại), thương hiệu và loại tuỳ chọn của thẻ sản phẩm chỉ tra một lần.
- `vani.storefront-extras` 1.8.0 (cần Extension API ^1.44): khối theo nguồn (mới nhất, danh mục, bộ sưu tập, thương hiệu, tab sản phẩm) dùng `ProductCards::forFilters` — trước đây nạp sản phẩm hai lần.
- `vani.cms` 1.8.0: khối "Bài viết mới" nạp sẵn danh mục bài viết (hết N+1); menu header/footer đọc cache một lần mỗi request.

## 0.5.99 — 2026-11-26 · Extension API 1.43.0

Rà soát cache ([reference-parity §6b](../20-roadmap/reference-parity-refactor.md) L57, L58). Không đổi API cho plugin hay hợp đồng Storefront API.

- Store cache `durable` (bảng `cache_durable`, `CACHE_DURABLE_STORE`): token đăng ký, xác minh email, đặt lại mật khẩu, state đăng nhập mạng xã hội, bản xem trước khi nhập file và tiến độ thao tác hàng loạt không còn mất khi Redis cache allkeys-lru đẩy khoá ra hay khi `cache:clear`. Lệnh `vani:cache:prune-durable` (mỗi giờ) dọn dòng hết hạn. Cần chạy `migrate`.
- Cài đặt cửa hàng (`Settings`) cache theo namespace với khoá có phiên bản; lưu cài đặt hoặc `migrate` đổi phiên bản sau commit. Plugin ghi cài đặt phải đi qua `Settings::set()`/`forget()` — ghi thẳng bảng `settings` ngoài migration sẽ không được thấy tới khi cache đổi phiên bản.

## 0.5.98 — 2026-11-26 · Extension API 1.43.0

Poster video và video Thư viện trong gallery sản phẩm ([reference-parity §6b](../20-roadmap/reference-parity-refactor.md) L24). Thêm vào API cho plugin (tăng minor). Không chuyển mã video, không thêm phụ thuộc (Owner chọn chụp poster bằng trình duyệt).

- `media.poster_media_id`: khi tải video lên Thư viện ảnh, trình duyệt chụp một khung hình (canvas) và gửi `POST /{admin}/media/items/{id}/poster`; poster là một ảnh trong Thư viện, ghi nhận "đang dùng" bởi video (không xoá riêng được), xoá video thì xoá theo. Lưới/xem trước Thư viện và ô chọn ảnh hiện poster. Video tải qua đường khác (API, nhập file) chưa có poster.
- `MediaUrls::poster(int $videoMediaId, $size, $group)` mới.
- Gallery SKU nhận video từ Thư viện (ô ảnh của sản phẩm, ma trận biến thể, gán hàng loạt). Storefront API `product.v1` `media.gallery[]` thêm `kind` (`image`/`video`) và `poster_url`; `thumb_url` có thể null với video chưa có poster. Ảnh thẻ sản phẩm, ảnh swatch bỏ qua video (dùng ảnh đầu tiên, hoặc poster). Theme `vani-base`: PDP hiện `<video controls poster>`, lightbox chỉ gồm ảnh.
- `vani.storefront-extras` 1.7.0: Video hero chưa chọn poster thì dùng poster của video Thư viện.

## 0.5.97 — 2026-11-26 · Extension API 1.42.0

Gợi ý nhập lại và hàng bán chậm ([reference-parity §6b](../20-roadmap/reference-parity-refactor.md) L41, một phần). Thêm vào API cho plugin (tăng minor).

- Contract mới `Inventory\Contracts\StockOverview::stockedVariants()`: duyệt SKU đang bán còn tồn bán được online theo lô id, từ read model lưới tồn (không nạp mọi SKU).
- `vani.reports` 1.6.0: báo cáo **Gợi ý nhập lại** (`reorder-suggestions` — đủ bán thêm một kỳ bằng kỳ đang xem, trừ tồn bán được và hàng đang về) và **Hàng bán chậm** (`slow-movers` — cần hơn 90 ngày mới bán hết hoặc không bán được trong kỳ). Bỏ qua sản phẩm không theo dõi tồn.

## 0.5.96 — 2026-11-26 · Extension API 1.41.0

Xoá tài khoản khách bằng mã một lần ([reference-parity §6b](../20-roadmap/reference-parity-refactor.md) L40). Thay đổi API cho plugin (tăng minor).

- `CustomerAccounts::requestDeletionCode()` mới; `CustomerAccounts::deleteAccount(int $customerId, ?string $password = null, ?string $code = null)` nhận mật khẩu **hoặc** mã. Mã dùng mục đích `OtpPurpose::DeleteAccount`: gửi qua email trên hồ sơ — thư riêng "Mã xác nhận xoá tài khoản" — hoặc kênh OTP của plugin (SMS/ZNS) khi tài khoản chưa có email; tài khoản chỉ có email (không SĐT) cũng nhận được mã. Không có kênh gửi → `customer.otp_unavailable`.
- Storefront API `POST /me/delete/code`; `POST /me/delete` nhận `password` hoặc `code`. Web: trang xoá tài khoản của khách chưa có mật khẩu (OTP/mạng xã hội) gửi mã và nhập mã ngay, không phải đặt mật khẩu trước (`/tai-khoan/xoa/gui-ma`).

## 0.5.95 — 2026-11-26 · Extension API 1.40.0

Lợi nhuận sau trả hàng và phí giao ([reference-parity §6b](../20-roadmap/reference-parity-refactor.md) L43). Thêm vào API cho plugin (tăng minor).

- `OrderStatistics::placedOrderDays()` (đơn không huỷ đặt trong kỳ, theo lô id kèm ngày đặt theo múi giờ) và `OrderStatistics::unitCostsAtSale()` (giá vốn lúc bán theo dòng đơn).
- `ReturnStatistics::byOrders()`: đổi/trả theo đơn gốc (mọi yêu cầu trừ bị từ chối/huỷ, bất kể tạo lúc nào), dòng có cờ đã nhập lại kho, phí ship trả hàng cửa hàng chịu.
- `DeliveryStatistics::carrierFees()`: phí hãng thực tế theo đơn và số kiện chưa có phí.
- `vani.reports` 1.5.0: báo cáo mới **Lợi nhuận sau trả hàng và phí giao** (`net-profit-by-day`) theo ngày đặt — doanh thu có giá vốn, giá vốn, tiền hoàn, giá vốn hàng trả về kho, phí hãng, ship trả hàng, lợi nhuận ròng, tỷ lệ trả theo kỳ bán của đơn gốc; báo số kiện chưa có phí hãng và tiền hoàn của dòng thiếu giá vốn.

## 0.5.94 — 2026-11-26 · Extension API 1.39.0

Trang sâu của danh sách Admin lớn ([reference-parity §6b](../20-roadmap/reference-parity-refactor.md) L54, Owner chọn deferred join, giữ phân trang theo số trang). Không đổi API cho plugin.

- `Shared\Support\DeferredPage::paginate()`: lấy id của trang bằng cùng truy vấn nhưng chỉ chọn khoá chính (index phủ), rồi nạp đủ dòng của trang — thay `->paginate()` ở danh sách đơn, thanh toán, vận đơn, đổi trả, khách hàng. Cùng kết quả và thứ tự; nhảy thẳng tới trang bất kỳ vẫn được.
- Danh sách đơn: tổng số lấy từ số đếm theo bước (không đếm cả bảng lần thứ hai); khi không lọc, phần đơn đã kết thúc trong tổng có thể trễ tối đa 60 giây như thẻ đếm.

## 0.5.93 — 2026-11-26 · Extension API 1.39.0

Số đếm lớn không quét bảng ở mỗi request ([reference-parity §6b](../20-roadmap/reference-parity-refactor.md) L56). Không đổi API cho plugin.

- Danh sách đơn Admin, không lọc: số đơn của bước đã kết thúc (`completed`, `cancelled`) lấy từ cache tối đa 60 giây; các bước đang xử lý đếm trực tiếp. Có lọc thì đếm trực tiếp như cũ. Ô "Việc cần làm" chỉ đếm hàng đợi cần xử lý.
- Trang danh sách sản phẩm: tổng số và facet (thuộc tính, thương hiệu, tuỳ chọn, khoảng giá) cache 10 phút theo bộ lọc, khoá kèm phiên bản read model (`ListingCacheVersion` — tăng khi `ProductListingProjector` dựng lại, giá niêm yết hoặc còn hàng đổi, xoá giá trị thuộc tính): đổi dữ liệu là số đếm mới ngay. Danh sách id của trang không cache. Sản phẩm hẹn giờ vào/ra trong số đếm trễ tối đa một phút.

## 0.5.92 — 2026-11-26 · Extension API 1.39.0

Trang bảng giá không còn nạp mọi SKU ([reference-parity §6b](../20-roadmap/reference-parity-refactor.md) L55). Phá vỡ API cho plugin (giai đoạn dev, tăng minor).

- Read model SKU của Pricing `price_variant_index` (thứ tự hiển thị, trạng thái, văn bản tìm; listener `SyncPriceVariantIndex` theo `ProductListingProjected`, dựng toàn bộ bằng `vani:catalog:rebuild-listing`). Trang làm việc của bảng giá (lọc, đếm, phân trang), tìm SKU để thêm, lịch sử giá, "SKU chưa có giá niêm yết" ở Tổng quan giá đều bằng SQL.
- Helper `Catalog\Contracts\Data\VariantIndexRows::from()` — dòng chỉ mục SKU cho read model của module khác (Pricing, Inventory dùng chung).
- **Gỡ** `VariantDirectory::searchIndex()` (nạp mọi SKU; không còn chỗ dùng). **Plugin cần cập nhật**: plugin ngoài repo dùng `search()` (có giới hạn) hoặc read model riêng.

## 0.5.91 — 2026-11-26 · Extension API 1.38.0

Chuẩn bị bảng lớn ([db-refactor G3](../20-roadmap/db-refactor.md#5-g3--chuẩn-bị-cho-bảng-lớn)). Không đổi API cho plugin. Migration gốc sửa tại chỗ — `migrate:fresh --seed` rồi `vani:catalog:rebuild-listing`.

- Lưu giữ dữ liệu (chạy hằng đêm, số tháng chỉnh ở Admin → Cài đặt → Khác): `vani:integration:prune` xoá sự kiện, outbox đã gửi, inbox đã xử lý > 3 tháng (giữ message lỗi/dead); `vani:notification:prune` xoá nhật ký gửi tin > 6 tháng; `vani:audit:archive` chuyển nhật ký thao tác > 24 tháng sang bảng mới `audit_logs_archive` (giữ id, không mất). Nhật ký nghiệp vụ (`order_events`, `shipment_events`, `return_events`, `customer_consent_events`) không đụng. Xoá theo lô id tăng dần (`Shared\Support\ChunkedPrune`).
- Lượt xem sản phẩm đếm trong cache theo (giờ, sản phẩm), `vani:catalog:flush-views` (mỗi phút) ghi dồn xuống `product_view_stats`; `--compact` (hằng đêm) gộp dữ liệu theo giờ > 30 ngày thành theo ngày. Số liệu lượt xem trễ tối đa ~1 phút.
- Lưới tồn và Tổng quan Admin đọc read model mới của Inventory `stock_grid_index` + `stock_grid_options` (listener `SyncStockGridIndex`, chạy ngay sau commit; lệnh `vani:inventory:sync-stock-grid` tính lại số bán được) — trước đây nạp mọi SKU vào bộ nhớ. Xuất file tồn đọc theo lô từ read model. Index `orders (order_status, payment_status)` thay `orders (order_status)`.
- Read replica (mặc định tắt): `DB_READ_HOST`, `sticky`; thống kê/báo cáo đọc qua kết nối `mysql_report` khi đặt `DB_REPORT_CONNECTION`. Runbook partition `stock_movements`/`price_history` ở [operations §4.1](../18-operations/operations.md).

## 0.5.90 — 2026-11-26 · Extension API 1.38.0

Sửa điểm nghẽn khi scale ([db-refactor G2](../20-roadmap/db-refactor.md#4-g2--sửa-điểm-nghẽn-khi-scale)). Thêm vào API cho plugin (tăng minor), không gỡ gì. Migration gốc sửa tại chỗ — chạy `migrate:fresh --seed` rồi `vani:catalog:rebuild-listing`.

- **Read model trang danh sách**: bảng `product_listing` (trạng thái, khung giờ, thương hiệu, `list_price_min`, `in_stock`, ngày tạo) và `product_facet_values` (`category` gồm danh mục cha, `collection`, `attribute:<id>`, `option:<mã loại>`). `ProductSearch` lọc, đếm facet và sắp xếp trên hai bảng này. Use case của Catalog ghi trong cùng transaction (`ProductListingProjector`); lệnh `vani:catalog:rebuild-listing {--product=}`.
- `products.list_price_min` chuyển sang `product_listing.list_price_min` (Pricing vẫn ghi qua `ListPrices::setMinimums`).
- Contract mới `Catalog\Contracts\ListingAvailability::setInStock()` — Inventory ghi "còn hàng" (listener `SyncListingAvailability`, hàng đợi `catalog-sync`). Event mới `Catalog\Events\ProductListingProjected` (sau commit).
- `option_values.filter_token` (ghi khi lưu giá trị; đổi mã/kiểu hiển thị của loại ghi lại). Bỏ `OptionFilterToken::SQL`.
- `product_option_values.product_id` → `product_option_id` (FK `product_options`, cascade): bỏ trục thì giá trị của trục đi theo. `Product::optionValues()` là `HasManyThrough` (chỉ đọc).
- Tìm chữ: FULLTEXT `ngram` trên `products.search_text` (MySQL; kết nối `mysql` tắt stopword) — `SearchTextMatch`; SQLite vẫn `LIKE`.
- `order_lines.product_id` (snapshot, có index) thay cho `order_lines.meta.product_id`; `OrderStatistics::topProducts`/`confirmedQuantitiesByProduct` group theo cột.
- `OrderReader::linesOf(array $orderIds)` và `OrderReader::priceBreakdowns(array $orderIds)` (theo lô). Sync API đơn (`GET /api/integration/v1/orders`) dựng payload theo lô: số truy vấn không tăng theo số đơn.
- Index `orders (customer_id, placed_at)` thay `orders (customer_id)`. Bộ lọc "cách thanh toán" ở danh sách đơn Admin lấy từ cổng đang cài + mã trên trang (không còn `select distinct payment_method`).
- **Plugin cần cập nhật**: plugin ngoài repo đọc `order_lines.meta['product_id']` chuyển sang cột `product_id`; ghi `product_option_values` dùng `product_option_id`. Plugin trong repo không phải sửa.

## 0.5.89 — 2026-11-26 · Extension API 1.37.0

Đổi tên Style → Product trong DB, model, contract và API ([ADR-050](../19-adr/ADR-050-product-replaces-style.md), [db-refactor G1](../20-roadmap/db-refactor.md#3-g1--đổi-tên-style--product)). Phá vỡ API cho plugin (giai đoạn dev, tăng minor). Không đổi hành vi.

- Bảng: `styles` → `products`, `style_*` → `product_*` (`product_translations`, `product_options`, `product_option_values`, `product_attribute_values`, `product_link_groups`, `product_link_group_items`, `product_video`, `product_view_stats`), `category_style`/`collection_style` → `category_product`/`collection_product`. Cột `style_id` → `product_id` ở mọi bảng Core và plugin; `styles.style_code` → `products.product_code`.
- Model `Style` → `Product` (`ProductTranslation`, `ProductOption`, `ProductOptionValue`, `ProductAttributeValue`, `ProductLinkGroup`, `ProductLinkGroupItem`), `StyleStatus` → `ProductStatus`, `StyleFactory` → `ProductFactory`, `StyleLinkService` / `StyleVideoService` / `StyleListPrices` → `ProductLinkService` / `ProductVideoService` / `ProductListPrices`. Quan hệ `Variant::style()` → `product()`.
- Contract: `VariantDirectory::ofStyles()` / `ofStyleCode()` → `ofProducts()` / `ofProductCode()`, `$styleId`/`$styleIds` → `$productId`/`$productIds` ở mọi contract, DTO (`VariantData::$productId`, `$productCode`…) và tham số hook (`styleIds` → `productIds`).
- Storefront API và payload ERP/import/export: `style_id`/`style_code` → `product_id`/`product_code` (schema `product.v1`, `product-card.v1` giữ `v1` vì chưa phát hành). Thuộc tính HTML `data-style-*` → `data-product-*`.
- Setting `catalog.style_code_prefix` / `catalog.style_code_digits` → `catalog.product_code_prefix` / `catalog.product_code_digits`.
- Migration gốc sửa tại chỗ (chạy `migrate:fresh --seed`): `variants` tạo thẳng với `option_key`, bỏ bảng `colors`/`sizes`/`style_colors` và cột `style_color_id`/`size_id`; `order_lines` tạo thẳng với `variant_options` (bỏ `color_name`/`size_code`); bỏ migration `add_variant_options_to_order_lines`.
- **Plugin cần cập nhật**: đã sửa trong repo `vani.bundles` 1.3.0, `vani.cms` 1.7.0, `vani.hello-world` 0.4.0, `vani.promotion-rules` 0.4.0, `vani.reports` 1.4.0, `vani.scarcity-signals` 1.1.0, `vani.size-chart` 1.1.0, `vani.storefront-extras` 1.6.0, `vani.tracking-pixels` 1.1.0, `vani.wishlist` 1.5.0 (`requires.extension_api` `^1.37`). Plugin ngoài repo đổi `style_id` → `product_id` trong migration và truy vấn.

## 0.5.88 — 2026-11-25 · Extension API 1.36.0

Đường dẫn Admin cấu hình trong Admin thay cho `.env` ([ADR-020](../19-adr/ADR-020-admin-path-no-2fa.md)).

- **Gỡ biến môi trường `VANI_ADMIN_PATH`.** Đường dẫn Admin lưu trong DB (`core.security.admin_path`), chưa cấu hình thì dùng `admin`. Chỉ **super admin** (nhân viên có vai trò toàn quyền `*`, vai trò hệ thống `owner_admin`) đổi được ở Admin → Hệ thống → **Đường dẫn Admin**; đổi xong mọi phiên Admin hết hiệu lực, trình duyệt chuyển tới trang đăng nhập mới. Từ chối giá trị sai định dạng, trùng đường dẫn dành riêng, mã ngôn ngữ hoặc route storefront/API đang có (gồm trang của plugin). Có audit `identity.admin_path.changed`.
- Lệnh cứu hộ `php artisan vani:admin-path` (xem), `vani:admin-path <đường-dẫn>` (đổi), `--reset` (về `admin`).
- Giá trị nạp vào `vanishop.admin.path` khi app bắt đầu boot (callback `booting` của Identity, đọc qua cache), trước khi route Admin và Horizon/Pulse được dựng. `HORIZON_PATH`/`PULSE_PATH` trống thì theo đường dẫn Admin (`/{admin}/system/horizon|pulse`). Route đã cache được dựng lại khi đổi. Giá trị lưu hỏng hoặc DB chưa sẵn sàng → `admin`.
- `Authorizer::isSuperAdmin()` và gate `identity.super_admin` (không phải permission, không cấp được qua vai trò). Không đổi API cho plugin.
- `vani:security:check` báo lỗi khi đường dẫn Admin còn là `admin` và chỉ cách đổi mới.

## 0.5.87 — 2026-11-25 · Extension API 1.36.0

Tối giản Builder: chỉ dùng để xây trang chủ (`admin/storefront/builder/home`). Trang khác thêm nội dung bằng code tại slot, không kéo thả. Phá vỡ API cho plugin (giai đoạn dev, tăng minor).

- **Gỡ** `BuilderSurface`, `ScopedBuilderSurface`, `BuilderScope`, `BuilderZone`, `BlockContext`, `ContextualStorefrontBlock`, `BuilderSurfaceContract`, khoá `builder: true` của hook (`HookDefinition::$builder`, `Hook::acceptsBlocks()`), surface Core `product`/`listing`/`cart`/`brands`, block `listing_product_grid`, bảng `builder_scoped_blocks`, route `admin.storefront.builder.scope.*`, `GET /api/storefront/v1/pages/layouts/{surface}`. Migration xoá cấu hình và ghi nhận ảnh của các surface đã gỡ.
- `BuilderEngine` chỉ còn `blocks()`, `save(array $blocks)`, `reset()` cho trang chủ; `PageBlocks::validate()`, `inputRules()`, `resolve()`, `render()` bỏ tham số bố cục/ngữ cảnh. Route `admin.storefront.builder.edit|update|reset` không còn tham số surface, `builder.draft` nhận `{operation}`.
- `<x-vani::hook-slot>` chỉ render phần tử plugin (`onSlot`) và nội dung mặc định khi slot trống. Slot `vani.storefront.plp.header` giữ nguyên: plugin trả nội dung thì thay phần đầu mặc định của theme.
- **Gỡ plugin `vani.catalog-pages`** (thêm ở 0.5.86) và `CatalogLookup::adminItems()` chỉ plugin đó dùng. `adminLink()`/`AdminScreen::links()` và tài nguyên Admin `collection` giữ lại.
- `vani.bundles` 1.2.0: bỏ surface Builder trang `/combo` và nút "Chỉnh bố cục"; slot `vani.bundles.page.before_list` / `after_list` vẫn nhận nội dung bằng code. **Plugin cần cập nhật**: plugin ngoài repo dùng `BuilderSurface` hoặc block theo ngữ cảnh chuyển sang `onSlot`.
- Dữ liệu demo bỏ nội dung Builder ở trang sản phẩm, danh sách, giỏ trống, thương hiệu.

## 0.5.86 — 2026-11-25 · Extension API 1.35.0

Đồng nhất Admin thương hiệu / danh mục / bộ sưu tập và Core cho plugin nội dung riêng từng trang danh sách, duyệt theo [plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core).

- **Admin dùng chung một khuôn** cho thương hiệu, danh mục, bộ sưu tập: trang danh sách (ảnh, slug, số sản phẩm, trạng thái; bấm dòng để sửa) và trang tạo/sửa riêng (cột chính: tên, mô tả, SEO, phần form của plugin; cột phụ: slug, trạng thái, thứ tự, ảnh từ Thư viện ảnh). Thương hiệu sửa được SEO (cột đã có), không còn sửa ngay trên trang danh sách (route `brands.create`, `brands.edit` mới; trang Inertia `Catalog::Taxonomy/Brands` đổi thành `Catalog::Brands/Index` + `Catalog::Brands/Form`). Bộ sưu tập có ảnh bìa (`image_media_id`), SEO theo ngôn ngữ, khoá sửa đồng thời (`lock_version`). Ảnh danh mục chọn bằng ô ảnh chung (`image_media_id` trong form); **gỡ** `POST/DELETE categories/{id}/image` và `POST categories/{id}/image/library`.
- **EP mới `adminLink()` / `AdminScreen::links()`**: plugin thêm nút liên kết ở đầu trang sửa (vd. "Nội dung trang"), closure trả null thì ẩn với bản ghi đó. Component `ExtensionLinks.vue`.
- **`collection` là tài nguyên Admin**: plugin thêm phần form, nút liên kết cho bộ sưu tập như thương hiệu/danh mục.
- **EP mới `ScopedBuilderSurface` + `BuilderScope`**: surface có nội dung riêng theo từng đối tượng. Builder Engine lưu block theo (surface, phạm vi) ở bảng `builder_scoped_blocks`, dùng chung trình biên tập (`/admin/storefront/builder/{surface}/{scope}`), xem trước nháp, ghi nhận ảnh, render. Tại một slot, block riêng của phạm vi **thay** block chung; slot chưa có block riêng vẫn hiện block chung. `BlockContext::$listingId` mới; Storefront API `GET /pages/layouts/listing` gộp nội dung riêng theo đối tượng.
- **Slot mới `vani.storefront.plp.header`** (`builder: true`) ở đầu trang danh mục, thương hiệu, bộ sưu tập; có block thì thay phần đầu mặc định của theme. Hero đặt ở đây hiện thành banner có h1. `<x-vani::hook-slot>` nhận nội dung mặc định giữa thẻ mở/đóng (hiện khi slot trống). Surface "Danh sách sản phẩm" có thêm vùng "Đầu trang".
- **Gỡ Builder riêng của bộ sưu tập khỏi Core** (Plugin cần cập nhật nếu có dùng — trong repo không plugin nào dùng): cột `collections.page_blocks`, `CollectionPageController` và route `admin.storefront.collection-pages.*`, `BlockLayout::collection()`, `PageBlocks::renderZones()`/`resolveZones()`, `CollectionPages::save()`. `GET /collections/{slug}` không còn `blocks`, có thêm `meta_title`, `meta_description`, `image_url`, `image_srcset`. Nội dung riêng từng bộ sưu tập chuyển sang plugin.
- `CatalogLookup::adminItems(kind, ids, locale)`: danh mục, bộ sưu tập, thương hiệu theo id cho Admin (gồm đối tượng đang ẩn), có `slug`.
- Plugin mới `vani.catalog-pages` 1.0.0: surface theo phạm vi `catalog-pages` (phạm vi `category-{id}`, `brand-{id}`, `collection-{id}`) với vùng Đầu trang, Trên lưới, Dưới lưới, Khi không có sản phẩm; nút "Nội dung trang" ở trang sửa ba loại đối tượng. Dữ liệu demo: nội dung riêng của hai bộ sưu tập mẫu.
- Theme vani-base: trang danh mục, thương hiệu, bộ sưu tập dùng chung phần đầu `partials/listing-banner` (tên, mô tả, ảnh/logo); `partials/collection-banner` đổi thành `partials/listing-banner`, khoá dịch `catalog.browse_collection` → `catalog.browse_products`.

## 0.5.85 — 2026-11-25 · Extension API 1.34.0

Sửa Core cho plugin nhắc giỏ bỏ quên (`vani.abandoned-cart`), duyệt theo [plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core).

- `Cart\Events\CartAbandoned` có `#[PluginApi]`: plugin nghe được bằng `onEvent()`.
- Khách tự đồng ý nhận ưu đãi qua email ở storefront: ô ở form đăng ký (ghi khi xác minh) và checkout (`CheckoutRequest::$marketingEmail`, ghi sau khi đặt hàng thành công, lỗi không làm hỏng đơn), bật/tắt ở Tài khoản → Hồ sơ. Blade và `PUT /me/consents` dùng chung `ConsentRequest` và `CustomerAccounts` (thêm `marketingConsents()`, `marketingConsent()`, `setMarketingConsent()`, `unsubscribeUrl()`, `unsubscribe()`).
- Mọi tin `marketing` qua email có link huỷ nhận tin có chữ ký (`{{ unsubscribe_url }}`; mẫu không đặt thì Core tự thêm dòng cuối email). Trang `/tai-khoan/huy-nhan-tin/{mã khách}/{kênh}` hỏi lại trước khi huỷ.
- Plugin mới `vani.abandoned-cart` 1.0.0: nghe `CartAbandoned`, gửi email `cart_abandoned` nhóm marketing (biến `customer_name`, `item_count`, `subtotal`, `cart_url`, `unsubscribe_url`), chống gửi trùng theo mã giỏ + thời điểm hoạt động cuối.

## 0.5.84 — 2026-11-25 · Extension API 1.33.0

Các việc P2 từ đợt rà soát kiến trúc 2026-11-25. Không đổi API cho plugin.

- Hàng đợi `search` đổi tên thành `catalog-sync` (job duy nhất: đồng bộ giá niêm yết sang Catalog). **Vận hành:** chờ hàng đợi `search` chạy hết trước khi triển khai, vì Horizon không còn nghe hàng đợi cũ.
- PHPStan baseline từ 52 xuống 24 mục: khai báo `@property` còn thiếu trên model (cột thật và cột thống kê), sửa docblock `$details_` của các exception `*Rejected`, bỏ `array_values` thừa. Mục còn lại là kiểm tra phòng vệ trước dữ liệu từ plugin, mixin của Pest và tham số tuỳ chọn của contract test.
- `OrderStatusController` tách khỏi `OrderController` (đổi trạng thái, đổi hàng loạt, hoàn tất sớm), giữ nguyên URL và tên route.

## 0.5.83 — 2026-11-25 · Extension API 1.33.0

Các việc P1 từ đợt rà soát kiến trúc 2026-11-25. Các hook tự động `vani.service.*` giữ nguyên theo quyết định Owner.

- `ReturnPickup` và `ReturnPickupData` có `#[PluginApi]`: plugin hãng vận chuyển implement được interface tuỳ chọn "hãng đến lấy hàng trả" (trước đây Core có đủ luồng nhưng R5 không cho plugin dùng).
- Quy tắc "đổi trạng thái đơn ngoài trình tự phải có ghi chú" nằm trong `OrderStatusChanger` (`change()` nhận ghi chú và mã lý do, `assertNote()` cho thao tác hàng loạt kiểm cả lô trước), không còn chỉ ở controller Admin. Ghi chú toàn khoảng trắng cũng bị từ chối.

## 0.5.82 — 2026-11-25 · Extension API 1.32.0

Hai việc P0 từ đợt rà soát kiến trúc 2026-11-25.

- **Gỡ hook `vani.service.promotion.result`** (Plugin cần cập nhật nếu có dùng — trong repo không plugin nào dùng). Filter chạy sau bước Core kẹp mức giảm tối đa và ngân sách nên plugin có thể vượt bất biến giảm giá. Khuyến mãi mở rộng qua `PromotionRule`, `PromotionAction`, `ContextualPromotionAction`; tổng tiền vẫn mở qua `vani.service.checkout.totals` (có guard sau filter).
- **Trùng mã implementation: Core luôn thắng.** `Extensions::implementations()` và `select()` trước đây giữ bản đăng ký trước, mà plugin đăng ký trước Core, nên plugin khai báo trùng mã (vd. block `hero`) âm thầm thay implementation của Core (R35). Giờ bản của Core được giữ, giữa các plugin thì bản đăng ký trước thắng, mọi trùng mã đều ghi log cảnh báo. Rà 30 extension point hiện có: không có trùng mã.

## 0.5.81 — 2026-11-25 · Extension API 1.31.0

- Builder Engine: thành phần hệ thống luôn đứng trước thành phần do plugin khai báo, bất kể thứ tự nạp provider (`SystemFirst`, dựa trên `Extensions::ownerOf`). Áp cho danh sách loại block trong trình biên tập, tab surface, thứ tự surface khi render slot. Trình biên tập gắn nhãn "Plugin" cho loại block và surface của plugin; `PageBlocks::editorTypes()` trả thêm `plugin`.
- **Đổi thứ tự render tại slot nhận block:** block Builder (hệ thống) trước, phần tử plugin chèn bằng `onSlot` sau. Plugin cần đứng trước nội dung admin đặt thì dùng slot khác ở vị trí phù hợp. Không đổi chữ ký API cho plugin.

## 0.5.80 — 2026-11-25 · Extension API 1.31.0

- Admin theo phong cách Flat Fashion Luxury, đồng bộ storefront: token màu/bo góc/bóng ở `resources/css/admin.css` (trung tính ấm, nhấn màu đồng, trạng thái tông trầm, phẳng), sidebar nền mực, tiêu đề font Anivele, bảng có tiêu đề cột in hoa nhỏ, nhãn trạng thái phẳng, toast có vạch màu theo loại. Trang của plugin dùng class Tailwind thường tự nhận giao diện mới, không cần sửa. Không đổi API cho plugin.
- `vani.cms` 1.6.1: tab nội dung và màu liên kết trong bản xem trước theo token mới.

## 0.5.79 — 2026-11-25 · Extension API 1.31.0

- Admin: nút Back của trình duyệt khi form còn thay đổi chưa lưu hỏi lại như link của Inertia (`installBackGuard` trong `@admin/forms`, gắn trước Inertia). Backlog L33.
- Lỗi nghiệp vụ không gắn với ô nhập dùng khoá `business` để hiện thành toast: xoá khuyến mãi đã dùng hoặc do plugin quản lý, khôi phục phiên bản menu, sắp xếp ảnh/video sản phẩm, áp file nhập tồn đã hết hạn. Trước đây các lỗi này không hiện trong Admin. Không đổi API cho plugin.

## 0.5.78 — 2026-11-23 · Extension API 1.31.0

- Storefront API v1 thêm `GET /pages/layouts/{surface}` cho danh sách sản phẩm, chi tiết sản phẩm, danh sách thương hiệu và giỏ hàng. Phản hồi trả các vùng theo thứ tự Builder, gồm block của Core và plugin dùng chung slot. Client tiếp tục dùng `GET /pages/home` cho trang chủ.

## 0.5.77 — 2026-11-23 · Extension API 1.31.0

- `CustomerOrders` cung cấp danh mục lý do huỷ cho khách và nhận mã lý do khi huỷ bằng tài khoản hoặc token đơn. Hai endpoint Storefront API nhận `reason_code` và tiếp tục chấp nhận lý do tự do từ client cũ.
- Thư viện ảnh lưu điểm lấy nét cho bản cắt ảnh sản phẩm. Migration thêm hai cột toạ độ có thể để trống vào bảng `media`.

## 0.5.76 — 2026-11-23 · Extension API 1.31.0

- Builder truyền ngữ cảnh công khai của slot qua `ContextualStorefrontBlock` và `BlockContext`. Lưới theo ngữ cảnh lấy sản phẩm từ danh mục, bộ sưu tập hoặc thương hiệu đang xem.
- `FieldDefinition::repeater()` khai báo các trường con của danh sách. Builder kiểm tra và ghi nhận tham chiếu media trong từng mục. `NormalizesBlockConfiguration` cho phép block đọc cấu hình cũ và biên tập theo schema mới. `vani.storefront-extras` 1.5.0 chuyển trình chiếu, lưới banner, tab sản phẩm và mục cam kết sang repeater.
- Builder có khung xem trước block nháp ở các kích cỡ viewport, nhân bản block, xuất và nhập bố cục JSON giữa các trang tương thích.
- `vani.bundles` 1.1.0 cung cấp `GET /api/storefront/v1/x/vani-bundles/bundles` cho danh sách combo đang chạy.
- `vani.cms` 1.6.0 tích hợp banner vào form danh mục qua phần mở rộng Admin có quyền `cms.manage`. Thư viện ảnh có kích thước riêng cho banner desktop, banner mobile và ảnh bìa trang bài viết.

## 0.5.75 — 2026-11-23 · Extension API 1.30.0

- `ManagedPromotions` đồng bộ khuyến mãi do plugin quản lý. `ContextualPromotionAction` nhận ngữ cảnh đầy đủ của giỏ khi tính mức giảm. `PriceResolver` cung cấp giá hiệu lực của các SKU cho plugin.
- `VariantData`, dữ liệu SKU do `VariantDirectory` trả về, thuộc API cho plugin.
- Core có `Carts::addLines()` để thêm nhiều dòng trong một giao dịch. Storefront hỗ trợ form `items[]` và `window.vani.cart.addItems()`.
- Thêm nhiều SKU trả đủ chi tiết qua `changes` và phát `vani:cart-updated` cho từng SKU. Phản hồi vẫn có `change` cho SKU đầu tiên.
- `vani.bundles` dùng các contract trên để bán combo theo số lượng từng sản phẩm và giảm giá khi mua đủ bộ.
- Core lưu cấu hình action theo ngữ cảnh khi ghi nhận lượt dùng. Huỷ một phần đơn sẽ dùng điều kiện combo tại thời điểm đặt.

## 0.5.74 — 2026-11-22 · Extension API 1.29.0

- Gỡ plugin `vani.ghn` (bản mô phỏng GHN) và `vani.sms-brandname` (SMS qua eSMS) vì chưa chốt nhà cung cấp. Extension point `ShippingCarrier`, `ShippingRateProvider`, `NotificationChannel`, `OtpSender` giữ nguyên; contract test vẫn chạy với implementation của Core và plugin khác.
- Cửa hàng đã bật hai plugin: đơn có phương thức giao `ghn` được tạo vận đơn bằng carrier mặc định; OTP chuyển sang kênh kế tiếp (`vani.zalo-zns` hoặc email). Xoá biến `GHN_*` trong `.env` nếu không dùng.
- `vani.phone-otp-login` 1.0.2 cập nhật mô tả kênh gửi mã.

## 0.5.73 — 2026-11-22 · Extension API 1.29.0

- **Builder Engine** (storefront §4): Admin → Giao diện → **Nội dung trang** biên tập block cho mọi surface bằng một màn hình, dùng chung registry, schema, validation và renderer block với trang chủ và trang bộ sưu tập.
- Extension point mới `BuilderSurface` (tag `vani.storefront.builder_surfaces`) và DTO `BuilderZone` (`slot()` / `page()`): plugin gom các slot có sẵn thành một màn hình biên tập, giới hạn loại và số block mỗi vùng. Contract test `BuilderSurfaceContract`.
- Khoá `builder: true` trong `hooks.php` (Core và plugin) đánh dấu slot nhận block; `Hook::acceptsBlocks()`. Block admin đặt vào slot render tại `<x-vani::hook-slot>` sau phần tử của listener `onSlot`, không nhận args của slot. Core mở các slot: `pdp.after_details`, `pdp.after_related_products`, `plp.before_listing`, `plp.after_listing`, `plp.empty`, `cart.empty`, `brands.before_list`, `brands.after_list`.
- Surface Core: `home`, `product`, `listing`, `cart`, `brands`. Trang chủ chuyển sang surface `home`: cấu hình `core.storefront.builder.home`, ảnh đang dùng ghi dưới `storefront.builder` role `home` (migration chuyển dữ liệu cũ).
- **Plugin cần cập nhật**: `PageBlocks::home()`, `saveHome()`, `resetHome()` và `MEDIA_OWNER` được thay bằng `BuilderEngine::blocks()`, `save()`, `reset()`; `PageBlocks::validate()` nhận `BlockLayout`. Route Admin `home-blocks` thành `builder/{surface}`. Test của `vani.cms`, `vani.storefront-extras`, `vani.hello-world` đã cập nhật.

## 0.5.72 — 2026-11-22 · Extension API 1.28.0

- Ordering dùng chỉ mục cho hàng đợi. `OrderActions::cancel()` nhận tùy chọn `reasonCode`. Core đọc thêm mã lý do huỷ qua `vani.order.cancellation_reasons` và thống kê qua `OrderStatistics::cancellations()`.
- `DeliveryStatistics::codAging()` cung cấp tuổi COD chưa khớp bảng kê theo hãng. `vani.reports` 1.3.6 thêm báo cáo COD chờ đối soát và huỷ đơn theo lý do.
- `vani.preorder` 1.1.4 hiện nhãn quá ngày dự kiến trên trang đơn.
- Link đặt lại mật khẩu gắn với địa chỉ email lúc gửi. Link đã gửi theo định dạng cũ cần được yêu cầu lại sau nâng cấp.

## 0.5.71 — 2026-11-22 · Extension API 1.27.0

- Ordering chụp giá vốn từng dòng lúc tạo đơn bằng `vani.pricing.unit_costs`. Listener chạy trong transaction, đọc giá vốn theo lô và trả số nguyên không âm. `OrderStatistics::variantSales()` trả thêm số lượng, doanh thu và giá vốn của các dòng có ảnh chụp.
- `vani.reports` 1.3.5 tính lợi nhuận gộp theo ảnh chụp. Doanh thu của dòng thiếu giá vốn lúc đặt được báo riêng.
- `DeliveryStatistics::cod()` thống kê theo thời điểm giao xong hoặc bắt đầu hoàn về. Bảng kê COD lưu phí hãng thực tế vào từng kiện đã khớp và hỗ trợ bổ sung phí cho kiện đối soát trước đó.
- Inventory có cấu hình tồn an toàn mặc định cho ô kho mới. Ô đã có giữ mức riêng, kể cả mức 0. Form `vani.warehouse` 1.1.1 có danh sách nguồn quản lý và mức ưu tiên, cùng lựa chọn nhập giá trị riêng.
- `vani.cms` 1.5.10 đóng góp nội dung demo và liên kết theo ID trang khi bật. Seeder của Core dùng được khi CMS vắng mặt.

## 0.5.70 — 2026-11-22 · Extension API 1.26.0

- Bộ sưu tập có trang storefront riêng với banner, vùng nội dung trước và sau lưới sản phẩm, cùng API đọc nội dung theo locale.
- `vani.storefront-extras` 1.4.1 trỏ khối Bộ sưu tập nổi bật tới trang mới.

## 0.5.69 — 2026-11-22 · Extension API 1.26.0

- `Inventory\Contracts\StockJournal` đọc biến động của một SKU, có thể lọc theo kho. Plugin Warehouse 1.1.0 dùng contract này cho lệnh `vani:warehouse:stock-card`.
- Storefront khai báo các nhóm middleware dùng cho API và trang plugin. Các helper đăng ký route giữ nguyên chữ ký và thứ tự middleware.
- Beacon lượt xem trình duyệt cùng nguồn nhận `viewer_id` để phân biệt người xem sau cùng một IP. HTML công khai vẫn dùng chung trên CDN.

## 0.5.68 — 2026-11-22 · Extension API 1.25.0

- `Reconciliations::statuses()` đọc trạng thái theo tham chiếu. `matchOpen()` chuyển dòng lệch còn mở sang khớp khi nhập lại bảng kê COD. Dòng đã khớp hoặc đã xử lý thủ công giữ trạng thái hiện tại.
- Thư viện ảnh đọc kích thước WebM từ track video trong 4 MB đầu khi tải tệp lên.

## 0.5.67 — 2026-11-22 · Extension API 1.24.0

- `CustomerProductPrices::forCustomer()` dùng bộ tính giá hiện hành để lấy giá tối thiểu theo sản phẩm cho chính khách nhận nội dung riêng.
- `vani.wishlist` 1.4.0 lưu nhóm giá cạnh mốc giá đã thấy và gửi thông báo theo giá của khách khi đủ điều kiện. Chạy `php artisan vani:plugin:upgrade vani.wishlist` khi nâng cấp cửa hàng đang bật plugin.

## 0.5.66 — 2026-11-22 · Extension API 1.23.0

- `PublicPageExpiry::limit()` cho phép plugin giới hạn thời gian dùng HTML tại CDN khi nội dung có lịch. CMS khai báo mốc bắt đầu và kết thúc của thanh thông báo.
- `CatalogLookup::adminCategories()` tra danh mục theo ID cho form Admin, kể cả danh mục ẩn.
- Công khai DTO `MediaData` của `MediaDirectory::find()` cho plugin cần kích thước và `srcset`.
- Wishlist có trang cho khách vãng lai. Page builder kiểm loại tệp và sự tồn tại của ID đã chọn từ Thư viện ảnh.

## 0.5.65 — 2026-11-21 · Extension API 1.22.0

Học từ Lunar 2.x (step list, modifier theo giai đoạn): ghi rõ và kiểm thật bước nào chạy trong transaction; xem được thứ tự các bước của luồng có điểm mở rộng.

### Thêm
- Khoá `transaction` trong `hooks.php` (`HookDefinition::$transaction`): hook có thể chạy TRONG transaction DB — listener chỉ ghi DB của mình, không gọi mạng, lỗi → rollback. Đã khai cho 18 hook: `vani.cart.validate_line`, `vani.product.before_save`, `vani.product.after_save`, `vani.service.pricing.prices`, `vani.checkout.context`, `vani.checkout.shipping_options`, `vani.checkout.payment_methods`, `vani.checkout.before_validate`, `vani.checkout.after_validate`, `vani.service.checkout.totals`, `vani.service.promotion.result`, `vani.order.before_create`, `vani.order.after_create`, `vani.service.notification.request`, `vani.payment.before_refund`, `vani.service.payment.view`, `vani.returns.before_approve`, `vani.service.returns.view`. `vani:plugin:hooks` thêm cột Transaction. Khoá tự do `runs` (chưa từng được đọc) bỏ.
- Strict (local/test): hook chạy trong transaction của ứng dụng mà chưa khai `transaction: true` → `HookTransactionUndeclared` — cả bộ test giữ khai báo đúng thực tế (transaction bọc test không tính).
- Mọi request qua HTTP client của Laravel đi qua `ExternalCalls::guard('http:<host>')` (`Http::globalRequestMiddleware`): gọi mạng trong transaction chưa commit (listener hook, calculator, validator của plugin) ném `ExternalCallInTransaction` ở dev/test, chỉ ghi cảnh báo ở production. **Plugin cần cập nhật** nếu gọi HTTP trong các điểm trên (plugin trong repo: không plugin nào).
- `vani:flows {flow?}`: các bước của luồng theo thứ tự chạy thật — bước Core, calculator/validator (Core hay plugin, priority), hook kèm listener (priority, plugin đang tắt), cột "Trong transaction"; exit 1 khi bước hook trong transaction chưa khai `transaction: true`. Luồng: `checkout.quote`, `checkout.place_order`. Module mô tả luồng qua service contract `Extension\Contracts\Flows` + `Data\FlowStep` (giữa module, không phải API cho plugin). Thứ tự hook trong mô tả được test đối chiếu với lần xem trước/đặt hàng thật (`CheckoutFlowsTest`).
- `TotalsPipeline::steps()`: một nguồn thứ tự cho cả lúc chạy và `vani:flows`. Doctor `totals_calculator_priority`: calculator của plugin có priority ngoài 300–399 (`TotalsPipeline::PLUGIN_PRIORITIES`) hoặc trùng mã → cảnh báo.
- `HookManager::listeners(string $hook)`: listener theo thứ tự chạy (plugin, priority).
- Tham số tuỳ chọn `permission` cho `adminFormSection`/`adminColumn`/`adminFilter`/`adminTab` (`PluginServiceProvider`, `AdminExtensions`): không có quyền → phần đó không hiện; phần form không bị validate/lưu. Kiểm quyền gom vào một chỗ (thao tác, công cụ dùng chung). `vani.reports` 1.3.4: tab "Kết quả" của chiến dịch dùng `permission:` — nhân viên không có quyền xem báo cáo không thấy tab (trước: tab hiện dòng "Cần quyền xem báo cáo").

### Đối chiếu, không cần làm
- Tồn kho theo sổ biến động, giữ hàng có hạn (`vani:inventory:release-expired` mỗi phút), đối soát (`vani:inventory:verify` hằng ngày), `InventoryStrategy`/`BackorderPolicy`: đã có, tương đương Lunar 2.x. Đơn đã tách trạng thái đơn / thanh toán / giao / đổi trả. Lý do huỷ đơn dạng danh mục: backlog L49.

## 0.5.64 — 2026-11-20 · Extension API 1.21.0 (không đổi)

Sửa 3 test kiến trúc đỏ sau đợt Payment abstraction (0.5.60–0.5.62).

### Sửa
- Hoàn tiền qua cổng (`RefundService`): `ExternalCalls::guard()` đặt ngay trước lời gọi cổng (trong `try`), lỗi guard (`Shared\Support\ExternalCallInTransaction`, kế thừa `LogicException`) được ném lại thay vì bị bắt thành "hoàn thất bại — chờ hoàn tay".
- `storefront.payment.return` (Return URL chung) khai là trang chỉ có trên web: chỉ chuyển hướng tới trang đơn; app hỏi `GET /payments/{payment}`.
- `vani.vnpay` không còn trang storefront riêng → bỏ khỏi danh sách plugin có trang mà không có API.

## 0.5.63 — 2026-11-20 · Extension API 1.21.0

Rà soát kiến trúc 2026-11-20 (đề xuất 1–6, 8) — một đợt việc, một version (quy ước mới). Đánh số lại khi rebase lên 0.5.60–0.5.62 (Payment abstraction).

### Bỏ (phá vỡ) — **Plugin cần cập nhật** nếu dùng các mục dưới (plugin trong repo: không plugin nào dùng)
- Extension point tìm kiếm: `Catalog\Contracts\SearchProvider`, `ConfigurableSearchIndex`, `Data\ProductDocument`, `Catalog\Testing\SearchProviderContract`, `SearchManager`, `ProductDocumentBuilder`, listener `SyncProductSearchIndex`, lệnh `vani:search:reindex`, cấu hình `vanishop.search.provider` / `VANI_SEARCH_PROVIDER`. Dự án chỉ tìm bằng SQL: `Catalog\Application\Search\ProductSearch` (trước là `DatabaseSearchProvider`). Lưu sản phẩm không còn dựng tài liệu tìm kiếm rồi bỏ đi.
- Bỏ `#[PluginApi]` khỏi 22 mục không plugin/theme nào dùng (vẫn là contract giữa module): `Cart\CartRejected`, `Catalog\MediaData`, `Catalog\ProductSearchResult`, `Catalog\SellableVariant`, `Catalog\VariantData`, `Catalog\VariantOptionsText`, `Checkout\CheckoutIssue`, `Checkout\TotalsLine`, `Extension\Formats`, `Fulfillment\AllocationProposal`, `Inventory\IncomingStockData`, `Inventory\ReservedLine`, `Ordering\OrderLineData`, `Ordering\OrderTransitionRejected`, `Ordering\OrderTransitions`, `Payment\PaymentRejected`, `Promotion\AppliedPromotion`, `Promotion\VoucherRejection`, `Promotion\PromotionEngine`, `Promotion\PromotionUnavailable`, `Storefront\ResolvedLink`, `Storefront\LinkResolver`.

### Giữ
- Mọi điểm mở rộng của microkernel (ADR-029) dù chưa plugin nào cài: `ReturnPolicy`, `PricingStrategy`, `InventoryStrategy`, `SourcingStrategy`, `CheckoutValidator`, `TotalsCalculator`, `PromotionAction`, `OrderStatusAction`, `VariantFieldProvider`, `AlertChannel`, `AuthProvider` (+ `AuthProviderFailed`), `Connector`, `InboundHandler`, `CapturesLater` và kiểu dữ liệu trong chữ ký của chúng. API cho plugin: 206 → 184 mục.

### Sửa
- Xuất file sản phẩm không N+1: nạp sẵn trục/giá trị tuỳ chọn; `VariantFieldProvider::values()` được gọi một lần cho mỗi lô 200 sản phẩm (`$styleId` = 0, `$variantIds` thuộc nhiều sản phẩm — đã ghi trong contract). 10.000 sản phẩm / 50.000 SKU: 10.501 truy vấn (+ khoảng 20.000 khi có cột giá) → 551; 8,4 s → 5,7 s.

### Thêm
- `Extension\Application\PendingMigrations`: `/health` có mục `migrations` (degraded khi còn migration chưa chạy), `vani:security:check` báo lỗi, Tổng quan → Việc cần làm "Migration chưa chạy".
- API cho plugin: `SimpleXlsx::read(string $path, int $maxRows = MAX_ROWS)`, `SpreadsheetRows::fromUpload(UploadedFile $file, int $maxRows = …)`, `SpreadsheetRows::csv(string $path, int $maxRows = …)` — thêm tham số tuỳ chọn (minor).
- **Nhập file sản phẩm lớn**: tối đa 60.000 dòng (`ProductFile::MAX_ROWS`, file tới 20 MB; `SimpleXlsx::read()` / `SpreadsheetRows::fromUpload()` nhận trần dòng, trần dung lượng sheet tăng theo). Xem trước nạp sẵn theo lô 1.000 sản phẩm (50.000 dòng: 2,7 s, 140 truy vấn, thay vì ~10 truy vấn mỗi sản phẩm). Quá 200 sản phẩm ghi được → `ApplyProductImportChunkJob` theo lô 100 sản phẩm trong `Bus::batch`; `GET products/import/runs/{run}` (tiến độ, bộ đếm `created`/`updated`/`failed_rows`, tối đa 200 lỗi); trang danh sách sản phẩm hiện tiến độ (`importRunUrl`). Trang xem trước gửi tối đa 1.000 sản phẩm (sản phẩm lỗi trước).
- `Modules\Shared\Support\BulkRun`: việc hàng loạt chạy nền dùng chung (Inventory `StockBulkRun` dùng lại), thêm danh sách lỗi.
- `tests/Architecture/PluginVersionTest.php` + `plugin-versions.snapshot`: plugin đổi code phải tăng `version`. Quy ước: Core tăng version **một lần mỗi đợt việc** ([extension-model](extension-model.md)).
- ADR-007 sửa đổi: phần ERP/Integration đóng băng, không bảo đảm API.

## 0.5.62 — 2026-11-20 · Extension API 1.20.0

Cổng thanh toán nhận đủ ngữ cảnh; Return URL chung trong Core.

### Đổi (phá vỡ)
- `Payments::availableMethods(PaymentContext $context)` thay cho `availableMethods(Money $amount)`. `PaymentContext` thêm `provinceCode`, `wardCode`, `shippingMethod`, `shippingSource`, `itemCount`, `channel` (Checkout dựng từ địa chỉ giao, phương thức giao đã chọn, dòng đơn, nguồn đơn — cổng quyết định COD theo vùng/hãng…).
- `Checkout\Application\PaymentMethods::available(Totals, CheckoutRequest)` (trước: chỉ `Totals`).

### Thêm
- `PaymentData`: `returnUrl` (Return URL chung, null khi không có Storefront), `customer` (người nhận), `clientIp`, `locale`.
- `CheckoutRequest::$clientIp` (Storefront điền IP khách; không tính vào fingerprint idempotency); `Payments::createForOrder(..., ?string $clientIp = null)` lưu `payments.meta.client_ip`, "thanh toán lại" giữ IP.
- Interface tuỳ chọn `HandlesReturn::parseReturn(Request): ReturnResult` + `Contracts\Data\ReturnResult` (`paymentPublicId`, `status: GatewayPaymentStatus`; `ReturnResult::invalid()`); `Payments::resolveReturn(string $gatewayCode, Request)`.
- Route Storefront `GET /_vani/payments/{gateway}/return` (`storefront.payment.return`): về trang đơn kèm thông báo theo kết quả (không ghi nhận thanh toán); không hợp lệ/cổng không hỗ trợ → trang chủ kèm lỗi.

### Plugin đã cập nhật (commit sau, theo 0.5.60–0.5.62)
- `vani.vnpay` 1.1.0: `QueriesStatus`, `RefundsPayments` (`RefundResult`), `HandlesReturn`; bỏ Return URL riêng `/p/vani-vnpay/return` (dùng Return URL chung, `VNPAY_RETURN_URL` vẫn ghi đè); `vnp_IpAddr` = IP khách.
- `vani.vietqr` 0.2.0: chỉ `ReceivesCallbacks`; khoá ký trống → không khả dụng, từ chối mọi callback; bỏ `query()`/`refund()` giả (hoàn tay); bỏ tài khoản giả dự phòng.
- `vani.cod` 1.3.3, `vani.bank-transfer` 1.0.3: bỏ `verifyCallback()`/`query()`/`refund()` thừa.

## 0.5.61 — 2026-11-20 · Extension API 1.19.0

Hoàn tiền qua cổng có ba kết quả, hỗ trợ cổng hoàn bất đồng bộ.

### Đổi (phá vỡ — plugin cổng hoàn tiền cập nhật theo)
- `RefundsPayments::refund()` trả `Contracts\Data\RefundResult` (`outcome: RefundOutcome`, `gatewayReference`, `message`; `RefundResult::succeeded()/pending()/failed()`) thay cho `GatewayResult`. `RefundOutcome`: `Succeeded` (đã hoàn), `Pending` (cổng đã nhận lệnh, tiền về sau), `Failed` (chờ hoàn tay).

### Thêm
- Interface tuỳ chọn `TracksRefunds extends RefundsPayments`: `refundStatus(PaymentData, string $idempotencyKey, ?string $gatewayReference): RefundResult`.
- Lệnh `vani:payment:refunds` (5 phút/lần, `--older-than=10`): khoản hoàn "đang hoàn" quá hạn → cổng `TracksRefunds` tra trạng thái, cổng khác gọi lại `refund()` cùng khoá idempotency. Xong → `completed` + giao dịch `refund`; thất bại → `requested` (audit `payment.refund_gateway_failed`). Ghi kết quả khoá dòng refund — hai lần chạy không chốt hai lần.
- `PaymentGatewayContract`: refund gọi lại cùng key trả cùng kết quả và tham chiếu.

## 0.5.60 — 2026-11-20 · Extension API 1.18.0

Payment abstraction: interface lõi tối thiểu, khả năng là interface tuỳ chọn, trạng thái là enum.

### Đổi (phá vỡ — plugin cổng thanh toán cập nhật theo)
- `PaymentGateway` chỉ còn `code()`, `label()`, `capabilities()`, `isAvailable()`, `initiate()`. `verifyCallback()` → interface tuỳ chọn `ReceivesCallbacks`; `query()` → `QueriesStatus`; `refund()` → `RefundsPayments`. Core kiểm tra bằng `instanceof` (cổng không có callback/tra cứu/hoàn không phải cài method ném lỗi).
- `GatewayCapabilities`: bỏ `callbacks`, `query`, `refund` (suy ra từ interface); còn `partialRefund`, `manualConfirmation`, `paymentTtlSeconds`, `collectsOnDelivery`.
- `CallbackResponder extends ReceivesCallbacks`.
- Enum mới `Contracts\Data\GatewayPaymentStatus` (`Paid`, `Failed`, `Pending`, `Authorized`): kiểu của `GatewayCallback::$status`, `GatewayStatus::$status`. Bỏ hằng `GatewayCallback::PAID/FAILED/PENDING/AUTHORIZED`.
- Enum mới `Contracts\Data\InitiationType` (`None`, `Redirect`, `Qr`, `Instructions`): kiểu của `PaymentInitiation::$type`; hằng `PaymentInitiation::NONE/REDIRECT/QR/INSTRUCTIONS` nay là case enum. JSON `payment.action.type` của Storefront API không đổi.
- `PaymentGatewayContract`: callback/query/refund chỉ kiểm tra khi cổng cài interface tương ứng.

## 0.5.59 — 2026-11-20 · Extension API 1.17.0 (không đổi)

### Thêm
- Cách gợi ý mã sản phẩm đặt được ở Admin → Cài đặt → Cửa hàng: `core.catalog.style_code_prefix` (vd. `SP` → `SP0001`, `SP0002`… theo số lớn nhất của các mã `SP<số>`; trống = tăng số cuối của mã gần nhất như trước) và `core.catalog.style_code_digits` (mặc định 4). `ProductIdentifiers::suggestStyleCode(Settings $settings)`.

## 0.5.58 — 2026-11-20 · Extension API 1.17.0 (không đổi)

Form thêm sản phẩm bớt nhập tay.

### Đổi (Admin)
- Mã sản phẩm: ô để trống khi thêm mới → mã gợi ý (`suggestedStyleCode`: tăng số cuối của mã gần nhất, giữ độ dài, bỏ mã đã có; chưa có sản phẩm → `SP0001`), hiện làm placeholder; gõ chữ thường tự viết hoa.
- Slug: để trống → tạo theo tên (không dấu, trùng thì `-2`, `-3`…); gõ có dấu/khoảng trắng → chuẩn hoá. Slug người dùng gõ trùng sản phẩm khác vẫn báo lỗi.
- Chỉ chọn một danh mục mà chưa chọn danh mục chính → danh mục đó là danh mục chính.
- `Catalog\Application\Products\ProductIdentifiers` (slug không trùng, mã gợi ý) dùng chung cho form, nhân bản, nhập file (bỏ hai bản `uniqueSlug` trùng nhau).

## 0.5.57 — 2026-11-19 · Extension API 1.17.0

Khối lượng mặc định cho sản phẩm chưa nhập khối lượng.

### Đổi
- Cấu hình chuyển sang Catalog: `core.catalog.default_weight_gram` (Admin → Cài đặt → Kho & giao hàng; mặc định `VANI_FULFILLMENT_DEFAULT_ITEM_GRAM`, 300 g) — `Catalog\Contracts\Data\DefaultWeight`. Bỏ `core.fulfillment.default_item_weight_gram` và `FulfillmentSettings::defaultItemWeightGram()`.
- `CatalogReader::sellableVariants()` trả `weightGram` = khối lượng của SKU, chưa nhập thì khối lượng mặc định → phí giao theo cân lúc thanh toán (`TotalsContext::weight()`), đơn tạo trong Admin, file gửi hãng đều dùng. Ô khối lượng của SKU vẫn để trống (không ghi giá trị mặc định vào sản phẩm).
- Nhãn dữ liệu thiếu "SKU thiếu khối lượng" → "SKU chưa nhập khối lượng (đang dùng mặc định)".

## 0.5.56 — 2026-11-19 · Extension API 1.16.0 (không đổi)

### Đổi (Admin)
- Danh sách sản phẩm: dữ liệu còn thiếu hiện bằng icon cảnh báo + số mục (rê chuột xem nhanh) thay cho các nhãn; trang sửa sản phẩm có khung "Sản phẩm còn thiếu dữ liệu" liệt kê từng mục (prop `missing` của `Catalog::Products/Form`).

## 0.5.55 — 2026-11-19 · Extension API 1.16.0

Rút gọn phân quyền (Owner 2026-11-19: phân quyền theo team ở mức module, không giới hạn chi tiết).

### Bỏ (phá vỡ — plugin/test cập nhật theo)
- Phạm vi gán vai trò `owner`/`location`: xoá `Identity\Contracts\Data\ScopeRef`, `Identity\Domain\ScopeType`, `Identity\Contracts\ScopeOptions`; `Authorizer::allows(int $staffUserId, string $permission)` (bỏ tham số phạm vi; `ScopedRbacAuthorizer` → `RbacAuthorizer`). Gọi `Gate::allows('x')` thay cho `Gate::allows('x', [ScopeRef::owner()])`. Bảng `staff_role_assignments` bỏ `scope_type`, `scope_id` (unique `staff_user_id, role_id`; dòng trùng vai trò được gộp). Form Nhân viên chỉ còn chọn vai trò. `StaffUserFactory::withPermissions(array $permissions)`.
- Quyền `settings.secrets`: ô bí mật chỉ `settings.manage` sửa được.
- Trường `contacts_masked` trên dòng khách hàng (giao diện không dùng).

### Đổi
- Mẫu Nội dung bỏ `inventory.view` (Marketing/Nội dung không có quyền kho/giao hàng nào).

## 0.5.54 — 2026-11-19 · Extension API 1.15.0

Phân quyền cho nhiều team (vận hành đơn, marketing, nội dung, owner, phân tích dữ liệu) — giữ RBAC theo phạm vi hiện có (không dùng spatie/laravel-permission).

### Thêm
- **Vai trò mẫu**: `PermissionRegistry` (nay `#[PluginApi]`) có hằng `PRESET_ORDER_OPS|MARKETING|CONTENT|ANALYST`, `register($code, $description, array $presets = [], array $params = [])` (đăng ký lại cùng mã thì gộp mẫu) và `preset($key)`. `PluginServiceProvider::permissions(array $permissions, array $presets = [])`. Admin → Vai trò → Thêm có "Bắt đầu từ vai trò mẫu" (`Identity\Application\RolePresets`). Quyền Core đã khai mẫu; plugin Cms, Lookbook, SizeChart (nội dung), Reports (marketing, phân tích), Warehouse chuyển kho (vận hành đơn).
- **Quyền cài đặt** (`Extension\Contracts\SettingPermissions`): `settings.<nhóm>` cho từng nhóm Cài đặt hệ thống, `settings.plugin.<id>` (tự đăng ký trong `PluginServiceProvider::settings(array $definitions, array $presets = [])`), `settings.secrets` cho ô bí mật; `settings.manage` vẫn bao trùm. Form trả `editable: false` cho ô bí mật khi thiếu quyền. Menu Cài đặt hiện khi sửa được ít nhất một nhóm/plugin. Plugin TrackingPixels, Wishlist, ScarcitySignals, SmsBrandname (marketing), Cms, Lookbook, StorefrontExtras (nội dung), CodRiskGuard, CarrierRouting (vận hành đơn) khai mẫu cho quyền cài đặt.
- **Quyền dữ liệu khách** (`Ordering\Contracts\Data\OrderPermissions`): `orders.export`, `customers.pii`. `Shared\Support\ContactMask` (che tên/SĐT/email). `OrderQueries::detail(..., bool $maskContacts)`, `export(..., bool $maskContacts)`.

### Đổi (phá vỡ — plugin/test cập nhật theo)
- Xuất đơn cần `orders.export` (trước: `orders.view`); in phiếu giao cần thêm `customers.pii`; danh sách/chi tiết đơn và khách che liên hệ khi thiếu `customers.pii` (`contacts_masked` trên dòng khách). `exportUrl` của trang đơn là `null` khi không có quyền xuất; `customerHistory.orders_url` là `null` khi không xem được liên hệ.
- Admin → Cài đặt, trang cài đặt riêng của plugin và nút "Gửi email thử" kiểm quyền theo nhóm/plugin (`settings.<nhóm>`, `settings.plugin.<id>`, `settings.mail`) — `settings.manage` vẫn làm được hết.

## 0.5.53 — 2026-11-19 · Extension API 1.14.0 (không đổi)

Cấu hình nghiệp vụ trước chỉ đặt được bằng `.env` nay chủ shop đổi ở Admin → Cài đặt (namespace `core`; `.env` thành giá trị mặc định khi Admin để trống). Đọc lúc dùng — đổi có hiệu lực ngay, kể cả queue worker đang chạy.

### Thêm (cấu hình `core`)
- **Bán hàng & thuế:** `cart.max_line_quantity`, `cart.max_lines`, `cart.abandoned_after_minutes`, `cart.ttl_days` (`Cart\Contracts\Data\CartSettings`); `pricing.max_discount_percent` (% thay cho basis point — `Pricing\Contracts\Data\DiscountCap`, dùng cho cả khuyến mãi và cảnh báo giá sale); `payment.capture_on` (`shipped` / `manual`).
- **Kho & giao hàng:** `fulfillment.auto_create`, `fulfillment.booking` (`manual` / `on_create`), `fulfillment.default_carrier` (lựa chọn lấy từ các hãng đang bật), `fulfillment.default_item_weight_gram` (`Fulfillment\Application\FulfillmentSettings`).
- **Đơn hàng & đổi trả:** `orders.number_prefix`, `orders.return_window_days`, `orders.confirm_receipt_after_days`, `orders.aged_hours` (trước là hằng 24 giờ — `Ordering\Contracts\Data\OrderSettings`); `returns.attachments_retention_days`.

### Đổi
- Các nơi đọc `config('vanishop.cart.*' | 'payment.capture_on' | 'fulfillment.{auto_create,booking,default_carrier,default_item_weight_gram,return_window_days,confirm_receipt_after_days}' | 'orders.number_prefix' | 'returns.attachments_retention_days' | 'promotion.max_discount_bp')` đọc `Settings` (`core`). Test hoặc plugin đặt các khoá này bằng `config([...])` phải chuyển sang `Settings::set('core', …)`.
- Bỏ hằng `OrderDashboardTasks::AGED_HOURS`.

## 0.5.52 — 2026-11-19 · Extension API 1.14.0

Admin → Cài đặt → **Email gửi đi**: chủ shop tự đặt SMTP và người gửi, có nút gửi thử.

### Thêm
- `SettingGroup::Mail` (nhóm "Email gửi đi", sau "Đơn hàng & đổi trả").
- Contract `Modules\Extension\Contracts\SettingActions`: nút thao tác trên trang một nhóm của Cài đặt hệ thống (`add(SettingGroup, nhãn, route POST)`); trang nhóm nhận prop `actions`.
- Cấu hình `core` nhóm Mail (Notification, `MailSettings`): `mail.transport` (`server` = theo `.env` / `smtp`), `mail.smtp_host`, `mail.smtp_port`, `mail.smtp_encryption` (`tls` STARTTLS / `ssl` / `none`), `mail.smtp_username`, `mail.smtp_password` (secret), `mail.from_address`, `mail.from_name`.
- `POST /admin/notifications/mail/test` (`admin.notifications.mail.test`, quyền `settings.manage`, 6 lần/phút): gửi ngay tới email nhân viên đang đăng nhập, lỗi SMTP báo nguyên văn.

### Đổi
- Mailer mặc định là `vani` (`config/mail.php`): mỗi lần gửi đọc cấu hình trên — SMTP của cửa hàng khi đã chọn SMTP và có máy chủ, không thì mailer `MAIL_MAILER` (`mail.mailers.vani.fallback`); người gửi đã đặt thay ô "Từ" và người gửi phong bì. Đọc lúc gửi nên queue worker đang chạy không cần khởi động lại.
- `vani:security:check`: chỉ báo lỗi email khi chưa đặt SMTP trong Admin **và** `MAIL_MAILER` là `log`/`array`.
- Test đọc thư đã gửi dùng `Mail::mailer('array')->getSymfonyTransport()` (transport của mailer mặc định giờ là `vani`).

## 0.5.51 — 2026-11-19 · Extension API 1.13.0

Admin → Cài đặt tái cấu trúc: "Cài đặt hệ thống" chia nhóm nhỏ, "Cài đặt Plugin" theo từng plugin.

### Thêm
- `Modules\Tenancy\Contracts\Data\SettingGroup` (enum: `Store`, `Appearance`, `Seo`, `Sales`, `Inventory`, `Orders`, `Other`) và tham số `SettingDefinition::$group` (cuối constructor, mặc định `null`). Chỉ dùng cho namespace `core`: cấu hình hệ thống không khai nhóm rơi vào "Khác". Cấu hình của plugin không cần nhóm (mỗi plugin một trang).

### Đổi (Admin)
- `/admin/settings`: hai phần — **Cài đặt hệ thống** (thẻ theo nhóm: biểu tượng, mô tả, vài mục tiêu biểu, số mục, số mục đã chỉnh) và **Cài đặt Plugin** (thẻ theo plugin); ô tìm lọc theo tên nhóm/plugin/mục cấu hình. Props `system`, `plugins` thay cho `cards`.
- Trang nhóm mới `/admin/settings/system/{group}` (route `admin.settings.system`) chỉ hiện cấu hình của nhóm; `/admin/settings/core` chuyển tới nhóm đầu. `/admin/settings/{plugin}` giữ nguyên. Trang chi tiết có cột điều hướng giữa các nhóm và plugin (điện thoại: ô chọn). Props `section`, `active`, `nav` thay cho `title`, `subtitle`.
- Menu "Cấu hình" đổi tên "Cài đặt"; khoá dịch `extension::texts.settings_controller.general_settings`, `platform_setup`, `extension::admin.settings_index.no_settings_registered` bỏ.

## 0.5.50 — 2026-11-19 · Extension API 1.12.0 (không đổi)

Gỡ phần dự phòng cho trình duyệt tắt JS (ADR-025 sửa đổi 2026-11-19). Không đổi API cho plugin.

### Bỏ
- `vani.wishlist` 1.2.0: nút tim là `<button type="button">` trong `[data-vani-wishlist]` (không còn form/token CSRF); bỏ route web `POST /p/vani-wishlist/toggle` và `Wishlists::toggle()`. Thêm/bỏ chỉ qua Storefront API `x/vani-wishlist/items`; trang tài khoản có nút `[data-vani-wishlist-remove]` gọi `DELETE …/items/{style}`.
- Sổ địa chỉ: bỏ `action=reload` (nút `<noscript>` "Tải danh sách phường/xã") ở `AddressRequest` và `AccountSettingsController`; checkout bỏ nút `<noscript>` tương tự (`action=quote` vẫn dùng cho nút "Áp dụng" mã giảm giá và JS tính lại).
- `vani-base`: bỏ nút `[data-no-js]` "Cập nhật" (số lượng) và "Áp dụng lựa chọn" (chọn dòng) ở trang giỏ, nút `<noscript>` "Áp dụng" sắp xếp ở danh sách, CSS `.js [data-no-js]`, khoá dịch `theme::cart.update`, `theme::cart.apply_selection`, `theme::common.load_wards`. Theme con override `partials.cart-page`, `pages.checkout`, `pages.account.address-form`, `partials.listing` nên bỏ các nút này.

## 0.5.49 — 2026-11-19 · Extension API 1.12.0 (không đổi)

Backlog L46 — API-first: so khớp số liệu trang Blade với Storefront API. Không đổi API cho plugin.

### Đổi (theme)
- `vani-base` gắn `data-vani-value` / `data-vani-amount` / `data-vani-code` cho giá, giá gạch, % giảm, còn hàng, dòng giỏ, tạm tính, báo giá checkout, tổng đơn, phân rã giá đơn, trạng thái đơn; thẻ sản phẩm có `data-vani-product`. Theme con override `partials.price`, `partials.product-card`, `partials.cart-page`, `partials.order-summary`, `pages.checkout`, `pages.order`, `pages.product` giữ các thuộc tính này (storefront §5).

### Sửa (Admin, lỗi từ đợt i18n 0.5.43–0.5.45 — 21 test trình duyệt đỏ)
- `t()` gọi trước khi app Inertia khởi tạo làm Admin lỗi JS (`Cannot read properties of undefined (reading 'adminI18n')`) — nay trả bản dịch rỗng, không lỗi.
- `MediaField`, `MediaPicker`, `ExtensionActions` dịch nhãn mặc định trong giá trị mặc định của prop (chạy lúc import) → nút hiện nguyên khoá ("Thêm shared::admin.media_media_field.images"). Nay dịch lúc render; `TranslationKeysTest` cấm dịch trong mặc định của prop.

### Kiểm thử
- `Storefront/Tests/Feature/BladeApiParityTest`: trang sản phẩm ↔ `GET /products/{slug}`, danh mục ↔ `GET /products?category=`, giỏ ↔ `GET /carts/{id}`, thanh toán ↔ `POST /checkout/{cart}/quote`, trang đơn ↔ `GET /orders/{id}`.

## 0.5.48 — 2026-11-19 · Extension API 1.12.0 (không đổi)

Backlog L45 — API-first: Blade và API gọi cùng service tầng Application. Không đổi API cho plugin.

### Sửa
- Storefront API tài khoản đi qua contract như storefront Blade: `PATCH /me`, `PUT /me/password`, `/me/addresses*`, `POST /me/delete`, `GET /me/delete` dùng `CustomerAccounts`; `/auth/*` (đăng ký, xác minh, đăng nhập, quên/đặt lại mật khẩu, đăng xuất, xác minh email) và `/me/email/verification` dùng `CustomerSessions`. Trước đây gọi thẳng `CustomerService`/`AuthService`/`AddressBook`/`AccountLifecycle` — `PATCH /me` bỏ qua hook `vani.service.customer.profile_attributes` (plugin sửa hồ sơ chỉ có tác dụng trên web).
- `vani.storefront-extras`: nhãn tiếng Anh khối "bán chạy" đổi sang "Top selling" (từ cũ nằm trong danh sách ngoài phạm vi ADR-033); trang `vani.hello-world` khai cặp với `GET /x/vani-hello-world/greeting` — hai test kiến trúc đang đỏ trên `main`.
- `FieldDefinition::toArray()`: bỏ kiểm `is_string` thừa (Larastan đỏ trên `main` từ 0.5.46).

### Kiểm thử
- `StorefrontApiFirstTest` L45: mỗi cặp trong `STOREFRONT_API_PAIRS` so service tầng Application/Contracts hai phía dùng; khác nhau phải ghi lý do ở `STOREFRONT_SERVICE_DIFFERENCES`.

## 0.5.47 — 2026-11-19 · Extension API 1.12.0 (không đổi)

Củng cố API-first (stabilization S0.5, S0.6). Không đổi API cho plugin.

### Đổi
- Cặp ghi Blade ↔ Storefront API còn validate tay dùng chung FormRequest: `Customer\Contracts\Requests\{LoginRequest, ForgotPasswordRequest, DeleteAccountRequest}`, `Storefront\Http\Requests\{TrackOrderRequest, CancelOrderRequest, OrderReceivedRequest, RetryPaymentRequest, ReturnShippedRequest, ReturnPhotosRequest}`, `vani.wishlist` 1.1.4 `WishlistItemRequest`.
- Arch test `StorefrontApiFirstTest`: mọi cặp ghi xếp loại (dùng chung FormRequest / không có đầu vào kèm lý do), action không validate tay; mọi trang Blade GET có endpoint API GET tương ứng hoặc ghi lý do chỉ-có-trên-web.

### Sửa
- `POST /api/storefront/v1/me/orders/{order}/cancel`: lý do huỷ nhận tối đa 255 ký tự như form Blade và `POST /orders/{order}/cancel` (trước đây 200).

## 0.5.46 — 2026-11-19 · Extension API 1.12.0

ADR-049 đợt A2 + I5 (kết thúc kế hoạch dịch theo khoá). L2, L9 đóng.

### Đổi (API cho plugin)
- `Extension\Contracts\Data\ReportPeriod::PRESETS`: giá trị là **khoá dịch** (`extension::texts.report_period.*`) thay cho nhãn tiếng Việt — hiển thị bằng `__($label)`.

### Đổi
- Exception của tầng Domain (Core) giữ thông báo nội bộ nguyên văn — Domain thuần không gọi `__()`; tầng Application/Http đổi sang thông báo có khoá dịch như trước. `TranslationKeysTest` thêm luật: không nạp bản dịch lúc boot.
- ~950 chuỗi tiếng Việt viết cứng trong PHP (Core + 25 plugin) → khoá `<namespace>::texts.<mục>.<khoá>` (file `resources/lang/{vi,en}/texts.php`): nhãn cấu hình, quyền, menu, thông báo flash, lỗi trả cho người dùng, nhãn báo cáo, khối trang chủ, tên phương thức thanh toán/giao hàng…
- **Định nghĩa đăng ký lúc boot lưu khoá, dịch lúc hiển thị** (theo ngôn ngữ của người xem): `PermissionRegistry::all()`, `AdminMenuRegistry`, `SettingsAdmin` (nhãn/help/lựa chọn; cấu hình `<khoá>.<locale>` được tham số `:locale`), `FieldDefinition::toArray()`, `AdminExtensions` (cột, lọc, thao tác, tab, công cụ, phần form), `RequiredExtensions`, `NotificationType` (nhãn + mẫu mặc định). Plugin ngoài repo: truyền khoá dịch thay cho câu — câu thường vẫn hiện nguyên văn.
- 13 plugin thêm `translations()` (`vani-bank-statement`, `vani-carrier-routing`, `vani-cod-risk-guard`, `vani-cost-price`, `vani-ghn`, `vani-media-webp`, `vani-promotion-rules`, `vani-reports`, `vani-sms-brandname`, `vani-tax-vn-vat`, `vani-video-youtube`, `vani-vietqr`, `vani-vnpay`); 25 plugin tăng patch.
- View in phiếu giao (`ordering::admin.print`) theo ngôn ngữ Admin (`<html lang>`, nhãn).
- `TranslationKeysTest`: mốc ngoại lệ về 0. Vùng không dịch: CLI, log, health-check, `Testing/`, `hooks.php`, `app/Observability`, Pulse, exception cho dev, `#[Deprecated]`, mẫu `preg_*`, dòng `// i18n-ignore: <lý do>` (dữ liệu, vd. tiêu đề cột của định dạng file nhập/xuất — đổi theo ngôn ngữ sẽ làm hỏng nhập lại file).

### Thêm
- Mẫu mail `en` mặc định cho `order_placed`, `order_cancelled`, `shipment_shipped`, `shipment_delivered` (migration, chỉ thêm khi chưa có) — L2.

## 0.5.45 — 2026-11-19 · Extension API 1.11.0 (không đổi)

ADR-049 đợt A3 (phần 2) — mọi trang Vue của Admin dùng khoá dịch. Không đổi API cho plugin.

### Đổi (Admin)
- Trang Vue của Catalog, Inventory, Ordering, Checkout (tạo đơn), Payment, Fulfillment, Returns, Pricing, Promotion, Customer, Extension, Storefront và plugin `vani.cms`, `vani.lookbook`, `vani.size-chart`, `vani.warehouse` dùng `t('<namespace>::admin.<trang>.<khoá>')`; bản dịch `resources/lang/{vi,en}/admin.php` (~1.550 câu). Chọn English ở dropdown là đổi toàn bộ giao diện Vue.
- `vani.cms`: `kindLabels()` / `statusLabels()` thành hàm (tính theo ngôn ngữ lúc gọi).
- `TranslationParams` nhận `null`/`undefined`/`boolean` (hiện như `{{ }}` của Vue).
- Prop `adminI18n` ≈ 126 KB (vi, trước nén), gửi một lần mỗi ngôn ngữ/version.

## 0.5.44 — 2026-11-19 · Extension API 1.11.0 (không đổi)

ADR-049 đợt A3 (phần 1). Không đổi API cho plugin.

### Đổi (Admin)
- Component dùng chung của Admin (`resources/js/admin`: DataTable, Dialog, Combobox, MultiSelect, Select, Pagination, MediaManager/Picker/Field, SkuPicker, Sortable, FileInput, Toaster, Dashboard, form standard) và trang Vue của Identity, Integration, Notification dùng khoá `t('<namespace>::admin.<trang>.<khoá>')` — file `resources/lang/{vi,en}/admin.php` của từng module (`shared::admin` cho component dùng chung). Giá trị mặc định của prop trong `withDefaults` là factory (`() => t(...)`) để đổi theo ngôn ngữ.
- `toast.ts`, `upload.ts` (module thuần, test bằng node) dịch qua `textTranslator.ts` (`translateText()`); `i18n.ts` nối `t()` khi nạp.

## 0.5.43 — 2026-11-19 · Extension API 1.11.0 (không đổi)

ADR-049 đợt A1 (Admin chọn ngôn ngữ).

### Thêm
- Dropdown ngôn ngữ ở thanh trên Admin và trang đăng nhập/quên mật khẩu/lời mời (`LocaleSwitcher`, ẩn khi cửa hàng một ngôn ngữ). `PUT /admin/ngon-ngu` (`admin.locale.update`): nhân viên lưu `staff_users.locale` (audit `identity.staff.profile_updated`), khách lưu phiên `admin_locale`.
- Middleware `Identity\Http\Middleware\UseAdminLocale` trong nhóm `vani.admin` (trước `HandleInertiaRequests`): hồ sơ nhân viên → phiên → mặc định.
- Bản dịch cho Vue: prop `adminI18n` (once prop, khoá `admin-i18n.<locale>.<version>`) = nhóm `admin` của mọi namespace dịch (`Shared\Support\AdminTranslations`); `resources/js/admin/i18n.ts` có `t(key, params)`, `tc(key, count, params)` cùng cú pháp `__()`/`trans_choice()` (phần thuần ở `translate.ts`, test `npm run test:admin`). Plugin có trang Admin: thêm `Resources/lang/{vi,en}/admin.php`.
- Chuỗi vỏ Admin (`AdminLayout`) → `shared::admin.layout.*`.

### Sửa
- Props dùng chung của Admin (`app.locale`, định dạng tiền theo ngôn ngữ) trước đây luôn theo ngôn ngữ mặc định vì được tính trước khi biết nhân viên — nay theo ngôn ngữ của nhân viên.

## 0.5.42 — 2026-11-19 · Extension API 1.11.0

ADR-049 đợt I4. **Thay đổi phá vỡ cho plugin/theme ngoài repo** (Owner: bỏ JSON ngay, không giữ tương thích): bản dịch `Resources/lang/<locale>.json` (khoá = câu tiếng Việt) không còn được dùng.

### Đổi (plugin)
- 10 plugin chuyển sang khoá `vani-<plugin>::storefront.<khoá>` và `$this->translations($this->pluginPath('Resources/lang'), 'vani-<plugin>')`, file `Resources/lang/{vi,en}/storefront.php`; xoá `en.json`: `vani.cms` 1.5.6, `vani.wishlist` 1.1.2, `vani.lookbook` 1.1.5, `vani.size-chart` 1.0.5, `vani.phone-otp-login` 1.0.1, `vani.storefront-extras` 1.2.2, `vani.scarcity-signals` 1.0.3, `vani.tracking-pixels` 1.0.2, `vani.preorder` 1.1.1, `vani.hello-world` 0.3.1.
- `PluginServiceProvider::accountPage()`: `$label` là **khoá dịch** của plugin (vd. `vani-wishlist::storefront.wishlist`), theme hiện theo ngôn ngữ trang.
- Plugin ngoài repo: đổi `__('Câu')` → `__('vani-<plugin>::<nhóm>.<khoá>')`, thêm `Resources/lang/{vi,en}/<nhóm>.php`, thay `loadJsonTranslationsFrom()` bằng `translations()` ([plugin-system §10 bước 11](../05-plugin/plugin-system.md)).

### Test
- Bỏ `StorefrontI18nTest` — `TranslationKeysTest` thay thế; luật 1 (không dùng câu làm khoá) và luật 4 (không JSON) không còn ngoại lệ.

## 0.5.41 — 2026-11-19 · Extension API 1.10.0 (không đổi)

ADR-049 đợt I3. Không đổi API cho plugin.

### Đổi (theme)
- Theme `vani-base` dùng khoá `theme::<nhóm>.<khoá>` (252 câu, nhóm `common`, `layout`, `catalog`, `product`, `cart`, `checkout`, `account`, `order`, `js`), file `lang/{vi,en}/<nhóm>.php`. Bỏ `lang/en.json` và việc nạp JSON của theme (`UseActiveTheme`). **Theme con** đang ghi đè chuỗi bằng `lang/<locale>.json` phải chuyển sang `lang/<locale>/<nhóm>.php` với cùng khoá (chỉ khai khoá muốn đổi).
- Menu tài khoản của Core (`AccountMenuComposer`): nhãn → `storefront::labels.account_{overview,orders,addresses,profile}`.

### Sửa
- Trang tiếng Việt hiện số sản phẩm bằng tiếng Anh ("1 product", "No products") ở danh mục, thương hiệu, tìm kiếm.

## 0.5.40 — 2026-11-19 · Extension API 1.10.0 (không đổi)

ADR-049 đợt I2. Không đổi API cho plugin.

### Đổi
- Module `Storefront`, `Customer` không còn dùng câu làm khoá dịch: nhãn breadcrumb/tài khoản/ảnh sản phẩm → `storefront::labels.*` (nhóm mới), thông báo 404 của Storefront API → `storefront::messages.{brand,category,product}_not_found`, lỗi số điện thoại địa chỉ → `customer::messages.phone_invalid`. Bản `en` của chúng không còn phụ thuộc `en.json` của theme.

### Sửa
- Storefront API ở `/en` (và `Accept-Language: en`) trả thông báo 404 tiếng Anh thay vì tiếng Việt.

## 0.5.39 — 2026-11-19 · Extension API 1.10.0 (không đổi)

ADR-049 đợt I1 (hạ tầng). Chưa đổi chuỗi nào của theme/plugin.

### Thêm
- Namespace dịch `theme::` (`Storefront\Application\Theme\ThemeTranslationLoader`, bọc `translation.loader`): file `custom/theme/<theme>/lang/<locale>/<nhóm>.php`, gộp theo chuỗi theme cha → con (theme con ghi đè từng khoá); `vani.theme` tính lại chuỗi theme mỗi request.
- Arch test `TranslationKeysTest` (5 luật của ADR-049) với mốc ngoại lệ `tests/Architecture/translation-baseline.php` chỉ được giảm (`VANI_UPDATE_TRANSLATION_BASELINE=1` hạ mốc).

### Sửa
- Bản `en` còn thiếu: nhóm khách và tag (Customer), campaign (Promotion), yêu cầu đổi trả + trạng thái đổi trả ở storefront (`storefront::messages.return_*`) — trang `/en` trước đây hiện tiếng Việt cho các thông báo này.

## 0.5.38 — 2026-11-19 · Extension API 1.10.0 (không đổi)

Backlog L33 (một phần). Không đổi API cho plugin.

### Đổi (Admin)
- Danh sách Nhân viên (tên, đăng nhập gần nhất), Nhật ký gửi tin (thời gian, trạng thái), message lỗi ở Tích hợp (#, số lần thử — cột "Lần thử" riêng) sắp xếp theo cột ở server (`ListSort`), dùng `useListQuery`. Prop mới `sort`.
- Lưới Tồn kho điều hướng (lọc, phân trang) qua `useListQuery`: giữ vị trí cuộn, thay lịch sử, làm mờ lưới khi đang tải. Lưới gộp theo sản phẩm × biến thể nên không sắp theo cột.

## 0.5.37 — 2026-11-19 · Extension API 1.10.0 (không đổi)

Backlog L33 (một phần). Không đổi API cho plugin.

### Đổi (Admin)
- Danh sách Khách hàng (tên, ngày tạo), Vận đơn (COD), Thanh toán (số tiền, ngày tạo), Đổi trả (yêu cầu, tiền hoàn), Khuyến mãi (tên, hiệu lực, đã dùng) sắp xếp theo cột ở server (`sort`/`direction`, `Shared\Http\ListSort`), dùng `useListQuery` (giữ bộ lọc, vị trí cuộn, trạng thái đang tải). Prop mới `sort`.

## 0.5.36 — 2026-11-19 · Extension API 1.10.0

Backlog L37 (Owner: CSKH bấm "Giao trước phần có hàng", COD thu theo giá trị từng kiện).

### Thêm (API cho plugin — minor; phá vỡ nhẹ theo R38)
- `Payments::collectCod(int $orderId, int $amount, string $reference, ?int $expected = null)` — thêm `$expected` (tiền thu hộ của kiện). Không truyền: kỳ vọng = phần còn phải thu (hành vi cũ). Cài đặt `Payments` trong plugin (nếu có) phải thêm tham số.
- `IncomingStock::dueBy(string $date)` — hàng đang về có ngày dự kiến ≤ ngày.
- `ShipmentReader`, `ShipmentView` mở cho plugin (`experimental`).

### Đổi
- COD cộng dồn theo kiện: mỗi kiện giao ghi một `cod_collected`; đủ tổng mới `paid`. Số hãng báo khác số của kiện → "Đối soát lệch".
- `FulfillmentService::split()` + thao tác "Giao trước phần có hàng" trên trang đơn (`POST admin/fulfillment/shipments/{id}/split`, ô `move_<order_line_id>`); lỗi `shipment.split_invalid`.
- `vani.preorder` 1.1.0: chặn đẩy hãng theo từng kiện; ô "Đặt trước quá ngày dự kiến (SKU còn đơn chờ)" ở Việc cần làm.

## 0.5.35 — 2026-11-19 · Extension API 1.9.0 (không đổi)

Backlog L20 (Owner: việc tồn kho hàng loạt lớn chạy nền). Không đổi API cho plugin.

### Đổi
- Nhập file tồn và sửa tồn hàng loạt: quá 1.000 dòng/biến thể → chia lô 500 chạy nền (`Inventory\Application\StockBulkRun`, `ApplyStockChunkJob`, `Bus::batch`, queue `default`) dưới danh tính nhân viên đã bấm; trang Tồn kho (`?run=`) hiện tiến độ và kết quả qua `GET admin/inventory/stock/runs/{run}`. Bỏ trần 5.000 (trần an toàn 50.000 dòng/file, 100.000 biến thể/lần). Trang xem trước file lớn trả tối đa 1.000 dòng, ưu tiên dòng lỗi/thay đổi (`hidden_lines`).
- **Production cần worker queue `default` chạy** (Horizon đã cấu hình) — không có worker thì việc lớn đứng ở 0%.

### Sửa
- MySQL: số bán được (`StockQueries::sellableByVariant` — lưới tồn, Tổng quan) lỗi 1690 "BIGINT UNSIGNED out of range" khi một biến thể có tồn an toàn lớn hơn tồn khả dụng — cả trang Tồn kho trả 500. Điều kiện lọc nay so sánh thay vì trừ.

## 0.5.34 — 2026-11-19 · Extension API 1.9.0

Backlog L44 (Owner: sản phẩm ngừng bán → 410 + gợi ý).

### Thêm (API cho plugin — minor)
- `CatalogReader::discontinuedProduct(string $slug, string $locale): ?array{name, category_slug}` — sản phẩm lưu trữ theo slug.

### Đổi
- `slug_redirects` thêm cột `locale` (migration mới; `''` = slug gốc): slug riêng của bản dịch (`style_translations`, `category_translations`) đổi → link cũ của ngôn ngữ đó 301. `CatalogReader::slugRedirect()` ưu tiên slug của ngôn ngữ đang xem.
- Trang sản phẩm ngừng bán → HTTP 410 + view mới `theme::pages.product-gone` (gợi ý 8 sản phẩm cùng danh mục), `noindex`. Theme con không có view này dùng bản của `vani-base`.

## 0.5.33 — 2026-11-19 · Extension API 1.8.0 (không đổi)

### Sửa
- Outbox: deadlock InnoDB giữa các worker (CI run 44346155925, `OutboxConcurrencyTest` đỏ ~1/12 lần trên MySQL 8.4): `OutboxWorker::reclaimStuck()` chạy `UPDATE … WHERE status = 'processing'` ở mỗi lượt, khoá khoảng chỉ mục `status` và chạm với câu ghi "đã gửi" của worker khác. Nay đọc id không khoá trước, chỉ UPDATE theo khoá chính khi thật sự có message kẹt; `claim()` tự thử lại khi gặp deadlock (3 lần). Lỗi gốc hiện ra dưới dạng `TypeError` vì `Concurrency\ProcessDriver` của Laravel không dựng lại được `QueryException` từ tiến trình con.

## 0.5.32 — 2026-11-18 · Extension API 1.8.0

Backlog L40: xác minh email sau khi đổi email trong hồ sơ. Từ bản này `vanishop.extension_api_stage = dev` (Owner 2026-11-18): API cho plugin chưa chốt, thay đổi phá vỡ chỉ cần tăng minor + ghi ở đây; plugin trong repo cập nhật theo ([ADR-048 — sửa đổi](../19-adr/ADR-048-extension-api-version.md)).

### Thêm (API cho plugin — minor)
- `CustomerSessions::sendEmailVerification(int $customerId): bool`, `CustomerSessions::verifyEmail(string $token): ?CustomerData` — gửi link xác minh email hiện tại của tài khoản (link một lần, hiệu lực `verify_ttl_hours`), bấm link → đã xác minh.
- **Phá vỡ (giai đoạn dev — ADR-048 sửa đổi 2026-11-18):** `CustomerData` thêm tham số constructor `bool $emailVerified = false` (`email_verified` trong `toArray()`). Plugin tự dựng `CustomerData` (fake trong test) không phải sửa vì có giá trị mặc định.
- `CustomerRejected::emailLinkInvalid()` (`customer.email_link_invalid`, 422), `emailAlreadyVerified()` (`customer.email_already_verified`, 409).

### Thêm (Storefront API — không phá vỡ)
- `POST /me/email/verification` (gửi lại link, 202), `POST /auth/email/verify` (`token`) — xác minh, không đăng nhập. `GET/PATCH /me` có `email_verified`; `PATCH /me` đổi email → tự gửi link tới email mới.
- Headless: `vanishop.customer.email_auth.verify_email_url` (`VANI_CUSTOMER_VERIFY_EMAIL_URL`, có `{token}`).

### Đổi (theme)
- Trang Hồ sơ: email chưa xác minh hiện "Email chưa xác minh. Gửi lại link xác minh" (form `storefront.account.email.resend`); link trong email mở `storefront.account.email.verify` (không cần đăng nhập).

## 0.5.31 — 2026-11-18 · Extension API 1.7.0

Backlog L10 (Owner quyết: gợi ý shop chịu phí ship trả khi lỗi do cửa hàng).

### Thêm (API cho plugin — minor)
- `ReturnStatistics::byReason()`: mỗi dòng thêm `store_fault` (lý do "lỗi do cửa hàng") và `store_shipping_fee` (phí ship trả hàng cửa hàng chịu, yêu cầu đã hoàn tất).

### Đổi
- Hoàn tất yêu cầu hoàn tiền (Admin → Đổi trả → chi tiết): thêm phí ship trả hàng + ai chịu (`return_shipping_fee`, `return_shipping_payer` — migration mới). Khách chịu → trừ vào tiền hoàn; cửa hàng chịu → không trừ. Lý do "lỗi do cửa hàng" → mặc định cửa hàng chịu. `ReturnService::resolve()` nhận thêm hai tham số tuỳ chọn.
- `vani.reports` 1.3.1: báo cáo "Lý do trả" có cột Nhóm (Lỗi do cửa hàng / Phía khách), cột và chỉ số "Phí ship trả shop chịu", chỉ số tỷ lệ lỗi do cửa hàng.

## 0.5.30 — 2026-11-18 · Extension API 1.6.0

Backlog L16 (Owner quyết: giữ ảnh đổi trả 90 ngày sau khi yêu cầu đóng).

### Thêm (API cho plugin — minor)
- `OrderReader::customerOrderIds(int $customerId): list<int>` — mọi đơn của một khách (kể cả đơn huỷ), để xoá dữ liệu cá nhân gắn với đơn khi khách bị ẩn danh hoá.
- `ReturnView::$acceptsAttachments` — yêu cầu còn nhận thêm ảnh (chờ duyệt/đã duyệt, chưa đủ 5 ảnh).

### Thêm (Storefront API — không phá vỡ)
- `POST /orders/{order}/returns/{return}/photos` (multipart `photos[]`): khách gửi thêm ảnh cho yêu cầu còn mở; `returns[].can_add_photos` trong đơn. Blade: form "Gửi thêm ảnh" trên trang đơn (`storefront.order.returns.photos`).

### Đổi
- Ảnh đổi trả là dữ liệu cá nhân: lệnh hằng đêm `vani:returns:purge-attachments` (03:45) xoá ảnh (file + dòng) của yêu cầu đã hoàn tất/từ chối/huỷ quá `vanishop.returns.attachments_retention_days` (90, `VANI_RETURN_ATTACHMENTS_RETENTION_DAYS`); khách bị ẩn danh hoá (`CustomerAnonymized`) → xoá ngay ảnh của mọi đơn của khách.

## 0.5.29 — 2026-11-18 · Extension API 1.5.0

Backlog L22.

### Thêm (API cho plugin — minor)
- Domain event `Modules\Tenancy\Events\SettingChanged` (`namespace`, `key`, `value` — null khi xoá hoặc cấu hình `secret`), phát sau commit mỗi lần `Settings::set`/`forget`. Plugin nghe để phản ứng khi cấu hình đổi (`onEvent`, hoặc action `vani.event.tenancy.setting_changed`).

### Sửa
- Ảnh chọn ở cấu hình kiểu `media` (Ảnh thay thế, Ảnh khi chia sẻ link, cấu hình `media` của plugin) nay là "đang dùng" trong Thư viện ảnh — không xoá được; đổi/bỏ cấu hình thì ảnh cũ được thả (Catalog `DeclareSettingMedia`). Cấu hình đã lưu trước 0.5.29 được khai báo ở lần lưu kế tiếp.

## 0.5.28 — 2026-11-18 · Extension API 1.4.0 (không đổi)

Backlog L32. Không đổi API cho plugin.

### Đổi (Admin)
- Form khuyến mãi: danh sách voucher phân trang 50 mã/trang (`voucher_page`) và ô tìm theo mã (`voucher_q`, chuẩn hoá như khi tạo mã) — trước chỉ hiện 200 mã mới nhất, khuyến mãi có hàng nghìn mã riêng cho từng khách thì mã cũ không bật/tắt được. Props mới `voucherFilters`, `voucherPagination`.

## 0.5.27 — 2026-11-18 · Extension API 1.4.0 (không đổi)

Backlog L31: đặt vận đơn không giữ khoá trong lúc chờ hãng. Không đổi API cho plugin (`ShippingCarrier::createShipment` vẫn được gọi một lần cho mỗi lần đặt, nay ngoài transaction).

### Đổi
- `FulfillmentService::book` (nút "Đẩy lên hãng", hàng loạt, job, `ShipmentBooking`): giữ chỗ bằng lease (`shipments.booking_started_at`, `booking_lease`, migration mới) → gọi hãng ngoài transaction → ghi kết quả nếu lease còn của mình. Lần đặt trùng trong lúc hãng chưa trả lời → lỗi `shipment.booking_in_progress` (409). `TransactionBoundaryTest` không còn ngoại lệ nào.

## 0.5.26 — 2026-11-18 · Extension API 1.4.0 (không đổi)

Backlog §6b đợt 1 (L5, L13, L15, L34). Không đổi API cho plugin.

### Đổi
- `Carts::markOrdered` (đặt đơn từ một phần giỏ): các dòng còn lại được **chọn lại** — khách quay lại giỏ là thanh toán được ngay (L5, Owner quyết; trước: giữ trạng thái bỏ chọn).
- Gỡ chuỗi `storefront::messages.return_reasons` không còn dùng (lý do đổi trả lấy từ danh mục) (L13).

### Kiểm thử
- Bộ test chạy `--parallel` không còn phụ thuộc thứ tự (L34): test lệnh `vani:warehouse:reconcile` đăng ký lệnh vào console kernel; `AdminNavigationGroupsTest` kiểm nhóm của mục menu, không kiểm thứ tự (vị trí menu do Owner chỉnh).

## 0.5.25 — 2026-11-18 · Extension API 1.4.0

Storefront S3: SEO và chia sẻ link.

### Thêm (API cho plugin — minor)
- `CatalogReader::slugRedirect(string $subject, string $slug, string $locale): ?string` + hằng `SLUG_PRODUCT`, `SLUG_CATEGORY`, `SLUG_BRAND`: slug hiện tại của bản ghi từng dùng `$slug` (đổi slug ở Admin → bảng `slug_redirects`). Plugin có trang theo slug của Catalog dùng để chuyển hướng 301.
- `CatalogReader::category()` / `categoryTree()` (và Storefront API `GET /categories`, `/categories/{slug}`): thêm `meta_title`, `meta_description`.

### Đổi (theme)
- Layout in thẻ Open Graph/`twitter:card` cho trang công khai được index, mô tả dự phòng = mô tả cửa hàng; trang đặt section `og_image`, `og_type` (theme con/plugin không tự in `og:*`). `theme::pages.category`, `theme::pages.brand` nhận `$meta` (`Storefront\View\PageMeta`); `$page['meta']['image']` ở trang sản phẩm. Trang chủ có JSON-LD `Organization` + `WebSite`.
- `$shell['share']` = `{site_name, description, image, locale, json_ld}`.
- `vani.cms` 1.5.5, `vani.lookbook` 1.1.4: thẻ chia sẻ qua section, không tự in.

### Sửa
- Canonical/hreflang không còn kèm bộ lọc, sắp xếp, `utm_*`; trang 2 trở đi tự canonical (trước: về trang 1). Trang tìm kiếm `noindex`.
- Trang thương hiệu không có mô tả in thẻ `<meta name="description" content="">` rỗng.
- `image` trong JSON-LD `Product` là URL tuyệt đối.

### Cấu hình
- `core`/`storefront.meta_description`, `core`/`storefront.share_image` (Admin → Cấu hình); `vanishop.locale.og_locales`.

## 0.5.24 — 2026-11-18 · Extension API 1.3.0 (không đổi)

Storefront S2: checkout trên điện thoại. Không đổi API cho plugin.

### Đổi (theme)
- `theme::pages.checkout` nhận `$form` (`Storefront\View\CheckoutForm`): `values` (giá trị từng ô — `old`, hoặc điền sẵn từ hồ sơ + địa chỉ mặc định khi khách đăng nhập), `saved_addresses`, `errors` (tóm tắt lỗi). Theme con override trang checkout: đọc `$form['values'][<ô>]` thay cho `old()`.
- Tóm tắt lỗi đầu trang (`[data-checkout-errors]`), thanh đáy điện thoại (`[data-checkout-bar]`), ô lọc phường/xã (`[data-ward-filter]`, cả `theme::pages.account.address-form`), ô "Địa chỉ đã lưu" (`[data-checkout-saved-address]`). Đổi phường/phương thức → tính lại và thay `[data-checkout-summary]`, `[data-checkout-shipping]`, `[data-checkout-payment]`, `[data-checkout-bar]`, sau đó phát `vani:content-updated` (slot của plugin trong các khung này được render lại).

### Sửa
- Lỗi chung của checkout (tổng đã đổi, hết hàng…) không hiện khi tắt JS.
- Đổi phường/phương thức giao không tính lại phí giao (plugin hãng tính phí theo địa chỉ → tổng hiển thị cũ, đặt hàng bị từ chối "tổng đã thay đổi").
- Docblock `CustomerSessions::REQUEST_ATTRIBUTE` ghi giá trị là `CustomerData`; thực tế là model khách (đọc `id`, dùng `Customers::find`).

## 0.5.23 — 2026-11-18 · Extension API 1.3.0 (không đổi)

Storefront S1: rào chắn mobile & tốc độ. Không đổi API cho plugin.

### Đổi (theme)
- Hiệu ứng hiện dần `data-vani-motion*` chạy bằng CSS transition + `IntersectionObserver`, không tải thư viện Motion nữa (JS trang danh sách 210 → 34 KB, chưa nén). Phần tử trong màn hình đầu lúc tải trang hiện ngay (trước đây ẩn tới khi thư viện tải xong — gồm ảnh hero, làm chậm LCP). `window.vaniLoadVendor('motion')` vẫn dùng được. Theme con có CSS riêng cho `[data-vani-motion-pending]`: trạng thái chờ nay là `opacity: 0; transform: translateY(12px)` (fade: chỉ opacity), độ trễ so le qua biến `--vani-motion-delay`.
- `theme::partials.product-grid` nhận `$eager` (số ảnh đầu tải ngay); `theme::partials.product-card` nhận `$loading`. Trang danh sách: 2 ảnh đầu `eager` + `fetchpriority="high"`.

### Kiểm thử
- `tests/Browser/StorefrontMobileBudgetTest`: ở 375px không cuộn ngang, ảnh có `width`/`height`, JS ≤ 64 KB, CSS ≤ 96 KB lúc mở trang, ảnh màn hình đầu của trang danh sách/sản phẩm không lazy, không phần tử màn hình đầu bị ẩn chờ hiệu ứng; 320px không cuộn ngang.

## 0.5.22 — 2026-11-18 · Extension API 1.3.0 (không đổi)

### Sửa
- `vani:plugin:upgrade <id>` khi plugin đã ở version trong code: báo "đã ở version …" và **trả mã 0** (trước là mã 1 — vòng nâng mọi plugin lúc deploy báo lỗi giả, backlog L38). Hạ version, không tương thích, migration lỗi vẫn mã 1. Admin vẫn báo như cũ (`PluginAlreadyCurrent` là một `PluginOperationFailed`).

## 0.5.21 — 2026-11-18 · Extension API 1.3.0 (không đổi)

Theme `vani-base` đợt 2: layout và partial không còn tự tính. Không đổi API cho plugin.

### Đổi (theme)
- View composer mới (`Storefront\View\Composers`): `$shell` cho layout (menu, thanh thông báo, liên hệ/mạng xã hội/phương thức thanh toán/bản quyền ở chân trang, link tài khoản theo khách, ô tìm kiếm, thay đổi giỏ, URL `window.vani`), `$listingView` cho danh sách (link lọc/sắp xếp/phân trang, form khoảng giá), `$sizes` cho `partials.image`, `$productFrame` cho thẻ sản phẩm và giỏ mini, `$notifications` cho thông báo, `$accountLinks` cho menu tài khoản. Bảng biến: [storefront §4c-2](../14-storefront/storefront.md). Theme con override các view này: đọc biến dựng sẵn thay vì gọi `ListingUrl`, `ResponsiveImage`, `StoreClock`, `CartController::CHANGE_FLASH`, `vani_product_ratio()`, `request()`, `session()`.
- Ngày giờ đơn hàng định dạng sẵn: `placed_at_label` (danh sách đơn và chi tiết đơn ở trang tài khoản), `returnForm.deadline_label`.

### Sửa
- Id phần tử thông báo/toast in nguyên chữ `{{ $index }}` (mọi mục cùng id) — nay `vani-notification-0`, `vani-toast-0`…

## 0.5.20 — 2026-11-18 · Extension API 1.3.0 (không đổi)

Theme `vani-base`: tính toán chuyển khỏi template trang sản phẩm và breadcrumb. Không đổi API cho plugin.

### Đổi (theme)
- `theme::pages.product` nhận thêm `$page` (`Storefront\View\ProductPage`): metadata + dự phòng (tiêu đề, mô tả từ mô tả sản phẩm, JSON-LD), breadcrumb, gallery (khung, ảnh phóng to), bộ chọn biến thể (tên/giá trị ô nhập, giá từng SKU dạng HTML) và CSS ẩn/hiện nhóm SKU (mã giá trị thoát đúng cú pháp chuỗi CSS — trước đây `addslashes`). Template không còn gọi `StructuredData::product`, `VariantSelector::for`, `vani_product_ratio()` hay đọc `request()`. Theme con override trang sản phẩm: đọc `$page` thay vì tự tính. [storefront §4c-1](../14-storefront/storefront.md).
- Partial `theme::partials.breadcrumb` vẫn nhận `$crumbs`; Core gắn `$breadcrumb = {items, json_ld}` qua view composer (`Storefront\View\Breadcrumbs`). Theme con override partial: hiển thị `$breadcrumb` thay vì tự dựng. Trang danh mục/thương hiệu nhận `$crumbs` từ controller.
- Mô tả meta trang sản phẩm: thiếu `meta_description` → đoạn đầu mô tả (≤ 160 ký tự) thay vì để trống; không có mô tả → không in thẻ.

## 0.5.19 — 2026-11-18 · Extension API 1.3.0

Stabilization A10 — Báo cáo lợi nhuận gộp và đổi trả.

### Thêm (API cho plugin)
- `Ordering\Contracts\OrderStatistics::variantSales(from, to, timezone)` — số lượng và doanh thu dòng đơn theo SKU, theo ngày (đơn không huỷ; chưa gồm phí giao; hàng trả không trừ).
- `Returns\Contracts\ReturnStatistics` (mới): `byVariant` (số lượng trả, tiền hoàn theo SKU), `byReason` (số yêu cầu, số lượng theo lý do, có nhãn) — yêu cầu tạo trong kỳ, trừ bị từ chối/đã huỷ.
- `Fulfillment\Contracts\DeliveryStatistics` (mới): `cod(from, to)` — vận đơn COD trong kỳ: tổng, đã giao, giao thất bại (đang hoàn/đã hoàn về), tiền COD không thu được.
- Hook filter `vani.pricing.unit_costs` (Pricing): giá vốn đơn vị theo variant id cho báo cáo lợi nhuận gộp; SKU không có giá vốn thì không có khoá.

### Plugin
- `vani.reports` 1.3.0: báo cáo "Lợi nhuận gộp theo ngày", "Lợi nhuận gộp theo sản phẩm" (giá vốn qua `vani.pricing.unit_costs`; SKU thiếu giá vốn ghi rõ và tách doanh thu riêng, không coi giá vốn = 0; chưa có nguồn giá vốn thì báo cần bật plugin Giá vốn), "Đổi trả theo sản phẩm" (tỷ lệ trả so với số bán cùng kỳ), "Lý do trả & giao thất bại" (COD giao thất bại, tiền COD không thu được). Xuất CSV như các báo cáo khác.
- `vani.cost-price` 1.1.0: cấp giá vốn cho `vani.pricing.unit_costs`.

## 0.5.18 — 2026-11-18 · Extension API 1.2.0

Stabilization A9 — Đối soát COD.

### Thêm
- Nhập bảng kê COD của hãng vận chuyển (`Giao hàng → Vận đơn → Nhập bảng kê COD`, module Fulfillment — `CodStatement`, route `admin.fulfillment.cod-statements.*`, quyền `payments.confirm`): file .xlsx/.csv có cột mã vận đơn + tiền thu hộ (+ phí, nếu có; nhận "199.000", "199,000 đ"); xem trước từng dòng (khớp / lệch tiền / không có vận đơn / vận đơn chưa giao / đã đối soát trước đó / lặp trong file / số tiền sai) rồi mới ghi. Áp dụng: dòng khớp → sổ đối soát `matched` (nguồn `cod_statement`, tham chiếu = mã vận đơn) và ghi nhận đã thu nếu khoản COD chưa được ghi (`Payments::collectCod`, idempotent); dòng lệch → hàng đợi "Đối soát lệch" ở trang Thanh toán. Nhập lại cùng file không ghi lần hai; có audit `payment.cod_statement.imported`.
- `Payment\Contracts\Reconciliations::recorded(source, references)` — các tham chiếu đã có trong sổ đối soát của một nguồn (để plugin đối soát xem trước file, đánh dấu dòng đã nhập). Thêm phương thức → Extension API 1.2.0 (tương thích ngược với plugin `^1.x` chỉ gọi contract).

## 0.5.17 — 2026-11-18 · Extension API 1.1.0 (không đổi)

Stabilization A8 — Đơn hàng. Không đổi API cho plugin.

### Thêm
- Tạo đơn trong Admin (`Đơn hàng → Tạo đơn`, module Checkout — `AdminOrders`, route `admin.orders.new*`): tìm SKU đang bán, số lượng, người nhận + địa chỉ theo danh mục địa giới, phí giao, thanh toán; tính tiền qua `Checkout::quote` trên giỏ phía server của form (đồng bộ dòng mỗi lần tính) → `placeOrder` nguồn `admin` (cùng luật giá, khuyến mãi, phí giao, giữ hàng; tổng đổi giữa chừng → báo; khoá idempotency của form chống tạo trùng khi bấm lại).
- Xuất đơn ra Excel theo đúng bộ lọc của danh sách: mỗi đơn một dòng hoặc mỗi dòng SKU một dòng (tối đa 10.000 đơn), ghi audit `orders.exported`.

### Sửa
- Chữ trợ giúp cài đặt "Cho phép khách vãng lai đặt hàng" và `CheckoutRejected::signInRequired` còn nhắc "đăng nhập (OTP)" — nay "đăng nhập" (email mặc định từ 0.5.12).

## 0.5.16 — 2026-11-18 · Extension API 1.1.0 (không đổi)

Stabilization A7 — Kiểm kê nhanh. Không đổi API cho plugin.

### Thêm
- Phiên kiểm kê (`Tồn kho → Kiểm kê`, `StockCountService`, bảng `stock_counts`/`stock_count_lines`, số `KK<yymm>-0001`): quét/gõ SKU (mỗi lần +1, "SKU 12" = +12) hoặc tải file, lưu ngay (nhiều người cùng đếm; ô quét gửi theo hàng đợi nên quét nhanh không mất mã), sửa/bỏ số đếm; mỗi lần ghi số đếm lưu tồn hệ thống lúc đó → "Áp dụng" chỉ ghi phần chênh `số đếm − tồn lúc đếm` (hàng bán trong lúc đếm giữ nguyên; chênh âm quá tồn hiện tại → ghi tới 0), một lần mỗi phiên; SKU chưa đếm không đổi. Đọc SKU/số lượng dùng chung với phiếu nhập (`SkuQuantityRows`).

## 0.5.15 — 2026-11-18 · Extension API 1.1.0 (không đổi)

Stabilization A6 — Nhập hàng (thao tác SME). Không đổi API cho plugin.

### Thêm
- Phiếu nhập nhanh (`Tồn kho → Nhập hàng`, `StockReceiptService`, bảng `stock_receipts`/`stock_receipt_lines`): số phiếu `PN<yymm>-0001`; dòng thêm bằng gõ/quét SKU (Enter, quét lại cộng dồn, "SKU 5"), dán nhiều dòng hoặc tải file (.xlsx/.csv); nháp sửa được (khoá lạc quan) → "Nhập kho" cộng tồn một lần (biến động mới `receive`, `reference` = số phiếu) và trừ hàng đang về (ADR-047); phiếu đã nhập/huỷ không sửa. Đơn mua nhiều bước, nhận một phần, giá vốn để plugin (backlog L41).

## 0.5.14 — 2026-11-18 · Extension API 1.1.0 (không đổi)

Stabilization A5 — Pricing. Không đổi API cho plugin.

### Thêm
- Đổi giá niêm yết theo bộ lọc: danh sách sản phẩm có "Chọn tất cả N sản phẩm khớp bộ lọc" (tới 2000, `GET products/ids`) cho mọi thao tác hàng loạt; "Đổi giá" có bước xem trước (số SKU, khoảng giá cũ → mới, cảnh báo qua hook `vani.pricing.bulk.warnings`, dòng mẫu). Thao tác hàng loạt khai `preview_url` → hộp xác nhận hiện kết quả xem trước (`ConfirmOptions.details`).
- Lịch sử giá theo SKU (`Pricing → Lịch sử giá`): mọi lần đổi giá — người đổi, thời điểm, bảng giá, giá và giá gạch cũ → mới; tìm theo SKU/mã/tên sản phẩm, lọc theo bảng giá. Contract giữa module `Identity\Contracts\StaffNames` (id → tên nhân viên).
- Tổng quan giá ở đầu trang Bảng giá (`PriceOverview`): đợt sale/thành viên đang chạy (đánh dấu sắp kết thúc trong 3 ngày), sắp bắt đầu trong 7 ngày; SKU đang bán chưa có giá niêm yết (mẫu có link sửa sản phẩm); cảnh báo trên giá đang chạy theo nhãn của hook `vani.pricing.bulk.warnings` (vd. "Dưới giá vốn" khi bật `vani.cost-price`), kiểm tối đa 500 giá.

## 0.5.13 — 2026-11-17 · Extension API 1.1.0 (không đổi)

Stabilization A4 — Admin Catalog. Không đổi API cho plugin.

### Thêm
- Danh sách sản phẩm lọc theo danh mục (gồm danh mục con), thương hiệu (cả "chưa có thương hiệu"), bộ sưu tập; thao tác hàng loạt: thêm/gỡ danh mục, đổi/bỏ thương hiệu, thêm/gỡ bộ sưu tập, xoá bản nháp (`ProductBulkEditor`).
- Nhân bản sản phẩm thành bản nháp (`ProductDuplicator`): nội dung, phân loại, thuộc tính, trục tuỳ chọn, SKU mới, ảnh, video; event giữa module `Catalog\Events\ProductDuplicated` — Pricing chép giá niêm yết sang SKU mới. Không chép tồn kho.
- Báo sản phẩm thiếu dữ liệu: nhãn trên từng dòng và bộ lọc "Thiếu dữ liệu" (chưa có SKU, ảnh, danh mục, mô tả; SKU đang bán thiếu khối lượng). Giá thiếu báo ở tổng quan giá (A5).
- Nhập/xuất sản phẩm bằng file (`ProductFile`, .xlsx/.csv): mỗi SKU một dòng, file xuất là mẫu nhập lại; xem trước chưa ghi gì (token 30 phút), ô trống = giữ nguyên, sản phẩm mới là bản nháp; thương hiệu và giá trị tuỳ chọn chưa có thì tạo, danh mục/loại tuỳ chọn phải có sẵn; cột theo SKU của `VariantFieldProvider` (giá niêm yết, giá gạch, giá vốn…) theo quyền sửa. `ProductService::inputFor()` dựng ProductInput từ dữ liệu hiện tại.

## 0.5.12 — 2026-11-17 · Extension API 1.1.0

**Email + mật khẩu là cách đăng nhập mặc định của khách; OTP theo số điện thoại chuyển thành plugin `vani.phone-otp-login`.** Phá vỡ Storefront API v1 ở nhóm `auth/*` (môi trường dev, không giữ tương thích ngược).

### Thêm (API cho plugin, `experimental`)
- `Modules\Customer\Contracts\PhoneOtpLogin` — `requestCode(phone, ip)`, `login(phone, code, device)`: khung OTP + quy tắc tài khoản của Core cho plugin đăng nhập OTP.
- `Modules\Storefront\Contracts\CustomerSignIn` — `signIn(request, token, customerId)`: đưa khách vào phiên web của storefront native (cấp lại phiên, gộp giỏ vãng lai, trả URL quay lại).

### Đổi (Storefront API v1)
- Thêm `POST /auth/register` (202, gửi link xác minh — tài khoản chỉ tạo khi bấm link), `POST /auth/register/verify` (token → tài khoản + phiên), `POST /auth/password/forgot` (luôn 202), `POST /auth/password/reset` (204, thu hồi mọi phiên).
- `POST /auth/login` nhận `email` + `password` (thay `phone`); sai quá 5 lần/phút → `customer.too_many_attempts`.
- Bỏ `POST /auth/otp/request`, `POST /auth/otp/verify` → plugin `vani.phone-otp-login`: `POST /x/vani-phone-otp-login/otp/request|verify`.
- `POST /me/delete` nhận `password` (thay mã OTP `delete_account`); tài khoản chưa có mật khẩu → `customer.password_required`.
- `customer.v1.phone` có thể `null` (tài khoản đăng ký bằng email).
- Đăng nhập mạng xã hội: ghép theo email đã xác minh (tạo tài khoản nếu chưa có), rồi SĐT đã xác minh của khách đang có; mã lỗi `customer.social_phone_required` → `customer.social_email_required`.

### Đổi (hành vi)
- Hồ sơ khách vãng lai cùng email thành tài khoản khi bấm link xác minh (giữ lịch sử đơn). Khách vãng lai đặt hàng với SĐT chưa có hồ sơ và email **đã xác minh** của một tài khoản → đơn vào lịch sử tài khoản đó. Đổi email trong hồ sơ bỏ dấu đã xác minh (cột mới `customers.email_verified_at`).
- Storefront native: trang đăng nhập email + mật khẩu (`window.vani.auth.login`), trang đăng ký, quên/đặt lại mật khẩu; xoá tài khoản nhập lại mật khẩu. Form OTP do plugin gắn vào slot `vani.storefront.account.login`.
- `OtpPurpose::DeleteAccount` không còn được Core dùng (giữ trong enum để không phá API cho plugin).

## 0.5.11 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Kiểm chứng phát hành 0.5.x (V6). Không đổi public API.

### Sửa
- **`migrate:rollback` toàn bộ dừng ở `create_variants_table`** (FK từ `variant_option_values`): `create_option_tables` (ADR-045) có `down()` rỗng. Nay dựng lại cấu trúc màu × size (bảng rỗng); catalog đã có biến thể thì dừng với thông báo — quay lại bằng backup.
- `add_variant_options_to_order_lines` có `down()` thật: đưa lại `color_name` (giá trị trục Màu) + `size_code` (mã trục Size).
- CI: bước từ điển dữ liệu chạy thêm rollback toàn bộ rồi migrate lại trên MySQL 8.4.

## 0.5.10 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Kiểm chứng phát hành 0.5.x (V1, V3) — lần đầu chạy cả bộ test với cache trên Redis. Không đổi public API.

### Sửa
- **`/health` luôn trả 503 khi cache là Redis** (bắt buộc ở production): Redis trả số nguyên về dạng chuỗi nên phép thử cache `=== 1` luôn sai. Phép thử nay dùng chuỗi ngẫu nhiên; nhịp scheduler nhận timestamp dạng chuỗi (trước luôn báo `degraded`).
- **Circuit breaker của Integration không bao giờ mở trên Redis** (cùng nguyên nhân): connector hỏng vẫn bị gọi và tốn lượt thử.
- Từ điển dữ liệu: thêm `customer_notes`, `incoming_stock`, `reconciliation_entries`, cột mới của `styles`.
- Test: `VariantOptionsSnapshotTest` không so thứ tự khoá JSON (MySQL sắp lại); test dùng `travel()` vượt TTL cache quay về store `array` (`TestCase::useArrayCache()`).

## 0.5.9 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Rà soát và sửa lỗi sau đợt củng cố kiến trúc. Không đổi public API.

### Sửa
- **IPN về sau khi khách huỷ đơn bị lỗi 500, tiền không được ghi nhận** (do máy trạng thái 0.5.4 thiếu `cancelled → paid`): nay ghi nhận rồi tự hoàn (`late_payment_after_cancel`) như trường hợp hết hạn.
- **Khoản đã hoàn hết nhận thêm IPN "đã trả" (mã giao dịch khác)**: trước 0.5.4 chuyển ngược về `paid` và phát lại `PaymentCaptured`; 0.5.4 thành lỗi 500. Nay coi là bản trùng — mọi chốt ghi nhận tiền dùng `PaymentStatus::everCollected()`.
- `IncomingStock::set()` không còn ghi đè `created_at` khi cập nhật số hàng đang về.
- `vani:plugin:doctor` cảnh báo `incompatible_extension_api` cho plugin chưa cài viết cho version API cho plugin khác (trước chỉ báo `requires.vanishop`).
- Circuit breaker theo plugin không còn hỏi cache ở mỗi listener slot/filter: giữ trạng thái trong tiến trình 5 giây.
- Theme `vani-base`: thiếu bản dịch tiếng Anh của "Thông báo" (Toast) — `StorefrontI18nTest` xanh lại.
- Test trình duyệt `ProductFormTest` (chuyển sản phẩm đơn ⇄ có biến thể): kiểm hiển thị thay vì có trong DOM (khối dùng `v-show`).

## 0.5.8 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Củng cố kiến trúc — đợt K5 "tài liệu và quyết định". Không đổi code hành vi.

### Thêm
- `modules/<Module>/README.md` cho 18 module: vòng, mức domain, trách nhiệm, bất biến, bảng sở hữu, contract công bố (plugin/experimental/giữa module), event. Arch test D5: README liệt kê đủ bảng sở hữu theo migration.
- Glossary: 13 thuật ngữ vận hành và hợp đồng plugin (chờ xác nhận, đẩy lên hãng, đặt trước, chờ hàng, đối soát lệch, chuyển trả, API cho plugin, experimental…).
- Quyết định C3: giữ `Catalog\Media` và `Storefront\{Theme,Menus,Links,Blocks}` ở Core; `Integration` đóng băng tăng trưởng.

## 0.5.7 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Củng cố kiến trúc — đợt K4/D4 "controller mỏng". Không đổi public API.

### Đổi (nội bộ)
- 25 controller Admin/webhook không còn tự truy vấn: truy vấn đọc chuyển sang `Modules\<M>\Application\AdminQueries` (Catalog, Customer, Fulfillment, Identity, Inventory, Notification, Ordering, Payment, Pricing, Promotion, Returns), controller nhận qua constructor.
- Arch test R9/D4 (`ModuleBoundaryTest`): controller không dùng `::query()`, `DB::`, gọi truy vấn tĩnh trên model. Type-hint model cho route model binding và hàm tiện ích tĩnh của model vẫn được.

## 0.5.6 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Củng cố kiến trúc — đợt K4/D3 "Domain Fulfillment". Không đổi public API.

### Đổi (nội bộ)
- `Fulfillment\Domain`: `AllocationCheck` (phân bổ khớp dòng đơn và hàng đang giữ theo kho), `ShipmentCod` (COD thu ở vận đơn đầu), `BookingRetry` (hết lượt đặt lại), `ShipmentStatus::awaitsBooking()` — unit test không cần DB.
- `FulfillmentService` 426 → 356 dòng; chọn hãng tách ra `CarrierSelection`.

## 0.5.5 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Củng cố kiến trúc — đợt K4/D2 "Domain Returns". Không đổi public API (contract `Returns` giữ nguyên).

### Đổi (nội bộ)
- `Returns\Domain`: `ReturnLimits` (số còn trả được theo dòng, giới hạn tiền hoàn), `ReturnProgress` (`return_status` của đơn), `ReturnCondition` (bán được/hỏng → nhập kho lại), `ExchangeValuation` (giá trị đổi hàng: cùng mẫu giữ giá, khác mẫu bù trừ chia theo tỷ lệ), `ReturnStatus::acceptsAttachments()`/`customerCancellable()` — unit test không cần DB.
- `ReturnService` 589 → 352 dòng; sổ sự kiện, đồng bộ đơn, số đã giao/đang trả, view ở `ReturnRecords`; đổi hàng ở `ExchangeResolution`.

## 0.5.4 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Củng cố kiến trúc — đợt K4/D1 "Domain Payment" ([architecture-consolidation](../19-adr/ADR-048-extension-api-version.md)). Không đổi public API (contract `Payments` giữ nguyên).

### Đổi (nội bộ)
- `Payment\Domain`: máy trạng thái `PaymentStatus::transitionTo()` (chuyển sai bảng → `InvalidPaymentTransition`), câu hỏi nghiệp vụ (`everCollected`, `canRetry`, `canConfirmManually`, `closesWithoutCollection`), `RefundStatus`, `RefundRules::decide()`/`isAutomatic()` + `RefundDecision`, `CodRules`, `PaymentAmount::matches()` — unit test không cần DB.
- `PaymentService` (804 → 295 dòng) chỉ còn chọn cổng, tạo/khởi tạo/thử lại, đọc khoản; ghi nhận tiền ở `PaymentSettlement`, hoàn tiền/chuyển trả ở `RefundService`, sổ giao dịch + view ở `PaymentRecords`.

## 0.5.3 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Củng cố kiến trúc — đợt K4/C1 "API vòng 0 khai báo rõ" ([architecture-consolidation](../19-adr/ADR-048-extension-api-version.md)). API giữa module đổi; bề mặt plugin giữ nguyên.

### Đổi (API giữa module)
- Service contract mới ở vòng 0, implementation đổi tên: `Identity\Contracts\AdminNavigation` (Extension cài đặt bằng `Extension\Application\Admin\AdminMenuRegistry`), `Identity\Contracts\PermissionRegistry` (`InMemoryPermissionRegistry`, hằng `WILDCARD` chuyển lên contract), `Identity\Contracts\ScopeOptions` (`ScopeOptionsRegistry`), `Extension\Contracts\AccountPages` (`AccountPageRegistry`), `Extension\Contracts\PluginViews` (`PluginViewRegistry`). Module dùng contract thay cho class `Application` của vòng 0.
- Gỡ phụ thuộc ngược cuối cùng Identity→Extension (`AdminNavigation`): `MODULE_ORDER_DEBT` rỗng.

### Kiểm tra mới
- `ModuleBoundaryTest` C1: module thương mại chỉ dùng `Contracts`, `Events`, `Facades`, `Domain` của Identity/Extension/Tenancy; `Shared` là shared kernel, dùng được toàn bộ.

## 0.5.2 — 2026-11-17 · Extension API 1.0.0 (không đổi)

Củng cố kiến trúc — đợt K3 "kiểm chứng plugin" ([architecture-consolidation](../19-adr/ADR-048-extension-api-version.md)). Bề mặt plugin không đổi (`plugin-api.snapshot` giữ nguyên).

### Thêm
- **Contract test cho 21 điểm mở rộng còn thiếu (R26)** trong `Modules\<Ctx>\Testing`: `CartLineOptionContract`, `VideoDriverContract`, `ImageFormatContract`, `VariantUsageContract`, `AddressDirectoryContract`, `PhoneNumberPolicyContract`, `AlertChannelContract`, `PluginHealthCheckContract`, `ReportProviderContract`, `DashboardWidgetContract`, `CarrierAssignmentContract`, `OrderRiskSignalContract`, `ConfirmationChannelContract`, `PackingSlipTemplateContract`, `OrderStatusActionContract`, `BackorderPolicyContract`, `StockPageLinkContract`, `RefundPayoutContract`, `PriceRoundingContract`, `BulkPriceModeContract`, `SitemapProviderContract`. Mọi implementation tham chiếu (Core + plugin trong repo) chạy bộ tương ứng; `CheckoutValidatorContract` nhận thêm `totals` tuỳ chọn và nay có Core chạy. Arch test: mỗi interface tự khai `TAG` phải có `<Tên>Contract` và ít nhất một implementation chạy nó.
- **Deprecation**: `#[PluginApi(deprecated: '…')]` (cả class), `#[\Deprecated]` của PHP cho hằng/method (đã gắn `ReportPeriod::TIMEZONE`, `AdminScreen::RESOURCES`), khoá `deprecated` trong `hooks.php`. Plugin nghe hook deprecated → log `vani.deprecation` (một lần mỗi tiến trình); `vani:plugin:doctor` quét tĩnh mã plugin đã cài, cảnh báo `deprecated_usage` kèm file:dòng.
- **Circuit breaker theo plugin** (`PluginBreaker`, cấu hình `vanishop.plugins.breaker`) mở rộng từ `Extensions::call` sang slot UI, filter `on_error: skip` và cột/tab/bộ lọc Admin của plugin: lỗi ≥ 5 lần/phút → bỏ qua plugin 5 phút trên các luồng đó, log lỗi; doctor báo `breaker_open`. Hook giao dịch (validate, action, filter `fail`) không dùng breaker.

## 0.5.1 — 2026-11-17 · Extension API 1.0.0

Củng cố kiến trúc — đợt K2 "hợp đồng plugin" ([ADR-048](../19-adr/ADR-048-extension-api-version.md), [architecture-consolidation](../19-adr/ADR-048-extension-api-version.md)). Từ bản này, **API cho plugin có version riêng** `vanishop.extension_api` (bắt đầu **1.0.0**); version Core vẫn tăng theo từng thay đổi.

### Thêm
- `config('vanishop.extension_api')` = `1.0.0`. Manifest khai **`requires.extension_api`** (semver); `requires.vanishop` thành tuỳ chọn (chỉ khi cần bản sửa lỗi cụ thể của Core). Không tương thích → `incompatible_extension_api` (không cài/bật được; đang bật thì không được nạp, chuyển `failed` như `incompatible_core`). Admin → Plugin hiện "Yêu cầu API mở rộng".
- Thuộc tính **`Modules\Shared\Contracts\PluginApi`** đánh dấu class thuộc API cho plugin (195 class: plugin đang dùng, interface có `TAG`, kiểu kéo theo). `Contracts`/`Events` không đánh dấu là API giữa module — plugin không được dùng (R5), Core đổi được mà không tăng `extension_api`.
- Mức ổn định: `#[PluginApi]` (stable) / `#[PluginApi(PluginApi::EXPERIMENTAL)]`. 23 class mới của EP v3 (X1–X7) và `Campaigns` ở mức **experimental**; hook có `stability: experimental` như trước.
- `tests/Architecture/plugin-api.snapshot` + `PluginApiSnapshotTest`: bề mặt plugin (class đánh dấu, `PluginServiceProvider`, class hỗ trợ, helper `vani_*`, hook public) chụp với version `extension_api`; khi ghi snapshot mới, test tự xếp loại — xoá/đổi phần stable bắt tăng **major**, còn lại tăng **minor**. Test P7: plugin trong repo khai `requires.extension_api` theo major hiện tại.

### Đổi
- 29 plugin trong repo: `requires.vanishop: ^0.5` → `requires.extension_api: ^1.0`.

## 0.5.0 — 2026-11-17

Củng cố kiến trúc — đợt K1 "ranh giới có test" ([architecture-consolidation](../19-adr/ADR-048-extension-api-version.md)). **Phá vỡ** (lên số giữa theo [extension-model §5](extension-model.md)): mọi plugin trong repo đổi `requires.vanishop` sang `^0.5`.

### Phá vỡ
- `Checkout\Contracts\AddressDirectory`, `Checkout\Contracts\ShippingAddresses` → **`Shared\Contracts\AddressDirectory`**, **`Shared\Contracts\ShippingAddresses`** (vòng 0, cùng mẫu `PhoneNumberPolicy`); tag `vani.checkout.address_directories` → **`vani.address.directories`**. Gỡ phụ thuộc ngược Ordering→Checkout, Customer→Checkout (M2). `vani.provinces-vn` 1.1.0.
- Promotion bỏ "kết quả chiến dịch" khỏi trang chiến dịch (prop `report`) — nay là tab "Kết quả" của `vani.reports` 1.2.0 (M3). Promotion không còn đọc `OrderStatistics`.

### Thêm
- Service contract **`Promotion\Contracts\Campaigns`** (`usage(campaignId)`) + `Data\CampaignUsage`: số liệu Promotion sở hữu của chiến dịch (đơn đã áp khuyến mãi, tổng giảm, lượt dùng, mã bảng giá) để plugin báo cáo ghép với `OrderStatistics`. Tài nguyên Admin `campaign` (tab của plugin trên trang chiến dịch).
- `VariantDirectory::styleIdsOf(variantIds)`: SKU → sản phẩm, một truy vấn nhẹ (Pricing thôi join bảng `variants`, R11).
- `CustomerSessions::REQUEST_ATTRIBUTE` (khách đã nhận diện của request); `Customer\Contracts\Requests\{AddressRequest, PasswordRequest, ProfileRequest}` — hợp đồng đầu vào dùng chung Storefront API và Blade (ADR-044 §2), trước ở `Customer\Http\Requests` (Storefront không còn dùng tầng `Http` của Customer).

### Kiểm tra mới
- `tests/Architecture/ModuleBoundaryTest.php`: M4/R7 (mọi module chỉ dùng `Contracts`/`Events` của module thương mại khác, mọi tầng kể cả `Http`, quét cả file route/hook) — thay khối R5 "module downstream" cũ; M1 (chỉ dùng `Contracts` của module đứng trước trong `config/modules.php`, nợ còn lại: Identity→`AdminNavigation`, xử lý ở K4); M5/R11 (chỉ module/plugin sở hữu bảng mới truy vấn bảng đó).

## 0.4.69 — 2026-11-16

Đo và tối ưu thao tác Admin một ngày làm việc (1.000 sản phẩm, 3.000 SKU, 120 đơn); sửa áp giá cả bảng bị cắt âm thầm.

### Sửa
- **Áp giá cả bảng bỏ sót SKU mà vẫn báo thành công**: phạm vi "cả bảng"/"sản phẩm đã chọn" bị cắt về 2.000 SKU đầu (`BulkPricesRequest::variantIds`) — bảng sale 3.000 SKU chỉ đổi giá 2.000 SKU. Nay lấy đủ mọi SKU; giới hạn `PriceListWorkspace::MAX_BULK` nâng 2.000 → 5.000 (bằng sửa tồn hàng loạt) và vượt mức thì báo lỗi `scope` kèm số SKU (`pricing::messages.bulk_too_many`), không đổi giá nào.

### Hiệu năng (không đổi hợp đồng)
- `VariantDirectory::find/ofStyles/findBySkus` đọc thẳng bằng query builder, dựng `VariantData` không qua model (cùng kết quả: tên theo locale có fallback, tuỳ chọn theo thứ tự trục, thứ tự SKU theo vị trí giá trị). Trước đó `find()` 3.000 SKU mất 1,8 s, phần lớn là dựng model. `ofStyleCode`/`search` nạp quan hệ dùng chung (`VariantOptions::load`).
- `PriceListService::setPrices` ghi theo lô (upsert + insert lịch sử 500 dòng/lần) thay cho 3 truy vấn mỗi SKU; lịch sử giá, audit, `PriceChanged` giữ nguyên.
- Trang làm việc bảng giá: đếm sản phẩm bằng một truy vấn; hook `vani.pricing.bulk.warnings` chỉ gọi khi có plugin nghe (`Hook::hasListeners`, thêm vào docblock facade).
- Kết quả đo (MySQL, máy dev): tổng thời gian chờ máy chủ trong ngày 154,5 s → 56,4 s; danh sách sản phẩm 271 → 93 ms; đổi giá niêm yết 200 sản phẩm 4,6 s → 0,37 s (2.070 → 27 truy vấn); áp giá sale 200 sản phẩm 4,2 s → 0,3 s; trang làm việc bảng sale 2,0 s → 0,39 s; xuất file tồn 3,0 s → 0,49 s.

### Thêm
- `tests/Performance/AdminWorkflowBenchmarkTest.php` (nhóm `performance`, không chạy mặc định): dựng dữ liệu cỡ thật qua service/API, đo 30 thao tác (ms, SQL ms, số truy vấn, KB, lần/ngày), ghi `storage/logs/admin-benchmark.md`, chặn hồi quy số truy vấn. Chạy: `DB_CONNECTION=mysql DB_DATABASE=vanishop_bench php -d memory_limit=3G vendor/bin/pest tests/Performance --group=performance`.

## 0.4.68 — 2026-11-16

Kiểm soát tiền khi chuyển trả/đối soát, tương thích plugin khi nâng Core, đồng bộ tài liệu, license.

### Sửa
- **Chuyển trả hai lần** (`RefundPayout`): hai lần bấm "Chuyển trả qua …" cùng lúc trước đây đều gọi kênh. Nay Core giành khoản hoàn bằng UPDATE có điều kiện `requested → paying_out` trước khi gọi; lỗi → trả về `requested`; tiến trình chết giữa chừng → khoản hoàn hiện "Đang chuyển trả" ở trang Thanh toán, nhân viên kiểm tra ngân hàng rồi bấm "Đã chuyển trả" (`completeManualRefund` nhận cả `paying_out`). Hợp đồng `RefundPayout` ghi rõ: implementation phải dùng `RefundData::$refundPublicId` làm khoá idempotency phía ngân hàng/ví.
- **Số tiền lệch chỉ ghi log**: cổng/hãng báo thu (hoặc giữ) số tiền khác khoản thanh toán → nay thêm dòng lệch vào hàng đợi "Đối soát lệch" (`Reconciliations`, source `payment`, idempotent theo khoản + số tiền). Trước đây COD hãng thu thiếu làm khoản thanh toán treo "chờ thu" mà không ai thấy.
- **Plugin không tương thích Core vẫn được nạp**: dựng cache plugin (`vani:plugin:cache`, sau mọi thao tác vòng đời) nay chuyển plugin đang bật mà Core đã ra ngoài `requires.vanishop` sang `failed` (`incompatible_core: …`), kéo theo plugin phụ thuộc (`dependency_unavailable: …`), audit `extension.plugin.failed` ([plugin-system §6](../05-plugin/plugin-system.md)).

### Tài liệu
- `status`, `roadmap` đồng bộ Core 0.4.67/0.4.68; EP v3 X1–X7 đánh dấu xong; plugin-catalog thêm `vani.video-youtube`; rà soát hợp đồng plugin ([plugin-system §6.1](../05-plugin/plugin-system.md)).
- License: `composer.json` `"license": "proprietary"` (trước ghi MIT), README trỏ tới `LICENSE.md`.

## Trước 0.5.0

Các bản 0.1–0.4.67 (2026-09 → 2026-11-16, trước khi API cho plugin có version riêng — [ADR-048](../19-adr/ADR-048-extension-api-version.md)) đã gỡ khỏi file này ngày 2026-11-20 cho gọn: plugin trong repo đều theo API 1.x, giai đoạn `dev` không giữ tương thích với API cũ. Xem lại: `git log -p -- docs/04-extension/CHANGELOG-extension.md` hoặc bản file tại commit `ca587cf7`.
