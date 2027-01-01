# VaniShop — Tài liệu kiến trúc

> **Nền tảng để từng công ty sở hữu cửa hàng, khách hàng, sản phẩm và trải nghiệm riêng.** Một bản cài đặt là một cửa hàng của một chủ sở hữu; không định hướng multi-vendor hay multi-tenant ([vision §2](00-overview/vision.md#2-tầm-nhìn)).
>
> **VaniShop** là một **microkernel thương mại** trên Laravel (Modular Monolith + DDD + API-first): lõi nhỏ giữ primitive, bất biến và extension point; **nghiệp vụ thêm bằng plugin** ([ADR-029](19-adr/ADR-029-commerce-microkernel.md)). Một bản cài đặt là **một cửa hàng thời trang**: một website, một giao diện, nhiều thương hiệu được xếp như nhóm sản phẩm trong catalog ([ADR-028](19-adr/ADR-028-single-store-brand-as-catalog.md)). Hỗ trợ storefront SSR và headless, ERP integration, và thêm nghiệp vụ mới (loyalty, hoá đơn điện tử, báo cáo…) **bằng plugin, không fork Core**. Những gì dự án không làm: [ADR-033](19-adr/ADR-033-out-of-scope.md).
>
> **Định hướng hiện tại** ([vision §2.1](00-overview/vision.md#21-định-hướng-giai-đoạn-bắt-đầu-từ-sme-mở-rộng-khi-doanh-nghiệp-lớn-lên)): **bắt đầu từ mô hình SME** — ưu tiên số một là vận hành tối ưu, dễ thao tác; giữ sẵn các điểm mở rộng cần thiết để bật khi doanh nghiệp phát triển, không xây trước giao diện/quy trình của doanh nghiệp lớn. Giai đoạn này **tập trung hoàn thiện Core** ([việc kế tiếp](20-roadmap/roadmap.md#việc-kế-tiếp)).
>
> Chủ sở hữu: 1 Owner vận hành 1 website bán hàng tại Việt Nam; các thương hiệu thời trang của Owner là thuộc tính sản phẩm (trang brand, bộ lọc brand), không phải storefront riêng. Mã nguồn viết mới 100% theo quy trình clean-room ([01-principles/clean-room-license.md](01-principles/clean-room-license.md)).

```text
                ┌───────────────────────────────────────┐
                │ 3. Plugin nghiệp vụ   custom/plugin/* │
                │ Cổng TT · Hãng VC · Rule khuyến mãi ·  │
                │ Loyalty · HĐĐT · ERP · Báo cáo ·       │
                │ Wishlist · Reviews …                   │
                ├───────────────────────────────────────┤
                │ 2. Plugin hệ thống (custom/plugin-base)│
                │ COD · CK · Phí ship · VAT · SĐT/địa    │
                │ giới VN · Editor · Khối trang chủ      │
                └───────────────────┬───────────────────┘
                                    │ Extension Points (Contract · Event · Hook · Registry)
                ┌───────────────────▼───────────────────┐
                │ 1. Commerce Core        modules/*      │
                │ Catalog · Pricing · Inventory · Cart · │
                │ Checkout · Promotion engine · Order ·  │
                │ Payment · Fulfillment · Returns ·      │
                │ Notification · Integration             │
                ├───────────────────────────────────────┤
                │ 0. Microkernel                         │
                │ Extension · Identity · Shared          │
                └───────────────────┬───────────────────┘
                ┌───────────────────▼───────────────────┐
                │ Infrastructure  MySQL · Redis · S3 ·   │
                │ Search · External APIs                 │
                └───────────────────────────────────────┘
```

## Hai repo

| Repo | Vị trí khi chạy | Có gì | Tài liệu |
|---|---|---|---|
| `vanishop` (Core) | Thư mục gốc | `modules/`, theme, plugin hệ thống (`custom/plugin-base`) | `docs/` này |
| `vanishop-plugins` | `custom/plugin` | Plugin thị trường Việt Nam ([ADR-064](19-adr/ADR-064-market-plugins-optional.md)), plugin tuỳ chọn, `CORE_REF` (bản Core đã test cùng) | `README.md` của repo (cài đặt, commit, kiểm thử, danh sách plugin); `README.md`, `SPEC.md` của từng plugin |

Core chạy và kiểm thử được khi không có `custom/plugin`; phụ thuộc chỉ đi một chiều, từ plugin tới Core. Quyết định: [ADR-063](19-adr/ADR-063-optional-plugins-separate.md). Test của mỗi bên: [testing §1](17-testing/testing.md). Deploy cặp Core + plugin: [production §4.6, §5](18-operations/production.md).

## Đọc gì trước

1. [ADR-028](19-adr/ADR-028-single-store-brand-as-catalog.md): **định hướng hiện hành và đã phản ánh trong code** — một cửa hàng, một website, một giao diện; brand là thuộc tính của catalog, không phải tenant hay phạm vi dữ liệu.
2. [00-overview/status.md](00-overview/status.md): cái gì **đã có code**, cái gì mới chỉ là thiết kế.
3. [02-architecture/commerce-kernel.md](02-architecture/commerce-kernel.md): **bốn vòng** microkernel — cái gì vào Core, cái gì là plugin.
4. [01-principles/architecture-rules.md](01-principles/architecture-rules.md): các quy tắc bắt buộc.
5. [04-extension/extension-model.md](04-extension/extension-model.md): khi nào dùng Contract, Event, Hook.

## Dùng tài liệu nào khi nào

| Tình huống | Đọc |
|---|---|
| Mới vào dự án, cần mental model | [overview](02-architecture/overview.md) → [system-map](02-architecture/system-map.md) |
| Cần biết **hệ thống đang là gì** ở mức mã nguồn (bề mặt, module, middleware, lịch chạy) | [system-map](02-architecture/system-map.md), [request-lifecycle](02-architecture/request-lifecycle.md) |
| Module nào làm tính năng gì: màn hình Admin, trang/endpoint storefront, lệnh, lịch chạy, event giữa module | [module-features](00-overview/module-features.md) |
| Mô hình một cửa hàng; brand là dữ liệu Catalog | [ADR-028](19-adr/ADR-028-single-store-brand-as-catalog.md) |
| Muốn biết **vì sao** làm thế này | [19-adr](19-adr/README.md) |
| Cài, sửa, commit hoặc chạy test plugin tuỳ chọn | `README.md` của repo `vanishop-plugins` |
| Đang viết plugin, cần **chữ ký chính xác + checklist** | [05-plugin/contracts](05-plugin/contracts/README.md) |
| Tra extension point / hook public | [extension-point-catalog](04-extension/extension-point-catalog.md), `php artisan vani:plugin:hooks` |
| So với VaniCommerce, các nền tảng mã nguồn mở và Shopify: học gì, giữ gì | [reference-comparison](02-architecture/reference-comparison.md) (đọc lưu ý clean-room trước) |
| Chuyển một plugin từ `VaniCommerce/plugins/` sang | [vanicommerce-plugin-migration](05-plugin/vanicommerce-plugin-migration.md) (đặc tả → viết lại) |
| Bổ sung tính năng còn thiếu so với hệ tham chiếu v3, theo từng module | [reference-parity-refactor](20-roadmap/reference-parity-refactor.md) (đặc tả + kế hoạch R0–R4) |
| Vì sao đổi Style → Product, read model listing/facet, chỉ mục cho quy mô lớn | [db-refactor](20-roadmap/db-refactor.md) (đã xong) |
| Tách capability khỏi Core sang plugin, plugin nghiệp vụ kế tiếp | [core-plugin-extraction](20-roadmap/core-plugin-extraction.md) |
| Đưa cửa hàng SME vào vận hành khi chưa dùng kết nối ngoài: plugin bật/tắt, giai đoạn, điều kiện mở bán | [go-live-sme](20-roadmap/go-live-sme.md) |
| Đánh giá mức sẵn sàng thương mại, thứ tự việc và điều kiện từng cổng mở bán | [architecture-assessment](20-roadmap/architecture-assessment.md) · [modernization-roadmap](20-roadmap/modernization-roadmap.md) |
| Đánh giá kiến trúc, tinh gọn (đã xong; rà soát lần 2 ngày 2026-12-30) | [architecture-simplification](20-roadmap/architecture-simplification.md) |
| Việc đang làm, thứ tự ưu tiên, backlog giới hạn | [status — Việc còn mở](00-overview/status.md#việc-còn-mở), [reference-parity-refactor §6b](20-roadmap/reference-parity-refactor.md) |

## Cấu trúc

| Thư mục | Tài liệu |
|---|---|
| **00-overview** | [vision](00-overview/vision.md) · [status](00-overview/status.md) · [module-features](00-overview/module-features.md) · [glossary](00-overview/glossary.md) |
| **01-principles** | [architecture-rules](01-principles/architecture-rules.md) · [clean-room-license](01-principles/clean-room-license.md) · [coding-conventions](01-principles/coding-conventions.md) |
| **02-architecture** | [overview](02-architecture/overview.md) · [system-map](02-architecture/system-map.md) · [request-lifecycle](02-architecture/request-lifecycle.md) · [bounded-contexts](02-architecture/bounded-contexts.md) · [commerce-kernel](02-architecture/commerce-kernel.md) · [money](02-architecture/money.md) · [consistency](02-architecture/consistency.md) · [reference-comparison](02-architecture/reference-comparison.md) |
| **03-domains** | [catalog-pricing](03-domains/catalog-pricing.md) · [customer](03-domains/customer.md) · [cart-checkout](03-domains/cart-checkout.md) · [variant-matrix](03-domains/variant-matrix.md) · [promotion](03-domains/promotion.md) · [notification](03-domains/notification.md) · [vietnam-localization](03-domains/vietnam-localization.md) |
| **04-extension** | [extension-model](04-extension/extension-model.md) · [extension-point-catalog](04-extension/extension-point-catalog.md) · [CHANGELOG-extension](04-extension/CHANGELOG-extension.md) |
| **05-plugin** | [plugin-system](05-plugin/plugin-system.md) · [plugin-catalog](05-plugin/plugin-catalog.md) · contracts: [lifecycle](05-plugin/contracts/plugin-lifecycle.md), [hook](05-plugin/contracts/hook-signatures.md), [payment-gateway](05-plugin/contracts/payment-gateway.md), [shipping-carrier](05-plugin/contracts/shipping-carrier.md) · specs: [purchasing](05-plugin/specs/purchasing.md), [store-omnichannel](05-plugin/specs/store-omnichannel.md), [storefront-extras](05-plugin/specs/storefront-extras.md) · [vanicommerce-plugin-migration](05-plugin/vanicommerce-plugin-migration.md) |
| **06-api**, **api** | [api](06-api/api.md) · [JSON Schema](api/schemas/README.md) · OpenAPI `docs/api/openapi/` |
| **07-database** | [database](07-database/database.md) · [schema.generated](07-database/schema.generated.md) |
| **08-inventory** | [inventory](08-inventory/inventory.md) |
| **09-order** | [order](09-order/order.md) · [fulfillment](09-order/fulfillment.md) |
| **10-payment** | [payment](10-payment/payment.md) |
| **11-integration** | [integration-platform](11-integration/integration-platform.md) · [erp-integration](11-integration/erp-integration.md) |
| **14-storefront** | [storefront](14-storefront/storefront.md) · [kế hoạch nghiệm thu production](14-storefront/ke-hoach-production.md) |
| **15-security** | [security](15-security/security.md) |
| **16-observability** | [observability](16-observability/observability.md) |
| **17-testing** | [testing](17-testing/testing.md) |
| **18-operations** | [operations](18-operations/operations.md) · [production](18-operations/production.md) · [hướng dẫn nhân viên](../modules/Extension/resources/guides/vi/1-staff.md) · [hướng dẫn hệ thống](../modules/Extension/resources/guides/vi/2-system.md) · [dựng máy chủ và nghiệm thu mở bán mềm](18-operations/gate-a-runbook.md) · [nhân viên chạy thử](18-operations/staff-trial.md) |
| **19-adr** | [Danh sách ADR](19-adr/README.md) |
| **20-roadmap** | [roadmap](20-roadmap/roadmap.md) · [modernization-roadmap](20-roadmap/modernization-roadmap.md) · [architecture-assessment](20-roadmap/architecture-assessment.md) · [go-live-sme](20-roadmap/go-live-sme.md) · [reference-parity-refactor](20-roadmap/reference-parity-refactor.md) · [db-refactor](20-roadmap/db-refactor.md) · [core-plugin-extraction](20-roadmap/core-plugin-extraction.md) · [architecture-simplification](20-roadmap/architecture-simplification.md) |

## Quy ước tài liệu

- Mỗi tài liệu mở đầu bằng dòng **Trạng thái**, lấy một trong bốn giá trị: `Implemented` · `Partially Implemented` · `Designed` · `Planned`. Trạng thái tổng hợp nằm ở [status.md](00-overview/status.md). **Không ghi `Implemented` khi code chưa tồn tại.**
- Mỗi chủ đề chỉ có **một tài liệu gốc**, các nơi khác dẫn link đến đó, không chép lại.
- Tài liệu mô tả code (system-map, request-lifecycle, contracts) ghi **theo code**: số liệu kèm lệnh đếm lại, chữ ký chép từ `Contracts/`. Chỗ code còn thiếu ghi ở mục *Giới hạn hiện tại*, không giấu.
- Tài liệu của plugin tuỳ chọn nằm trong repo `vanishop-plugins`. Tài liệu ở đây gọi plugin bằng id (`vani.loyalty`); cần chỉ tới file thì ghi `vanishop-plugins/<Plugin>/<file>`, không dùng link tương đối vì link hỏng khi chỉ có Core.
- Quyết định kiến trúc được ghi bằng ADR ([19-adr](19-adr/README.md)). Thay đổi quyết định thì tạo ADR mới, ADR cũ đánh dấu *Superseded*.
- Tài liệu được cập nhật **trong cùng PR** với code làm thay đổi hành vi.
- Chỉ mở rộng tài liệu khi code cần.
