# Inventory

> Trạng thái: **Partially Implemented** (slice 4). Quyết định: [ADR-006](../19-adr/ADR-006-inventory-authority.md), [ADR-042](../19-adr/ADR-042-inventory-warehouse-plugins.md).
>
> **Tách vận hành kho (2026-11-06, Core 0.3.88, ADR-042):** Inventory (Core) giữ engine + dữ liệu tồn (giữ hàng, sổ biến động, ATS, `InventorySync`, engine đối soát, `verify`, lưới tồn, Đối soát chỉ đọc) và giao diện **Kho chính**. Plugin **`vani.warehouse`** quản lý nhiều kho/cửa hàng, loại, khả năng, ưu tiên, authority ERP/POS; chuyển kho (`plg_warehouse_transfers`); `vani:warehouse:reconcile` (snapshot nguồn ngoài). Plugin dùng `LocationRegistry`, `StockMovements`, `InventoryReconciliation` — không chạm trực tiếp vào bảng tồn (test kiến trúc). Không có plugin quản lý kho ngoài: chỉ Kho chính được cấu hình trong Admin.
>
> **Đã có:** `locations`, `stock_levels`, `stock_reservations`, `stock_movements` (append-only); domain `StockLevel` + `Allocation` (thuần PHP); `InventoryReservation` (reserve idempotent theo `reservation_key`, release, retain sau khi thanh toán/ủy quyền thành công, commit), `AvailabilityReader`, `InventoryStrategy` mặc định `standard`; điều chỉnh tay / kiểm kê / tồn an toàn (chặn khi location do hệ thống ngoài quản lý); lệnh `vani:inventory:release-expired` (mỗi phút, kiểm tra lại hạn trong transaction); Admin: cấu hình Kho chính, lưới tồn và lịch sử biến động; Storefront API: `in_stock`, `available`, `low_stock` (không lộ số lượng). Không còn `location_brands`/`channel_locations`.
>
> **Slice 9:** `InventoryReservation::reservedLines` (Fulfillment tạo vận đơn theo kho đã giữ), `InventoryReturns::restock` (hàng hoàn về, movement `return`, idempotent theo reference), kiện rời kho thì xuất phần hàng giữ của kiện đó (`commitQuantities`).
>
> **Slice 11:** sync từ authority ngoài qua `PUT /api/integration/v1/inventory/levels` → contract `InventorySync` (chỉ client là `stock_authority` của location được ghi, bản cũ theo `sync_version` bị bỏ qua, movement `sync` có `reference = v<version>`).
>
> Chuyển kho có vòng đời `pending → shipped → received` / `cancelled` và quản trị nhiều location được chuyển sang plugin `vani.warehouse` theo ADR-042; chi tiết ở [plugin catalog](../05-plugin/plugin-catalog.md).
>
> Đối soát nội bộ tiếp tục thuộc Core (`vani:inventory:verify` lưu phiên và dòng đối soát). Đối soát snapshot nguồn ngoài do plugin `vani.warehouse` thực hiện bằng `vani:warehouse:reconcile`.
>
> **Dễ cấu hình — đợt 1 (2026-11-05, Core 0.3.83):** `vani:install` tạo "Kho chính" (`KHO-CHINH`, giao online, VaniShop quản lý tồn) khi chưa có kho (`vani:inventory:ensure-location`; trang tồn có nút tạo khi thiếu, cảnh báo khi không kho nào giao online). Admin → Tồn kho: mọi sản phẩm (tìm theo tên/mã/SKU, lọc hết hàng / sắp hết theo số bán được online, 50 SKU/trang), gõ số tồn thẳng vào ô và lưu nhiều ô một lần (movement `sync` như kiểm kê, lý do mặc định "Cập nhật tồn"; ô có tồn đổi sau khi mở trang bị bỏ qua — so `expected`); cộng/trừ và tồn an toàn ở nút "⋯". Nhập từ file (`sku`, `on_hand`, `location` tuỳ chọn; dấu `,` hoặc `;`; ≤ 5000 dòng) có trang xem trước, áp dụng một lần trong 30 phút, cùng kiểm tra xung đột; xuất CSV (UTF-8 BOM, mở bằng Excel, nhập lại được). Form sản phẩm có nút "Tồn kho" → lưới lọc theo sản phẩm. **0.3.84:** lưới gom theo sản phẩm (20 sản phẩm/trang), lọc màu/size; chọn nhiều (SKU, cả sản phẩm, cả trang, mọi kết quả lọc) để sửa hàng loạt tại một kho — đặt số tồn, cộng/trừ (bắt buộc lý do), hết hàng, tồn an toàn; mỗi SKU một biến động, SKU trừ quá tồn bị bỏ qua và báo lại; Enter chuyển ô. Đợt 2 (form kho, cấu hình trong Admin, tồn an toàn theo kho): xem [đánh giá](../20-roadmap/reference-parity-refactor.md) §6b.
>
> **Chưa có:** counter Redis cho flash sale. Quyền nhân viên luôn toàn cửa hàng, không giới hạn theo kho (Owner, 0.5.55).

## 1. Nguyên tắc

1. **Inventory Reservation là invariant của Core**; **Inventory Strategy là extension** (`InventoryStrategy`, `SourcingStrategy`).
2. Tồn luôn gắn với **location**. Không có con số "quantity" chung trên SKU.
3. Mọi thay đổi tồn đều là một **movement** trong ledger append-only, kèm lý do và tham chiếu. Không có câu `UPDATE` tồn "chay".
4. **Authority**:
   - Tồn vật lý (on-hand): nguồn gốc cấu hình **theo location**. Mặc định là VaniShop; khi ERP/POS/ODO được tích hợp thì chuyển sang hệ thống đó.
   - Giữ hàng online và availability khi checkout: **luôn là VaniShop**. ERP không bao giờ ghi trực tiếp vào `reserved`.

```text
ERP / POS / ODO  (authority của physical stock, nếu được cấu hình)
      │  inventory.levels (số tuyệt đối + version)
      ▼
VaniShop Inventory: on_hand (bản sao có version)
      │
      ▼
Reservation (authority: VaniShop)  ──►  ATS  ──►  Checkout
```

## 2. Mô hình

| Entity | Vai trò | Bảng |
|---|---|---|
| **Location** | Kho, cửa hàng, điểm ảo (ký gửi) | `locations` |
| **StockLevel** | Trạng thái hiện tại theo `(location, variant)` | `stock_levels` |
| **StockReservation** | Lượng hàng đang giữ cho một đơn | `stock_reservations` |
| **StockMovement / InventoryLedger** | Nhật ký append-only mọi biến động | `stock_movements` |
| **StockTransfer** | Chuyển hàng giữa location | `stock_transfers`, `stock_transfer_lines` |
| **ReconciliationRun** | Một lần đối chiếu với nguồn ngoài | `inventory_reconciliations`, `inventory_reconciliation_lines` |

### Set bán một SKU ([ADR-059](../19-adr/ADR-059-set-sku-components.md))

- SKU set không có dòng tồn. ATS = Σ theo kho của số bộ đóng được **trọn** ở kho đó, không vượt ATS từng món; món ngừng bán → 0; món không theo dõi tồn không giới hạn.
- Huỷ một phần, đổi size/màu phát `AvailabilityChanged` như huỷ cả đơn.
- Giữ hàng ghi theo món: `stock_reservations.variant_id` = món, `set_variant_id` = set khách mua. Trong một đơn, set giữ trước SKU lẻ. Thiếu hàng → `StockUnavailable` mang id set.
- Nhả một phần nhả trọn bộ theo từng kho, theo thành phần đã chụp trên dòng đơn.
- Tồn của món đổi → `SpreadAvailabilityToSets` phát thêm `AvailabilityChanged` cho các set chứa món đó.
- `AvailabilityChanged::$plentiful`: SKU vẫn trên ngưỡng sắp hết cả trước lẫn sau khi giữ/xuất/nhả nên nhãn còn hàng không đổi; cache trang bỏ qua ([ADR-051](../19-adr/ADR-051-tagged-page-cache.md)). Nơi cần số tồn (listing, lưới tồn, báo có hàng lại) dùng `$variantIds` như cũ.

Mọi đường nhập tồn (điều chỉnh, kiểm kê, phiếu nhập, chuyển kho, tồn an toàn, ô tồn ở ma trận) từ chối SKU set; nhập file báo dòng "Set không có tồn riêng"; hệ thống ngoài gửi tồn cho SKU set thì bỏ qua, không hỏng lô. Lưới tồn chỉ liệt kê SKU nằm trong kho; cột tồn ở danh sách sản phẩm hiện số bộ bán được.

### Location

| Trường | Ý nghĩa |
|---|---|
| `code`, `name`, `type` | `warehouse`, `store`, `virtual` |
| `address`, `geo` | Cho sourcing, tìm cửa hàng |
| `capabilities` | `ship_online_orders`, `pickup_in_store`, `accept_returns` |
| `stock_authority` | `vanishop` hoặc mã Integration Client (ERP/POS/ODO) |
| `priority`, `cutoff_time` | Sourcing |
| Bán online | `capabilities.ship_online_orders`; không còn phạm vi location theo brand/channel |

### Các con số

```text
on_hand       : tồn vật lý (tự quản lý, hoặc bản sao từ authority ngoài)
reserved      : Σ reservation đang active tại location
safety_stock  : không bán online (theo location, có thể override theo variant)
available     = on_hand − reserved − safety_stock   (có thể âm khi authority ngoài hạ on_hand)
ATS(location) = max(0, available)
ATS           = InventoryStrategy.ats(variant)   // mặc định: Σ ATS(location) của các location giao online
```

`InventoryStrategy` (ví dụ chừa tồn an toàn theo kho bằng plugin) chỉ được **giảm** ATS so với công thức chuẩn, không được tăng. Core kiểm tra `min(strategy, standard)`.

**Đặt trước có giới hạn** ([ADR-047](../19-adr/ADR-047-backorder-incoming-stock.md), 0.4.65): SKU có hạn mức từ `BackorderPolicy` → tại kho bù tồn `ATS = max(0, available + limit)`, cho phép `reserved` vượt `on_hand` tối đa `limit`. Số chờ hàng = `max(0, reserved + safety_stock − on_hand)` — không bộ đếm riêng. Giữ hàng lấy tồn thật ở mọi kho trước; hàng về lấp đơn giữ trước (`Backorders::waitingFor`). Hàng đang về lưu ở `incoming_stock` (`IncomingStock`), không tự cộng vào ATS; hàng về kho trừ bằng `IncomingStock::reduce` (nguyên tử, lần nhập đồng thời không mất lần trừ).

## 3. Vòng đời reservation

```mermaid
stateDiagram-v2
    [*] --> active: PlaceOrder (TTL nếu thanh toán online)
    active --> committed: xuất kho (shipment picked_up / manual shipped)
    active --> released: huỷ đơn / hết hạn thanh toán / thanh toán thất bại
    active --> active: chuyển location (sourcing)
    committed --> [*]
    released --> [*]
```

| Sự kiện | Hành động | Movement |
|---|---|---|
| Đặt hàng | reserve (atomic) | `reserve` |
| Thanh toán thất bại / hết hạn / huỷ | release | `release` |
| Xuất kho | commit: `reserved −= q`; nếu location do VaniShop quản lý thì `on_hand −= q` | `commit` |
| Location do hệ thống ngoài quản lý | commit chỉ giảm `reserved`; on_hand giảm khi authority gửi số mới (khử trùng bằng `version`) | `commit` |
| Trả hàng nhập kho | `on_hand += q` (nếu sellable) | `return` |
| Điều chỉnh tay | `on_hand ±= q`, quyền `inventory.adjust`. Cộng thì bắt buộc ghi lý do; trừ thì bắt buộc chọn loại lý do (§3.1) | `adjust` |
| Đồng bộ từ authority | set `on_hand = n` nếu `version` mới hơn | `sync` |
| Chuyển kho | `transfer_out` (gửi) / `transfer_in` (nhận hoặc nhập lại kho đi khi huỷ sau gửi) | `transfer_out`, `transfer_in` |

### 3.1 Loại lý do khi trừ tồn

Cột `stock_movements.cause` (`Domain\ReductionCause`) ghi vì sao tồn giảm mà không phải do bán, chuyển kho hay nguồn ngoài đồng bộ:

| Loại | Ai ghi |
|---|---|
| `damaged` hỏng, `lost` mất, `sample` hàng mẫu và quà tặng, `other` khác (phải ghi thêm chữ) | Nhân viên chọn khi trừ tồn từng ô hoặc hàng loạt |
| `count` đếm lại ra ít hơn | Hệ thống ghi khi áp phiên kiểm kê, sửa ô tồn, đặt số tồn hoặc nhập file ra số nhỏ hơn |

`StockJournal::reductions()` cộng số lượng theo SKU và loại; báo cáo **Hao hụt tồn kho** của `vani.reports` đọc từ đó. Hàng khách trả bị hỏng không nhập lại kho nên không nằm trong số này. Dòng ghi trước khi có cột này để trống.

## 4. Reserve atomic

```php
public function reserve(ReservationRequest $req): Reservation   // gọi trong transaction PlaceOrder
{
    // Khoá theo thứ tự (location_id, variant_id) tăng dần → tránh deadlock
    $levels = StockLevelRecord::whereIn(...)->orderBy('location_id')->orderBy('variant_id')->lockForUpdate()->get();

    foreach ($req->lines as $line) {
        $level = StockLevel::fromRecord($levels->for($line));   // Domain object thuần
        $level->reserve($line->quantity);                        // ném InsufficientStock nếu available < q
        $this->levels->save($level);                             // reserved += q
        $this->ledger->append(Movement::reserve($level, $line, $req->orderRef));
    }
    return $this->reservations->create($req, expiresAt: $req->ttl);
}
```

- Mức cô lập `READ COMMITTED` + `FOR UPDATE` trên đúng các dòng cần dùng. **Đã cấu hình** ở connection `mysql` (`DB_ISOLATION_LEVEL`, mặc định `READ COMMITTED`): concurrency test cho thấy `REPEATABLE READ` mặc định của MySQL sinh deadlock 1213 do gap lock.
- **Hiện thực** (`ReservationService`): gộp số lượng theo variant → khoá `stock_levels` theo `(location_id, variant_id)` tăng dần (tạo dòng thiếu trước khi khoá) → **sau khi đã giữ khoá tồn** mới kiểm tra `reservation_key` đã có reservation `active` chưa (đọc thường, không `FOR UPDATE` — khoá dòng không tồn tại chính là nguồn gap lock) → phân bổ theo priority location giảm dần, tách sang location kế tiếp khi thiếu → ghi `stock_movements` + `stock_reservations` → event sau commit. Transaction thử lại tối đa 3 lần.
- **Nhả/dọn hàng giữ** (`finish`, `releaseQuantities`) cùng thứ tự khoá: đọc id hàng giữ (không khoá) → khoá dòng tồn `(location_id, variant_id)` tăng dần → khoá `stock_reservations` theo khoá chính rồi kiểm lại trạng thái. Không khoá qua chỉ mục `reservation_key` trước dòng tồn — thứ tự ngược với giữ hàng, deadlock khi mức cô lập là `REPEATABLE READ` (L98).
- **Đổi hàng giữ** (`swapQuantities`, đổi size/màu trên đơn chưa rời kho — L41): khoá một lượt dòng tồn của variant giữ thêm (mọi kho online) và của hàng giữ sắp nhả → nhả như `releaseQuantities` → giữ thêm như `reserve` (không kiểm tra idempotency theo key; hạn tự nhả theo hàng đang giữ của key). Thiếu hàng → `StockUnavailable`, transaction huỷ, không nhả gì. Regression test cùng thứ tự khoá ngược: `tests/Concurrency/ReservationConcurrencyTest` (L41).
- **Flash sale:** dùng khoá dòng MySQL như đơn thường; DB luôn là nguồn đúng cuối cùng. Counter Redis chặn trước: [không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật).
- Lệnh `vani:inventory:release-expired` chạy mỗi phút, idempotent (chỉ xử lý `active` + `expires_at < now`).
- **Báo hàng sắp hết:** `vani:inventory:notice-low-stock` chạy mỗi giờ, tìm SKU đang bán mới xuống tới ngưỡng "sắp hết hàng" hoặc hết hàng và phát `StockRanLow`; [Notification](../03-domains/notification.md) gửi một email gộp cho nhân viên. Mỗi SKU báo một lần cho mỗi mức, nhớ ở `stock_low_notices`. SKU có hàng lại chỉ được báo tiếp khi lần báo trước đã quá 24 giờ, để giữ hàng rồi nhả quanh ngưỡng không sinh email lặp.

## 5. Tình huống cần xử lý

| Tình huống | Xử lý |
|---|---|
| Concurrent checkout SKU cuối | Khoá dòng; một bên nhận `inventory.insufficient_stock` |
| Reservation hết hạn khi khách đang thanh toán | IPN đến sau → đơn đã huỷ → auto refund ([payment](../10-payment/payment.md)) |
| Huỷ đơn | `OrderCancelled` → release (idempotent theo reservation id) |
| Thanh toán thất bại | Giữ reservation đến hết TTL để khách thử lại; hết TTL thì release |
| Authority ngoài hạ on_hand xuống dưới `reserved` | Cho phép (phản ánh thực tế); `available` âm → ATS = 0; cảnh báo "thiếu hàng cho đơn đã giữ" kèm danh sách đơn cần xử lý |
| Bản sync cũ đến sau bản mới | So `version`, bỏ qua bản cũ |
| Lệch tồn | Reconciliation (§6) |
| Oversell do lỗi hệ thống | Không thể xảy ra nếu R14 đúng; concurrency test trong CI bảo vệ |

## 6. Transfer và reconciliation

- **Transfer** (**Implemented**, roadmap Phase 1 — Admin → Tồn kho → Chuyển kho): `pending → shipped → received`, `cancelled`. `pending` không đổi tồn (hàng còn ở kho đi, vẫn bán được). `shipped` ghi `transfer_out` (trừ `on_hand` kho đi) — từ đây hàng đang **đi đường nên ATS không tính**. `received` ghi `transfer_in` (cộng `on_hand` kho đến); nhận thiếu được (chênh lệch coi là hao hụt trên đường, lưu trên `stock_transfer_lines.received_quantity`). Huỷ sau `shipped` nhập lại kho đi (`transfer_in`, reference `:revert`); huỷ trước `shipped` không đổi tồn. Chỉ chuyển giữa hai location do VaniShop quản lý tồn vật lý; nếu do ERP quản lý thì transfer diễn ra trên ERP, VaniShop chỉ nhận số mới.
- **Đối soát nội bộ** (**Implemented**, `vani:inventory:verify`, hằng ngày 03:30): `reserved` = tổng hàng giữ active (lệch → `--repair-reserved` ghi movement `reconcile`); on_hand/reserved = giá trị "sau" của movement cuối (lệch = có chỗ sửa tồn ngoài sổ → chỉ báo, cần kiểm kê); không âm. Result được **lưu vào bảng đối soát chung**: một phiên (`source = internal_verify`) + một dòng cho mỗi chênh lệch (`expected`/`actual`/`difference`, `resolution = repaired` cho dòng đã sửa). Exit 1 + log cảnh báo khi còn chênh lệch. Bộ test bất biến vòng đời (`tests/Feature/Invariants`) chạy lệnh này sau mọi luồng.
- **Hàng giữ của đơn đã đóng** (**Implemented**, `vani:orders:verify-holds`, hằng ngày 03:50): lệnh trên không thấy loại lệch này vì `reserved` vẫn khớp hàng giữ. Ordering rà mọi hàng đang giữ qua `HeldReservations`, báo khi đơn đã huỷ, đã hoàn tất, mọi kiện đã rời kho, hoặc không có đơn mà hàng giữ không có hạn. Bỏ qua đơn vừa đổi trong 10 phút (`--grace`). Kết quả vào cùng bảng đối soát (`source = orphan_holds`, `classification = orphan_hold`, `note` = số đơn). Lệnh chỉ báo. Nhân viên có quyền `inventory.adjust` xử lý từng đơn ở trang phiên đối soát: **Nhả hàng** khi đơn đã huỷ và chưa kiện nào rời kho, **Trừ kho** khi đơn đã hoàn tất hoặc đã giao đủ. Trường hợp khác (đang giao, hoàn về, huỷ sau khi hàng rời kho, khoá không có đơn) không có nút, phải kiểm hàng thực tế. Lúc bấm, `HeldReservationSettler` khoá đơn và hỏi lại `ReservationOwner` (Ordering cài đặt), ghi audit `inventory.hold.released`/`inventory.hold.committed`, rồi đóng dòng lệch (`resolution = settled`) ở mọi phiên khi không đơn nào của dòng còn giữ SKU đó.
- **Reconciliation nguồn ngoài** (**Implemented**, `vani:warehouse:reconcile` — plugin `vani.warehouse`, ADR-042): snapshot từ authority (`--source`, `--file`/`--json`, `[--dry-run]`; định dạng `[{"location":"WH-HN","sku":"LM-DR01-M","on_hand":8,"version":41}]`) → so `on_hand` với VaniShop → ghi line `external_mismatch`. **Không tự sửa phía ngoài**; chỉ áp phía VaniShop khi location có `stock_authority = source` (movement `sync`, `reference = v<version>`, bỏ qua bản cũ hơn `sync_version`), line có `resolution = applied`; còn lại line để mở cho xử lý tay (kiểm kê/điều chỉnh trên hệ thống đúng authority). Báo cáo tỷ lệ lệch (mục tiêu < 0,5%) dựa trên bảng đối soát.

## 7. Đồng bộ với authority ngoài

| Cơ chế | Khi nào |
|---|---|
| Delta `PUT /api/integration/v1/inventory/levels` (số tuyệt đối + `version`) | Mỗi biến động |
| Snapshot: lệnh `vani:warehouse:reconcile` (plugin `vani.warehouse`, §6); endpoint Integration API: *Designed* | Hằng đêm → reconciliation |
| Connector pull (`ErpConnector`: *Designed*, ERP đang đóng băng) | Khi ERP không tự đẩy |

Chi tiết: [integration-platform](../11-integration/integration-platform.md), [erp-integration](../11-integration/erp-integration.md). Việc ghi của client không phải authority của location sẽ bị từ chối (`403 not_data_owner`).

## 8. Bất biến

BB02–BB07 trong [danh mục bất biến](../07-database/database.md#2-danh-mục-bất-biến).

## 9. Omnichannel

Tra tồn tại cửa hàng, BOPIS, ship-from-store, endless aisle là plugin: [store-omnichannel spec](../05-plugin/specs/store-omnichannel.md).

## 10. Kiểm thử

- Unit: `StockLevel::reserve/release/commit`, công thức ATS, `InventoryStrategy` không tăng được ATS.
- Concurrency (MySQL thật, `tests/Concurrency`, group `concurrency`): **đã có** — 12 tiến trình giữ SKU tồn = 5 → đúng 5 thành công, 7 `StockUnavailable`; đơn nhiều SKU đảo thứ tự không deadlock.
- Feature: hết hạn reservation; huỷ đơn; sync bản cũ bị bỏ qua; client không phải authority bị 403.
- Chuyển kho: vòng đời `pending → shipped → received`, huỷ trước/sau khi gửi, nhận thiếu, chặn gửi vượt tồn và sai thứ tự trạng thái, audit (`TransferTest`, `TransferAdminTest` trong `vanishop-plugins/Warehouse/Tests`); bất biến tồn chạy `vani:inventory:verify` sau mỗi bước (`StockTransferInvariantsTest` cùng chỗ).
- Reconciliation (`ReconciliationTest`, `tests/Feature/Invariants/ReconciliationInvariantsTest`): verify lưu phiên + dòng; `--repair-reserved` ghi line `repaired` + movement `reconcile`; tồn sửa ngoài sổ ghi line mở; nguồn ngoài áp `applied` (movement `sync`, `v<version>`) khi `stock_authority = source`; `--dry-run`/location VaniShop-managed chỉ ghi không áp; snapshot cũ hơn `sync_version` và dòng không tra được bị bỏ qua; Admin đối soát cần `inventory.view`.
