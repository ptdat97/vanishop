# Bounded Contexts

> Trạng thái: **Partially Implemented**. Bảng này mô tả các bounded context hiện có trong code. Theo [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), không còn context/module **Brand** hay **Channel**; brand là thực thể của **Catalog**.
>
> Bảng gồm cả module Core và capability do plugin sở hữu; các dòng ghi rõ plugin không thuộc danh sách 17 module Core.

## 1. Danh sách context

| Context | Sở hữu (dữ liệu, quy tắc) | Không sở hữu | Contract công bố chính |
|---|---|---|---|
| **Shared** | `Money`, `Currency`, `PhoneNumber`, `CurrentContext`, correlation id (middleware `AssignCorrelationId`), khung `PhoneNumberPolicy`/`AddressDirectory`, mã một lần (`OneTimeCodes`, contract kênh gửi `OtpSender`) | Nghiệp vụ; dữ liệu đặc thù thị trường (địa giới VN: plugin `vani.provinces-vn`, SĐT VN: `vani.phone-vn`) | — (kernel dùng chung) |
| **Shared — cửa hàng** (gộp từ Tenancy, ADR-055) | Thông tin cửa hàng, theme tokens cấp cửa hàng, settings một cấp | Catalog | `Settings` |
| **Identity & Access** | Nhân viên, vai trò, permission mức module (không giới hạn theo kho hay thương hiệu), audit log | Khách hàng | `Authorizer`, `AuditLogger` |
| **Extension** | Hook registry, plugin loader, manifest, trạng thái plugin, settings schema | Nghiệp vụ plugin | `Hook`, `PluginDirectory`, `Extensions` |
| **Catalog** | **Brand**, sản phẩm (product), loại tuỳ chọn, variant/SKU, thuộc tính, danh mục, bộ sưu tập, media, nội dung | Giá, tồn | `CatalogReader`, `VariantDirectory` |
| **Pricing** | Bảng giá, giá theo variant, lịch giá, lịch sử giá, `PricingStrategy` | Khuyến mãi | `PriceResolver` |
| **Inventory** | Location, stock level, reservation, movement/ledger, ATS | Chọn kho cho đơn (thuộc Fulfillment) | `InventoryReservation`, `AvailabilityReader`, `StockMovements`, `InventorySync` |
| **Customer** | Tài khoản hợp nhất, địa chỉ, nhóm khách, consent, xác thực khách | Loyalty | `CustomerDirectory` |
| **Cart** | Giỏ, dòng giỏ, gộp giỏ, snapshot giá khi thêm | Tính tổng cuối cùng | `Carts` |
| **Checkout** | Phiên checkout, totals pipeline, `PlaceOrder` (điều phối) | Đơn sau khi tạo | `TotalsCalculator` (extension), `CheckoutValidator` (extension) |
| **Promotion** | Framework khuyến mãi: context, rule/action contract, đánh giá, stacking, ghi nhận sử dụng | Rule cụ thể (thuộc plugin) | `PromotionRule`, `PromotionAction` |
| **Ordering** | Order, order line (snapshot, gồm brand), state machine, sự kiện đơn, nguồn đơn | Thanh toán, giao hàng | `OrderWriter` (**Implemented**), `OrderReader`, `OrderTransitions` |
| **Payment** | Payment, transaction, refund, khung gateway, sổ đối soát (`Reconciliations`) | Cổng cụ thể — kể cả COD, chuyển khoản thủ công (plugin hệ thống `vani.cod`, `vani.bank-transfer`); nhập sao kê (`vani.bank-statement`) | `PaymentGateway` (extension), `Payments`, `Reconciliations` |
| **Fulfillment** | Shipment, sourcing, carrier abstraction, vận đơn thủ công, nhập bảng kê COD của hãng (`CodStatement` — dự kiến tách plugin sau go-live SME, [core-plugin-extraction T4](../20-roadmap/core-plugin-extraction.md)) | Tồn | `ShippingCarrier`, `SourcingStrategy`, `CarrierAssignment`, `ShipmentReader`, `ShipmentBooking` |
| **Returns** | Yêu cầu đổi/trả, kiểm hàng, quyết định hoàn | Hoàn tiền (gọi Payment) | `ReturnPolicy` |
| **Content** (plugin `vani.cms`, `vani.store-contents`) | `vani.cms`: trang, bài viết, chuyên mục. `vani.store-contents`: thanh thông báo, hộp ưu đãi, banner đầu trang danh mục/thương hiệu/bộ sưu tập | Core commerce data | `StorefrontBlock`, `LinkType`, `SitemapProvider` |
| **Notification** | Template theo loại tin × kênh gửi × locale, gửi tin, nhật ký gửi | Nội dung marketing | `NotificationChannel` |
| **Reporting** → plugin `vani.reports` ([ADR-029](../19-adr/ADR-029-commerce-microkernel.md)) | Read model báo cáo, dashboard | Dữ liệu gốc | Core chỉ cung cấp `DashboardWidget` + slot dashboard |
| **Integration** | Integration Client, API, webhook, outbox/inbox, mapping, ownership, connector framework | Nghiệp vụ domain | `Connector`, `InboundHandler`, `IntegrationEvents` (`ErpConnector`: Planned) |
| **Storefront** | Không có dữ liệu riêng: ghép Catalog + Pricing (+ Inventory, Promotion…) cho Storefront API và native storefront ([ADR-021](../19-adr/ADR-021-storefront-composition-module.md)) | Mọi dữ liệu nghiệp vụ | `ProductViews` (nội bộ) |

## 2. Context map

```mermaid
flowchart TB
    subgraph Kernel nền tảng
      SH[Shared] --- ID[Identity] --- EX[Extension]
    end
    CAT[Catalog] --> PR[Pricing]
    CAT --> INV[Inventory]
    CART[Cart] --> CAT & PR & INV
    PROMO[Promotion] --> PR
    ORD[Ordering] --> CAT & PR & INV & PROMO
    CU[Customer] --> ORD & CART & PR
    PAY[Payment] --> ORD & INV
    CO[Checkout] --> CART & PROMO & CAT & PR & INV & CU & ORD & PAY
    FUL[Fulfillment] --> ORD & INV & PAY & CAT
    RET[Returns] --> ORD & PAY & FUL & CO & INV & CAT & PR
    ORD -. events .-> PAY & FUL & CU & IN[Integration] & NOT[Notification] & REP[Reporting — plugin vani.reports]
```

Kernel nền tảng = vòng 0; Integration và Notification thuộc vòng 1 (khung dùng chung, [commerce-kernel §1.1](commerce-kernel.md)). Mũi tên liền nghĩa là **gọi đồng bộ qua Contract** (downstream phụ thuộc upstream). Mũi tên đứt nghĩa là **lắng nghe Domain Event**; sơ đồ chỉ vẽ event của Ordering. Integration, Notification và Storefront đứng cuối, đọc contract của nhiều module, không vẽ ở đây. Không có vòng phụ thuộc: nếu hai context cần nhau thì một chiều đi qua event.

## 3. Quan hệ giữa các context

| Quan hệ | Kiểu | Ghi chú |
|---|---|---|
| Checkout → Inventory | Customer/Supplier, đồng bộ | `reserve()` trong transaction đặt hàng |
| Checkout → Ordering | Đồng bộ | `OrderWriter` trong cùng transaction; Checkout điều phối |
| Payment/Fulfillment → Ordering | Contract + Event | Payment/Fulfillment cập nhật trạng thái qua `OrderTransitions` và nghe event của Ordering; Ordering không gọi ngược lại |
| Integration → mọi context | Anti-Corruption Layer | Payload canonical có version; không lộ model nội bộ ra ngoài |
| Plugin → Core | Conformist với Contract | Plugin tuân theo contract; Core không biết plugin |

## 4. Cấu trúc một module (pragmatic DDD)

Theo code thật (ví dụ `modules/Inventory`); quy ước chi tiết: [.ai/conventions/backend.md](../../.ai/conventions/backend.md). **Không** có `Application/Commands|Queries`, `Repositories`, API Resource hay `Policies/` riêng.

```
modules/Inventory/
├── Contracts/          # PUBLIC: interface + Data/ (DTO) cho module khác & plugin
│   ├── InventoryReservation.php
│   └── Data/
├── Events/             # PUBLIC: domain events (DTO bất biến, phát sau commit)
├── Domain/             # PRIVATE: VO, enum, quy tắc thuần PHP — không dùng Eloquent/Facade
│   ├── StockLevel.php            # quy tắc ATS, reserve/release thuần PHP
│   ├── ReservationStatus.php
│   └── InsufficientStock.php
├── Application/        # PRIVATE: service/use case (transaction boundary), AdminQueries.php, Listeners/, job
│   └── ReservationService.php    # implements Contracts\InventoryReservation
├── Persistence/        # PRIVATE: Models/ (Eloquent), Database/migrations
├── Http/               # Controllers/{Admin,Api,Web}, Requests/, routes/*.php
├── Console/            # lệnh artisan của module
├── Testing/            # bộ contract test cho extension contract của module
├── resources/{js,lang}/
├── Tests/{Unit,Feature}/
├── hooks.php           # hook public của module (khi module công bố hook)
├── README.md           # mức "giàu" domain + bảng sở hữu (arch test D5)
└── InventoryServiceProvider.php
```

### Quy tắc phụ thuộc trong module

```text
Http ──► Application ──► Domain
              │             ▲
              ▼             │
        Persistence ────────┘ (map record ↔ domain)
```

- `Domain` không phụ thuộc gì ngoài `Modules\Shared\Domain` (rule R8).
- `Application` là **transaction boundary**: mỗi use case mở tối đa một transaction ([consistency §1](consistency.md)).
- Ngược chiều mũi tên làm đỏ `ModuleBoundaryTest`, kể cả trong plugin; ngoại lệ ghi kèm lý do ở `INNER_LAYER_EXCEPTIONS`.
- Module khác và plugin chỉ thấy `Contracts/` và `Events/` (rule R5, R7).

### Hai mức độ "giàu" của domain

Để tránh over-engineering, mỗi context chọn một mức, ghi rõ trong `modules/<Module>/README.md` (có từ 0.5.8, arch test D5 giữ phần bảng sở hữu khớp migration):

| Mức | Context | Cách làm |
|---|---|---|
| **Rich domain** | Inventory, Ordering (state machine), Pricing, Promotion, Payment (máy trạng thái + luật hoàn tiền/COD, 0.5.4), Returns (giới hạn trả, tiến độ, giá trị đổi hàng, 0.5.5), Fulfillment (máy trạng thái vận đơn, đối chiếu phân bổ, COD theo vận đơn, 0.5.6) (quy tắc hiện còn nằm trong Application service — [architecture-rules](../01-principles/architecture-rules.md)) | Quy tắc nằm trong `Domain/` thuần PHP, test unit không cần DB. Eloquent chỉ lưu trữ |
| **Điều phối** | Checkout (ghép giỏ, giá, khuyến mãi, thuế, phí giao; phép tính tiền dùng `Shared\Domain\Money`), Storefront (tầng ghép, không có bảng) | Application gọi contract các module khác; không có `Domain/` riêng |
| **CRUD domain** | Content, Notification (template), cấu hình cửa hàng, brand và thuộc tính Catalog | Application dùng Eloquent trực tiếp qua Persistence; vẫn không có logic trong Controller |

## 5. Đăng ký module

`App\Providers\ModuleServiceProvider` đọc `config/modules.php` (danh sách module theo thứ tự phụ thuộc) rồi đăng ký `<Context>ServiceProvider` của từng module. Service provider của module nạp route, migration, view, lang, trang Inertia, hooks.php và bind các Contract.

Thứ tự trong file là hướng phụ thuộc (danh sách và lý do xếp nhóm: [system-map §3](system-map.md#3-module-và-thứ-tự-nạp)): module chỉ dùng `Contracts` của module đứng trước (nghe `Events` thì từ module nào cũng được). Giữ bằng `tests/Architecture/ModuleBoundaryTest.php` (từ 0.5.0; không còn nợ từ 0.5.3). Với vòng 0, module thương mại dùng được toàn bộ `Shared` (shared kernel); của Identity/Extension chỉ dùng `Contracts`, `Events`, `Facades`, `Domain` (value type) — test C1.

## 6. Kiểm thử ranh giới

Mỗi luật ranh giới và test giữ nó: [boundaries §3](../../.ai/architecture/boundaries.md#3-luật--test-thi-hành).
