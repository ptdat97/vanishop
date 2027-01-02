# Roadmap

> Trạng thái: **Partially Implemented** (phiên bản và số liệu hiện tại: [status](../00-overview/status.md)). Các phase hardening 1–8, chuyển sang một cửa hàng, Storefront API-first, biến thể linh hoạt và điểm mở rộng v3 (X1–X7) đã hoàn tất; trọng tâm hiện tại là hoàn thiện Core ([việc kế tiếp](#việc-kế-tiếp)) và các go-live gate chưa được xác minh. Backlog chi tiết ở [reference-parity-refactor §6](reference-parity-refactor.md).
>
> **Phạm vi: một cửa hàng, một chủ sở hữu, một người bán** ([vision §2](../00-overview/vision.md#2-tầm-nhìn)). Phase 9 (ERP connector) **đóng băng**: không làm, không thiết kế thêm, không thêm extension point hay cột dữ liệu chuẩn bị cho nó. Chỉ mở lại khi Owner quyết định. Hạng mục **ngoài phạm vi** dự án (không phải đóng băng): [ADR-033](../19-adr/ADR-033-out-of-scope.md). Plugin được bật/tắt toàn cửa hàng theo ADR-028, không theo brand/location. Mỗi slice/phase xong phải cập nhật [status](../00-overview/status.md).

## 1. Nguyên tắc

- **Vertical slice**: mỗi slice đi hết Domain → Application → Persistence → Http/API → Admin UI tối thiểu → test (unit, feature, arch) → tài liệu trạng thái.
- Làm Core trước, chứng minh extension point bằng plugin thật, **sau đó** mới mở rộng nghiệp vụ.
- Mỗi slice có **Definition of Done** riêng. Chưa đạt thì không sang slice sau.
- Thứ tự ưu tiên khi chọn việc: **Correctness → Consistency → Extensibility → Integration → Observability → Feature**.

**Definition of Done chung** (áp dụng cho mọi slice/phase từ 2026-10-04). Tiến độ được đo bằng "có invariant + test + contract + xử lý lỗi", không bằng "tính năng đã chạy":

| Hạng mục | Yêu cầu |
|---|---|
| Implementation | Qua Application/Domain service của module sở hữu (R30) |
| Invariant | Ghi rõ trong tài liệu domain; có test kiểm tra |
| Test | Feature test. Concurrency test nếu có race condition. Arch test nếu đụng ranh giới module/plugin. Thêm đường đi vào `tests/Feature/Invariants` nếu đụng tồn/tiền/vòng đời đơn. Chạy được trên cả SQLite và MySQL |
| Contract | Public API, event, schema, extension point: snapshot `public-api.snapshot`, `CHANGELOG-extension`, `docs/api/schemas` (R32) |
| Failure handling | Lỗi bên ngoài và lỗi plugin được cô lập; có đường xử lý tay; hành động operator có audit (R31) |
| Migration | Có `down()` hoặc ghi rõ lý do không đảo được; ràng buộc DB khớp invariant |
| Documentation | `status.md`, tài liệu domain; ADR nếu đổi quyết định |
| Observability | Log có correlation id cho lỗi/chênh lệch. Metric khi phase 6 có hạ tầng |

```mermaid
flowchart LR
    F[0. Foundation] --> C[1. Catalog] --> P[2. Product/Style] --> V[3. Variant & Price] --> I[4. Inventory] --> CA[5. Cart] --> CO[6. Checkout] --> PA[7. Payment] --> O[8. Order] --> S[9. Shipment]
    S --> PL[10. Proof plugins]
    PL --> X[11+. Mở rộng<br/>Integration · Một cửa hàng (ADR-028) · Merchandising<br/>ERP connector: đóng băng]
```

## 2. Các slice

| # | Slice | Nội dung chính | Done khi |
|---|---|---|---|
| 0 ✅ | **Foundation** | `modules/`, `custom/` + autoload; `ModuleServiceProvider`; Shared (`Money`, `Phone`, `CurrentContext`, correlation id middleware); Tenancy (cấu hình một cửa hàng); Identity (staff, RBAC, audit); Extension (`Hook` + registry, plugin loader, manifest, CLI `vani:plugin:*`, safe mode); khung Admin Inertia; MySQL 8.4 + `.env`; CI (Pint, Larastan, Pest, arch test, clean-room) | Architecture test; một pháp nhân/cửa hàng; brand là thuộc tính Catalog; plugin lifecycle theo phạm vi toàn cửa hàng (ADR-028) |
| 1 ✅ | **Catalog** | Danh mục, thuộc tính, màu/size, media. (`SearchProvider` dời sang slice 2 vì chưa có sản phẩm để tìm) | CRUD Admin + Storefront API đọc danh mục: **đạt** (2026-09-29) |
| 2 ✅ | **Product (Style)** | Style, style color, nội dung đa ngôn ngữ, trạng thái, gắn danh mục/thuộc tính/ảnh, hook `vani.product.before_save`, event `ProductCreated/Updated`, **`SearchProvider`** (database; plugin Meilisearch đã gỡ 2026-11-12), bộ sưu tập thủ công | PDP render được từ Application query; tìm kiếm sản phẩm qua Storefront API: **đạt** (2026-09-30) |
| 3 ✅ | **Variant & Price** | Variant/SKU, bảng giá, `PricingStrategy` mặc định, `price_history` | Giá hiển thị đúng theo channel; test Money: **đạt** (2026-10-01). Thêm module `Storefront` làm tầng ghép (ADR-021) |
| 4 ✅ | **Inventory** | Location, stock level, reservation, ledger, ATS, `InventoryStrategy` mặc định, điều chỉnh tay (import dời lại) | **Concurrency test không oversell pass trên MySQL**: **đạt** (2026-10-02). Storefront API có `in_stock`/`available`/`low_stock` |
| 5 ✅ | **Cart** | Giỏ, gộp giỏ, Storefront API cart | Thêm/sửa/xoá giỏ qua API: **đạt** (2026-10-03). Native storefront dời tới khi có theme `vani-base`; gộp giỏ khi đăng nhập: **đạt** cùng slice Customer (2026-10-12) |
| 6 ✅ | **Checkout** | Totals pipeline, `TaxCalculator` VAT, `CheckoutValidator`, Promotion framework (voucher + action primitive), `PlaceOrder` + idempotency | Test PlaceOrder: thành công/hết hàng/totals đổi/voucher hết/trùng: **đạt** (2026-10-04), kèm concurrency test (tồn, voucher, một giỏ một đơn). Tạo đơn tối thiểu (module Ordering) để PlaceOrder hoàn chỉnh; thanh toán COD |
| 7 ✅ | **Payment** | Khung `PaymentGateway`, COD, chuyển khoản thủ công, IPN handler chung, hết hạn thanh toán | COD end-to-end; contract test suite `PaymentGateway` có sẵn: **đạt** (2026-10-05). Làm sớm state machine đơn + `OrderTransitions` (Payment cần xác nhận/huỷ đơn) |
| 8 ✅ | **Order** | State machine 4 chiều, snapshot, `order_events`, Admin quản lý đơn, tra cứu đơn, huỷ, returns cơ bản | Mọi transition có test; snapshot không đổi khi catalog đổi: **đạt** (2026-10-06). **Returns dời sang sau slice 9** (đổi/trả chỉ áp cho hàng đã giao, cần Shipment) |
| 9 ✅ | **Shipment** | Shipment, `flat_rate`, `manual`, sourcing mặc định, commit reservation | E2E: browse → cart → checkout COD → order → ship → delivered: **đạt** (2026-10-07, mức API). `flat_rate` là phí checkout (slice 6); sourcing mặc định `reserved_locations` |
| 9b ✅ | **Returns** | RMA cơ bản: yêu cầu đổi/trả theo dòng đã giao, duyệt, nhận hàng, nhập kho, hoàn tiền (Payment) | Tổng trả ≤ đã giao; hoàn ≤ đã thu; có test: **đạt** (2026-10-08), kèm concurrency test. Đổi hàng (đơn thay thế): chưa |
| 10 ✅ | **Proof plugins** | `vani.promotion-rules`; plugin cổng QR và hãng vận chuyển dùng để chứng minh đã gỡ ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8) ([plugin-catalog §2](../05-plugin/plugin-catalog.md)) | **Đạt** (2026-10-09): plugin chứng minh implementation qua extension point; contract test theo từng capability và arch test R5 (plugin không chạm tầng nội bộ Core). Hiện lifecycle plugin áp dụng toàn cửa hàng, không theo scope. Thay đổi trong `modules/` chỉ là **PR Core tổng quát**: hằng tag trên contract (`PromotionRule::TAG`, `PaymentGateway::TAG`, `ShippingCarrier::CARRIERS_TAG`, `ShippingRateProvider::TAG`), `Extensions::contribute()`, `CollectionDirectory` (Catalog), `OrderReader::customerHasPlacedOrder()` (Ordering), `validateConfig()` trên `PromotionRule`, và sửa route lookup cho plugin nạp runtime |

Nhật ký tiến độ từng slice (0, 10, 11, Customer, Notification) đã gỡ 2026-11-20 — slice đã xong; việc còn mở ở cột "Còn thiếu" của [status](../00-overview/status.md) và [reference-parity-refactor §6b](reference-parity-refactor.md); chi tiết trong git history.

## 3. Sau khi chứng minh kiến trúc

| Thứ tự | Hạng mục | Tài liệu |
|---|---|---|
| 11 🟡 | Integration platform đầy đủ (client, API, webhook, outbox/inbox, replay, reconciliation). **Phần lõi đã có** (2026-10-10), xem tiến độ ở trên. ERP connector: đóng băng (Phase 9) | [integration-platform](../11-integration/integration-platform.md), [erp-integration](../11-integration/erp-integration.md) |
| 12 ✅ | **Chuyển sang một cửa hàng** (xong 2026-10-02) ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)): brand thành thực thể Catalog (trang brand, facet, rule khuyến mãi, snapshot dòng đơn); gỡ `BelongsToBrand`, module Brand tenant + Channel, brand workspace, plugin scope theo brand, `X-Vani-Channel`; giỏ nhiều brand → một đơn; số đơn một dãy; Core `0.3.0` | [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md) |
| 12b 🟡 | **Native storefront** (SSR mua hàng, slot, trang tài khoản/đơn, robots/sitemap, menu theo vị trí, URL đa ngôn ngữ, page cache CDN, giỏ tăng cường bằng JS và Builder Engine cho trang chủ, bộ sưu tập, trang sản phẩm, danh sách, giỏ, thương hiệu, trang plugin đã có — L50 ✅): theme `vani-base`, controller dùng chung Presenter với API, trang `/thuong-hieu/{slug}`, component slot và test slot lỗi | [storefront](../14-storefront/storefront.md), [ADR-025](../19-adr/ADR-025-native-storefront-ssr-slots.md) |
| 12c ✅ | (Xong 2026-10-02) PR Core: vận đơn chọn carrier theo `shippingMethod.source` của đơn (rơi về mặc định khi carrier không bật); plugin gọi API hãng: không làm ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8) | [shipping-carrier](../05-plugin/contracts/shipping-carrier.md) |
| 12d ✅ | **Microkernel** (xong 2026-10-02) ([ADR-029](../19-adr/ADR-029-commerce-microkernel.md)): extension point bắt buộc + manifest `bundled` + `vani:install`; tách `vani.cod`, `vani.bank-transfer`, `vani.shipping-flat-rate`, `vani.tax-vn-vat` khỏi module; Reporting triển khai qua `vani.reports`; arch test R28/R29; extension point tiếp tục được bổ sung theo nhu cầu plugin ([catalog §7](../04-extension/extension-point-catalog.md)) | [commerce-kernel §6](../02-architecture/commerce-kernel.md) |
| 13 ✅ | Plugin go-live P1: `vani.tracking-pixels` (2026-10-14); cổng online và tin SMS không làm ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8) | [plugin-catalog](../05-plugin/plugin-catalog.md) |
| 14 | Plugin P2: ví, đối soát COD, HĐĐT, store omnichannel, abandoned cart… | [plugin-catalog](../05-plugin/plugin-catalog.md) |
| 15 | Plugin P3: loyalty, promotion nâng cao, advanced sourcing | [plugin-catalog](../05-plugin/plugin-catalog.md) |
| 16 ✅ | **Storefront API-first** (xong 2026-11-12, Core 0.4.7–0.4.15): API v1 là hợp đồng, Blade dùng API in-process, một mô hình mã giảm giá, khoá hợp đồng HTTP | [ADR-044](../19-adr/ADR-044-storefront-api-first.md) |
| 17 ✅ | **Ổn định Commerce Core** (P1 C1–C3, P2 A2; 2026-11-12, Core 0.4.17–0.4.20) | stabilization-2026-11 (kế hoạch đã xong, gỡ 2026-11-20 — git history) |
| 18 ✅ | **Biến thể linh hoạt** F1–F6 (xong 2026-11-13, Core 0.4.25–0.4.29) + ma trận biến thể Admin (0.4.30–0.4.31) + sản phẩm đơn ⇄ có biến thể giữ lịch sử thương mại (0.4.66–0.4.67) | [ADR-045](../19-adr/ADR-045-flexible-variant-options.md) |
| 19 ✅ | **Ba chốt có người** V1–V2 (2026-11-15, Core 0.4.53–0.4.54) | [ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md) |
| 20 ✅ | **Điểm mở rộng v3** X1–X7 (2026-11-15 → 16, Core 0.4.59–0.4.65): X1 màn vận hành mở cho plugin · X2 lệnh/chặn/tín hiệu/kênh xác nhận · X3 giao theo tuyến, mẫu phiếu, hãng lấy hàng trả · X4 giá theo cách làm của shop · X5 đối soát và chuyển trả · X6 khách hàng và CSKH · X7 đặt trước và hàng đang về ([ADR-047](../19-adr/ADR-047-backorder-incoming-stock.md)). Giá theo số lượng (giá sỉ) bỏ — ngoài phạm vi ([ADR-033](../19-adr/ADR-033-out-of-scope.md), chỉ D2C/B2C) | [extension-point-catalog](../04-extension/extension-point-catalog.md) |
| Later | Advanced merchandising. | — |

## 4. Hardening Commerce Kernel (từ 2026-10-04)

Mục tiêu là một Commerce Kernel nhỏ, đúng, có invariant mạnh và contract ổn định; business mở rộng bằng plugin, không sửa Core. Thứ tự phase dưới đây là bắt buộc. Mỗi phase báo cáo theo mẫu: Implemented, Changed, Tests, Invariants, Architecture impact, Migration impact, Known limitations, Next step.

**Không ưu tiên** trong giai đoạn này: business module mới (loyalty, marketing nâng cao). Cũng không: fork Core vì một plugin, tạo hook để né thiết kế contract, biến mọi thứ thành event hay plugin, hoặc thêm dependency lớn khi code hiện có làm được.

Ký hiệu: ✅ có code + test · 🟡 một phần · ⬜ chưa làm.

### Phase 1. Inventory hardening

| Hạng mục | Trạng thái | Ghi chú |
|---|---|---|
| Invariant `reserved = Σ hàng giữ active`, tồn = trạng thái sau của movement cuối, không âm | ✅ | `vani:inventory:verify` hằng ngày; bộ bất biến chạy lệnh này sau mọi vòng đời |
| Không nhả hai lần / commit hai lần, không hàng giữ treo | ✅ | release/commit idempotent theo key; bất biến I3; `releaseQuantities` cho huỷ một phần |
| Mọi điều chỉnh tạo movement, không `UPDATE` ngoài service | ✅ | R30; `reconcile` khi sửa reserved |
| Chuyển kho (`pending → shipped → received`, `cancelled`) | ✅ | Ban đầu triển khai trong Core (2026-10-15); từ Core 0.3.88 (2026-11-06, ADR-042), luồng chuyển kho và quản trị nhiều location thuộc plugin `vani.warehouse` |
| Báo cáo đối soát nội bộ lưu lại (không chỉ log) | ✅ | `vani:inventory:verify` ghi phiên + dòng vào `inventory_reconciliations`/`inventory_reconciliation_lines` (source `internal_verify`); dòng đã sửa có `resolution = repaired` |

### Phase 2. Order / Payment / Return invariants

| Hạng mục | Trạng thái | Ghi chú |
|---|---|---|
| State machine đơn, controller không tự đổi trạng thái | ✅ | `OrderStateMachine` + `OrderTransitions`; mọi transition có test |
| Huỷ một phần | ✅ | 0.3.18 |
| `refund ≤ captured`, callback trùng ghi nhận một lần | ✅ | `RefundRules`, unique `(gateway, transaction)`; concurrency test IPN |
| `return quantity ≤ fulfilled`, `refund ≤ captured`, 4 yêu cầu trả cùng lúc → 1 | ✅ | `ReturnConcurrencyTest`; khoá tình trạng lạ bị từ chối |
| Phân biệt restock (`sellable`/`damaged`) | ✅ | Nhập kho chỉ khi `sellable` |
| Đổi hàng (exchange) | ✅ | 0.3.32: tạo đơn thay thế sau khi nhận hàng trả (`source = exchange`, `parent_order_id`), cùng mẫu không tính chênh, khác mẫu bù trừ theo giá hiện tại (khách bù COD / hoàn phần thừa), phí giao 0, giữ hàng + vận đơn như đơn thường; `ReplacementOrders` (Checkout); bất biến vòng đời có đường đi đổi hàng ([order §7.1](../09-order/order.md)) |
| Tính lại khuyến mãi theo ngưỡng sau huỷ một phần | ✅ | 0.3.31: theo nguyên nhân — lỗi shop giữ ưu đãi; khách bớt hàng → `recheck` (rule `CartContentRule`) và thu hồi phần không còn đủ điều kiện, trần = tiền phần huỷ (tổng đơn không tăng); tiền hoàn/COD theo phần ròng; lượt dùng/ngân sách khớp giảm giá còn lại; bất biến I6 ([order §2.1](../09-order/order.md)) |

Đối chiếu với prompt roadmap:
- **Trạng thái đơn giữ mô hình 4 chiều** (order/payment/fulfillment/return, [order §3](../09-order/order.md)), không thêm `fulfilled`/`closed` vào `order_status`. "Fulfilled" là `fulfillment_status = delivered`; "closed" là `completed` (giao hết và hết hạn đổi trả).
- **Thanh toán:** `paid` ứng với `captured`. Đã có `authorized`, `partially_refunded`, `refunded`; không đổi tên.
- **Đổi trả:** bước kiểm hàng (`inspected`) gộp vào `received`, nhân viên ghi tình trạng từng dòng khi nhận. Chỉ tách thành trạng thái riêng khi có quy trình kiểm định nhiều người.

### Phase 3. External reconciliation

| Hạng mục | Trạng thái | Ghi chú |
|---|---|---|
| Đồng bộ tồn từ authority ngoài (`InventorySync`, version, chỉ authority của location) | ✅ | slice 11 |
| Bảng đối soát tồn với nguồn ngoài | ✅ | `inventory_reconciliations` + `inventory_reconciliation_lines` (source, location, variant, expected, actual, difference, detected_at, resolved_at, resolution). Phân loại: `external_mismatch` (nguồn ngoài ≠ VaniShop), `on_hand_off_ledger`, `reserved_mismatch`/`reserved_off_ledger`, `negative_on_hand`. `vani:inventory:verify` và `vani:warehouse:reconcile` (plugin `vani.warehouse`, ADR-042; snapshot JSON `--file`/`--json`, `--dry-run`) dùng chung bảng; không tự sửa phía ngoài; chỉ áp phía VaniShop khi location có `stock_authority` = nguồn đó (movement `sync`, chống bản cũ theo `version`). Admin → Tồn kho → Đối soát (chỉ đọc) |
| Đối soát thanh toán với cổng | ✅ | Khoản `pending`: `vani:payment:reconcile` hỏi cổng và áp kết quả đã xác minh (cổng là authority của kết quả thu). Khoản đã thu (0.3.22): `vani:payment:verify` (hằng ngày 04:00) tra cổng, ghi `gateway_not_captured` / `amount_mismatch` / `refund_mismatch` vào "Đối soát lệch" (`reconciliation_entries`, 2026-12-25), **không tự sửa**; cùng chênh lệch không ghi lặp; COD/chuyển khoản tay bỏ qua; cổng trả `Pending` (không xác định được — lỗi API, sai chữ ký phản hồi) → bỏ qua và cảnh báo log, không ghi `gateway_not_captured` (0.5.122); `refund_mismatch` chỉ khi cổng báo được tổng hoàn (`GatewayStatus::$refunded`) |

### Phase 4. Integration event reconciliation

| Hạng mục | Trạng thái | Ghi chú |
|---|---|---|
| Đối soát `order.*` (phát hiện, bù, `reconciled: true`, báo cáo) | ✅ | `vani:integration:reconcile-orders` |
| Mở rộng cho `payment.*`, `return.*`, `shipment.*`, `order.lines_cancelled` | ✅ | 0.3.21: dựng lại từ trạng thái nghiệp vụ qua contract đọc (`Payments::settlementsForOrder`, `OrderReader::cancellations`, `Returns`, `ShipmentReader`), payload dùng chung `DomainEventPayloads`; nhận diện theo public id của thực thể (vận đơn: + trạng thái hiện tại), không phát trùng, không tạo giao dịch mới. Giới hạn: cửa sổ theo `updated_at` của đơn, chỉ bù trạng thái vận đơn hiện tại |
| Tách rõ đối soát trạng thái nghiệp vụ (Phase 3) với đối soát event (Phase 4) | ✅ | Hai nhóm lệnh và bảng khác nhau |

### Phase 5. Plugin lifecycle, dependency, migration

| Hạng mục | Trạng thái | Ghi chú |
|---|---|---|
| Manifest: version, `requires.vanishop`, `requires.plugins`, `conflicts`, kiểm tra tương thích khi install/enable/upgrade | ✅ | Dependency resolver (semver, topo sort), doctor |
| Chặn tắt khi còn giao dịch dở dang, `--force` có audit | ✅ | `guardDisable` (0.3.16) |
| Trạng thái `draining`: ngừng nhận giao dịch mới nhưng vẫn xử lý giao dịch cũ (IPN, webhook, query), tự tắt khi hết | ✅ | 0.3.23: `vani:plugin:disable --drain`, `Extensions::acceptsNewTransactions` (checkout thanh toán/giao hàng, hãng cho vận đơn mới), `vani:plugin:finish-draining` (5 phút), doctor báo `draining`; enable huỷ ngừng |
| `--force` cần xác nhận tường minh | ✅ | 0.3.23: liệt kê việc dở dang, hỏi xác nhận; không tương tác cần `--yes`; audit `forced` |
| Khai báo dữ liệu plugin (owned / referenced / retained), chặn gỡ khi còn tham chiếu | ✅ | 0.3.24: manifest `data`; `uninstall` chặn khi còn việc dở dang; `--purge` chặn khi plugin khác tham chiếu, khoá ngoại thật từ bảng ngoài, `retained` chưa `--drop-retained`; doctor `data_undeclared`/`data_owned_missing`/`data_reference_invalid` |
| "Required capabilities" giữa plugin | ✅ | 0.3.33: manifest `requires.capabilities` (tag cần ≥1 implementation đang bật, Core hoặc plugin bất kỳ) — chặn bật khi thiếu, chặn tắt/ngừng nguồn cuối cùng mà plugin đang chạy cần (draining không tính là thay thế), kiểm tra khi nâng version, doctor `capability_missing`. Phụ thuộc đúng plugin vẫn qua `requires.plugins` + `publishHooks` |

### Phase 6. API, contract, observability

| Hạng mục | Trạng thái | Ghi chú |
|---|---|---|
| Schema event công khai + test luồng thật | ✅ | `docs/api/schemas`, R32 |
| Contract test cho extension point | ✅ | Mọi extension point domain có bộ trong `Modules\*\Testing` (R26) |
| `/api/integration/v1`: HMAC, scope, IP allowlist, rate limit, cursor (`/events`, `/orders`) | 🟡 | OpenAPI + error contract công bố ✅ (0.3.26, `docs/api/openapi/integration-v1.json`, test hợp đồng). Còn endpoint ghi (fulfillments, cancellation-decisions, snapshots, catalog, prices, returns receipts, pos-orders, cod-reconciliations, jobs) — làm khi có hệ thống ngoài cần (ERP/POS) |
| Metric tối thiểu | ✅ | 0.3.25: contract `Shared\Contracts\Metrics` (Pulse), counter từ nghiệp vụ + đối soát, gauge `vani:metrics:snapshot` mỗi phút, thẻ Pulse "Thương mại"; danh mục ở [observability §4.1](../16-observability/observability.md). Chưa có: tracing |
| Cảnh báo tự động | ✅ | 0.3.30: `vani:alerts:check` mỗi phút, 11 điều kiện khẩn/cao/thường, trạng thái `alert_states` (không gửi lặp, nhắc lại theo mức, báo hết), kênh `mail` + extension point `AlertChannel` cho plugin, ô cảnh báo trên Tổng quan ([observability §7.1](../16-observability/observability.md)) |
| Health check | ✅ | 0.3.25: `GET /health` (database, cache, extension bắt buộc, outbox, nhịp scheduler); `fail` → 503; chi tiết theo `X-Health-Token` |

### Phase 7. Storefront / Search

| Hạng mục | Trạng thái | Ghi chú |
|---|---|---|
| SSR-first, JS tuỳ chọn cho luồng mua | ✅ | ADR-025 |
| Home/danh mục/thương hiệu/tìm kiếm/PDP/giỏ/checkout/tài khoản/đơn | ✅ | |
| Gửi yêu cầu đổi/trả trên storefront native | ✅ | 2026-10-08: trang đơn (tài khoản + token phiên) có danh sách yêu cầu, huỷ khi chờ duyệt, form trả hoàn tiền / đổi size-màu cùng mẫu (size hết hàng bị khoá) ([storefront](../14-storefront/storefront.md)) |
| Abstraction tìm kiếm | ⛔ gỡ 0.5.63 | Dự án chỉ tìm bằng SQL (`ProductSearch` trong Core); không giữ extension point `SearchProvider` khi không có provider thứ hai |
| Cache CDN | ✅ | 0.3.34: trang công khai chạy không phiên (`vani.page-cache`), HTML dùng chung, `Cache-Control: public, s-maxage=300, stale-while-revalidate=600`; phần riêng của khách qua `GET /_vani/phien` + JS; plugin `storefrontPages(cacheable: true)` (CMS dùng). Không làm purge CDN theo event ([storefront §5](../14-storefront/storefront.md)) |

### Phase 8. Promotion / Pricing

Đã có: `PricingStrategy`, bảng giá, `price_history`, khuyến mãi (rule/action, voucher), snapshot giá và giảm giá vào đơn (không tính lại đơn cũ theo giá mới). **Phân khúc khách + giá thành viên ✅ 0.3.35** (một nhóm/khách + tag; bảng giá theo nhóm; giỏ/checkout theo nhóm; trang cache hiện giá chung, giá thành viên tải sau; rule khuyến mãi theo nhóm/tag). **Campaign ✅ 0.3.36** (gói khuyến mãi + bảng giá sale/member chung lịch, kích hoạt/dừng khẩn cấp, báo cáo). **Tầng giá trên đơn ✅ 0.3.37** (niêm yết, giảm giá bán theo bảng giá, khuyến mãi tự động, mã giảm giá, giảm khác, phí giao, thuế; `order_lines.price_list_code`; bất biến I7; báo cáo campaign tính cả đơn hưởng giá sale). Phase 8 xong. Tính lại theo ngưỡng sau huỷ một phần: ✅ 0.3.31 (Phase 2).

### Phase 9. ERP connector — ❄️ đóng băng (2026-10-08)

Không làm trong mục tiêu hiện tại (một cửa hàng, một người bán). Ghi lại để mở lại sau: chỉ làm khi contract tích hợp ổn định (Phase 4, 6) và Owner chốt ERP. Connector là plugin qua `Connector`/`InboundHandler`/`ExternalReferences`, không đưa SDK hay logic ERP vào Core ([erp-integration](../11-integration/erp-integration.md)).

Phase 10 cũ đã bỏ: hạng mục ngoài phạm vi ([ADR-033](../19-adr/ADR-033-out-of-scope.md), 2026-10-10).

### Việc kế tiếp

**Thứ tự ưu tiên** (Owner duyệt 2027-01-02):

| Ưu tiên | Nhóm | Hiện trạng | Việc còn lại |
|---|---|---|---|
| 1 | **Sẵn sàng mở bán** | Code xong; đây là đợt 4 dưới đây | Máy chủ và MySQL, diễn tập khôi phục, đo tải, giám sát, rà bảo mật ([gate-a-runbook](../18-operations/gate-a-runbook.md)); dữ liệu SKU, nội dung chính sách, pháp nhân; nhân viên chạy đủ vòng đơn |
| 2 | **Commerce Core** | Xong ở mức SME ([status](../00-overview/status.md#theo-bounded-context)) | Chỉ sửa khi vận hành thật cần; cổng thanh toán online theo cổng C |
| 3 | **Commerce Experience** | Xong ở mức SME | Mô tả và ảnh chia sẻ của cửa hàng |
| 4 | **Sau mở bán** | Loyalty, Marketing tự động đã có code | Bật Loyalty sau cổng D; email quảng cáo hàng loạt dùng dịch vụ ngoài |

> **Tập trung hoàn thiện Core** (Owner, 2026-12-30 — [vision §2.1](../00-overview/vision.md#giai-đoạn-hiện-tại-tập-trung-core)). Owner **duyệt thứ tự dưới đây** ngày 2026-12-30. Mỗi đợt xong mới sang đợt sau.

| Đợt | Việc | Vì sao | Xong khi |
|---|---|---|---|
| **1. CI xanh lại** ✅ 2026-12-30 | Sửa test, kiểu, file publish thừa, vá bốn gói bảo mật; xanh từ `c0a12b100` | `main` đỏ từ 2026-12-28 nên lỗi mới bị lẫn, và cổng deploy từ chối mọi bản | CI của Core đạt đủ job trên `main` |
| **2. Core đủ cho khách và nhân viên** ✅ 2026-12-30 | a. ✅ Email HTML theo giao diện cửa hàng ([notification §2](../03-domains/notification.md)) · b. ✅ Tin quảng cáo giữ qua đêm kiểm lại điều kiện trước khi gửi (L163) · c. ✅ Form đăng ký mở đúng bản chính sách đã công bố (L162), một chỗ báo thiếu link chính sách (L165) | Email là kênh báo khách duy nhất khi không có Zalo; b, c tránh gửi sai và ghi sai bản khách đã đồng ý | Có test cho từng việc; L162, L163 (1), L165 đóng |
| **3. Tiền và đổi trả** ✅ 2026-12-30 | a. ✅ `GET /me/returns` cho tài khoản khách · b. ✅ Hoàn tiền hai bước, tắt mặc định ([payment §5.1](../10-payment/payment.md#51-hoàn-tiền-hai-bước)) | a để app và storefront ngoài liệt kê đổi trả mà không đọc từng đơn; b cho cửa hàng tách người tạo và người duyệt | Bất biến tiền giữ nguyên, có test hai chế độ của b |
| **3b. Việc nhỏ còn lại của Core** ✅ 2026-12-30 | a. ✅ Ô tìm ở hộp thoại Thêm hàng, Đổi mẫu của trang đơn tự xoá sau khi chọn món · b. ✅ Email báo nhân viên khi tài khoản đăng nhập từ IP lạ · c. ✅ Nhập tồn kho bằng `.xlsx` | Rà soát Core 2026-12-30: ba việc nhỏ có ích ngay cho nhân viên. Phần còn thiếu khác chờ nhu cầu thật, ghi ở [status](../00-overview/status.md#theo-bounded-context) và [§6b](reference-parity-refactor.md#6b-việc-cửa-hàng-còn-cần-và-việc-không-làm) | Có test cho từng việc |
| **4. Cổng A trên hạ tầng thật** | P0-2, P0-3, P0-5, P0-6, P0-7 ([modernization-roadmap](modernization-roadmap.md#3-p0--trước-mở-bán-mềm-must-have)) | Phần code đã xong; còn máy chủ, người trực và nhân viên thật. Cách làm từng bước: [gate-a-runbook](../18-operations/gate-a-runbook.md) | Điều kiện cổng A đạt |

Đợt 4 không phụ thuộc đợt 2 và 3: bắt đầu được ngay khi có hạ tầng. Trước cổng A phải cài `vanishop-plugins`, vì VAT, danh mục tỉnh/phường và quy định pháp luật Việt Nam nằm ở đó ([ADR-064](../19-adr/ADR-064-market-plugins-optional.md)).

**Học từ Shopify** (Owner duyệt hai trên sáu đề xuất, 2026-12-30): ✅ link giỏ dựng sẵn để nhân viên gửi khách ([cart-checkout §1](../03-domains/cart-checkout.md#link-giỏ-dựng-sẵn)); ✅ lọc khách theo số đơn, tổng chi tiêu, lần mua gần nhất ([customer §3](../03-domains/customer.md#3-khách-hàng-hợp-nhất)). Bốn việc còn lại không làm — [reference-comparison §7.2](../02-architecture/reference-comparison.md#72-đề-xuất-làm-trong-core).

**VAT trên phí giao** ✅ 2027-01-02: Owner sửa quyết định 2026-12-30, phí giao chịu VAT riêng với hàng hoá ([giỏ hàng và checkout](../03-domains/cart-checkout.md)).

**Chọn việc theo cửa hàng cần gì** (Owner, 2026-12-31): sau đợt 4, chỉ làm code khi cửa hàng gặp nhu cầu thật; danh sách việc còn cần và việc không làm ở [§6b](reference-parity-refactor.md#6b-việc-cửa-hàng-còn-cần-và-việc-không-làm). Đóng băng: Admin API, mở rộng Integration API.

**Củng cố kiến trúc — xong 2026-11-17 (Core 0.5.0–0.5.8):** củng cố kiến trúc theo bốn trụ Core nhỏ, Domain rõ ràng, Module độc lập, Plugin ổn định; không thêm tính năng. Đợt K1 (ranh giới module có arch test) → K2 (ADR-048 version API mở rộng tách khỏi Core, mức ổn định) → K3 (contract test cho 21 tag còn thiếu, deprecation log, circuit breaker) → K4 (API vòng 0, tách Domain Payment/Returns/Fulfillment, controller mỏng) → K5 (tài liệu, quyết định giữ/chuyển plugin).

**Tách capability khỏi Core:** ngưỡng "sắp hết hàng" thống nhất, lượt xem, khối nội dung, bảng kê COD và hoá đơn thương mại ra plugin đã xong; `Integration` ở lại Core: [core-plugin-extraction](core-plugin-extraction.md).

Phase 9 đóng băng, không nằm trong backlog.

## 5. Go-live gate

> Từ 2026-12-22 mở bán theo bốn cổng ([ADR-060](../19-adr/ADR-060-launch-gates.md)): thứ tự việc và điều kiện từng cổng ở [modernization-roadmap](modernization-roadmap.md). Danh sách dưới đây là điều kiện chung; tải và pentest áp theo cổng.

- [ ] Slice 0–10 đạt Done (slice 12 và 12d đã xong 2026-10-02); slice 11 ở phần lõi (ERP connector đóng băng, không phải điều kiện go-live).
- [ ] Plugin P1 hoạt động trên staging với tài khoản sandbox thật.
- [ ] Load test đạt NFR ([overview §7](../02-architecture/overview.md)); concurrency test pass. Giai đoạn SME: ngưỡng theo [ADR-052](../19-adr/ADR-052-sme-load-targets.md) (Accepted 2026-12-03). → **Một phần** (2026-10-08): latency đạt ở origin không CDN (`scripts/load/smoke-pages.sh`); kịch bản k6 `scripts/load/storefront.js` + bỏ qua rate limit cho IP phát tải (`VANI_LOAD_TEST_IPS`, chặn ở production) — chờ staging để chạy tải 500 đơn/phút.
- [ ] Observability: dashboard, cảnh báo khẩn, correlation id xuyên suốt ([observability](../16-observability/observability.md)). → **Một phần**: correlation id trong mọi dòng log; metric tối thiểu + thẻ Pulse "Thương mại" + `GET /health` (0.3.25). Cảnh báo tự động qua email/plugin (0.3.30). Còn thiếu: tracing, gọi điện on-call.
- [ ] Bảo mật: pentest, đường dẫn Admin bí mật + kiểm soát bù trừ của ADR-020, secret scan, backup/restore đã diễn tập ([security](../15-security/security.md), [operations](../18-operations/operations.md)). → **Một phần**: header bảo mật + `vani:security:check` (2026-10-08); diễn tập khôi phục tự động `vani:backup:drill` + cảnh báo quá hạn (2026-10-08, cần chạy lại trên production/staging với bucket thật); secret scan trong CI (2026-12-22). CSP ở chế độ chỉ báo cáo (2026-12-22). Còn: pentest bên thứ ba, chuyển CSP sang chặn.
- [ ] Pháp lý: một pháp nhân vận hành website bán hàng ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)), thông báo/đăng ký với Bộ Công Thương, chính sách, consent ([vietnam-localization](../03-domains/vietnam-localization.md)).
- [ ] Staging/production đặt tại VN tại nhà cung cấp Owner chọn ([ADR-018](../19-adr/ADR-018-infrastructure-vietnam.md)).

## 6. Rủi ro

| Rủi ro | Mức | Giảm thiểu |
|---|---|---|
| Extension point thiếu/sai khiến plugin phải hack Core | Cao | Slice 10 là bài kiểm tra bắt buộc; bổ sung extension point bằng PR Core tổng quát |
| Tài liệu lệch khỏi implementation | Cao | `status.md` cập nhật mỗi PR; OpenAPI viết cùng code; rule R24 |
| Over-engineering DDD | Trung bình | Phân biệt context "rich" và "CRUD" ([ADR-002](../19-adr/ADR-002-ddd-boundaries.md)) |
| Vai trò ODO/ERP chưa chốt | Thấp (Phase 9 đóng băng) | Fulfillment `internal`; Integration API chuẩn sẵn cho khi mở lại |
| Oversell mùa sale | Trung bình | Correctness hiện dựa vào reservation trong transaction, MySQL row lock và concurrency test; Redis counter chưa triển khai. Chạy load test staging để đánh giá hiệu năng, không coi Redis là điều kiện correctness. |
| Vi phạm license BeikeShop | Trung bình | [clean-room](../01-principles/clean-room-license.md) + CI grep |
| Phạm vi Core phình to | Cao | Tiêu chí [commerce-kernel §1](../02-architecture/commerce-kernel.md) khi review |
