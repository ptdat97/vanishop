# Danh mục plugin

> Trạng thái: **Partially Implemented** — đối chiếu 2026-12-25 (Core 0.5.248, Extension API 1.110.0): 39 plugin: 6 trong `custom/plugin-base/`, 33 trong `custom/plugin/` (repo `vanishop-plugins`). Dòng đánh dấu ✅ / **Implemented** có code + test; dòng chỉ ghi đợt (P1–P3, Later) là **Planned** ([status](../00-overview/status.md)). Phiên bản hiện tại của từng plugin: `php artisan vani:plugin:list` hoặc `vanishop.json`; số bản trong bảng là bản ghi nhận mốc tính năng. Tài liệu này chốt **phạm vi** và **extension point** mỗi plugin dùng; cách dùng và đặc tả ở `README.md`, `SPEC.md` của từng plugin. Danh sách plugin tuỳ chọn đang có mã: `README.md` của `vanishop-plugins`.

> Plugin chuyển từ `VaniCommerce/plugins/` (43 plugin của Owner): phân loại, đợt M1–M3 và quy trình đặc tả → viết lại ở [vanicommerce-plugin-migration](vanicommerce-plugin-migration.md). Plugin mới phát sinh từ đó được thêm vào bảng dưới khi bắt đầu đặc tả.

## 1. Core có sẵn và plugin hệ thống

Theo [ADR-029](../19-adr/ADR-029-commerce-microkernel.md), Core chỉ giữ mặc định **trung lập thị trường**; mặc định mang chính sách kinh doanh/đặc thù VN là plugin: **plugin hệ thống** trong `custom/plugin-base` tự bật. Bốn plugin của thị trường Việt Nam (`vani.tax-vn-vat`, `vani.provinces-vn`, `vani.phone-vn`, `vani.compliance-vn`) ở repo `vanishop-plugins` ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)), cài bằng `VANI_INSTALL_PLUGINS`; số còn lại đi cùng Core. Đã tách khỏi module ở slice 12d (2026-10-02); `php artisan vani:install` cài + bật ([commerce-kernel §6](../02-architecture/commerce-kernel.md)).

| Nhóm | Mặc định trong Core (trung lập) | Plugin đi kèm |
|---|---|---|
| Thanh toán | — | `vani.cod`, `vani.bank-transfer` |
| Vận chuyển | Vận đơn nhập tay (`manual`) | `vani.shipping-flat-rate` (phí cố định; miễn phí theo ngưỡng là khuyến mãi tự động của `vani.promotion-rules`) |
| Thuế | `none` (dự phòng) | `vani.tax-vn-vat` (VAT giá đã gồm thuế) |
| Địa chỉ | Nhập tự do | `vani.provinces-vn` (34 tỉnh/thành, 3.321 phường/xã — 07/2025) |
| Số điện thoại | `international` (số dạng `+…`, và số trong nước ghép mã gọi nước của cửa hàng, không kiểm đầu số) | `vani.phone-vn` (0912…, 84…, +84…, số bàn 02…) |
| Quy định của từng nước | Không có (giảm giá và giờ gửi tin không giới hạn) | `vani.compliance-vn` (chủ quản website và Bộ Công Thương ở chân trang, trần giảm 50%, giờ gửi tin 7–22 — [ADR-062](../19-adr/ADR-062-market-neutral-core.md)) |
| Trang nội dung, chính sách | — | `vani.cms` (kèm trang khách phải đồng ý khi mở tài khoản và các phiên bản đã công bố) |
| Khối trang chủ | Cơ chế khối, trang chủ mặc định | `vani.storefront-extras` (nhóm sản phẩm, danh mục, bộ sưu tập, thương hiệu và các khối nội dung) |
| Trình soạn thảo | `textarea` | `vani.tiptap-editor` (soạn thảo định dạng của Admin) |
| Phân bổ kho | `reserved_locations` | |
| Khuyến mãi | Engine + action `percent_off_product`, `percent_off_order`, `amount_off_product`, `amount_off_order` + voucher. **Không có rule điều kiện** trong Core — rule đến từ plugin (`vani.promotion-rules`) | |
| Đổi trả | `days_window` | |
| Thông báo | Email (`mail`) | |
| Đăng nhập | Email + mật khẩu (xác minh email, quên mật khẩu) | |
| Tìm kiếm | Database — truy vấn SQL (Owner, 2026-11-12: dự án dùng truy vấn SQL qua provider `database`, không cần Meilisearch — plugin `vani.search-meilisearch` đã gỡ) | |
| Tích hợp | Integration API, webhook, outbox/inbox, khung connector | |

## 2. Plugin chứng minh kiến trúc (đã có mã)

Mục tiêu: chứng minh **thêm capability thật mà không sửa Commerce Core** ([roadmap](../20-roadmap/roadmap.md)).

| Plugin | Thư mục | Contract | Chứng minh được |
|---|---|---|---|
| `vani.promotion-rules` | `custom/plugin/PromotionRules` | `PromotionRule` (tag `PromotionRule::TAG`) | Rule nghiệp vụ cắm vào engine của Core: `min_order_subtotal`, `min_quantity`, `in_collections` (qua `CollectionDirectory`), `first_order_only` (qua `OrderReader`), `in_brands`, `in_customer_groups`, `customer_has_tags`; 0.5.0: `in_products`, `in_categories` (qua `CategoryDirectory`), `exclude_on_sale`, gợi ý "mua thêm" (`ExplainsIneligibility`) |

Mỗi plugin chạy contract test phù hợp với contract mình triển khai. Kết nối dịch vụ ngoài không làm (cổng tự động, hãng vận chuyển, SMS…): [ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8. Plugin chỉ đóng góp implementation khi được bật toàn cửa hàng.

## 3. Danh mục theo nhóm

Đợt: **P1** = cần để go-live cửa hàng · **P2** · **P3** · **Later**.
Cột Đợt ghi ✅ nghĩa là plugin đã có mã nguồn.

### Thanh toán
| Plugin | Contract | Đợt |
|---|---|---|
| `vani.momo`, `vani.zalopay`, `vani.shopeepay` | `PaymentGateway` | P2 |
| `vani.bnpl` (Kredivo, Fundiin…) | `PaymentGateway` | P3 |

### Vận chuyển
| Plugin | Contract | Đợt |
|---|---|---|
| `vani.shipping-international` ✅ (phí giao ra nước ngoài theo nước và khối lượng, nhập bằng tiền tệ của nước đó; vượt mức cân cao nhất thì không có phương thức giao) | `ShippingRateProvider`, `StoreCountries` | **Implemented** 2026-12-24 ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) đợt 4) |
| `vani.cost-price` ✅ (giá vốn theo SKU, "Giá vốn + %", giá đẹp đuôi 9.000, cảnh báo dưới giá vốn, giá vốn cho báo cáo lợi nhuận gộp) | `BulkPriceMode`, `PriceRounding`, `vani.pricing.bulk.warnings_batch`, `vani.pricing.unit_costs`, `adminColumn`/`adminTool` | **Implemented** 2026-11-16 (1.1.0, EP v3 X4; A10 0.5.19; 1.2.0 cảnh báo theo lô 0.5.205) |
| `vani.bank-statement` ✅ (nhập sao kê, tự xác nhận chuyển khoản khớp số đơn + số tiền; chỉ đọc tiền vào, bỏ dòng ghi nợ; khoản của cổng không cho xác nhận tay và dòng lệch vào đối soát chung) | `Payments`, `Reconciliations`, `adminTool` | **Implemented** 2026-11-16 (1.0.0, EP v3 X5) |
| `vani.preorder` ✅ (nhập hàng đang về từ file, đặt trước tới % số đang về, "Đặt trước — dự kiến có hàng" ở trang sản phẩm, chặn đẩy hãng đơn còn chờ hàng) | `BackorderPolicy`, `IncomingStock`, `Backorders`, hook `vani.fulfillment.before_push`, `adminColumn`/`adminTool` | **Implemented** 2026-11-16 (1.0.0, EP v3 X7, ADR-047) |
| `vani.cod-statement` ✅ (nhập bảng kê COD của hãng: chọn cột, xem trước, ghi đã thu và phí hãng, dòng lệch vào đối soát chung) | `ShipmentReader::byTrackingNumbers`, `ShipmentFees`, `Payments`, `Reconciliations`, `adminMenuTab` | **Implemented** 2026-12-30, tách từ Fulfillment |
| `vani.commercial-invoice` ✅ (in hoá đơn thương mại kèm kiện hàng quốc tế) | `OrderReader`, `Markets`, slot `vani.admin.order.sidebar` | **Implemented** 2026-12-30, tách từ Ordering |

### Bán hàng, khuyến mãi, khách hàng
| Plugin | Contract / điểm mở rộng | Đợt |
|---|---|---|
| `vani.promotion-rules` ✅ | `PromotionRule`, `PromotionAction` | P1 |
| `vani.coupon-code` ✅ 0.1.0 (mã giảm giá sản phẩm: form gọn, giảm %/số tiền + tối đa, đơn tối thiểu, phạm vi, lượt mỗi khách; mã mẫu → mã riêng cho khách/nhóm/tag; ví voucher giỏ/checkout, mã ở PDP, trang tài khoản; đặc tả `vanishop-plugins/CouponCode/SPEC.md`) | `ManagedPromotions`, `Vouchers`, `VoucherPreview`, `CurrentCart`, `CustomerDirectory`; rule của `vani.promotion-rules` | P1 |
| `vani.pricing-campaign` ✅ 0.1.0 (flash sale, hot deal, giá thành viên, sale cuối tuần, khung giờ vàng: đồng giá/giảm %/giảm tiền theo sản phẩm, suất, giới hạn mỗi khách; badge, đếm ngược, thanh suất, trang `/uu-dai`, block Builder; đặc tả `vanishop-plugins/PricingCampaign/SPEC.md`) | `ManagedPriceLists`, `PriceQuotas`, `ListPriceReader`, `Campaigns::sync`, `WeeklySchedule`, `StorefrontBlock` | P1 |
| `vani.promotion-advanced` (BxGy, quà tặng, flash sale, mua kèm khác brand) | `PromotionRule`, `PromotionAction` | P3 |
| `vani.cod-risk-guard` ✅ (danh sách đen SĐT, ngưỡng hoàn về → tín hiệu rủi ro; chặn xác nhận SĐT danh sách đen; đơn hoàn về → nhãn `bom-hang` + ghi chú CSKH) | `OrderRiskSignal`, hook `vani.order.before_confirm`, `CustomerSegments`, `CustomerNotes` | **Implemented** 2026-11-15 (1.0.0, EP v3 X2); 1.1.0 2026-11-16 (X6) |
| `vani.abandoned-cart` ✅ (email nhắc giỏ bỏ quên cho khách đã đồng ý nhận ưu đãi qua email, có link huỷ) | Event `CartAbandoned`, `NotificationCatalog`, `Notifier` | P2 |
| `vani.wishlist` ✅ (nút tim thẻ/PDP, `/tai-khoan/yeu-thich`, vãng lai lưu trình duyệt + gộp khi đăng nhập, báo có hàng lại/giảm giá — đặc tả `vanishop-plugins/Wishlist/SPEC.md`) | `storefrontPages`, `accountRoutes` (0.3.76), `storefrontRoutes`, slot thẻ/PDP/header/thanh đáy/body_end, `ProductCards`, `Notifier`, events `AvailabilityChanged`, `PriceChanged`, `CustomerMerged`, `CustomerAnonymized`, `assets` | **Implemented** 2026-11-05 (1.0.0) |
| `vani.back-in-stock` ✅ (khách đăng ký theo SKU, báo một lần khi có hàng lại, thống kê khách chờ cho mua hàng — đặc tả `vanishop-plugins/BackInStock/SPEC.md`) | `AvailabilityReader`, `Backorders`, `Notifier`, `storefrontRoutes`, `storefrontPages`, `accountRoutes`, slot PDP, `adminColumn('stock')`, events `AvailabilityChanged`, `OrderPlaced`, `CustomerMerged`, `CustomerAnonymized` | **Implemented** 2026-12-24 (0.1.0) |
| `vani.zalo-zns` ✅ (tin đơn hàng và mã xác thực qua Zalo theo mẫu đã duyệt, kết nối Official Account, theo dõi tin tới máy khách — `vanishop-plugins/ZaloZns/README.md`) | `NotificationChannel`, `OtpSender`, `webhookRoutes`, `adminPages`, `PluginHealthCheck` | **Implemented** 2026-12-25; chưa chạy với tài khoản thật |
| `vani.product-reviews` ✅ (đánh giá của khách đã nhận hàng: sao, ảnh, size thế nào; mời sau khi giao, duyệt, trả lời; sao trên thẻ, `aggregateRating` — đặc tả `vanishop-plugins/ProductReviews/SPEC.md`) | `OrderDelivered`, `OrderReader`, `Notifier`, `StorefrontEnricher` `product`/`product_card`, slot PDP/thẻ/tài khoản, `storefrontRoutes`, `accountRoutes`, hook `vani.storefront.structured_data.product`, `MediaUploads` | **Implemented** 2026-12-25 (0.1.0) |
| `vani.workflow` ✅ (tự động hoá "Khi – Nếu – Thì": sự kiện đơn/khách/vận đơn/đổi trả → điều kiện → gửi tin, phát mã riêng, tag/nhóm khách, ghi chú, chờ; thử luật trước khi bật; lượt chạy có chạy lại — đặc tả `vanishop-plugins/Workflow/SPEC.md`) | Events `OrderPlaced`, `OrderDelivered`, `OrderCompleted`, `OrderCancelled`, `ShipmentStatusChanged`, `ReturnResolved`, `CustomerAnonymized`, `CustomerMerged`; `OrderReader`, `VariantDirectory`, `CategoryDirectory`, `CatalogLookup`, `CustomerSegments`, `CustomerNotes`, `OrderActions`, `Vouchers`, `Notifier`, `NotificationCatalog`; Core mới: mở 4 event (C1), danh sách khuyến mãi cần mã (C2) ở 0.5.200, `CustomerSegments::tags` ở 0.5.202 | **Implemented** 1.1.0 (2026-12-10; Core C1, C2 ở 0.5.200). Luật theo lịch (D6) chờ 1.x chạy thật |
| `vani.tiptap-editor` ✅ (editor mặc định của Admin, chọn hoặc tải ảnh qua Thư viện ảnh) | `RichTextEditor` | **Implemented** 2026-12-06 (1.0.0) |
| `vani.storefront-extras` ✅ **plugin hệ thống** từ 1.10.0 (lưới sản phẩm `product_grid`, khối banner `hero`, văn bản `rich_text`, dải sản phẩm, video hero, trình chiếu, ô danh mục, lưới câu chuyện, sản phẩm theo tab, biểu tượng + chữ — [đặc tả](specs/storefront-extras.md)) | `StorefrontBlock`, `StorefrontBlockConfig`, `BlockLayout`, `ProductCards`, `OrderStatistics`, `CatalogReader`, slot giỏ/body_end, `assets` | **Implemented** 2026-11-05 (1.0.0); 1.10.0 (2026-12-09) nhận `hero`, `rich_text` từ Core |
| `vani.loyalty` ✅ (đặc tả `vanishop-plugins/Loyalty/SPEC.md`: tích điểm theo đơn hoàn tất, đổi điểm trừ tiền ở checkout, hạng theo chi tiêu 12 tháng gắn nhóm khách) | `checkoutFields`, `vani.checkout.context`, `vani.service.checkout.totals`, `vani.checkout.after_validate`, `vani.order.before_create`/`after_create`, events đơn/đổi trả/khách, `OrderReader`, `CustomerSegments`, `Customers`, `Notifier`, `NotificationCatalog`, `adminTab`/`adminAction`, slot `vani.admin.order.sidebar`, `vani.storefront.pdp.after_price`, `StorefrontEnricher` (product), `vani.service.notification.request`, `vani.customer.before_delete`, `AuditLogger`; Core mới: K1 thao tác Admin có ô nhập, K2 trường checkout theo khách (0.5.203), K3 `TotalsLine` cho plugin, K4 `RuleViolation` (0.5.204) | **Implemented** 1.0.1 (2026-12-10) |
| `vani.size-chart` ✅ (bảng size + gợi ý size; thay `vani.size-advisor`) | `StorefrontEnricher`, slot PDP, `adminFormSection` sản phẩm/danh mục/thương hiệu | **Implemented** 2026-10-14 |
| `vani.bundles` ✅ (combo theo sản phẩm + số lượng, giảm % cho số bộ đủ món, khung "Mua trọn bộ" ở PDP, block Combo, trang `/combo`, Storefront API) | `PromotionRule` + `ContextualPromotionAction`, `ManagedPromotions`, `Carts::addLines`, `StorefrontBlock`, slot trang `/combo` | P2 |

### Omnichannel & tồn kho
| Plugin | Contract | Đợt |
|---|---|---|
| `vani.store-omnichannel` ([spec](specs/store-omnichannel.md)) | `SourcingStrategy`; Core còn thiếu `FulfillmentMethod` ([extension-point-catalog §7](../04-extension/extension-point-catalog.md)) | P2 |
| `vani.advanced-sourcing` | `SourcingStrategy` | P3 |
| `vani.purchasing` (đơn mua nhiều bước, nhận một phần, danh bạ nhà cung cấp — [spec](specs/purchasing.md)) | `IncomingStock`, nhập kho của Inventory, `adminTool` | Later — đề xuất, Owner hoãn 2026-11-27 |

### Hoá đơn & thông báo
| Plugin | Contract | Đợt |
|---|---|---|
| `vani.einvoice` ✅ (`custom/plugin/EInvoice`, 1.0.1 — định nghĩa `EInvoiceProvider` cho plugin nhà cung cấp; có sẵn `manual`) | Events `OrderDelivered`, `OrderCompleted`, `OrderCancelled`, `ReturnResolved`; `checkoutFields()`, `OrderReader` | **Implemented** (khung, Core 0.5.187 — đặc tả `vanishop-plugins/EInvoice/SPEC.md`) |
| `vani.einvoice-vnpt`, `-viettel`, `-misa`… | `EInvoiceProvider` (của `vani.einvoice`) | P2 |
| `vani.webpush` | `NotificationChannel` | P3 |

### Marketing, tìm kiếm
| Plugin | Contract | Đợt |
|---|---|---|
| `vani.tracking-pixels` ✅ (GA4, Meta, GTM; server-side Meta CAPI + GA4 MP; đồng ý cookie; Storefront API cho storefront ngoài — 1.2.1) | Slot storefront, `StorefrontEnricher`, `OrderPlaced`, sự kiện `vani:cart-updated` | **Implemented** 2026-10-14 |
| ~~`vani.search-meilisearch`~~ ⛔ đã gỡ 2026-11-12 | — | Không cần: dự án tìm kiếm bằng SQL (provider `database`) |
| `vani.search-algolia` / `vani.search-elastic` | — (không có extension point tìm kiếm từ 0.5.63) | Không làm — dự án chỉ tìm bằng SQL |
| `vani.recommendation` ✅ (thường mua cùng, tương tự, gợi ý mua kèm trong giỏ, đã xem gần đây, đang thịnh hành, dành cho bạn; báo cáo lượt bấm từng khối — 0.1.0, thay `vani.recently-viewed`, xem `vanishop-plugins/Recommendation/README.md`) | `ProductLinks`, `OrderStatistics`, `ProductCards`, slot storefront, `StorefrontBlock`, `ReportProvider` | **Implemented** |

### Tích hợp hệ thống
| Plugin | Contract | Đợt |
|---|---|---|
| `vani.erp-<tên>` (Odoo, SAP B1, MISA AMIS…) | `ErpConnector` ([erp-integration](../11-integration/erp-integration.md)) | ❄️ Đóng băng (Phase 9) |
| `vani.odo` | `Connector` hoặc Integration Client | Khi chốt vai trò ODO |
| `vani.pos-sync` | `Connector` / Integration API | P3 |

Hạng mục ngoài phạm vi dự án (không có plugin): [ADR-033](../19-adr/ADR-033-out-of-scope.md).

### Báo cáo & nội dung
| Plugin | Đợt |
|---|---|
| `vani.product-views` ✅ (đếm lượt xem trang sản phẩm từ event `ProductViewed`, gom theo giờ, gộp theo ngày sau 30 ngày; cột "Lượt xem 30 ngày" ở danh sách sản phẩm Admin — 1.0.0, tách từ Core ở 0.5.183, [core-plugin-extraction T2](../20-roadmap/core-plugin-extraction.md)) | **Implemented** (Core 0.5.183) |
| `vani.search-terms` ✅ (từ khoá khách tìm theo ngày từ event `ProductsSearched`, lọc từ khoá không ra sản phẩm; tab "Từ khoá khách tìm" ở Admin → Sản phẩm — 0.1.0, tách từ Core, [core-plugin-extraction T5](../20-roadmap/core-plugin-extraction.md)) | **Implemented** |
| `vani.reports` ✅ (widget Tổng quan, báo cáo doanh thu theo ngày/sản phẩm/thương hiệu/thanh toán/kênh, bán theo món trong kho, hao hụt tồn kho, lợi nhuận gộp theo ngày/sản phẩm, đổi trả theo sản phẩm/lý do, COD giao thất bại, CSV; tab "Kết quả" trên trang chiến dịch — 1.3.0, Core 0.5.19) | **Implemented** (Core 0.3.12) |
| `vani.advanced-reports` (hợp nhất Owner, cohort, RFM, phân bổ chi phí KM/loyalty) | P3 |
| `vani.cms` ✅ (trang `/trang/*`, tin tức `/tin-tuc`, trình soạn thảo định dạng, hẹn giờ, xem trước, SEO, link header/footer, khối "Bài viết mới", sitemap, Storefront API) | **Implemented** (Core 0.3.14) — thay cho `vani.blog`; URL cố định. Thanh thông báo, hộp ưu đãi, điểm nổi bật, banner đã chuyển sang `vani.store-contents` |
| `vani.store-contents` ✅ (thanh thông báo xoay vòng, hộp ưu đãi + điểm nổi bật trang sản phẩm, banner đầu trang danh mục/thương hiệu/bộ sưu tập, `extensions` cho Storefront API — đặc tả `vanishop-plugins/StoreContents/SPEC.md`) | **Implemented** 2026-12-09 (1.0.0, tách từ `vani.cms`) |
| `vani.lookbook` ✅ (bộ ảnh theo mùa/chủ đề, `/lookbook`, khối trang chủ, sitemap, API — đặc tả `vanishop-plugins/Lookbook/SPEC.md`) | **Implemented** 2026-11-05 (1.0.0) |
| `vani.scarcity-signals` ✅ ("Chỉ còn N" theo size, "Đã bán N trong X ngày" từ đơn thật, nhãn "Sắp hết" — đặc tả `vanishop-plugins/ScarcitySignals/SPEC.md`) | **Implemented** 2026-11-05 (1.0.0) |
| `vani.warehouse` ✅ (vận hành kho: nhiều kho/cửa hàng, ưu tiên giữ hàng, kho do ERP/POS quản lý, chuyển kho, đối soát nguồn ngoài — [ADR-042](../19-adr/ADR-042-inventory-warehouse-plugins.md)) | **Implemented** 2026-11-06 (1.0.0); cửa hàng một kho không cần |
| ~~`vani.demo-catalog`~~ | **Đã gỡ** 2026-11-05 — gộp vào `database/seeders/DemoSeeder` (bộ ảnh `database/seeders/Demo/photos`) |
| `vani.media-webp` ✅ (ảnh thu nhỏ trong `public/cache` xuất WebP; `ImageFormat`) | **Implemented** (Core 0.3.28) |
| `vani.video-youtube` ✅ (video sản phẩm từ YouTube, nhúng `youtube-nocookie`, không gọi API) | **Implemented** (1.0.0; `VideoDriver`, Core 0.3.46) |

## 4. Quy tắc

Tuân thủ [plugin-system §10](plugin-system.md). Plugin phụ thuộc plugin khác thì khai báo `requires.plugins` (ví dụ `vani.einvoice-misa` → `vani.einvoice`).
