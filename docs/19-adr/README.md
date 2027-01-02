# Architecture Decision Records

Mỗi ADR ghi một quyết định quan trọng theo mẫu: **Context · Problem · Decision · Alternatives · Consequences · Trade-offs**, thêm mục tuỳ chọn **Bài học thực tế** (sự cố/cạm bẫy đã gặp thật và nguyên tắc rút ra). ADR đã `Accepted` thì không sửa nội dung; khi đổi quyết định, tạo ADR mới và đánh dấu ADR cũ `Superseded by ADR-xxx`.

| ADR | Quyết định | Trạng thái |
|---|---|---|
| [001](ADR-001-modular-monolith.md) | Modular Monolith trên Laravel; module tại `modules/` | Accepted |
| [002](ADR-002-ddd-boundaries.md) | DDD boundaries: bounded context, lớp module, public vs internal | Accepted |
| [003](ADR-003-plugin-architecture.md) | Plugin architecture: `custom/plugin/`, manifest, lifecycle; Core tối giản | Accepted |
| [004](ADR-004-extension-points.md) | Extension points: Contract · Event · Hook · Registry + compatibility policy | Accepted |
| [005](ADR-005-event-driven-integration.md) | Tích hợp hướng sự kiện, bất đồng bộ | Accepted |
| [006](ADR-006-inventory-authority.md) | Authority tồn kho: ERP giữ tồn vật lý, VaniShop giữ reservation | Accepted |
| [007](ADR-007-erp-integration.md) | ERP integration qua `ErpConnector` + Integration API; vai trò ODO hoãn | Accepted (2026-11-20: phần ERP đóng băng, không bảo đảm API) |
| [008](ADR-008-multi-brand-model.md) | Mô hình Owner → Legal Entity → Brand; Channel độc lập; một DB | Superseded by 028 |
| [009](ADR-009-storefront-architecture.md) | Storefront native dùng chung Application layer với API; theme tokens | Accepted (sửa đổi bởi 028) |
| [010](ADR-010-api-versioning.md) | Ba nhóm API, version theo URL | Accepted |
| [011](ADR-011-money-representation.md) | Tiền = BIGINT minor unit + currency | Accepted |
| [012](ADR-012-order-snapshot.md) | Order là bản ghi bất biến có snapshot | Accepted |
| [013](ADR-013-outbox-inbox.md) | Transactional Outbox / Inbox | Accepted |
| [014](ADR-014-idempotency.md) | Idempotency cho API, webhook, job, message | Accepted |
| [016](ADR-016-mysql.md) | MySQL 8.4 | Accepted |
| [017](ADR-017-admin-ui-inertia.md) | Admin: Inertia + Vue 3 + TypeScript (bộ component: ADR-039) | Accepted |
| [018](ADR-018-infrastructure-vietnam.md) | Hạ tầng và dữ liệu đặt tại Việt Nam; chạy trên máy chủ thường / VPS, không container (sửa đổi 2026-11-27) | Accepted |
| [019](ADR-019-shared-domain-brand-path.md) | Một domain chung, storefront brand theo đường dẫn | Superseded by 028 |
| [020](ADR-020-admin-path-no-2fa.md) | Admin: đường dẫn cấu hình được, không dùng 2FA | Accepted |
| [021](ADR-021-storefront-composition-module.md) | Module Storefront làm tầng ghép (Catalog + Pricing + …) | Accepted |
| [022](ADR-022-guest-cart-token.md) | Giỏ khách vãng lai: id công khai + token bí mật, giỏ không giữ hàng | Accepted (sửa đổi bởi 044) |
| [023](ADR-023-stateless-checkout.md) | Checkout không lưu phiên; PlaceOrder một transaction; một brand mỗi đơn | Accepted (sửa đổi bởi 028) |
| [024](ADR-024-customer-api-token.md) | Phiên khách trên Storefront API: token Bearer mờ (hash), không dùng Sanctum | Superseded bởi 057 |
| [025](ADR-025-native-storefront-ssr-slots.md) | Native storefront: SSR-first (SEO, tốc độ), JS cho tương tác, slot UI chỉ nối thêm, thay khối bằng override theme | Accepted (sửa đổi bởi 028; 2026-11-19: không hỗ trợ tắt JS) |
| [026](ADR-026-plugin-deploy-via-code.md) | Plugin chỉ vào hệ thống qua mã nguồn + CI, không upload qua Admin | Accepted |
| [027](ADR-027-plugin-data-no-core-columns.md) | Plugin mở rộng dữ liệu bằng bảng `plg_*` + `meta`, không thêm cột vào bảng Core | Accepted |
| [028](ADR-028-single-store-brand-as-catalog.md) | **Một Owner, một website, một giao diện; brand là thuộc tính catalog** — bổ sung 2026-12-27: nền tảng cho từng công ty, mỗi công ty một cửa hàng, một bản cài đặt | Accepted |
| [029](ADR-029-commerce-microkernel.md) | **Microkernel thương mại: bốn vòng, nghiệp vụ là plugin, mặc định chính sách là plugin hệ thống** | Accepted |
| [032](ADR-032-approved-dependencies-ops-quality.md) | **Dependency được duyệt: Horizon, S3, backup, Pulse, Intervention Image; Larastan, Rector, security advisories, type coverage** | Accepted |
| [031](ADR-031-short-hook-syntax-auto-points.md) | **Cú pháp hook ngắn `vani_*` + điểm mở rộng tự động (mọi trang Admin, view storefront, API) giữ kiểm soát HookManager** — sửa đổi 2026-12-04: bỏ điểm tự động và khai báo theo mẫu, giữ `vani_*` | Accepted |
| [034](ADR-034-vanicommerce-plugin-migration.md) | **VaniShop thay VaniCommerce; plugin của Owner chuyển sang bằng đặc tả rồi viết lại** | Accepted (§4 sửa đổi bởi 036) |
| [035](ADR-035-product-links-videos-from-vanilo.md) | **Liên kết sản phẩm và video sản phẩm phỏng theo Vanilo (MIT), không phụ thuộc gói Vanilo** | Accepted |
| [036](ADR-036-service-result-hooks.md) | **Hook tại kết quả service; chuyển plugin không bắt buộc đặc tả đầy đủ** | Accepted (2026-12-04: bỏ hook `vani.event.*`, dùng `onEvent()`) |
| [037](ADR-037-vani-helpers.md) | **Bộ helper ngắn `vani_*` (danh sách đóng) cho plugin và theme, mỗi helper uỷ quyền một contract** — sửa đổi 2026-12-12: chỉ còn hàm cho view Blade, ở `modules/helpers.php`; 2026-12-17: `vani_route`, `vani_phone`, `vani_number`, `vani_date` | Accepted |
| [038](ADR-038-localized-storefront-urls.md) | **URL storefront theo ngôn ngữ: `vi` không tiền tố, `en` dưới `/en` với đường dẫn + slug tiếng Anh, hreflang** | Accepted |
| [039](ADR-039-admin-ui-reka.md) | Bộ component Admin trên Reka UI (headless) + Tailwind; trang module/plugin chỉ dùng `@admin/Components` | Accepted |
| [040](ADR-040-typed-links-menus.md) | Link có kiểu (`LinkTarget`, `LinkResolver`, extension point `LinkType`) và menu storefront theo vị trí theme khai báo; nháp/xuất bản/phiên bản | Accepted |
| [041](ADR-041-translation-provider.md) | Dịch máy trong form bản dịch Admin: extension point `TranslationProvider` (plugin), kết quả chỉ điền vào form, nhân viên duyệt rồi lưu | Rejected (2026-12-25) — không làm |
| [042](ADR-042-inventory-warehouse-plugins.md) | Tách vận hành kho (nhiều kho, chuyển kho, đối soát nguồn ngoài, authority ERP/POS) thành plugin `vani.warehouse`; tồn kho (Inventory) ở lại Core | Accepted |
| [043](ADR-043-fulfillment-stays-in-core.md) | Fulfillment ở lại Core (chốt tồn, COD, đổi trả dựa vào nó); làm gọn cho SME bằng luồng thao tác trên trang đơn (menu "Giao hàng" luôn hiện theo quyền — sửa đổi 2026-12-16); hãng API, nhiều kho là plugin | Accepted |
| [044](ADR-044-storefront-api-first.md) | Storefront API-first: API v1 là hợp đồng, Blade là một cách dùng (in-process); hành vi ở use-case; JS của theme chỉ gọi API (API nhận phiên web cùng nguồn); một mô hình mã giảm giá | Accepted (§8 sửa đổi bởi 054) |
| [045](ADR-045-flexible-variant-options.md) | Biến thể linh hoạt: danh mục loại tuỳ chọn dùng chung (swatch/nút/dropdown, lọc được), 1–3 trục mỗi sản phẩm, ảnh theo SKU, snapshot `options` ở giỏ/đơn/payload | Accepted |
| [046](ADR-046-staffed-operations-vietnam.md) | Vận hành có người ở ba chốt (mặc định): nhân viên xác nhận đơn COD, nhân viên đóng gói và đẩy đơn lên hãng, CSKH duyệt đổi trả; luồng tự động giữ làm điểm mở rộng (cấu hình/plugin, gọi đúng lệnh của nhân viên); đơn đã trả trước giữ tự xác nhận | Accepted |
| [048](ADR-048-extension-api-version.md) | Version API cho plugin (`vanishop.extension_api`, manifest `requires.extension_api`) tách khỏi version Core; `#[PluginApi]` đánh dấu API cho plugin (phần còn lại của Contracts/Events là API giữa module); mức `stable`/`experimental`, snapshot tự xếp loại major/minor | Accepted |
| [047](ADR-047-backorder-incoming-stock.md) | Đặt trước có giới hạn: `BackorderPolicy` cho giữ vượt tồn thật tối đa hạn mức theo SKU ở kho bù tồn (không bộ đếm, hàng thật trước, hàng về lấp đơn cũ trước); `IncomingStock` lưu hàng đang về; `InventoryStrategy` vẫn chỉ giảm | Accepted |
| [049](ADR-049-keyed-translations.md) | Chuỗi dịch bằng khoá `namespace::nhóm.khoá` ở mọi nơi (module, theme `theme::`, plugin, Vue Admin), có file `vi` + `en`; bỏ bản dịch JSON khoá = câu tiếng Việt; Admin chọn ngôn ngữ bằng dropdown, Vue đọc nhóm `*::admin` qua once prop | Accepted |
| [053](ADR-053-redis-with-fallback.md) | **Redis/Horizon có dự phòng**: store cache `redis` chuyển sang `database` khi Redis lỗi (cầu dao theo node, xoá dữ liệu cũ khi hồi phục, khoá dự phòng); queue `failover` redis → database; `vani:queue:fallback-work` xử lý job khi Horizon không chạy; lịch Horizon chỉ khi queue Redis; `/health` và cảnh báo `redis.fallback` | Superseded by 056 |
| [052](ADR-052-sme-load-targets.md) | **Ngưỡng tải SME**: gate tải go-live giai đoạn SME lấy từ đỉnh đơn dự kiến do Owner chốt × 3 (đã chốt 500 đơn/phút) (sàn 30 đơn/phút, 50 req/s trang, 20 req/s API), giữ nguyên latency và 0 oversell; CDN không bắt buộc; khả dụng 99,5%; quay lại NFR gốc khi đỉnh thực tế vượt 50% ngưỡng; `VANI_WEB_NODES` (một node không cần Redis/Horizon) | Accepted (2026-12-03, 0.5.135; số liệu thật chưa điền — dùng sàn) |
| [051](ADR-051-tagged-page-cache.md) | **Cache trang có tag**: cache trang công khai trong ứng dụng (chạy cả khi không có CDN), tag theo dữ liệu đã dùng, kiểm bằng phiên bản tag (chạy trên mọi store), xoá theo event gom mỗi phút; CDN và Storefront API dùng chung nguồn tag | Accepted (đợt 1–3: 0.5.101) |
| [050](ADR-050-product-replaces-style.md) | **Product thay Style**: bảng `styles` → `products`, tiền tố `style_*` → `product_*`, `style_id` → `product_id`, mã `product_code`; sửa migration gốc + `migrate:fresh`, gộp kết quả chuyển đổi ADR-045 | Accepted |
| [033](ADR-033-out-of-scope.md) | **Phạm vi: những gì VaniShop không làm** (thay ADR-015 đã xoá) · bổ sung 2026-11-05: plugin chỉ phát triển nội bộ, chưa làm plugin SDK cho bên thứ ba | Accepted |
| [030](ADR-030-extension-surface-v2.md) | **Bề mặt mở rộng v2: plugin bổ sung capability qua registry có kiểu (Admin, storefront, dòng giỏ, plugin nền)** | Accepted |
| [055](ADR-055-laravel-first-simplification.md) | **Laravel trước, tinh gọn**: Event cho "đã xảy ra" (bỏ `action` hook), container cho phụ thuộc, tag cho cài đặt của plugin; gộp Tenancy vào Shared; giai đoạn `dev` snapshot vẫn kiểm nhưng không bắt tăng version (`contract_stage`); gỡ 15 hook chưa dùng | Accepted (2026-12-13) |
| [056](ADR-056-redis-without-fallback.md) | **Redis/Horizon không dự phòng**: cache `redis` là driver gốc của Laravel, queue nhiều node là `redis` (Horizon); gỡ `ResilientRedisStore`, queue `failover`, `vani:queue:fallback-work`, cảnh báo `redis.fallback`; Redis/Horizon lỗi thì chấp nhận gián đoạn | Accepted (2026-12-17) |
| [057](ADR-057-customer-sessions-sanctum.md) | **Phiên khách dùng Laravel Sanctum**: personal access token (`personal_access_tokens`, `<id>|…`), guard `sanctum` đọc Bearer hoặc token trong phiên web cùng nguồn; gỡ `customer_tokens` | Accepted |
| [058](ADR-058-admin-charts-bundle-budget.md) | **Biểu đồ Admin bằng ECharts + ngân sách JS Admin**: chỉ `Components/Charts` import `echarts`, nạp lười; JS mọi trang ≤ 200 KB gzip, mỗi chunk ≤ 350 KB; `Metric` kỳ trước/sparkline, `Series` đường/vùng + chuỗi phụ, `Breakdown`, `Heatmap`; widget Tổng quan nhận `ReportPeriod` | Accepted |
| [059](ADR-059-set-sku-components.md) | **Set bán một SKU, tồn theo SKU thành phần**: `variant_components` theo biến thể, set không có tồn riêng, mỗi bộ trọn ở một kho, đơn chụp món vào `order_line_components`, tiền chỉ ở dòng set |
| [060](ADR-060-launch-gates.md) | **Mở bán theo bốn cổng**: tải 30/50/20 cho mở mềm, 500/200/50 cho chính thức; MySQL managed có PITR; pentest trước khi bật thanh toán online | Accepted |
| [061](ADR-061-cross-border-markets.md) | **Bán ra nước ngoài**: thị trường `vn` và `intl`, hai ngôn ngữ và hai tiền tệ cùng lúc, giá nhập theo từng tiền tệ, một đơn một tiền tệ | Accepted (2026-12-24) |
| [062](ADR-062-market-neutral-core.md) | **Core trung lập thị trường**: luật từng nước là plugin `vani.compliance-<nước>`, chính sách của cửa hàng thuộc `vani.cms`; hai điểm mở rộng `SettingDefaults`, `RegistrationConsent` | Accepted (2026-12-26) |
| [063](ADR-063-optional-plugins-separate.md) | **Plugin tuỳ chọn ở `custom/plugin`**: plugin hệ thống ở lại cùng Core, Core và test Core chạy được khi thiếu `custom/plugin`; thư mục này là repo `vanishop-plugins`, ghim Core bằng `CORE_REF` | Accepted (2026-12-27) |
| [064](ADR-064-market-plugins-optional.md) | **Plugin thị trường Việt Nam ở `custom/plugin`**: VAT, tỉnh/phường, số điện thoại, tuân thủ; cài bằng `VANI_INSTALL_PLUGINS`; chỉ `custom/plugin-base` là plugin hệ thống, tự cài; test Core dùng thị trường mẫu | Accepted (2026-12-30) |
| [065](ADR-065-unified-storefront-api.md) | **Một Storefront API thống nhất**: Core và mảnh của plugin ghép thành một tài liệu OpenAPI (`vani:api:spec`); client gọi theo tên tính năng, không biết plugin; kiểm chứng hợp đồng ở `vanishop` | Accepted (2027-01-02), đã code |
| [054](ADR-054-headless-contract-client.md) | **`vanishop-nextjs`**: storefront Next.js ở repo riêng làm client kiểm chứng Storefront API (chỉ gọi API, không vòng qua); gap → đề xuất sửa Core; Blade vẫn là storefront mặc định | Accepted (2026-12-04), vai trò kiểm chứng chuyển về `vanishop` theo ADR-065 |

"Accepted" nghĩa là quyết định đã được chốt, **không** có nghĩa là đã có code. Trạng thái implementation nằm ở [status](../00-overview/status.md).

## Mẫu

```markdown
# ADR-0xx — Tiêu đề
- Trạng thái: Proposed | Accepted | Superseded by ADR-0yy
- Ngày: YYYY-MM-DD · Người quyết định: ...
## Context
## Problem
## Decision
## Alternatives
## Consequences
## Trade-offs
## Bài học thực tế (tuỳ chọn)
```
