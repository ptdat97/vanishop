# Fulfillment & Shipment

> Trạng thái: **Partially Implemented (slice 9)**. Ở lại Core, làm gọn cho SME bằng giao diện: [ADR-043](../19-adr/ADR-043-fulfillment-stays-in-core.md). Vai trò ODO đang hoãn ([ADR-007](../19-adr/ADR-007-erp-integration.md)), nên chỉ có chế độ xử lý nội bộ.
>
> **Đã có:** module `modules/Fulfillment`: `shipments` (theo location, carrier, mã vận đơn unique theo carrier, COD, `lock_version`), `shipment_lines`, `shipment_events` (append-only, unique `(shipment_id, event_id)` chống webhook trùng); trạng thái chuẩn hoá chỉ đi tiến (webhook cũ/sai thứ tự được lưu vết nhưng không làm lùi); `ShippingCarrier` (tag `vani.shipping.carriers`) + `CarrierCapabilities` (đặt tự động, webhook, huỷ); carrier Core `manual` (nhân viên nhập mã vận đơn, cập nhật trạng thái); `SourcingStrategy` mặc định **`reserved_locations`** (giao từ đúng kho đã giữ hàng lúc đặt, một vận đơn mỗi kho — thay cho `priority_first_fit`, vì Inventory đã chọn kho theo priority khi giữ hàng); đơn xác nhận → tự tạo vận đơn → đơn `processing` (`core.fulfillment.auto_create`; tạo vận đơn khoá dòng đơn trước — các lần tạo song song từ listener, nút, hàng loạt xếp hàng, lần sau bị từ chối `shipment.exists`; đơn vừa huỷ không có vận đơn); đặt vận đơn qua API hãng bằng job sau commit (`BookShipmentJob`, thử 3 lần → `booking_failed`); webhook chung `/api/shipping/{carrier}/webhook`; `fulfillment_status` của đơn tính lại sau mỗi thay đổi; **commit giữ hàng khi mọi vận đơn đã rời kho**; hàng hoàn về → nhập lại kho (`InventoryReturns`, movement `return`; gộp theo SKU — cùng SKU ở nhiều dòng đơn khác tuỳ chọn nhập đủ, một biến động mỗi SKU; chống trùng theo vận đơn + kho + SKU); giao thành công có COD → Payment ghi `cod_collected`; `vani:orders:complete-delivered` (mỗi giờ: giao hết + quá số ngày đổi trả ở Admin → `completed`); đơn huỷ → huỷ vận đơn chưa lấy hàng; Admin → Giao hàng (vận đơn chia tab hàng đợi kèm số đếm — `ShipmentQueue`: chờ đặt hãng, chờ bàn giao, đang giao, giao không thành, đang hoàn, rồi các trạng thái kết thúc; số đếm theo bộ lọc đơn/plugin, không theo tab — L116; nhập mã, cập nhật trạng thái, huỷ, tạo lại) + panel "Giao hàng" trên trang đơn; bộ contract test `ShippingCarrierContract`; E2E browse → giỏ → COD → giao → hoàn tất.
>
> **Chưa có:** `FulfillmentMethod` (chỉ có giao hàng; nhận tại cửa hàng là plugin), chuyển giữ hàng giữa kho khi sourcing khác kho đã giữ, chế độ `external` (Integration API), COD chia theo vận đơn khi một đơn giữ hàng ở nhiều kho (toàn bộ COD ở vận đơn đầu; tách kiện bằng tay thì COD đã theo giá trị từng kiện — 0.5.36), đổi địa chỉ đồng bộ sang hãng khi vận đơn đã đặt, in nhãn hàng loạt.

## 1. Trách nhiệm

| Core (`modules/Fulfillment`) | Plugin |
|---|---|
| Shipment, shipment line, trạng thái chuẩn hoá, lịch sử | Hãng vận chuyển kết nối API (plugin `ShippingCarrier`): không làm, [ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8 |
| `SourcingStrategy` mặc định `reserved_locations` | Sourcing nâng cao, ship-from-store |
| Giao hàng tận nơi | Nhận tại cửa hàng (BOPIS): *Designed*, cần extension point `FulfillmentMethod` |
| Carrier `manual` (nhập mã vận đơn); nhập bảng kê COD của hãng (`CodStatement`) | Phí giao cố định (`vani.shipping-flat-rate`) |
| Xử lý nội bộ; chế độ `external` (hệ thống ngoài qua Integration API): *Designed*, §4 | Connector ODO (đóng băng) |

## 2. Contract

```php
interface ShippingCarrier
{
    public const string CARRIERS_TAG = 'vani.shipping.carriers';

    public function code(): string;                                        // 'manual', mã hãng của plugin
    public function label(): string;
    public function capabilities(): CarrierCapabilities;                    // autoBooking, webhooks, cancel
    public function createShipment(ShipmentData $shipment): CarrierShipment;  // mã vận đơn, nhãn in
    public function cancel(ShipmentData $shipment): void;
    public function parseWebhook(Request $request): CarrierEvent;           // trạng thái đã chuẩn hoá
}

interface SourcingStrategy
{
    public function code(): string;
    /** @return list<AllocationProposal> location + dòng + số lượng */
    public function allocate(SourcingRequest $request): array;
}
```

Phí giao ở checkout là contract khác: `Checkout\Contracts\ShippingRateProvider` (plugin hãng thường cài cả hai, [shipping-carrier](../05-plugin/contracts/shipping-carrier.md)). `FulfillmentMethod` (nhận tại cửa hàng) là *Designed*, chưa có trong code ([store-omnichannel](../05-plugin/specs/store-omnichannel.md)).

Trạng thái vận đơn chuẩn hoá: `created`, `picked_up`, `in_transit`, `out_for_delivery`, `delivered`, `failed_attempt`, `returning`, `returned`, `cancelled`.

## 3. Flow (internal)

### 3.0 Chốt ② — nhân viên đóng gói và đẩy lên hãng ([ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md))

Shop SME lấy hàng theo đợt (sáng/chiều). Vận đơn chỉ có ở hãng khi hàng đã đóng gói:

| Bước | Nhân viên | Trạng thái vận đơn | Hệ thống |
|---|---|---|---|
| Đơn được xác nhận | — | `pending_booking` ("Chờ đóng gói") | Tạo vận đơn nháp: kho, dòng, số tiền thu hộ; đơn `processing`. **Không** gọi hãng |
| Lọc và in | Lọc hàng đợi "Chờ đóng gói" theo hãng/ngày → chọn nhiều → in phiếu giao (mã vạch số đơn) | `pending_booking` | Phiếu gồm dòng hàng, COD, địa chỉ |
| Đóng gói, đẩy lên hãng | Hãng API: chọn các đơn đã đóng gói → **Đẩy lên hãng** (hàng loạt). Hãng nhập tay: tạo đơn ở web hãng (xuất file) → nhập mã vận đơn (từng đơn hoặc nhập file: xem trước từng dòng rồi mới ghi) | `created` (có mã) | Hãng API: `BookShipmentJob` sau commit, lỗi → `booking_failed` vào hàng đợi "Sự cố giao hàng" |
| Bàn giao shipper | Chọn nhiều → **Đã bàn giao** (`bulk-hand-over`) hoặc webhook của hãng | `picked_up` | Chốt hàng đang giữ (trừ tồn) |
| Giao / hoàn | — (hãng báo) hoặc nhân viên cập nhật tay: từng vận đơn, chọn nhiều, hoặc dán mã vận đơn copy từ trang của hãng (`bulk-status`) | `delivered` / `failed_attempt` / `returning` / `returned` | COD ghi nhận; hàng hoàn nhập lại kho |

- **Không** có trạng thái "đã đóng gói" riêng: đóng gói nằm giữa `pending_booking` và `created`.
- Khi huỷ đơn, vận đơn thủ công còn `pending_booking`/`created` và hàng giữ được cập nhật trong transaction của đơn. Nếu cần gọi API huỷ ở hãng, lời gọi diễn ra sau commit.
- Khi cập nhật **Đã giao**, trạng thái vận đơn và số COD theo mã kiện được ghi trong cùng transaction. Các thay đổi trạng thái của nhiều kiện thuộc cùng đơn lần lượt lấy khóa đơn. Event `ShipmentStatusChanged` vẫn phát sau commit cho những bên theo dõi trạng thái.
- **Bật tự động khi lớn lên** (điểm mở rộng, không gỡ): `core.fulfillment.booking` (Admin → Cài đặt → Kho & giao hàng) = `manual` (mặc định) · `on_create` (đặt ngay khi tạo vận đơn, hãng phải có `autoBooking`); plugin nghe `ShipmentCreated` hoặc chạy theo lịch (vd. đặt theo đợt 10h/15h) và gọi lệnh "Đẩy lên hãng" — cùng job, cùng idempotent, cùng hàng đợi sự cố như nhân viên bấm.
- **Cập nhật trạng thái hàng loạt (G1, [go-live SME](../20-roadmap/go-live-sme.md)):** `POST shipments/bulk-status` nhận `status` (`delivered`, `failed_attempt`, `returning`, `returned`), `note` tuỳ chọn, và **một** trong hai nguồn: `shipment_ids` (chọn trên danh sách, tối đa 200) hoặc `tracking` (mã vận đơn cách nhau bằng xuống dòng/dấu phẩy, tối đa 200). Mỗi vận đơn đi qua `FulfillmentService::updateStatus` như thao tác từng vận đơn (nguồn `staff`, cùng máy trạng thái, `shipment_events`, thu COD, nhập lại kho). Vận đơn không chuyển được bị bỏ qua và đếm trong thông báo; mã không tìm thấy hoặc trùng ở nhiều hãng được liệt kê để xử lý từng vận đơn. Nhờ đó nhập bảng kê COD (`not_delivered`) không còn phụ thuộc vào việc bấm từng vận đơn.
- **Đã làm (0.4.54):** cấu hình `booking` (mặc định `manual`), contract `Fulfillment\Contracts\ShipmentBooking::pushToCarrier` (nút, hàng loạt `bulk-push`, plugin dùng chung), nút "Đẩy lại lên hãng" cho vận đơn đặt lỗi. Chưa có: lọc danh sách đơn theo hãng.

### 3.1 Luồng kỹ thuật

```mermaid
sequenceDiagram
    participant O as Ordering
    participant F as Fulfillment
    participant I as Inventory
    participant J as Job (queue)
    participant C as Carrier plugin
    O-->>F: OrderConfirmed (event)
    F->>F: SourcingStrategy.allocate
    F->>F: tạo Shipment(status=pending_booking) + OrderTransitions(processing)  [1 transaction]
    Note over F,J: booking=manual (mặc định): chờ nhân viên bấm "Đẩy lên hãng"; on_create/plugin: ngay hoặc theo đợt
    F-->>J: dispatch BookShipment (afterCommit)
    J->>C: createShipment (timeout 10s, retry)
    C-->>J: tracking_number
    J->>F: ghi mã vận đơn, trạng thái created
    C-->>F: webhook chung → FulfillmentService.updateStatus
    F->>I: picked_up (manual: shipped) → InventoryReservation.commitQuantities (hàng của kiện)
```

- Đặt vận đơn ở hãng **luôn chạy sau commit**, trong job idempotent theo `shipment_id` (dùng mã shipment làm mã đơn hàng phía hãng để hãng tự khử trùng lặp).
- Hãng lỗi quá số lần thử → shipment `booking_failed`, cảnh báo, nhân viên đặt lại hoặc chuyển sang `manual`.
- **Set bán một SKU ([ADR-059](../19-adr/ADR-059-set-sku-components.md)):** `shipment_lines` ghi theo dòng đơn (SKU set); mỗi set đi trọn trong kiện của một kho — `reserved_locations` chia theo số bộ đủ món đang giữ ở từng kho, `AllocationCheck` đối chiếu từng món giữ cho đúng set. Rời kho trừ từng món; hoàn về nhập lại từng món theo bản chụp của đơn. Phiếu giao in dòng set rồi các món phải đóng, tổng số món tính theo món. Hãng nhận tên và số lượng của SKU set.
- **Giao trước phần có hàng (0.5.36, backlog L37 — Owner 2026-11-19):** trên trang đơn, vận đơn chờ đặt có từ 2 món có thao tác "Giao trước phần có hàng" (mỗi dòng một ô số giao sau) → `FulfillmentService::split()` chuyển phần đó sang vận đơn mới cùng kho/hãng ở "Chờ đóng gói". COD thu theo giá trị từng kiện (thành tiền dòng đã phân bổ giảm giá), riêng phần thu thêm của đơn đã trả trước (L117) giữ ở kiện đầu; phí ship khách đã trả ở kiện đầu, kiện thứ hai cửa hàng chịu. `vani.preorder` chặn đẩy hãng theo từng kiện (số có hàng chia cho vận đơn tạo trước), và thêm ô "Đặt trước quá ngày dự kiến" vào Việc cần làm. Kiện nào rời kho thì trừ tồn phần hàng của kiện đó.
- **Huỷ một kiện khi đơn còn kiện khác:** hàng của kiện huỷ vẫn giữ cho đơn. Đơn dừng ở `partially_shipped` (chưa kiện nào đi: `allocated`), không thành `shipped`/`delivered` và không tự hoàn tất. Trang đơn hiện **Tạo vận đơn cho phần còn thiếu**: vận đơn mới chỉ gồm số lượng từng dòng chưa nằm trong vận đơn nào còn hiệu lực, thu hộ phần chưa ghi ở các vận đơn kia. Kiện còn lại hoàn về hết thì đơn là `returned_to_sender` và huỷ được như thường.
- **Một kiện đã giao, kiện khác hoàn về:** đơn ở `partially_shipped` và khi mọi kiện đã xong thì vào hàng đợi "Sự cố giao hàng" (`delivery_issue = returned`). Trang đơn hiện **Chốt đơn theo phần đã giao** (`orders.cancel`, bắt buộc lý do; `FulfillmentService::settleReturned()` → contract `Ordering\Contracts\UndeliveredLines`): bỏ hàng của kiện hoàn về khỏi đơn như huỷ một phần do shop, khuyến mãi giữ nguyên, tồn không đổi vì kiện hoàn về đã nhập lại. COD thu đủ theo các kiện đã giao thì đơn thành `cod_collected`; kiện mang phí giao hoàn về thì phí chưa ai thu được bỏ khỏi đơn. Đơn đã trả trước, hoặc tiền thu hộ dồn ở kiện đã giao, thì lập khoản hoàn cho phần hoàn về (đơn trả trước không hoàn phí giao). Tiền thu hộ dồn hết ở kiện hoàn về thì chưa thu được gì: phần còn lại vẫn chờ thu, nhân viên ghi "Đã thu tiền" khi khách trả. Sau khi chốt đơn là `delivered` và tự hoàn tất như thường. Cả đơn hoàn về thì huỷ đơn; còn kiện đã huỷ chưa tạo lại thì tạo vận đơn trước. Khách nhận một tin `order_settled` cho cả lần chốt ([notification §3](../03-domains/notification.md#3-loại-tin-của-core)).
- **Ba bước, không giữ khoá khi chờ hãng (0.5.27, backlog L31):** (1) transaction ngắn khoá dòng vận đơn, ghi lease (`booking_started_at`, `booking_lease`) rồi commit; (2) gọi `createShipment` **ngoài transaction** (`ExternalCalls::guard`); (3) transaction ngắn ghi mã vận đơn và chuyển `created` chỉ khi lease vẫn là của lần này và vận đơn còn chờ đặt. Lần đặt khác (bấm trùng, worker khác) trong lúc lease còn hạn (120 giây — dài hơn timeout HTTP của plugin) bị từ chối `shipment.booking_in_progress` (409); job gặp lỗi này không tính là lần thử hỏng. Hãng lỗi → trả lease ngay. Vận đơn bị huỷ trong lúc gọi hãng → kết quả không ghi đè, log cảnh báo để nhân viên kiểm tra đơn ở hãng. Worker chết sau khi hãng đã tạo đơn: lease hết hạn thì lần sau đặt lại — dựa vào mã shipment làm mã đơn phía hãng để không tạo trùng.
- `fulfillment_status` của đơn được **tính lại** từ các shipment sau mỗi thay đổi.
- **Rà vận đơn không khớp đơn** (`vani:fulfillment:verify-shipments`, hằng ngày 03:55): huỷ vận đơn ở hãng và dựng lại vận đơn sau khi đổi size, sửa phí giao, thêm hàng hoặc đổi mẫu chạy sau commit, nên có thể mất khi tiến trình dừng đúng lúc đó. Lệnh báo đơn còn vận đơn chưa rời kho mà đơn đã huỷ hoặc hoàn tất, hàng trong vận đơn khác hàng trong đơn, hoặc tiền thu hộ khác số phải thu. Bỏ qua đơn vừa đổi trong 10 phút (`--grace`) và không xét tiền thu hộ khi đã có kiện rời kho. Kết quả ở Hệ thống → tác vụ vận hành và log. Chỉ báo, không tự sửa.

### 3.2 Bảng kê COD và phí hãng (`CodStatement`, L42)

Giao hàng → **Nhập bảng kê COD** (.xlsx/.csv, quyền `payments.confirm`) → xem trước (chưa ghi gì) → áp dụng.

- **Cột**: nhận theo tên tiêu đề (mã vận đơn, tiền thu hộ, phí — bỏ dấu, chữ thường). Tiêu đề riêng của hãng không nhận ra hoặc nhận sai → chọn cột ngay ở trang xem trước (`cod-statements/{token}/columns`, dùng lại file đã tải trong 30 phút). Khi áp dụng, cột khác cách nhận theo tên được nhớ theo **bộ tiêu đề** của file (`core` / `fulfillment.cod_statement_columns`, tối đa 50 mẫu) — file cùng mẫu của hãng lần sau tự đúng. Core không ghi cứng tên hãng.
- **Phân loại dòng**: khớp (đã giao, đúng tiền → sổ đối soát `matched` + ghi đã thu nếu chưa); lệch tiền / không có vận đơn / chưa giao → hàng đợi "Đối soát lệch"; **kiện hoàn** (vận đơn đang hoàn/đã hoàn, thu hộ 0đ) → chỉ ghi phí, không vào hàng lệch (`returned`; không có phí → bỏ qua); mã trùng giữa các hãng, lặp trong file, số tiền không đọc được, đã đối soát → bỏ qua.
- **Phí hãng** (`shipments.actual_carrier_fee`, `CarrierFees`): ghi lần đầu cho kiện khớp và kiện hoàn (cả kiện đã khớp ở lần nhập trước — `fee_only`). Phí khác số đã ghi: xem trước hiện cả hai, chỉ ghi đè khi nhân viên tích "ghi đè phí theo bảng kê" lúc áp dụng; phần thu hộ của dòng vẫn được đối soát. Kiện lệch/không có vận đơn: phí chỉ nằm trong ghi chú của dòng lệch.
- **Sửa tay**: trang đơn → thẻ Giao hàng → "Sửa phí hãng" (kiện có mã vận đơn, `payments.confirm`; `shipments/{id}/carrier-fee`) — hãng báo lại, phụ phí vùng xa, bảng kê thiếu.
- Mọi lần ghi đè/sửa phí ghi nhật ký `fulfillment.carrier_fee_adjusted` (cũ → mới, lý do, nguồn `staff` / `cod_statement`). Báo cáo lợi nhuận (`DeliveryStatistics`) đọc phí theo kiện.

## 4. Chế độ external (Designed — khi có ODO hoặc WMS)

Đối tác nhận `order.confirmed` (webhook hoặc pull), rồi gửi `acknowledgements`, `fulfillments` qua Integration API ([integration-platform §4](../11-integration/integration-platform.md)). Core vẫn giữ [BB20](../07-database/database.md#2-danh-mục-bất-biến); shipment tham chiếu dòng đơn có thật.

## 5. Dữ liệu và invariant

| Bảng | Ràng buộc |
|---|---|
| `shipments(order_id, location_id, carrier_code, service_code, tracking_number, cod_amount, status, lock_version)` | FK `order_id`; [BB24](../07-database/database.md#2-danh-mục-bất-biến) |
| `shipment_lines(shipment_id, order_line_id, quantity)` | [BB20](../07-database/database.md#2-danh-mục-bất-biến) |
| `shipment_events` | [BB23, BB24](../07-database/database.md#2-danh-mục-bất-biến) |

## 6. Kiểm thử

- Contract test `ShippingCarrierContract` (plugin phải pass): tạo vận đơn idempotent, webhook parse đúng trạng thái chuẩn.
- Feature: đơn xác nhận → shipment → giao thành công → reservation được commit; hãng lỗi → `booking_failed`.
- Webhook trùng hoặc đến sai thứ tự không làm trạng thái đi lùi.
