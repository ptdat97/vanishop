# Danh mục Extension Points (public API v1)

> Trạng thái: **Partially Implemented**. Đây là danh mục extension point public hiện tại; mục nào chưa triển khai được ghi rõ. Thêm/đổi phải theo [compatibility policy](extension-model.md).
>
> Plugin được bật/tắt ở phạm vi toàn cửa hàng ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)). Brand là dữ liệu Catalog, không phải scope plugin; các thay đổi contract của slice 12 được ghi trong [CHANGELOG-extension](CHANGELOG-extension.md).

## 1. Contract: capability thay thế được

Plugin đăng ký bằng `contribute(<Contract>::TAG, Implementation::class)` — **mọi tag là hằng `TAG` trên interface trong `Contracts`** (arch test chặn định nghĩa tag ở tầng khác; hằng cũ trong `Application` còn làm alias `@deprecated`). Registry của Core chỉ đưa implementation của plugin đang bật vào hiệu lực.

| Contract | Tag | Context | Mặc định trong Core | Tài liệu |
|---|---|---|---|---|
| `PaymentGateway` | `vani.payment.gateways` | Payment | — (mọi cổng là plugin; `cod`, `manual_bank_transfer` từ plugin hệ thống `vani.cod`, `vani.bank-transfer`). Bắt buộc ≥ 1. **Implemented** + bộ contract test `PaymentGatewayContract`. Interface tuỳ chọn: `ReceivesCallbacks`, `QueriesStatus`, `RefundsPayments`, `TracksRefunds`, `HandlesReturn` (0.5.60–0.5.62), `CapturesLater` (0.3.5), `CallbackResponder` (0.3.15: phản hồi IPN theo `CallbackOutcome`, mẫu `FakeRespondingGateway` trong test Payment) | [payment](../10-payment/payment.md) |
| `OrderRiskSignal` | `vani.ordering.risk_signals` | Ordering | — (plugin). **Implemented** (0.4.60, EP v3 X2): tín hiệu rủi ro đơn theo lô, hiện trên "Cần xác nhận" và trang đơn; tham chiếu `vani.cod-risk-guard` | [order §1.1](../09-order/order.md) |
| `ConfirmationChannel` | `vani.ordering.confirmation_channels` | Ordering | — (plugin). **Implemented** (0.4.60): gửi yêu cầu xác nhận đơn cho khách (Zalo OA, tổng đài); contract test mẫu trong `modules/Ordering/Tests` | [order §1.1](../09-order/order.md) |
| `RefundPayout` | `vani.payment.refund_payouts` | Payment | — (plugin). **Implemented** (0.4.63, EP v3 X5): chuyển trả khoản hoàn qua API ngân hàng/ví; contract test mẫu trong `modules/Payment/Tests` | [payment](../10-payment/payment.md) |
| `OrderStatusAction` | `vani.ordering.status_actions` | Ordering | — (plugin). **Implemented** (0.3.98): thao tác đổi trạng thái do plugin thanh toán/vận chuyển cắm vào thẻ "Trạng thái đơn" trên trang đơn Admin — `describe(OrderData)` → `OrderStatusActionView` (nhãn, quyền, ô nhập `FieldDefinition`, xác nhận, `primary`) hoặc null; `perform(OrderData, input)` đổi trạng thái qua contract Core (R30). Core hiện nút, kiểm quyền, validate, ghi audit `order.status_action`; lỗi nghiệp vụ hiện cho nhân viên, lỗi khác báo chung | [order](../09-order/order.md) |
| `OrderReasonLabels` | `vani.ordering.reason_labels` | Ordering | — (plugin). **Implemented** (2026-12-23, L132): nhãn cho mã lý do plugin ghi vào lịch sử đơn — `labels()` trả mã → chữ đã dịch; mã trong DB và payload tích hợp giữ nguyên, trùng mã thì Core thắng. Bộ contract test `OrderReasonLabelsContract`; tham chiếu `vani.cod` | [order](../09-order/order.md) |
| `ShippingCarrier` | `vani.shipping.carriers` | Fulfillment | `manual`. **Implemented** + bộ contract test `ShippingCarrierContract` (phí ở checkout: `ShippingRateProvider`) | [fulfillment](../09-order/fulfillment.md) |
| `PackingSlipTemplate` | `vani.ordering.packing_slips` | Ordering | Mẫu chuẩn A5 của Core. **Implemented** (0.4.61): mẫu phiếu giao của plugin, chọn trên trang in; contract test mẫu trong `modules/Ordering/Tests` | [fulfillment §3.0](../09-order/fulfillment.md) |
| `SourcingStrategy` | `vani.fulfillment.sourcing` | Fulfillment | `reserved_locations` (**Implemented**; đề xuất phải khớp hàng đang giữ) | [fulfillment](../09-order/fulfillment.md) |
| `BackorderPolicy` | `vani.inventory.backorder_policies` | Inventory | — (plugin). **Implemented** (0.4.65, EP v3 X7): hạn mức đặt trước theo SKU, Core áp ở kho bù tồn (giữ vượt tồn thật tối đa hạn mức); tham chiếu `vani.preorder` | [ADR-047](../19-adr/ADR-047-backorder-incoming-stock.md) |
| `InventoryStrategy` | `vani.inventory.strategies` | Inventory | `standard` (ATS = on_hand − reserved − safety). **Implemented**; strategy chỉ giảm được ATS (Core kẹp `min(strategy, standard)`) | [inventory](../08-inventory/inventory.md) |
| `StockPageLink` | `vani.inventory.stock_links` | Inventory | — (plugin); `vani.warehouse` báo plugin quản lý danh sách kho (0.3.88; trang của plugin là tab dưới menu Kho, không còn nút) | [inventory](../08-inventory/inventory.md) |
| `PricingStrategy` | `vani.pricing.strategies` | Pricing | `price_list_priority`: **Implemented** (chọn ở Admin → Cài đặt, `core.pricing.strategy`) | [catalog-pricing](../03-domains/catalog-pricing.md) |
| `BulkPriceMode` | `vani.pricing.bulk_modes` | Pricing | Core: giảm %, giảm số tiền, đồng giá. **Implemented** (0.4.62, EP v3 X4): cách tính thêm cho "Áp giá…"; tham chiếu `vani.cost-price` (Giá vốn + %) | [catalog-pricing §6.1a](../03-domains/catalog-pricing.md) |
| `PriceRounding` | `vani.pricing.roundings` | Pricing | Core: tới 1.000đ. **Implemented** (0.4.62): cách làm tròn thêm; tham chiếu đuôi 9.000 của `vani.cost-price` | [catalog-pricing §6.1a](../03-domains/catalog-pricing.md) |
| `SettingDefaults` | `vani.settings.defaults` | Shared (gắn ở composition root) | — (plugin hệ thống `vani.compliance-vn`). **Implemented**: mặc định của cài đặt `core` theo nước của cửa hàng (`countryCode()`); giá trị Admin đã đặt luôn thắng, không plugin thì dùng mặc định trung lập của Core; contract test `SettingDefaultsContract` | [ADR-062](../19-adr/ADR-062-market-neutral-core.md) |
| `RegistrationConsent` | `vani.customer.registration_consent` | Customer | — (plugin hệ thống `vani.cms`). **Implemented**: tài liệu và mã phiên bản khách phải đồng ý khi mở tài khoản; cái đầu tiên có yêu cầu được dùng, không có thì không hỏi; contract test `RegistrationConsentContract` | [customer §5](../03-domains/customer.md#5-giao-tiếp-khách-hàng) |
| `TaxCalculator` | `vani.tax.calculators` | Checkout | Core: `none`; `vn_vat_inclusive` là plugin hệ thống `vani.tax-vn-vat` (**Implemented**, chọn bằng `core.tax.calculator`); thuế suất phí giao trả riêng ở `shippingRateBp()`; `priceEntryRateBp()` là thuế suất ô giá bán ở Admin cộng vào số nhân viên gõ (0 = nhập giá đã gồm thuế). Bắt buộc đúng 1 | [cart-checkout](../03-domains/cart-checkout.md) |
| `PhoneNumberPolicy` | `vani.phone.policies` | Shared (gắn ở composition root) | Core: `international`; `vn` là plugin hệ thống `vani.phone-vn` (**Implemented 0.3.42**, chọn bằng `vanishop.locale.phone_policy`/`VANI_PHONE_POLICY`). Bắt buộc đúng 1 cho nước của cửa hàng; luật đã chọn không bật → `international` nhận thêm số trong nước ([commerce-kernel §3.2](../02-architecture/commerce-kernel.md)); giao tới nước khác thì dùng policy có mã trùng mã nước, không có thì `international` (ADR-061). Gọi qua `Shared\Support\Phones` | [commerce-kernel §3.2](../02-architecture/commerce-kernel.md) |
| `TotalsCalculator` | `vani.totals.calculators` | Checkout | subtotal (100), promotion (200), shipping (500), fees (600), guard (790), tax (800); plugin dùng 300–399. **Implemented** | [cart-checkout](../03-domains/cart-checkout.md) |
| `FeeProvider` | `vani.checkout.fees` | Checkout | — (plugin). **Implemented** 0.5.185 (experimental): phí cộng vào tổng đơn — theo dòng (đọc tuỳ chọn `CartLineOption`) hoặc cả đơn; Core kiểm tra, tính thuế, lưu `order_fees`, giảm khi huỷ một phần, hoàn phí `refundable` khi trả hàng; khuyến mãi không giảm vào phí. Contract test `FeeProviderContract` | [cart-checkout §2](../03-domains/cart-checkout.md#2-totals-pipeline) |
| `CheckoutValidator` | `vani.checkout.validators` | Checkout | `core` (giỏ, liên hệ, địa chỉ, giao hàng, thanh toán; `no_payment_method` khi không cổng nào khả dụng). **Implemented** | [cart-checkout](../03-domains/cart-checkout.md) |
| `AddressDirectory` | `vani.address.directories` | Shared (từ 0.5.0; trước là Checkout) | — (plugin hệ thống `vani.provinces-vn`). **Implemented** (0.3.11): kiểm tra + chuẩn hoá địa chỉ giao hàng của nước khai ở `countryCode()`, hai cấp `regions()`, `cities()` với tên đặt ở `labels()`, có ô mã bưu chính hay không ở `usesPostalCode()`; API danh mục, chọn từ danh sách ở checkout native, sổ địa chỉ, Admin | [cart-checkout](../03-domains/cart-checkout.md) |
| `ShippingRateProvider` | `vani.checkout.shipping_providers` | Checkout | Không có trong Core; phí cố định là plugin hệ thống `vani.shipping-flat-rate` (**Implemented**); phí theo hãng là plugin hãng (chưa có). Bắt buộc ≥ 1 | [cart-checkout](../03-domains/cart-checkout.md) |
| `PromotionRule` | `vani.promotion.rules` | Promotion | — (rule do plugin cung cấp). **Implemented** (rule chưa đăng ký → khuyến mãi bị bỏ qua + log). Rule chỉ phụ thuộc dòng hàng nên `implements CartContentRule` (0.3.31) để được kiểm tra lại khi khách bớt hàng | [promotion](../03-domains/promotion.md) |
| `ExplainsIneligibility` | (gắn vào `PromotionRule`) | Promotion | — (plugin). **Implemented** (0.5.109): rule giải thích vì sao giỏ chưa đạt (`Ineligibility`: câu cho khách, số tiền còn thiếu) → `VoucherRejection::$hint/$shortfall`, Storefront `message` | [promotion §5.2](../03-domains/promotion.md) |
| `PromotionAction` | `vani.promotion.actions` | Promotion | `amount_off_product`, `percent_off_product`, `amount_off_order`, `percent_off_order`. `amount_off`: một khoản chia cho các dòng đủ điều kiện (`percent_off` đã gỡ ở 0.5.238, dùng `percent_off_product`). Action cần số lượng/đơn giá của dòng (combo, BxGy, theo bậc) implement `ContextualPromotionAction` — Core gọi `applyInContext()` khi đánh giá giỏ và khi kiểm tra lại sau huỷ một phần; tham chiếu `vani.bundles`. `ShippingPromotionAction` đề xuất giảm cước sau khi chọn phương thức giao; `DescribesPromotionActionConfig` cung cấp JSON mẫu cho Admin. Tham chiếu `vani.promotion-rules` | [promotion](../03-domains/promotion.md) |
| `ReturnPolicy` | `vani.returns.policies` | Returns | `days_window` (**Implemented**, chọn ở Admin → Cài đặt, `core.returns.policy`) | [order §7](../09-order/order.md) |
| `ImageSizeProvider` | `vani.catalog.image_sizes` | Catalog | `vani.lookbook` khai báo `lookbook.cover`. Nhân viên có thể ghi đè kích thước do plugin khai báo và tạo thêm mã `custom.*` ở Admin → Thư viện ảnh → Kích thước ảnh. Cả hai nguồn dùng được qua `MediaUrls`. | [Catalog §4.1](../03-domains/catalog-pricing.md#41-kích-thước-ảnh-trong-admin) |
| `ImageFormat` | `catalog.image-format` | Catalog | Không có mặc định (giữ định dạng gốc); `webp` là plugin `vani.media-webp` (0.3.28) | [storefront](../14-storefront/storefront.md) |
| `VideoDriver` | `catalog.video-driver` | Catalog | Không có mặc định (không thêm được video); `youtube` là plugin `vani.video-youtube` (0.3.46, ADR-035). Driver trả URL nhúng, theme tự dựng iframe | [ADR-035](../19-adr/ADR-035-product-links-videos-from-vanilo.md) |
| `OtpSender` | `vani.otp.senders` | Shared | `email`, `log` (chỉ dev). **Implemented**: thử theo `priority()` giảm dần; kênh ném `OtpDeliveryFailed` → kênh kế tiếp. Plugin: `vani.zalo-zns` | [customer](../03-domains/customer.md) |
| `AuthProvider` | `vani.customer.auth_providers` | Customer | — (plugin). **Implemented** (0.3.7): Core lo `state`, danh sách `redirect_uri`, ghép danh tính (đã liên kết → SĐT đã xác minh → email đã xác minh của khách đang có), token; contract test `AuthProviderContract`. Chưa có plugin; dự kiến Google, Facebook, Zalo ([N6](../20-roadmap/core-plugin-extraction.md#4-plugin-tính-năng-mới)) | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |
| `PersonalDataProvider` | `vani.customer.personal_data` | Customer | `service_notes` (Customer), `returns` (Returns), `refund_accounts` (Payment), `messages` (Notification). **Implemented** (2026-12-26, L161): góp phần dữ liệu mình giữ vào bản sao dữ liệu cá nhân của khách (file Excel và `GET /me/export` → `sections`); ném lỗi thì cả lần xuất lỗi. Contract test `PersonalDataProviderContract`. Plugin: `vani.loyalty`, `vani.product-reviews`, `vani.wishlist`, `vani.back-in-stock` | [customer](../03-domains/customer.md) |
| `NotificationChannel` (tuỳ chọn thêm `NamedChannel`: tên kênh trong Admin) | `vani.notification.channels` | Notification | `mail`. **Implemented**; plugin: `vani.zalo-zns` | [notification](../03-domains/notification.md) |
| `Connector` | `vani.integration.connectors` | Integration | — (connector là plugin). **Implemented** (slice 11): nhận message outbox theo `supports()`, trả `DeliveryResult` ok/retryable/permanent | [integration-platform](../11-integration/integration-platform.md) |
| `InboundHandler` | `vani.integration.inbound` | Integration | —. **Implemented** (slice 11): xử lý message inbox theo `(system, message_type)`, trả `DeliveryResult` (thêm `stale`) | [integration-platform](../11-integration/integration-platform.md) |
| `VariantUsage` | `vani.catalog.variant_usage` | Catalog | Core: đơn, giỏ, tồn, đổi trả, bảng giá. **Implemented**: SKU nào đã phát sinh dữ liệu ở module/plugin → tắt ô trong ma trận biến thể chỉ chuyển ngừng bán, không xoá; contract test `VariantUsageContract` | [variant-matrix §3](../03-domains/variant-matrix.md) |
| `VariantFieldProvider` | `vani.catalog.variant_fields` | Catalog | Core: giá, tồn. **Implemented**: cột dữ liệu theo SKU trong ma trận biến thể của Admin; contract test `VariantFieldProviderContract` | [variant-matrix §3](../03-domains/variant-matrix.md) |
| `AlertChannel` | `vani.alert-channels` | Shared | Email qua kênh `mail` của Laravel (`VANI_ALERT_EMAILS`, không phải `AlertChannel`). **Implemented** (0.3.30; Laravel Notification từ 2026-12-17): custom notification channel nhận cảnh báo vận hành (Telegram, Slack, Zalo…), `send(object $notifiable, AlertNotification $notification)`; contract test `AlertChannelContract` | [observability §7](../16-observability/observability.md) |
| `CartLineOption` | `vani.cart.line_options` | Cart | — (plugin). **Implemented** (0.3.4): tuỳ chọn dòng giỏ, client gửi và đọc theo tên tính năng, Core lưu theo plugin id; chuẩn hoá + từ chối, chụp sang dòng đơn; tự nó không đổi giá — phụ thu qua `FeeProvider` (0.5.185); contract test mẫu trong `modules/Cart/Tests` | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |
| `PluginHealthCheck` | `vani.health.checks` | Extension | — (plugin). **Implemented** (0.3.6): `vani:plugin:health` + doctor + trang Admin Plugin | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |
| `StorefrontEnricher` | `vani.storefront.enrichers` | Storefront | — (plugin). **Implemented** (0.3.1): làm giàu `product_card`/`product`/`cart`/`quote`/`order` dưới `extensions.<tính năng>`, batch, lỗi bị bỏ; contract test `StorefrontEnricherContract` (kiểm cả dữ liệu khớp `components.schemas["extension.<resource>"]` trong `openapi.json` của plugin — G47); implementation plugin `vani.size-chart`. Từ 0.5.181 còn `brand`/`category`/`collection` (trang thương hiệu/danh mục/bộ sưu tập; tham chiếu `vani.store-contents`) | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) Từ 0.5.195 thêm `store` (vỏ cửa hàng `GET /store`, một phần tử id `store`; implementation `vani.store-contents` — thanh thông báo). |
| `StorefrontDisplay` | `vani.storefront.display` | Storefront | — (plugin). **Implemented**, thử nghiệm: nhãn `Badge` và thông báo `Notice` chỉ để hiện, ra `badges[]` (`product_card`, `product`) và `notices[]` (`product`, `cart`); Blade và client in theo một khuôn. Contract test `StorefrontDisplayContract`; implementation `vani.storefront-extras`, `vani.scarcity-signals`, `vani.pricing-campaign`, `vani.loyalty`, `vani.preorder` | [ADR-065](../19-adr/ADR-065-unified-storefront-api.md) |
| `LinkType` | `vani.storefront.link_types` | Storefront | `category`, `collection`, `brand`, `product`, `route`, `url`; plugin `vani.cms`: `page`, `article`. **Implemented** (0.3.58): link có kiểu cho menu/khối, phân giải theo lô (`resolve(values, locale)`), tìm cho Admin (`search`), kiểm dạng (`accepts`); contract test `LinkTypeContract` ([ADR-040](../19-adr/ADR-040-typed-links-menus.md)) | [storefront §4a](../14-storefront/storefront.md) |
| `RichTextEditor` | `vani.admin.rich_text.editors` | Extension | Editor Vue cho `RichTextField`. Plugin khai báo component dưới `Resources/js/AdminEditors/` rồi gọi `contribute()`. | [Plugin system](../05-plugin/plugin-system.md) |
| `StorefrontBlock` | `vani.storefront.blocks` | Storefront | Core không có khối sẵn; khối dữ liệu catalog và nội dung do plugin hệ thống `vani.storefront-extras` góp. Trường bố cục chung: `BlockLayout`. **Implemented** (0.3.10): page builder trang chủ (Admin → Giao diện), contract test `StorefrontBlockContract` (kiểm cả dữ liệu khớp schema của loại khối — 0.5.172, G15); plugin block đang duy trì gồm `vani.storefront-extras` | [storefront §4](../14-storefront/storefront.md) |
| `StorefrontBlockConfig` | — (khối `StorefrontBlock` cài thêm) | Storefront | — **Implemented** 0.5.184 (experimental): `validateConfig()` trả lỗi theo khoá cấu hình sau validate theo `fields()`, `normalizeConfig()` chuẩn hoá trước khi lưu và khi mở trình biên tập (dùng: `rich_text` của `vani.storefront-extras`) | [storefront §4](../14-storefront/storefront.md) |
| `SitemapProvider` | `vani.storefront.sitemap` | Storefront | — (plugin). **Implemented** (0.3.14): URL công khai của plugin vào `/sitemap.xml`, lỗi bị bỏ; tham chiếu `vani.cms` | [storefront §5](../14-storefront/storefront.md) |
| `DashboardWidget` | `vani.admin.dashboard.widgets` | Extension | — (plugin). **Implemented** (0.3.12): ô Tổng quan `render(ReportPeriod)` theo kỳ nhân viên chọn (mặc định 7 ngày), trả `Metric` (kỳ trước, sparkline)/`Series` (cột/đường/vùng, chuỗi phụ)/`Breakdown` (vòng)/`Heatmap`/`Table`, Core lọc quyền + cô lập lỗi; tham chiếu `vani.reports` ([ADR-058](../19-adr/ADR-058-admin-charts-bundle-budget.md)) | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |
| `DemoContent` | `vani.demo.content` | Extension | — (plugin). **Implemented**: dữ liệu demo cho `DemoSeeder`, ngoài production; `seed(DemoStore)` chạy lại được, `links()` và `homeBlocks()` góp menu, trang chủ demo | [plugin-system §7](../05-plugin/plugin-system.md) |
| `MonetaryPromotionConfig` | — (`PromotionRule`/`PromotionAction` cài thêm) | Promotion | — **Implemented**: báo cấu hình có số tiền (`usesMoney()`), khuyến mãi chỉ áp cho đơn cùng tiền tệ | [ADR-061](../19-adr/ADR-061-cross-border-markets.md) |
| `AdminSearchProvider` | `vani.admin.search` | Extension | Core: đơn hàng, sản phẩm, khách. **Implemented** (chưa phát hành): một nhóm kết quả trong bảng lệnh Ctrl/⌘ + K (`search($term, $limit)` → `list<SearchResult>`), Core lọc theo `permission()`, xếp theo `order()`, cô lập lỗi; contract test `AdminSearchProviderContract` | [ADR-039](../19-adr/ADR-039-admin-ui-reka.md) |
| `ReportProvider` | `vani.admin.reports` | Extension | — (plugin). **Implemented** (0.3.12): Admin → Báo cáo, `run(ReportPeriod): ReportResult` (biểu đồ `Series`/`Breakdown`/`Heatmap`), Core dựng trang + CSV; tham chiếu `vani.reports` | [ADR-030](../19-adr/ADR-030-extension-surface-v2.md) |

Extension contract không có abstract base: mở rộng bằng field tuỳ chọn hoặc interface bổ sung tuỳ chọn ([extension-model §5](extension-model.md)); mọi thay đổi ghi ở [CHANGELOG-extension](CHANGELOG-extension.md). Mỗi extension contract có bộ **contract test** trong `Modules\<Ctx>\Testing` mà plugin phải chạy ([testing §6](../17-testing/testing.md)).

Class lỗi để implementation ném, Core bắt và xử lý: `InvalidCallback` (Payment), `InvalidCarrierEvent` (Fulfillment), `InvalidCartLineOption` (Cart), `AuthProviderFailed` (Customer). `OrderActionRejected` (Ordering) thì ngược lại: `OrderActions` ném khi từ chối lệnh của plugin.

## 2. Service contract: plugin gọi Core

| Contract | Chức năng | Context |
|---|---|---|
| `CatalogReader` | Đọc catalog đang hiển thị (cây danh mục, tìm sản phẩm, PDP kèm variant, danh sách/chi tiết brand). **Implemented** | Catalog |
| `VariantDirectory` | Tra variant (theo mã sản phẩm, theo id) cho module khác. **Implemented** | Catalog |
| `PriceResolver` | Giải giá hiệu lực theo variant và `PricingContext` (nhóm khách/khách hàng nếu có). **Implemented** | Pricing |
| `ManagedPriceLists` | Plugin đồng bộ bảng giá sale/thành viên của mình (giá theo variant, lịch, ưu tiên, nhóm khách); kiểm trần giảm; Admin chỉ xem, liên kết sang plugin. **Implemented** (0.5.115) | Pricing |
| `PriceQuotas` | Suất giá của bảng giá (cả bảng / sản phẩm / variant, giới hạn mỗi khách): định nghĩa, tình trạng, kiểm và trừ khi đặt đơn, hoàn khi huỷ; hết suất → giá về giá thường. **Implemented** (0.5.117) | Pricing |
| `ListPriceReader` | Giá niêm yết (bảng `base`) theo variant, id bảng niêm yết. **Implemented** (0.5.119) | Pricing |
| `InventoryReservation` | `reserve`, `release`, `commit`, `commitQuantities` (**Implemented**) | Inventory |
| `LocationRegistry` | Đọc/tạo/sửa kho (`LocationData`), audit + optimistic lock, mã trùng → ValidationException. **Implemented** (0.3.88), dùng bởi `vani.warehouse` | Catalog/Inventory |
| `StockMovements` | `transferOut`/`transferIn` tại một kho do VaniShop quản lý: khoá dòng tồn, sổ biến động, `AvailabilityChanged`; chạy trong transaction của bên gọi; từ chối → `StockMovementRejected`. **Implemented** (0.3.88), dùng bởi `vani.warehouse` | Inventory |
| `InventoryReconciliation` | `reconcileExternal(source, rows, apply)` — đối soát snapshot nguồn ngoài vào bảng đối soát chung. **Implemented** (0.3.88), dùng bởi `vani.warehouse` | Inventory |
| `AvailabilityReader` | Đọc ATS theo variant; không nhận channel hoặc location (**Implemented**) | Inventory |
| `LowStockThresholds` | Ngưỡng "sắp hết hàng": `storeDefault()` (Admin) và `forProduct(productId, categories)` (khách xem, qua hook `vani.inventory.low_stock_threshold`) — một nguồn cho `low_stock` của Storefront API, theme và plugin. **Implemented** (0.5.182, experimental) | Inventory |
| `Carts` | Giỏ: tạo, xem, thêm/sửa/xoá dòng, gộp, khoá cho checkout; `addLines()` thêm nhiều món trong một lần khoá giỏ (một món lỗi → không món nào được thêm; storefront `POST /gio-hang` với `items[]`, `window.vani.cart.addItems()`). **Implemented** | Cart |
| `PromotionEngine` | Đánh giá khuyến mãi, ghi nhận/hoàn lượt. **Implemented** | Promotion |
| `ManagedPromotions` | Plugin đồng bộ nội dung của mình thành khuyến mãi của Core (`sync`/`remove`/`ids` theo plugin + khoá): dùng chung lịch, ngân sách, lượt dùng, báo cáo; Admin Khuyến mãi chỉ xem, có liên kết sang màn hình plugin. **Implemented** (tham chiếu `vani.bundles`) | Promotion |
| `Vouchers` | Tạo/đọc voucher của khuyến mãi: mã cụ thể, sinh hàng loạt, mã riêng gán khách (`customerId`), theo khách, bật/tắt, gỡ. **Implemented** (0.5.109) | Promotion |
| `VoucherPromotions` | Chỉ đọc: khuyến mãi **cần mã** đang bật, chưa kết thúc (`available`), hoặc theo id mọi trạng thái (`find`) — để nhân viên chọn khuyến mãi ở màn hình plugin (phát mã tự động, đổi điểm lấy mã). Gồm khuyến mãi do plugin quản lý (`managedBy`). **Implemented** (0.5.200, tham chiếu `vani.workflow`) | Promotion |
| `DiscountAllowance` | `remaining(TotalsLine)`: dòng còn giảm thêm được bao nhiêu trước khi chốt chặn cắt (thành tiền dòng, trần giảm của cửa hàng). Plugin tự giảm giá gọi trước khi giảm. **Implemented** | Checkout |
| `VoucherPreview` | Tính thử từng mã một mình trên giỏ (giảm của mã, tổng giảm, lý do từ chối) — ví voucher, chọn mã tốt nhất; không đổi mã của giỏ. **Implemented** (0.5.109) | Checkout |
| `CategoryDirectory` | Danh mục của product kèm danh mục cha (`idsForProducts`). **Implemented** (0.5.110) | Catalog |
| `CustomerDirectory` | Tìm khách đang hoạt động, thông tin ngắn theo id, id khách theo nhóm/tag theo lô, khách đăng ký trong một khoảng thời gian (`registeredBetween`). **Implemented** (0.5.110) | Customer |
| `CurrentCart` | Khoá giỏ của người đang mua trong request web (phiên/khách đăng nhập), không tạo giỏ; khách đang đăng nhập (`customerId`, 0.5.113). **Implemented** (0.5.111) | Storefront |
| `Checkout` | `quote`, `placeOrder` (idempotent). **Implemented** | Checkout |
| `ShippingAddresses` | Địa chỉ giao hàng theo danh mục địa giới đang dùng (`directory()`, `normalize()`): cùng quy tắc cho checkout, sổ địa chỉ khách, Admin sửa địa chỉ đơn. **Implemented** (0.3.13) | Checkout |
| `OrderWriter` | Tạo đơn từ bản nháp đã tính (trong transaction PlaceOrder). **Implemented** | Ordering |
| `OrderReader` | Đọc đơn (DTO snapshot), mốc xác nhận / giao / hoàn tất / huỷ theo lô (`milestones`), các lần huỷ một phần (`cancellations`) và đổi mẫu trước khi giao (`replacements`). **Implemented** | Ordering |
| `OrderStatistics` | Số liệu bán hàng tổng hợp: tổng, theo ngày (múi giờ), theo phương thức thanh toán/nguồn đơn/sản phẩm/thương hiệu, đếm theo trạng thái, lượng bán theo món trong kho (`stockUnitSales`, ADR-059), đơn thay thế khi đổi hàng (`exchangeOrders`). Đơn thay thế không đếm vào số đơn. **Implemented** (0.3.12) | Ordering |
| `CustomerOrders` | Tra cứu/xem/huỷ đơn cho khách vãng lai. **Implemented** | Ordering |
| `OrderActions` | Lệnh nhân viên cho plugin: xác nhận/huỷ theo chính sách, ghi chú — hook chặn + lịch sử nguồn `system:<plugin>`. **Implemented** (0.4.60, EP v3 X2) | Ordering |
| `OrderRisks` | Tín hiệu rủi ro đã gộp (`forOrders`, `hasHigh`). **Implemented** (0.4.60) | Ordering |
| `OrderTransitions` | Chuyển trạng thái qua state machine, cập nhật `payment_status`. **Implemented** | Ordering |
| `Payments` | Phương thức khả dụng, tạo/khởi tạo payment, xác nhận thủ công, hoàn tiền (tên trong thiết kế cũ: PaymentRecorder); từ 0.4.63: `paymentId`, `collectCod`, `collectCodManually`; `capturedBetween`: khoản đã thu trong một khoảng thời gian, để plugin bù khi mất `PaymentCaptured`. **Implemented** | Payment |
| `Reconciliations` | Bảng đối soát chung: dòng khớp/lệch theo nguồn + tham chiếu; lệch vào hàng đợi "Đối soát lệch". Nguồn `SOURCE_CARRIER_COD` là bảng kê COD của hãng; tuổi COD tính theo nguồn này. **Implemented** (0.4.63, EP v3 X5) | Payment |
| `ShipmentReader` | Vận đơn của một đơn (Storefront, panel Admin); `byTrackingNumbers`: tra theo mã của hãng để đối chiếu file; `statusChangesBetween`: các lần đổi trạng thái trong một khoảng thời gian, để plugin bù khi mất `ShipmentStatusChanged`. **Implemented**. Ghi nhận trạng thái đi qua webhook chung hoặc Admin, không có contract ghi cho plugin | Fulfillment |
| `ShipmentFees` | Phí hãng thực tế theo kiện: `record` chỉ ghi lần đầu, `adjust` sửa số đã ghi kèm lý do và nhật ký. **Implemented** | Fulfillment |
| `Markets` | Thị trường của cửa hàng, chỉ đọc: tiền tệ, ngôn ngữ, nước nhận hàng. **Implemented** | Shared |
| `InventoryReturns` | Nhập lại hàng về kho (movement `return`). **Implemented** | Inventory |
| `Returns` | Tạo/xem/huỷ yêu cầu đổi/trả, số lượng còn trả được. **Implemented** | Returns |
| `CustomerSegments` | Đọc nhóm/nhãn của khách; từ 0.4.64 ghi: `tag`, `untag`, `assignGroup` (nguồn + audit); từ 0.5.202 `tags(search, limit)` — tag đang dùng kèm số khách, cho ô chọn tag. **Implemented** (EP v3 X6) | Customer |
| `Backorders` | Đọc hạn mức/số chờ hàng theo SKU, số còn chờ của một đơn (FIFO). **Implemented** (0.4.65, EP v3 X7) | Inventory |
| `IncomingStock` | Ghi/đọc hàng đang về + ngày dự kiến theo SKU (bảng `incoming_stock`); `reduce` trừ nguyên tử khi hàng về. **Implemented** (0.4.65, EP v3 X7) | Inventory |
| `CustomerNotes` | Ghi chú CSKH theo khách (nhân viên + plugin), hiện ở trang khách và trang đơn. **Implemented** (0.4.64, EP v3 X6) | Customer |
| `PageSeo` | Trang storefront khai báo URL tương ứng theo ngôn ngữ + ngôn ngữ đã dịch (`alternates`), hoặc `noindex()`; layout sinh canonical/hreflang/robots/nút chuyển ngôn ngữ. **Implemented** (0.3.61, ADR-038) | Storefront |
| `LinkResolver` | Phân giải `LinkTarget` → `ResolvedLink {url, label, exists}` theo ngôn ngữ, theo lô; loại đang có, tìm đối tượng. **Implemented** (0.3.58) | Storefront |
| `CatalogLookup` | Đối tượng catalog đang hiển thị theo id (`category`, `collection`, `brand`, `product`), một truy vấn mỗi loại; ảnh bìa bộ sưu tập theo id (`collectionCovers`); tìm cho Admin. **Implemented** (0.3.58) | Catalog |
| `CustomerAccounts` | Khách tự quản lý hồ sơ, mật khẩu, sổ địa chỉ, xoá tài khoản (`deletionBlockers`, `requestDeletionOtp`, `deleteAccount` — 0.3.57) (bề mặt ngoài Storefront API, vd. native storefront). **Implemented** (0.3.13) | Customer |
| `CustomerApiSignIn` | Phản hồi đăng nhập của Storefront API sau khi một phương thức đăng nhập (plugin) đã cấp token: gộp giỏ vãng lai theo `cart_id` + `X-Vani-Cart-Token`, thân theo `customer-session.json`; `assertCart()` kiểm giỏ trước khi tạo phiên (0.5.162). Bản API của `CustomerSignIn`. **Implemented** (0.5.161, experimental; hiện chỉ Core dùng) | Customer |
| `Settings` | Đọc/ghi cấu hình và khai báo định nghĩa; cấu hình ở một cấp cửa hàng. **Implemented** | Shared |
| `InventorySync` | Nhận tồn (số tuyệt đối + version) từ authority ngoài của một kho; bản cũ bị bỏ qua. **Implemented** (giữa module: Integration API dùng) | Inventory |
| `StockOverview`, `StockJournal` | Đọc: duyệt SKU còn tồn bán online theo lô (0.5.97, báo cáo hàng bán chậm); sổ biến động theo SKU; `increases` đọc biến động tăng tồn theo mã để bù sự kiện mất. **Implemented** | Inventory |
| `CollectionDirectory` | Bộ sưu tập chứa từng sản phẩm: `idsForProducts` (lưu lựa chọn, rule khuyến mãi), `slugsForProducts`. **Implemented** | Catalog |
| `AbandonedCarts` | Chỉ đọc: đợt bỏ quên báo qua `CartAbandoned` còn đúng không (`isStillAbandoned`), hỏi trước khi nhắc khách. **Implemented** | Cart |
| `ProductLinks` | Liên kết sản phẩm nhân viên nhập (phối cùng, tương tự…) của nhiều sản phẩm một lần: `forProducts`. **Implemented** | Catalog |
| `MediaDirectory` | Dùng ảnh của Thư viện ảnh: tra URL theo id, khai báo nơi đang dùng (`syncUsages`). **Implemented** (0.3.29) | Catalog |
| `MediaUploads` | Lưu ảnh do khách gửi (`store`: JPEG/PNG/WebP, giới hạn dung lượng của Core, chống trùng) vào thư mục hệ thống `_uploads/<plugin id>`, không hiện trong Thư viện ảnh; `discard` xoá khi không còn nơi dùng. **Implemented** (tham chiếu `vani.product-reviews`) | Catalog |
| `MenuLinks` | Chỉ đọc: link đang hiện ở một vị trí menu đã xuất bản (`shownAt`), để plugin báo nội dung thiếu link. **Implemented** | Storefront |
| `ProductCards` | Thẻ sản phẩm cho storefront theo id hoặc bộ lọc, cùng dạng lưới sản phẩm. Khối có thẻ cài thêm `PrefetchesProductCards` để Core dựng một lần. **Implemented** (0.3.43, 0.5.125) | Storefront |
| `CustomerProductPrices` | Giá theo khách đang đăng nhập cho danh sách sản phẩm. **Implemented** | Storefront |
| `SharedPageData` | Dữ liệu giống nhau ở mọi trang công khai (menu, mã giảm giá công khai): tính một lần, dùng tới khi tag ghi **trong lúc tính** (`PageCacheTags`) bị xoá hoặc tới mốc `PublicPageExpiry`; không ghi tag nào thì lượt xoá cache bất kỳ cũng tính lại. **Implemented** | Storefront |
| `Campaigns` | Đọc chiến dịch, `sync` chiến dịch của plugin (experimental). **Implemented** | Promotion |
| `Customers` | Tra/tạo hồ sơ khách. **Implemented** | Customer |
| `Notifier` | Gửi một tin theo loại trên mọi kênh đang bật; idempotent theo khoá, tin marketing cần consent. **Implemented** | Notification |
| `DeliveryStatistics`, `ReturnStatistics` | Số liệu giao hàng, đổi trả cho báo cáo (0.5.19). `ReturnStatistics::resolvedByOrders()`: yêu cầu trả đã hoàn tất theo đơn, để plugin bù khi mất `ReturnResolved`; `requestedBetween()`: yêu cầu mới tạo, bù khi mất `ReturnRequested`. **Implemented** | Fulfillment, Returns |
| `PageCacheTags`, `PageCacheInvalidator` | Ghi tag dữ liệu đã dùng khi dựng trang; xoá cache trang theo tag, gom lô mỗi phút ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md), experimental). **Implemented** | Shared |
| `Extensions` | Lấy implementation đang có hiệu lực của một tag; khai số lượng bắt buộc (`Requirement`). **Implemented** | Extension |
| `PermissionRegistry`, `AuditLogger` | Khai báo quyền (kèm vai trò mẫu); ghi audit. **Implemented** | Identity |
| `StoreCountries` | Đọc: `all()` các nước cửa hàng bán tới kèm tên và tiền tệ, kể cả thị trường chưa bật ([ADR-061](../19-adr/ADR-061-cross-border-markets.md), experimental). **Implemented** | Shared |
| `StoreCurrencies` | Đọc: `current()` tiền tệ khách đang xem, `all()` các tiền tệ cửa hàng bán ([ADR-061](../19-adr/ADR-061-cross-border-markets.md), experimental). **Implemented** | Shared |
| `RichText` (class) | Lọc, hiển thị và lưu nội dung rich text: `rules`, `sanitize`, `render`, `storeMarkdown`, `plain`, `mediaIds`. **Implemented** | Shared |
| `CurrentContext` | Actor/locale hiện tại; `runAs()` tạm thời đổi context | Shared |
| `Authorizer` | Kiểm tra quyền của nhân viên | Identity |

## 3. Domain Events

Dispatch **sau commit**, trừ event `InTransactionEvent` ([ADR-055](../19-adr/ADR-055-laravel-first-simplification.md)): phát trong transaction của thao tác, listener chỉ ghi DB, lỗi listener (kể cả của plugin) làm thao tác rollback. Payload là DTO bất biến trong `Modules\<Ctx>\Events`. Plugin nghe qua `PluginServiceProvider::onEvent()`; listener chỉ chạy khi plugin tương ứng đang bật. Việc bật plugin không lọc event theo brand hay channel.

Plugin chỉ nghe được event ở cột "Plugin nghe được" (có `#[PluginApi]`); cột còn lại chỉ dùng giữa module Core.

| Context | Plugin nghe được | Chỉ giữa module |
|---|---|---|
| Catalog | `ProductCreated`, `ProductUpdated` (thử nghiệm); `ProductViewed` (lượt xem đã lọc trùng) và `ProductsSearched` (từ khoá khách tìm đã lọc trùng, kèm số sản phẩm): phát ngoài transaction trong request beacon, listener phải nhẹ; tham chiếu `vani.product-views`, `vani.search-terms` | `ProductArchived`, `ProductDuplicated`, `ProductListingProjected`, `VariantCreated` |
| Pricing | `PriceChanged` | — |
| Inventory | `StockAdjusted`, `AvailabilityChanged`; `StockTransferCreated`, `StockTransferShipped`, `StockTransferReceived`, `StockTransferCancelled` (phát từ plugin `vani.warehouse`) | `StockReserved`, `StockReleased`, `StockCommitted`, `StockRanLow` |
| Cart | `CartAbandoned` (giỏ của khách không hoạt động quá ngưỡng) | `CartUpdated` |
| Customer | `CustomerRegistered`, `CustomerMerged`, `CustomerAnonymized` | `ConsentChanged` |
| Checkout | `OrderPlacing` (**`InTransactionEvent`**): đơn vừa tạo, transaction đặt hàng chưa commit; plugin ghi dữ liệu của mình cùng đơn (vd. trừ điểm), ném lỗi thì đơn rollback | — |
| Ordering | `OrderPlaced`, `OrderConfirmed`, `OrderCancelled`, `OrderLinesCancelled`, `OrderCompleted` (hết hạn đổi trả sau giao), `OrderDelivered` (đơn giao hết), `UndeliveredLinesSettled` (chốt đơn theo phần đã giao), `OrderLineVariantChanged` (đổi size/màu cùng mẫu trước khi giao, tổng không đổi), `OrderAmountChanged` (tổng đổi trước khi giao, `kind` = `shipping_fee`, `lines_added` hoặc `line_replaced`; đổi mẫu cùng giá thì tổng giữ nguyên) | `OrderStatusOverridden` (đổi trạng thái ngoài trình tự); `OrderAmountChangeRecorded`, `OrderCancellationRecorded`, `OrderRecipientChangeRecorded` (**`InTransactionEvent`**) |
| Payment | `PaymentInstructed`, `PaymentCaptured` | `PaymentAuthorized` (cổng `CapturesLater`), `PaymentFailed`, `RefundCreated`, `RefundAwaitingPayout`, `RefundCompleted`; `LateTransferRecorded` (**`InTransactionEvent`**) |
| Fulfillment | `ShipmentStatusChanged` (giao thành công: `to = delivered`) | `ShipmentCreated` |
| Returns | `ReturnRequested`, `ReturnResolved` (mang `lines`) | `ReturnStatusChanged` |
| Shared | `PageCacheTagsInvalidated` (thử nghiệm): lô tag vừa hết hiệu lực, plugin CDN nghe để xoá bản ở edge | `SettingChanged` (`Settings::set`/`forget`; giá trị `secret` không đi kèm) |

## 4. Hooks public

Ba loại `filter`, `validate`, `slot` và luật chạy: [extension-model §4](extension-model.md). Việc "đã xảy ra" dùng Domain Event (§3). Hook chưa có plugin dùng mà trùng cơ chế khác đã gỡ; thêm lại khi có plugin thật cần ([plugin-system §10a](../05-plugin/plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core)).

| Hook | Loại | Chạy trong transaction | Mục đích |
|---|---|---|---|
| `vani.catalog.listing.query` | filter | không | Sửa truy vấn danh sách sản phẩm (merchandising); tham số/kết quả `ProductSearchQuery`, sai kiểu bị bỏ qua. **Implemented** (0.3) |
| `vani.customer.before_delete` | validate | không (trước khi kiểm mật khẩu; chỉ đọc) | Việc còn dở chặn khách tự xoá tài khoản; trả `list<{type, reference, label}>`, có mục → `customer.deletion_blocked`. Core: Ordering báo đơn chưa hoàn tất / đổi trả đang mở. Nhân viên ẩn danh hoá trong Admin không qua hook. **Implemented** (0.3.57) |
| `vani.product.before_save` | validate | không (chạy trước transaction) | Chặn khi lưu sản phẩm (quy tắc riêng của cửa hàng); tham số `ProductDraft`. **Implemented** |
| `vani.cart.validate_line` | validate | có (khoá giỏ; không I/O mạng) | Chặn thêm/tăng dòng giỏ (giới hạn mua mỗi khách, hàng chỉ bán tại cửa hàng…); tham số `CartLineDraft` (số lượng sau thay đổi). Chạy cả khi gộp giỏ lúc đăng nhập cho dòng nhận thêm hàng (giỏ đích): bị chặn thì dòng giữ nguyên, không từ chối đăng nhập. Giảm số lượng không chạy hook. **Implemented** |
| `vani.checkout.payment_methods` | filter | có (khi đặt hàng) | Ẩn/hiện phương thức thanh toán; tham số `(methods, Totals)`. Không chạy khi khách đổi đơn đã đặt sang trả khi nhận hàng ([payment §4.1](../10-payment/payment.md#41-đổi-chuyển-khoản-sang-trả-khi-nhận-hàng)). **Implemented** |
| `vani.checkout.shipping_options` | filter | có (khi đặt hàng) | Sửa danh sách phương thức giao; tham số `(options, TotalsContext)`. **Implemented** |
| `vani.checkout.before_validate` | validate | có (transaction đặt hàng; không I/O mạng) | Kiểm tra bổ sung trước validator Core; tham số `CheckoutRequest`. **Implemented** |
| `vani.checkout.after_validate` | validate | có | Kiểm tra dựa trên tổng đã tính; tham số `(CheckoutRequest, Totals)`. **Implemented** |
| `vani.checkout.context` | filter | có (khi đặt hàng; không I/O mạng) | Bổ sung `PromotionContext::$attributes` từ request (mã giới thiệu, chiến dịch). **Implemented** (0.3.4) |
| `vani.order.before_create` | filter | có (không I/O mạng) | Bổ sung `orders.meta` (khoá theo plugin id) trước khi lưu; tham số `(meta, CheckoutRequest, Totals)`; không sửa giá/dòng. Đọc lại qua `OrderData::$meta`. **Implemented** (0.3) |
| `vani.order.before_confirm` | validate | không | Chặn xác nhận đơn (nhân viên, hàng loạt, tự động hoá); trả lý do. **Implemented** (0.4.60, EP v3 X2) |
| `vani.inventory.low_stock_threshold` | filter | không | Ngưỡng "sắp hết hàng" khách thấy cho một sản phẩm; tham số `(threshold, productId, categories)`, trả int ≥ 0; lỗi listener bị bỏ qua. Admin dùng ngưỡng chung. Tham chiếu: `vani.scarcity-signals` (ngưỡng riêng theo danh mục). **Implemented** (0.5.182) |
| `vani.fulfillment.before_push` | validate | không | Chặn đẩy vận đơn lên hãng / nhập mã tay; tham số `ShipmentData`. **Implemented** (0.4.60) |
| `vani.returns.before_approve` | validate | có (transaction duyệt) | Chặn duyệt đổi trả (cả tự duyệt); tham số `ReturnView`. **Implemented** (0.4.60) |
| `vani.payment.before_refund` | validate | không | Chặn hoàn tiền do nhân viên tạo; tham số `(PaymentView, Money, reason)`. **Implemented** (0.4.60) |
| `vani.pricing.bulk.warnings_batch` | filter | không | Cảnh báo thêm theo SKU ở trang làm việc bảng giá, tóm tắt, xem trước, tổng quan giá (chỉ thêm, không chặn) — cả tập dòng một lượt, plugin đọc theo lô. **Implemented** (0.5.205, thay `vani.pricing.bulk.warnings` 0.4.62 theo từng SKU; EP v3 X4) |
| `vani.pricing.unit_costs` | filter | không | Giá vốn đơn vị theo variant id (vd. `vani.cost-price`). Từ 0.5.71, đọc theo lô trong transaction tạo đơn để chụp vào dòng đơn. Trả số nguyên không âm, bỏ khoá của SKU chưa có giá vốn. |
| `vani.storefront.structured_data.product` | filter | không | Thêm khoá vào JSON-LD `Product` (`aggregateRating`, `review`) ở trang sản phẩm và `seo.json_ld` của Storefront API; tham số `(data, product)`; khoá Core dựng (`name`, `offers`…) không đổi được, lỗi listener bị bỏ qua. **Implemented** (tham chiếu `vani.product-reviews`) |
| `vani.integration.order_payload` | filter | không | Bổ sung payload canonical gửi đối tác; tham số `(payload, OrderData)`; chỉ được **thêm** khoá. **Implemented** (0.3) |
| `vani.admin.dashboard.tasks` | slot | không | Ô "Việc cần làm" đầu trang tổng quan; trả `list<{key, label, count, url, tone?, hint?, order?}>`. **Implemented** (Ordering, Returns, Fulfillment, Payment, Inventory) |
| `vani.admin.order.sidebar` | slot | không | Panel trên trang đơn Admin; tham số `OrderDetail`, trả `{title, rows[{label, value}], link?, actions?}` — `actions` (0.3.96): `{key, label, url, data?, fields?, confirm?, tone?, primary?}`, hoặc `{key, label, copy}` để chép một chuỗi. `link` là `{label, url, new_tab?}`. **Implemented** (Payment, Fulfillment, Returns, Customer, Notification) |
| `vani.admin.order.timeline` | slot | không | Sự kiện gộp vào lịch sử trang đơn Admin; tham số `OrderDetail`, trả `list<{ts, at, title, detail?, source?, kind?}>` — `kind` (`status`/`payment`/`shipping`/`note`/`other`, chưa phát hành) là nút lọc của lịch sử, thiếu → `other`; `source` = người hoặc nguồn đã làm (`staff`, `customer`, `system`, `carrier`… được đổi thành nhãn), không phải mã module. **Implemented** (Fulfillment `shipping`, Payment `payment`, `vani.einvoice` `payment`) |
| `vani.admin.order.payment_methods` | slot | không | Nhãn cách thanh toán cho danh sách đơn; trả `array<mã, nhãn>`. **Implemented** (Payment) **Internal** từ 0.5.146: chỉ Payment góp (bảng nhãn, không phải phần mở rộng màn hình; Payment đứng sau Ordering). Cột, thao tác hàng loạt, công cụ tải file của danh sách đơn/sản phẩm — của module Core lẫn plugin — đi qua registry `AdminScreen` (§5; module Core: `moduleColumn/moduleActions/moduleTools`, 0.5.149). |

### 4.1 Slot storefront (Implemented, khai báo ở `modules/Storefront/hooks.php`)

Theo [ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md): listener trả `Modules\Storefront\Contracts\Data\SlotView` (view của plugin + dữ liệu) hoặc `Htmlable`; theme render tại vị trí slot bằng `<x-vani::hook-slot>`, chỉ nối thêm, lỗi một listener (hoặc lỗi lúc render) bị bỏ qua, chuỗi thô bị bỏ. Các slot dưới đây là public API (`since 0.3`); `account.menu` là mục bổ sung cho menu tài khoản native, ngoài các mục do `accountPage()` đăng ký.

Từ 0.5.87 slot không nhận block Builder (Builder chỉ cho trang chủ): nội dung tại slot do plugin/theme chèn bằng code. `<x-vani::hook-slot>` có thể chứa nội dung mặc định, hiện khi không listener nào trả nội dung (vd. `plp.header`, `categories.header`) ([storefront §4](../14-storefront/storefront.md)).

| Slot | Vị trí | Ví dụ plugin |
|---|---|---|
| `vani.storefront.layout.head` | Cuối `<head>` | Pixel tracking, meta xác minh |
| `vani.storefront.layout.body_start` | Đầu `<body>`, trước header (0.3.43); HTML có cache, không dùng dữ liệu riêng của khách | Thanh thông báo |
| `vani.storefront.layout.body_end` | Cuối `<body>` | Chat, script đo lường |
| `vani.storefront.plp.card_badges` | Cạnh các nhãn chung, phía trái ảnh trên thẻ sản phẩm | Thứ cần HTML riêng; nhãn chữ dùng `StorefrontDisplay` |
| `vani.storefront.plp.card_badges.right` | Góc trên bên phải ảnh trên thẻ sản phẩm; hỗ trợ nút bấm | Wishlist |
| `vani.storefront.plp.empty` | Trạng thái danh sách không có sản phẩm; nhận context và listing | Gợi ý tìm kiếm, sản phẩm thay thế |
| `vani.storefront.brands.before_list` / `vani.storefront.brands.after_list` | Trước điều hướng chữ cái / sau danh sách thương hiệu (0.3.105); args: brandGroups | Nội dung chiến dịch, liên kết bổ sung |
| `vani.storefront.pdp.before_gallery` | Trước thư viện ảnh; args: product (0.3.105) | Thông báo chiến dịch |
| `vani.storefront.pdp.after_title` | Dưới tên sản phẩm | Đánh giá sao |
| `vani.storefront.pdp.badges` | Cạnh các nhãn chung của trang sản phẩm, nhận dữ liệu `ProductViews::detail` | Thứ cần HTML riêng; nhãn chữ dùng `StorefrontDisplay` |
| `vani.storefront.pdp.after_price` | Dưới giá | Khung ưu đãi có đếm ngược |
| `vani.storefront.pdp.before_add_to_cart` | Sau giá, trước form thêm giỏ; args: product (0.3.105) | Ưu đãi, thông tin giao hàng |
| `vani.storefront.pdp.add_to_cart_fields` | Trong form thêm giỏ, trước nút (0.3.4); trường đặt tên `options[<tính năng>][<field>]` (`$this->feature()`) (`CartLineOption`); args: product | Khắc tên, bảng size |
| `vani.storefront.pdp.after_add_to_cart` | Dưới nút thêm giỏ | Bảng size, cam kết đổi trả |
| `vani.storefront.pdp.after_details` | Sau mô tả | Lookbook, phối đồ, sản phẩm gợi ý |
| `vani.storefront.pdp.after_videos` / `vani.storefront.pdp.after_related_products` | Sau video / sau nhóm sản phẩm liên quan; args: product (0.3.105) | Nội dung bổ sung, chiến dịch |
| `vani.storefront.cart.after` | Sau danh sách dòng giỏ | Tiến độ freeship, upsell |
| `vani.storefront.checkout.after_shipping` | Sau chọn phương thức giao | Ghi chú giao hàng, gói quà |
| `vani.storefront.checkout.before_submit` | Trước nút đặt hàng | Xuất hoá đơn điện tử (trường `extra[<tính năng>]`) |
| `vani.storefront.order.after_summary` | Trang cảm ơn / chi tiết đơn | Hướng dẫn chuyển khoản, điểm đã cộng |
| `vani.storefront.header.nav` / `vani.storefront.header.actions` | Menu chính / cụm thao tác cạnh giỏ (0.3.1) — chỉ header máy tính từ 0.5.207 | Trang plugin; wishlist, điểm |
| `vani.storefront.bottom_nav.items` | Mục ở thanh điều hướng đáy điện thoại, trước Tài khoản; `<li class="vani-bottom-nav-tab">` không bọc (0.5.207) | Wishlist |
| `vani.storefront.footer.columns` | Cột footer (0.3.1) | Chính sách, đăng ký nhận tin |
| `vani.storefront.footer.before_bottom` | Trong footer, ngay trên dòng bản quyền (0.5.248, chưa phát hành); không có ở trang thanh toán; HTML có cache CDN. View tự bọc `.container` | Thông tin chủ quản website, dấu chứng nhận (`vani.compliance-vn`) |
| `vani.storefront.layout.header.before` / `vani.storefront.layout.header.after` | Ngay trước / sau header (0.3.105); nằm trong HTML có cache CDN | Banner, thông báo công khai |
| `vani.storefront.layout.main.before` / `vani.storefront.layout.main.after` | Đầu / cuối vùng nội dung mọi trang (0.3.105); HTML có thể được cache CDN | Khuyến mãi chung, ghi chú cửa hàng |
| `vani.storefront.layout.footer.after` | Ngay sau footer, trừ trang thanh toán (0.3.105); nằm trong HTML có cache CDN | Khối riêng dưới chân trang |
| `vani.storefront.home.before_blocks` / `vani.storefront.home.after_blocks` | Trước / sau các block trang chủ, kể cả page builder (0.3.105) | Banner chiến dịch, nội dung plugin |
| `vani.storefront.categories.header` | Đầu trang tất cả danh mục (0.5.188); args: categories (`CatalogScreens::categoriesIndex`). Có nội dung mặc định của theme (tiêu đề + giới thiệu): plugin trả nội dung thì thay | Banner trang danh mục (`vani.store-contents`) |
| `vani.storefront.collections.header` | Đầu trang tất cả bộ sưu tập (0.5.248, chưa phát hành); args: collections (`CatalogScreens::collectionsIndex`). Có nội dung mặc định của theme (tiêu đề + giới thiệu): plugin trả nội dung thì thay | Banner trang bộ sưu tập (`vani.store-contents`) |
| `vani.storefront.brands.header` | Đầu trang tất cả thương hiệu (0.5.248, chưa phát hành); args: brandGroups. Có nội dung mặc định của theme (tiêu đề + giới thiệu): plugin trả nội dung thì thay | Banner trang thương hiệu (`vani.store-contents`) |
| `vani.storefront.plp.header` | Đầu trang danh mục / thương hiệu / bộ sưu tập (0.5.86); args: ngữ cảnh `{type, category, brand, collection}`. Có nội dung mặc định của theme (tên + mô tả): plugin trả nội dung thì thay | Banner có ảnh (`vani.store-contents`) |
| `vani.storefront.plp.before_listing` | Đầu trang danh sách, trên bộ lọc và lưới (0.3.43); args: ngữ cảnh `{type: category\|brand\|search, category, brand}`, listing | Banner danh mục |
| `vani.storefront.plp.filters` | Bộ lọc bổ sung trang danh sách (0.3.1) | Lọc theo dữ liệu plugin |
| `vani.storefront.plp.card.actions` | Khu vực thao tác dưới mỗi thẻ sản phẩm, bên ngoài link PDP (0.3.105); args: product | So sánh |
| `vani.storefront.plp.after_listing` | Sau bộ lọc, lưới và phân trang (0.3.105); args: context, listing | Banner cuối danh sách, điều khoản |
| `vani.storefront.pdp.gallery_after` | Dưới ảnh sản phẩm (0.3.1) | Video, 360° |
| `vani.storefront.cart.empty` | Sau thông báo giỏ hàng trống (0.3.105) | Gợi ý sản phẩm, liên kết mua sắm |
| `vani.storefront.cart.before_lines` / `vani.storefront.cart.after_summary` | Trước danh sách dòng / sau tổng kết giỏ (0.3.105); args: cart | Thông báo, ưu đãi |
| `vani.storefront.voucher.picker` | Trong popup mã giảm giá của giỏ, checkout (0.5.196); args: context (`cart` \| `mini_cart` \| `checkout`) — `mini_cart` chỉ khi theme con đặt popup trong giỏ mini (`vani-base` không có). Ở checkout nằm trong form đặt hàng — không lồng form; giỏ mini dựng bằng JS — `<script>` không chạy | Ví mã, gợi ý mã (`vani.coupon-code`) |
| `vani.storefront.checkout.order_summary` / `vani.storefront.checkout.after_summary` | Trong / sau tóm tắt đơn ở checkout (0.3.105); args: quote | Thông tin giao dịch, thông báo khuyến mãi |
| `vani.storefront.checkout.contact_before` | Trước phần thông tin người nhận (0.3.105); args: quote | Thanh tiến độ, thông báo checkout |
| `vani.storefront.checkout.contact_after` / `vani.storefront.checkout.address_after` / `vani.storefront.checkout.payment_after` | Sau từng bước checkout (0.3.1); trường `extra[<tính năng>]` | Mã số thuế HĐĐT, ghi chú giao, ưu đãi theo cổng |
| `vani.storefront.account.menu` / `vani.storefront.account.dashboard` / `vani.storefront.account.order_detail` | Menu, tổng quan, chi tiết đơn trong `/tai-khoan` (0.3.9); mục menu có trang riêng: `accountPage()` | Điểm thưởng, ví, hoá đơn |
| `vani.storefront.account.orders` | Sau danh sách đơn ở trang tổng quan hoặc tất cả đơn (0.3.105); args: orders | Điểm thưởng, thông tin thành viên |
| `vani.storefront.account.addresses` / `vani.storefront.account.profile` / `vani.storefront.account.login` | Sau nội dung tương ứng trong tài khoản (0.3.105); profile nhận customer | Hướng dẫn, nội dung plugin |
| `vani.storefront.track.after_order` | Sau thông tin đơn tìm thấy ở trang tra cứu (0.3.105); args: order | Trạng thái vận đơn, hỗ trợ |
| `vani.storefront.order.before_summary` | Trước tóm tắt đơn ở trang cảm ơn hoặc chi tiết đơn tài khoản (0.3.105); args: order | Thông tin giao dịch, hướng dẫn |

Các slot `layout.*` chạy trên HTML storefront có thể được cache CDN; không render dữ liệu riêng của khách. `<x-vani::hook-slot>` vẫn chỉ nối thêm view `SlotView` hoặc `Htmlable`; riêng slot `layout.head` không bọc nội dung trong phần tử HTML.

### 4.2 Hook tại kết quả service (0.3.47, [ADR-036](../19-adr/ADR-036-service-result-hooks.md))

Core gọi `Hook::filter('vani.service.<module>.<kết quả>', $value, ...$args)` ngay tại kết quả của service nghiệp vụ. Dữ liệu chỉ để hiển thị trên storefront gắn bằng `StorefrontEnricher` (§1), không qua hook (các hook `vani.service.catalog.*`, `checkout.quote`, `ordering.order_detail`, `payment.view`, `returns.view` đã gỡ, ADR-055); plugin đăng ký listener bằng `$this->onFilter()` trong `boot()`. Cả hai đi qua HookManager (khai báo, kiểm kiểu, plugin sở hữu, đo thời gian). Filter phải trả **cùng kiểu** với đầu vào (DTO bất biến: tạo bản mới qua `with*()`/constructor).

| Hook | Giá trị | Args thêm | Lỗi listener | Mục đích |
|---|---|---|---|---|
| `vani.service.checkout.totals` | `TotalsContext` | — | fail (đặt hàng thất bại) | Sửa tổng sau mọi calculator, **trước** guard: giảm giá dòng, `Adjustment`, phí giao. Quote và đặt hàng cùng kết quả |
| `vani.service.customer.profile_attributes` | `array` | customerId | fail | Dữ liệu khách tự sửa hồ sơ trước khi lưu |
| `vani.service.notification.request` | `NotificationRequest` | — | fail | Yêu cầu gửi thông báo trước khi chọn kênh/mẫu |
| `vani.service.fulfillment.shipment_data` | `ShipmentData` | `Shipment` | fail | Dữ liệu gửi hãng vận chuyển (không đổi `codAmount`) |

```php
// Plugin: giảm theo điểm thưởng (tương đương "thêm một dòng total" ở hệ tham chiếu)
$this->onFilter('vani.service.checkout.totals', function (TotalsContext $context): TotalsContext {
    $shares = $context->money(50_000)->allocate(array_map(fn (TotalsLine $line): int => $line->total()->amount, $context->lines));
    $lines = array_map(fn (TotalsLine $line, Money $share): TotalsLine => $line->withDiscount($line->discount->add($share)), $context->lines, $shares);

    return $context->withLines($lines)->withAdjustment(new Adjustment('loyalty', 'vani.loyalty', null, 'Đổi điểm', $context->money(-50_000)));
});
```

**Domain event:** plugin nghe bằng `PluginServiceProvider::onEvent(Event::class, handler)` (§3) — chạy sau commit, chỉ khi plugin bật, lỗi listener bị ghi log và bỏ qua; việc chậm/gọi mạng đẩy vào queue. Riêng `InTransactionEvent` (`OrderPlacing`) chạy trong transaction và lỗi listener làm thao tác rollback. Họ hook `vani.event.*` (0.3.48) đã bỏ ở 0.5.146: mỗi việc một cơ chế.

Tiền chỉ đổi qua `vani.service.checkout.totals`, `PricingStrategy`/bảng giá và khuyến mãi. Phân bổ giảm giá về dòng (`TotalsLine::withDiscount`) là bắt buộc: `grandTotal` = Σ dòng + phí giao; `Adjustment` là bản ghi truy vết (lưu `order_adjustments`), không tự trừ tiền. `Checkout\Contracts\Data\TotalsLine` là `#[PluginApi]` từ 0.5.204 (trước đó plugin chỉ thấy dòng qua `TotalsContext` mà không được gọi tên class).

**Lỗi nghiệp vụ của plugin** (0.5.204): `Modules\Shared\Domain\RuleViolation::of('<phạm vi>.<lỗi>', $thôngĐiệpĐãDịch, status: 422, details: [])` — Core hiển thị như lỗi nghiệp vụ của Core: Storefront/Integration API trả `{"error": {code, message, details}}`, form và thao tác Admin (`adminAction`) báo đúng thông điệp; ném trong hook đặt hàng thì đơn rollback. Plugin không kế thừa `BusinessRuleViolation` (R35).

## 5. Registry (qua `PluginServiceProvider`)

Danh sách đủ helper của `modules/Extension/PluginServiceProvider.php`; gọi trong `boot()`. Tất cả **Implemented**. Trừ khi ghi khác, phần đăng ký chỉ có hiệu lực khi plugin đang bật. `{slug}` là plugin id đổi `.` thành `-` (`vani.promotion-rules` → `vani-promotion-rules`). Nhãn truyền **khoá dịch**, Core dịch lúc hiển thị.

### 5.1 Hợp đồng, hook, event

| Helper | Tác dụng |
|---|---|
| `contribute($tag, $implementation)` | Góp implementation cho extension contract (§1). `$tag` là hằng `TAG` của interface |
| `onFilter` / `onValidate` / `onSlot($hook, $callback, $priority = 100)` | Nghe hook public (§4) |
| `onEvent($event, $handler)` | Nghe domain event (§3). `$handler`: closure, class có `handle($event)`, hoặc `[class, method]` |
| `publishHooks($file)` | Công bố hook cho plugin khác: cùng định dạng `hooks.php` của Core, tên bắt đầu bằng id plugin; plugin dùng khai `requires.plugins`. Tham chiếu `vani.bundles` |

### 5.2 Cấu hình và quyền

| Helper | Tác dụng |
|---|---|
| `settings($definitions, $presets = [])` | Khai cấu hình toàn cửa hàng (`key`, `label`, `type`, `default`, `options`, `help`, `rules`) → trang cấu hình của plugin sinh form. Kiểu: `string`, `secret` (mã hoá), `text`, `rich_text`, `int`, `money`, `bool`, `select`, `media`. Đọc bằng `Settings::get($pluginId, $key, $default)`. Tự đăng ký quyền `settings.plugin.<plugin id>`; `$presets` là vai trò mẫu được sửa |
| `storefrontSettings($keys)` | Cài đặt (đã khai ở `settings()`) mà storefront ngoài được đọc: `GET /store` → `features.<tính năng>`. Không nhận kiểu `secret`, `media`. Plugin đang bật có `storefrontRoutes()`, `storefrontPages()`, slot `vani.storefront.*`, `StorefrontEnricher` hay `StorefrontDisplay` luôn có mặt ở `features` (cài đặt rỗng) để headless biết tính năng nào đang bật |
| `permissions($permissions, $presets = [])` | Khai quyền vào `PermissionRegistry`; `$presets`: `order_ops`, `marketing`, `content`, `analyst` |

### 5.3 Admin

| Helper | Tác dụng |
|---|---|
| `adminRoutes($file)` | Route `/{đường dẫn Admin}/plugins/{slug}/…`, tên `admin.plugins.{slug}.…`; plugin tắt → 404 |
| `adminPages($namespace, $path)` | Trang Inertia của plugin (`'Promotion::Rules/Index'`). Trang dùng `@admin/Components`, gồm `AdminButton`, `AdminPanel`, `PageHeader`, `DataTable`, `Pagination`, các ô chọn và hộp thoại dùng chung. Chỉ component dùng chung import `reka-ui` ([ADR-039](../19-adr/ADR-039-admin-ui-reka.md)) |
| `adminMenu($key, $label, $route, $permission, $order = 900, $group)` | Mục menu, ẩn khi thiếu quyền. `$group`: `sales`, `catalog`, `customers`, `marketing`, `content`, `system`, mặc định `extensions` ("Mở rộng"); `$order` chỉ xếp trong nhóm |
| `adminMenuTab($menuKey, $key, $label, $route, $permission, $order, $routes)` | Trang của plugin thành **tab** dưới mục menu có sẵn (vd. `vani.warehouse` dưới `inventory`). Thanh tab hiện khi mục có từ 2 tab xem được. `$routes`: mẫu tên route thuộc tab, mặc định suy từ `$route` (`x.index` → `x.*`) |
| `adminFormSection($resource, $key, $label, $fields, $load, $save)` | Phần form của plugin trên form tạo/sửa của Core (`product`, `category`, `brand`, `collection`); `save` trong transaction lưu của Core; input `extensions.<id-plugin-dạng-slug>.<key>.<field>` (0.3.2) |
| `adminColumn($resource, $key, $label, $resolve)` | Cột trên danh sách (`product`, `order`, `customer`, `shipment`, `return`, `payment`, `promotion`, `stock`, `price_list_item`); `resolve` nhận id của cả trang |
| `adminFilter($resource, $key, $label, $options, $apply)` | Bộ lọc danh sách (như `adminColumn`, thêm `variant`); `apply` trả id thoả, nhiều bộ lọc thì lấy phần giao |
| `adminAction($resource, $key, $label, $permission, $handle, $scope, $confirm, $order, $fields)` | Nút trên trang chi tiết / chọn nhiều (danh sách đơn); Core kiểm tra quyền + audit (0.3.2). Từ 0.5.203: nút chỉ hiện với nhân viên có `permission`; `fields` (`key, label, required?, placeholder?, max?, options?`) hỏi giá trị trước khi chạy, Core kiểm rồi truyền `handle(id, values)`, audit ghi giá trị (vd. cộng/trừ điểm khách của `vani.loyalty` trên trang khách) |
| `adminTool($resource, $key, $label, $permission, $handle, $accept, $maxKb, $help, $fields)` | Công cụ tải file ở đầu danh sách (`shipment`, `return`, `payment`, `promotion`, `stock`, `price_list_item`, `order`); Core kiểm quyền, file và ghi audit |
| `adminTab($resource, $key, $label, $rows)` | Tab nhãn/giá trị trên trang chi tiết (`order`, `customer`, `return`, `campaign`) |

`$permission` tuỳ chọn của `adminFormSection`, `adminColumn`, `adminFilter`, `adminTab`: chỉ nhân viên có quyền mới thấy phần đó; không có quyền thì phần form không bị kiểm hay lưu. Plugin không tự kiểm `Gate` trong closure.

### 5.4 Storefront

Tính năng storefront có API trước, trang Blade sau ([plugin-system §10b](../05-plugin/plugin-system.md#10b-storefront-api-first-cho-plugin-adr-044)).

| Helper | Tác dụng |
|---|---|
| `storefrontRoutes($file)` | Storefront API `/api/storefront/v1/<tính năng>/…` theo `storefront.feature` của [manifest](../05-plugin/plugin-system.md#3-manifest-vanishopjson) (chưa khai: `/x/{slug}/…`), tên route `api.storefront.x.{slug}.…`, cùng middleware với API của Core; plugin tắt → 404. Khách đăng nhập luôn được nhận diện; bắt buộc đăng nhập thì thêm `vani.customer` trong file route. GET chạy trong phạm vi chỉ đọc của Core (giỏ, khuyến mãi, voucher tra một lần mỗi request) nên không được ghi giỏ hay khuyến mãi |
| `storefrontPages($file, $prefix = null, $cacheable = false)` | Trang Blade `/p/{slug}/…` trong layout theme. `$prefix`: URL đẹp (`tin-tuc`), hoặc theo ngôn ngữ (`['vi' => 'tin-tuc', 'en' => 'news']` → thêm `/en/news/…`); chuỗi = chỉ ngôn ngữ mặc định; không trùng route Core (`StorefrontPrefixes::RESERVED`) hay plugin khác. `$cacheable: true`: trang không phiên, CDN cache được ([storefront §5](../14-storefront/storefront.md)). `VANI_STOREFRONT_MODE=headless`: trang trả 404, URL trỏ sang storefront ngoài |
| `storefrontViews($path, $namespace)` | View của plugin; theme override tại `custom/theme/<theme>/plugins/{slug}/` |
| `accountRoutes($file, $segment)` | Trang plugin dưới `/tai-khoan/{segment}` (`/en/account/…`), bắt buộc đăng nhập (0.3.76, tham chiếu `vani.wishlist`). Gắn menu bằng `accountPage()` |
| `accountPage($key, $label, $route, $order = 500)` | Mục menu tài khoản khách native trỏ tới trang của plugin (0.3.9). Storefront ngoài đọc mục qua `GET /store` → `account_pages[{feature, key, label, url, order}]` |
| `checkoutFields($fields)` | Trường khách nhập ở checkout (0.5.159, G25): kiểu string/text/int/bool/select/date, tối đa 20. Core kiểm `extra[<tính năng>][<khoá>]` theo khai báo khi đặt hàng, `quote` trả `extra_fields`, trang checkout Blade dựng ô nhập — không cần slot. Hook nhận giá trị ở `CheckoutRequest::$extra[<plugin id>]`; plugin lưu qua `vani.order.before_create`. Khoá không khai báo vẫn được chuyển tiếp như trước (plugin tự kiểm qua `vani.checkout.before_validate`). Từ 0.5.203: truyền **closure** nhận `CheckoutFieldContext` (khách đang đăng nhập, `Totals`) để ẩn trường (`[]`), đặt `help` và giới hạn `int` (`FieldDefinition::int(..., min, max)`) theo từng lần; quote, Blade, Storefront API (`extra_fields[].min/max`) và phép kiểm khi đặt hàng dùng cùng kết quả (`Checkout\Contracts\CheckoutFields`); closure lỗi → bỏ trường của plugin đó. Trường chỉ cần khi khách tích một ô: `->onlyWhen('<khoá ô bool cùng plugin>')`, API trả `extra_fields[].show_when`; chưa tích thì ô ẩn, không bắt buộc và không bị kiểm (giá trị gửi kèm vẫn chuyển tới plugin, plugin tự bỏ qua). |
| `storefrontToast($key, $message, $type, $duration)` | Khai báo toast storefront; JS của plugin phát `vani:toast` `{ id: '<plugin id>:<key>', params }`, theme hiện theo ngôn ngữ trang (0.5.241, tham chiếu `vani.wishlist`). Cách dùng: [storefront §Toast](../14-storefront/storefront.md) |
| `contentSources($script, $connect = [])` | Khai origin HTTPS ngoài mà JS của plugin nạp hoặc gửi dữ liệu tới, để CSP của storefront cho phép; chỉ khi plugin đang bật, không áp cho Admin; ảnh, video, iframe HTTPS đã được phép sẵn (tham chiếu `vani.tracking-pixels`). [security §5.1](../15-security/security.md) |
| `pageCacheModels($models, $tags = null)` | Model có dữ liệu hiện trên trang công khai: lưu hoặc xoá bản ghi thì cache trang hết hiệu lực (~1 phút, [ADR-051](../19-adr/ADR-051-tagged-page-cache.md)). Mặc định xoá mọi trang; `$tags` trả tag riêng để xoá hẹp hơn |

### 5.5 Tác vụ nền, dữ liệu, tài nguyên

| Helper | Tác dụng |
|---|---|
| `schedule(fn (Schedule $s) => …)` | Tác vụ định kỳ |
| `operationTasks([new OperationTask(…)])` | Đưa lệnh vận hành của plugin lên Admin → Hệ thống → Tác vụ vận hành: lịch, lượt chạy gần nhất, lịch sử, nút "Chạy ngay". `run`: `RUN_BACKGROUND` (mặc định, queue `bulk`, tối đa 600 giây) hoặc `RUN_NOW` (trong request, tối đa 30 giây); `unlimited: true` chỉ cho tác vụ ngầm không có lịch. Không khai lệnh quản trị hay lệnh cần tham số nhập tay ([production §14](../18-operations/production.md#14-danh-mục-lệnh-vani)) |
| `prunableModels([Model::class])` | Model dùng `MassPrunable`/`Prunable` của Laravel; `model:prune` của Core (03:30) dọn. Không tự viết lệnh `vani:*:prune` |
| `webhookRoutes($file)` | `/api/integrations/{slug}/…`. **Luôn đăng ký**, kể cả khi plugin tắt: plugin tự kiểm tra |
| `migrations($path)`, `translations($path, $namespace)` | Nạp migration, bản dịch; không phụ thuộc trạng thái bật |
| `asset($path)`, `pluginPath($path)` | URL tài nguyên tĩnh; đường dẫn trong thư mục plugin |

### 5.6 Liên quan

- **Loại tin nhắn** đăng ký qua contract `NotificationCatalog::define()`, không qua helper. Loại tin + biến + mẫu mặc định theo kênh; mẫu trong DB thắng (0.3). `NotificationType::$relevance` (tuỳ chọn): class `RelevanceCheck`, Core gọi ngay trước mỗi lần gửi để bỏ tin không còn đúng; plugin: `vani.abandoned-cart`, `vani.wishlist`, `vani.loyalty`
- **Tiện ích** ([ADR-037](../19-adr/ADR-037-vani-helpers.md)). Cấu hình: `Shared\Contracts\Settings`; tiền: `MoneyFormatter`; URL storefront: `LocalizedUrls::route()`, trong view Blade `vani_route()`; SĐT trong view: `vani_phone()`; số nguyên (điểm, số lượng): `MoneyFormatter::number()`, trong view `vani_number()`; ngày giờ theo múi giờ cửa hàng: `StoreClock::format()`, trong view `vani_date()`; ảnh: `Catalog\Contracts\MediaUrls`, cặp ảnh desktop/mobile theo lô: `Catalog\Contracts\ContentImages`; tài nguyên tĩnh và thông tin plugin: `$this->asset()` / `Extension\Contracts\PluginDirectory`; khách đang đăng nhập: `Storefront\Contracts\CurrentCart::customerId()`; nhân viên đang thao tác: `Identity\Contracts\CurrentStaff::id()`
- **Storefront ngoài.** `vanishop.storefront.url` / `.mode` (`VANI_STOREFRONT_URL`, `VANI_STOREFRONT_MODE`): URL tuyệt đối của mọi route `storefront.*` (Core và plugin, qua `route()`, `LocalizedUrls`) dùng origin storefront ngoài, cùng đường dẫn; `headless` → route web `storefront.*` trả 404 (`Shared\Http\Middleware\StorefrontWebMode`, cuối nhóm `web`). `Shared\Support\StorefrontOrigin`. Không phải hook — plugin không cần làm gì nếu sinh URL bằng route.
- **Module Core.** Cột, thao tác hàng loạt và công cụ tải file của **module Core** trên danh sách của module khác (giá, tồn ở danh sách sản phẩm; vận đơn ở danh sách đơn) cũng đi qua registry này: `AdminScreen::moduleColumn/moduleActions/moduleTools` (0.5.149, thay các slot `vani.admin.{order,product}.list_*`/`bulk_actions`). Phần của module luôn bật, đứng trước phần của plugin; cột có thêm `edit_values`/`urls` (ô sửa nhanh, liên kết theo dòng), thao tác dùng route riêng của module. Thẻ số liệu trên trang chi tiết của module khác đi qua `AdminScreen::moduleInsights` (chưa phát hành): `Closure(int $id): list<Metric|Series>`, đọc bằng `insights($resource, $id)`, trang tải sau khung (Ordering góp "Đã bán / Doanh thu 30 ngày" cho trang sửa sản phẩm). Plugin không dùng các method này (dùng `adminColumn`/`adminAction`/`adminTool`).

## 6. Dữ liệu của plugin

- Bảng riêng `plg_<plugin>_*`, tham chiếu ID của Core bằng FK (`ON DELETE RESTRICT`). Core **không** FK sang bảng plugin.
- Cột `meta` (JSON) trên `orders`, `order_lines`, `carts`, `customers`, `products`, `variants` dùng cho dữ liệu nhỏ, **namespace theo mã plugin** (`meta.einvoice.tax_code`). Không dùng cho dữ liệu cần lọc hoặc báo cáo.
- Plugin **không** thêm cột vào bảng Core, không sửa migration Core ([ADR-027](../19-adr/ADR-027-plugin-data-no-core-columns.md)).

## 7. Extension point còn thiếu theo plugin dự kiến

> Thiết kế đầy đủ và lộ trình theo đợt (W1–W6): [ADR-030](../19-adr/ADR-030-extension-surface-v2.md). Đợt theo bài toán vận hành (EP v3 X1–X7) đã xong ở 0.4.59–0.4.65. Bảng dưới giữ các điểm còn thiếu; khi một đợt hoàn thành, chuyển dòng lên §1–§5.

Microkernel chỉ đúng khi plugin trong [plugin-catalog](../05-plugin/plugin-catalog.md) viết được **mà không sửa Core** ([ADR-029](../19-adr/ADR-029-commerce-microkernel.md)). Bảng dưới đối chiếu plugin dự kiến với extension point chúng cần nhưng Core **chưa có**. Làm extension point **trước** plugin, theo đợt của plugin dùng nó; mỗi điểm cần implementation tham chiếu + contract test (R26).

| Extension point thiếu | Loại | Plugin cần | Đợt |
|---|---|---|---|
| `FulfillmentMethod` (`pickup`) + contract ghi trạng thái vận đơn cho plugin (`ShipmentRecorder`) | Contract | `vani.store-omnichannel` | P2 |
| `ErpConnector` (mở rộng `Connector`) | Contract | connector ERP ([erp-integration](../11-integration/erp-integration.md)) | ❄️ Đóng băng |
| `adminApiRoutes()` | Registry | POS/app quản trị của plugin | P3 |
| `integrationMessageTypes()` + JSON Schema | Registry | connector ERP | Khi chốt ERP |

Khi thêm một extension point từ bảng này: chuyển dòng tương ứng lên §1–§5, ghi [CHANGELOG-extension](CHANGELOG-extension.md), xoá khỏi bảng.
