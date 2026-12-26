# Order & Returns

> Trạng thái: **Partially Implemented (slice 6)** — tạo đơn: `orders` (snapshot khách/địa chỉ/giao hàng, 4 cột trạng thái, số tiền), `order_lines` (snapshot tên/SKU/màu/size/ảnh, giá, giảm phân bổ, thuế), `order_adjustments`, `order_events` (append-only), số đơn `<mã brand><yymm>-<6 số>` từ `number_sequences`, contract `OrderWriter`, event `OrderPlaced`, kiểm tra cân số liệu khi lưu (từng dòng: tạm tính = đơn giá × số lượng, 0 ≤ giảm giá ≤ tạm tính, thành tiền = tạm tính − giảm giá; cả đơn: tổng dòng + phí giao + phí = tổng). **Slice 7:** `OrderStateMachine` (bảng chuyển cố định), `OrderTransitions` (khoá dòng, no-op khi trùng, `order_events`, `OrderConfirmed`/`OrderCancelled` sau commit, `setPaymentStatus`), `OrderReader`; hết hạn thanh toán → huỷ đơn, nhả hàng và hoàn lượt khuyến mãi cùng transaction. **Slice 8:** Admin đơn (`/{admin}/orders/orders`: lọc theo trạng thái/thanh toán, tìm theo số đơn hoặc SĐT, chi tiết từ snapshot, lịch sử `order_events`, xác nhận, huỷ có lý do, đổi địa chỉ trước khi giao — địa chỉ cũ lưu trong event, khoá lạc quan —, ghi chú nội bộ, panel mở rộng qua slot `vani.admin.order.sidebar` — Payment thêm panel thanh toán), `OrderPolicy` (khách huỷ khi `pending`/`confirmed` + chưa xử lý kho; nhân viên huỷ khi hàng chưa rời kho), nhãn trạng thái cho khách tính từ 4 chiều (`CustomerStatus`), contract `CustomerOrders` (tra cứu số đơn + SĐT với thông tin bị che; xem/huỷ bằng access token trả lúc đặt, server lưu `sha256`), cột `customer_phone` có index. **Slice 9:** `processing` khi tạo vận đơn, `completed` khi giao hết + hết hạn đổi trả, `fulfillment_status` do Fulfillment cập nhật (`setFulfillmentStatus`), khách/nhân viên huỷ được tới khi hàng rời kho (`allocated`), nhân viên huỷ được đơn hoàn về (`returned_to_sender`). **Slice 9b:** Returns (§7). **Huỷ một phần** (0.3.18, §2.1). **Chưa có:** order group. Quyết định: [ADR-012](../19-adr/ADR-012-order-snapshot.md).

## 1. Vòng đời tổng thể

```mermaid
flowchart LR
    Cart --> Checkout --> Order --> Payment --> Fulfillment --> Shipment --> RR[Return / Refund]
```

| Bước | Context sở hữu | Tài liệu |
|---|---|---|
| Cart, Checkout | Cart, Checkout | [cart-checkout](../03-domains/cart-checkout.md) |
| Order, Returns | Ordering, Returns | Tài liệu này |
| Payment, Refund | Payment | [payment](../10-payment/payment.md) |
| Fulfillment, Shipment | Fulfillment | [fulfillment](fulfillment.md) |

### 1.1 Ba chốt có người ([ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md))

| Chốt | Trạng thái chờ (hàng đợi Admin) | Lệnh của nhân viên | Sau lệnh |
|---|---|---|---|
| ① Xác nhận đơn COD | `pending` + `cod_pending` → "Cần xác nhận" | `OrderCommands::confirm` (trang đơn, hàng loạt `bulk-confirm`) | `confirmed` → Fulfillment tạo vận đơn nháp → `processing`, "Chờ đóng gói" |
| ② Đẩy lên hãng | Vận đơn `pending_booking` → "Chờ đóng gói" | Đẩy lên hãng (hãng API, hàng loạt) / nhập mã / nhập file; bàn giao shipper | `created` → `picked_up` (trừ tồn) → hãng cập nhật tới `delivered` |
| ③ Đổi trả | Yêu cầu `requested` → "Đổi/trả chờ duyệt" | `ReturnService::approve`/`reject`, nhận hàng, hoàn tất | Nhập kho hàng bán được, hoàn tiền/đơn thay thế |

- Đơn **đã trả tiền trước** (cổng online báo `paid`/`authorized`, hoặc nhân viên xác nhận đã nhận chuyển khoản — chính là chốt ① của đơn chuyển khoản) tự sang `confirmed`; đơn chuyển khoản/online chưa trả nằm ở "Chờ thanh toán", không vào "Cần xác nhận" và **không xác nhận được** bằng nút, hàng loạt hay `OrderActions` của plugin (`OrderPolicy::canConfirm`): xác nhận trước thì vận đơn đi với tiền thu hộ bằng 0. Cố ý giao trước thu sau: đổi trạng thái ngoài trình tự (§3), cần `orders.override_status` và ghi chú.
- **Mặc định có người, tự động là điểm mở rộng** ([ADR-046 §4](../19-adr/ADR-046-staffed-operations-vietnam.md#decision)): ① `vani.cod` `auto_confirm_mode` (`off` mặc định · `trusted` · `all`) hoặc plugin nghe `OrderPlaced`; ② `core.fulfillment.booking` ở Admin → Cài đặt (`manual` mặc định · `on_create`) hoặc plugin nghe `ShipmentCreated`/đặt theo đợt; ③ `ReturnPolicy` của plugin trả `autoApprove`. Tự động hoá chỉ gọi đúng lệnh của nhân viên với nguồn `system` (có `order_events`/`return_events` như người làm).
- **Hiện trạng (0.4.53):** chốt ① đúng mặc định (`vani.cod` 1.2.0 tắt tự xác nhận; danh sách "Cần xác nhận" có nhãn rủi ro theo SĐT). Chốt ② đúng mặc định từ 0.4.54 (`core.fulfillment.booking = manual`, "Đẩy lên hãng" hàng loạt). Chốt ③: `days_window` không tự duyệt, chính sách plugin tự duyệt có test. Kiểm chứng cả ba chốt ở mặc định và khi bật tự động: `tests/Feature/Operations/StaffedCheckpointsTest`.

## 2. Order là bản ghi nghiệp vụ bất biến

Sau khi tạo, đơn giữ **snapshot** và không phụ thuộc dữ liệu catalog hiện tại (rule R15):

| Snapshot | Lưu ở |
|---|---|
| Tên sản phẩm, SKU, tổ hợp tuỳ chọn (màu, size…), ảnh chính | `order_lines` (`product_name`, `sku`, `variant_options` = [{type, name, code, value}] theo thứ tự trục — ADR-045, `image_url`) |
| Giá niêm yết, giá bán, số lượng | `order_lines.compare_at_amount`, `unit_amount`, `quantity` |
| Món của set (ADR-059) | `order_line_components`: SKU, tên, tuỳ chọn, số lượng trong một set, giá niêm yết (`list_amount`, trọng số chia tiền). Tiền chỉ nằm ở dòng set; huỷ một phần và đổi cỡ nhả/giữ hàng theo bản chụp này |
| Giảm giá (phân bổ) và khuyến mãi đã áp dụng | `order_lines.discount_amount` + `order_adjustments` (mã, tên, nguồn) |
| Thuế | `order_lines.tax_rate_bp`, `tax_amount` |
| Địa chỉ, người nhận | `orders.shipping_address` (JSON) |
| Khách hàng | `orders.customer_id` + `customer_snapshot` (tên, SĐT, email lúc đặt) |
| Ngôn ngữ khách dùng lúc đặt | `orders.locale` (0.3.62, ADR-038): trang web theo URL, Storefront API theo `X-Vani-Locale`, Admin theo ngôn ngữ Admin; đơn cũ `null` = ngôn ngữ mặc định |
| Vận chuyển | `orders.shipping_method` (carrier, dịch vụ, phí) |
| Brand của sản phẩm | `order_lines.brand_id` + `brand_name` (snapshot; brand là thuộc tính Catalog, [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)) |
| Nguồn đơn, tiền tệ | `orders.source` (`web`/`app`/`zalo`/`pos`; `exchange` cho đơn thay thế; `admin` chỉ còn ở đơn cũ, [ADR-033](../19-adr/ADR-033-out-of-scope.md)), `currency_code`. Đơn không có scope brand/channel/legal entity |

**Được thay đổi sau khi tạo** (luôn có `order_events`): trạng thái (qua state machine); địa chỉ giao trước khi hàng rời kho và chưa có vận đơn đặt ở hãng (như §2.7; người không có `customers.pii` phải nhập lại số nhà; `OrderCommands::changeShippingAddress`, snapshot cũ lưu trong event); size/màu của dòng trước khi hàng rời kho (§2.3); phí giao (§2.4), thêm hàng (§2.5) và đổi sang mẫu khác (§2.6), số điện thoại liên hệ (§2.7) trước khi hàng rời kho; ghi chú; `meta` của plugin.

**Chưa thay đổi được**: giá, giảm giá, thuế của dòng hàng đã đặt ([ADR-012](../19-adr/ADR-012-order-snapshot.md)). Muốn thay đổi thì dùng huỷ một phần (`OrderCommands::cancelLines`), đổi size/màu cùng mẫu trước khi giao (§2.3), sửa phí giao (§2.4), thêm hàng (§2.5), đổi sang mẫu khác (§2.6), đổi hàng sau giao (đơn mới liên kết `parent_order_id`), hoặc hoàn tiền.

### 2.1 Huỷ một phần (Implemented, 0.3.18)

Nhân viên huỷ bớt số lượng một số dòng (vd. hết hàng một size): `OrderCommands::cancelLines()`, Admin → đơn → "Huỷ một phần" (`orders.cancel`).

- **Điều kiện** (`OrderPolicy::staffCanCancelLines`): đơn `confirmed`/`processing`, hàng chưa rời kho (`unfulfilled`/`allocated`), thanh toán `cod_pending` hoặc đã thu (`paid`/`partially_refunded`). Online chưa trả → không (link thanh toán đã cấp mang số tiền cũ). Huỷ hết mọi dòng → dùng huỷ đơn.
- **Dữ liệu** (đúng ADR-012: snapshot tên/SKU/đơn giá/thuế suất giữ nguyên): `quantity` và tiền dòng là phần còn hiệu lực; `cancelled_quantity` cộng dồn; tiền phần huỷ chia theo tỷ lệ q/Q (làm tròn xuống, giữ "thành tiền = tạm tính − giảm giá"); tổng đơn giảm tương ứng, **phí giao giữ nguyên**. Mỗi lần huỷ: `order_adjustments` (`cancellation`, `code` = id lần huỷ, `meta` = tạm tính/giảm/thuế/thành tiền theo dòng — đủ lập chứng từ điều chỉnh) + `order_events` `lines_cancelled` + audit. Dòng huỷ hết giữ lại với `quantity = 0` (MySQL: `CHECK (quantity >= 0 AND quantity + cancelled_quantity > 0)`).
- **Cùng transaction**: nhả tồn giữ và suất giá của phần huỷ, ghi số lượt/giá trị ưu đãi còn hiệu lực, giảm số tiền COD cần thu hoặc lập khoản hoàn theo id lần huỷ, cập nhật vận đơn thủ công theo số còn lại. Nếu ghi nhận bắt buộc thất bại, thao tác rollback.
- **Sau commit** (`OrderLinesCancelled`): Customer tính lại thống kê và Integration phát `order.lines_cancelled`. Gọi cổng để hoàn tiền hoặc gọi hãng huỷ vận đơn đã đặt qua API diễn ra ngoài transaction.
- **Khuyến mãi sau huỷ (0.3.31)** — nhân viên chọn **nguyên nhân** (`LineCancellationCause`, mặc định `shop`):
  - `shop` (lỗi shop: hết hàng, sai giá…): khách **giữ nguyên ưu đãi**; chỉ phần giảm giá của hàng bị huỷ đi theo phần huỷ.
  - `customer` (khách yêu cầu bớt hàng): Promotion kiểm tra lại các khuyến mãi đã áp trên phần hàng còn lại (`PromotionEngine::recheck`, chỉ rule `CartContentRule` — ngưỡng tiền, số lượng, bộ sưu tập, brand; rule như "đơn đầu tiên" coi như vẫn đạt). Phần giảm giá không còn đủ điều kiện được **thu hồi**: dòng tăng thành tiền (thuế tính lại theo tỷ lệ), adjustment `promotion_clawback` (+), event `lines_cancelled` ghi `cause`, `totals.promotion_clawback`, `totals.net`.
  - **Trần**: tổng thu hồi ≤ tiền phần vừa huỷ → tổng đơn sau huỷ không bao giờ vượt tổng trước đó (khách không trả nhiều hơn số đã đồng ý). Tiền hoàn/giảm thu hộ COD = phần chênh **ròng** (`OrderLinesCancelled::$amount`).
  - Không bao giờ tăng giảm giá; khuyến mãi không kiểm tra lại được (đã xoá, plugin rule tắt) giữ nguyên.
  - Mọi lần huỷ một phần: `promotion_usages.discount_amount` và ngân sách đã dùng giảm về đúng giảm giá còn trên đơn (`PromotionEngine::adjustUsage`).
  - Cần chi tiết giảm giá theo khuyến mãi trên dòng (`order_lines.meta.promotions`, cột `order_lines.product_id` — trước 0.5.90 nằm trong `meta`) — ghi từ 0.3.31; đơn đặt trước đó không thu hồi được (giữ ưu đãi).
  - Phí giao giữ nguyên trong mọi trường hợp (kể cả miễn phí giao theo ngưỡng).

### 2.2 Tầng giá trên đơn (Implemented, 0.3.37)

`OrderReader::priceBreakdown()` / `OrderDetail::$pricing` / payload `vanishop.order.v1.pricing` tách tổng đơn thành từng tầng, tính từ snapshot (không đổi khi catalog/khuyến mãi đổi):

| Tầng | Nguồn |
|---|---|
| Giá niêm yết | `compare_at_amount` (nếu cao hơn giá bán) × số lượng hiện tại |
| Giảm giá bán | niêm yết − tạm tính; theo `order_lines.price_list_code` (bảng giá sale/thành viên/campaign đã cho giá bán) |
| Tạm tính | Σ `subtotal_amount` |
| Khuyến mãi tự động | phần giảm của khuyến mãi không voucher (`meta.promotions` theo dòng) |
| Mã giảm giá | phần giảm của khuyến mãi có voucher (mã lấy từ adjustment `promotion`) |
| Giảm khác | bù giá trị hàng trả (đơn đổi hàng), phần không tách được (đơn trước 0.3.31) |
| Phí giao, thuế | `shipping_amount`, `tax_amount` (VAT đã gồm trong tổng) |

Bất biến (I7, `tests/Feature/Invariants`): niêm yết − giảm giá bán = tạm tính; tạm tính − khuyến mãi − mã giảm giá − giảm khác + phí giao = tổng; tổng các khoản giảm = `discount_amount`. Đúng cả sau huỷ một phần/thu hồi khuyến mãi (phần lẻ do làm tròn dồn vào khuyến mãi lớn nhất của dòng). Admin và trang đơn storefront hiển thị từng tầng; `order_adjustments` vẫn giữ làm lịch sử điều chỉnh.

### 2.3 Đổi size/màu trước khi giao (Implemented, L41)

Khách nhắn đổi size/màu trước khi nhận hàng: Admin → đơn → "Đổi size/màu" trên dòng (`orders.manage`), `OrderCommands::changeLineVariant()`. Không phải huỷ đơn rồi tạo lại ([vision §2.1 "Sửa được tại chốt"](../00-overview/vision.md)).

- **Điều kiện** (`OrderPolicy::staffCanChangeVariant`, như đổi địa chỉ): đơn chờ xác nhận/đã xác nhận/đang xử lý, hàng chưa rời kho (`unfulfilled`/`allocated`). Không phụ thuộc thanh toán vì tổng tiền không đổi.
- **Variant đích**: cùng sản phẩm, đang bán (`CatalogReader::sellableVariants`), đủ hàng. Admin tải lựa chọn khi mở hộp (prop tải sau `variantChoices`: size/màu khác đang bán, số có thể bán).
- **Giá**: giữ nguyên đơn giá, giảm giá, thuế, tổng đơn (như đổi hàng cùng mẫu §7.1 — không tính chênh, kể cả khi size mới có giá niêm yết khác). Snapshot `variant_id`, `sku`, `variant_options`, `image_url` theo variant mới; tên sản phẩm giữ nguyên.
- **Đổi một phần số lượng** → tách dòng: dòng mới mang q đơn vị, tiền chia theo tỷ lệ q/Q (làm tròn như huỷ một phần), khuyến mãi theo dòng (`meta.promotions`, `promotions_requested`) chia theo mốc `promotions_basis_qty` — tầng giá (§2.2) vẫn khớp tổng. Dòng có phí gắn dòng (khắc tên…) chỉ đổi được toàn bộ số lượng.
- **Cùng transaction**: hàng giữ chuyển sang variant mới (`InventoryReservation::swapQuantities` — nhả và giữ trong một lượt khoá dòng tồn, [inventory §4](../08-inventory/inventory.md)); thiếu hàng → từ chối, không nhả gì. `order_events` `line_variant_changed` (từ/sang SKU, số lượng, dòng mới) + audit, `lock_version` tăng.
- **Sau commit** (`OrderLineVariantChanged`, `#[PluginApi]`): Fulfillment huỷ vận đơn chưa rời kho (cả ở hãng) và tạo lại theo dòng hiện tại.
- Đổi sang mẫu khác: §2.6 (theo giá hiện tại, không giữ giá cũ).

### 2.4 Sửa phí giao trước khi giao (Implemented, L117)

Admin → đơn → "Sửa phí giao" ở dòng phí giao (`orders.manage`), `OrderCommands::changeShippingFee()`.

- **Điều kiện** (`OrderPolicy::staffCanChangeAmounts`): đơn chờ xác nhận/đã xác nhận/đang xử lý, hàng chưa rời kho, thanh toán `cod_pending`, `paid` hoặc `partially_refunded`. Từ chối: online chưa trả (link đã cấp mang số cũ), đơn quốc tế, đơn COD mà tổng mới về 0.
- **Trước khi lưu** nhân viên thấy tổng cũ, tổng mới, số khách trả thêm hoặc được bớt. Lý do bắt buộc. Tổng tăng thì phải đánh dấu khách đã đồng ý, server kiểm lại.
- **Dữ liệu**: `shipping_amount`, `shipping_method.fee` và `total_amount` đổi cùng một chênh lệch; dòng hàng, khuyến mãi, thuế giữ nguyên nên tầng giá (§2.2) vẫn khớp. Ghi `order_adjustments` `shipping_fee` (`code` = mã lần sửa), `order_events` `shipping_fee_changed` (phí và tổng trước/sau), audit; `lock_version` tăng.
- **Cùng transaction** (`OrderAmountChangeRecorded`): Payment tất toán chênh lệch ([payment §5](../10-payment/payment.md#5-cod-và-chuyển-khoản-thủ-công-core)); vận đơn thủ công chưa rời kho được huỷ và tạo lại nếu tiền thu hộ đổi. Vận đơn đã đặt ở hãng: huỷ và tạo lại sau commit.
- **Sau commit**: `OrderAmountChanged` (`#[PluginApi]`), Customer tính lại thống kê.
- **Số còn phải thu khi giao** (`OrderData::$dueOnDelivery`): cả tổng đơn khi `cod_pending`, hoặc `orders.supplement_due_amount` khi đơn đã trả trước. Vận đơn, phiếu giao, phân hãng, trang đơn của khách và Admin đều đọc số này.
- Khách nhận tin `order_updated` sau mỗi lần sửa ở §2.1, §2.3–§2.6 ([notification §3](../03-domains/notification.md)).

### 2.5 Thêm hàng, tăng số lượng trước khi giao (Implemented, L117)

Admin → đơn → "Thêm hàng" (chọn SKU bất kỳ) hoặc "Thêm số lượng" trên dòng (`orders.manage`), `OrderAdditions::add()`.

- **Điều kiện**: như sửa phí giao (§2.4), và đơn không phải đơn thay thế của đổi hàng (`parent_order_id`): giá trị hàng của đơn đó nằm ở đơn gốc nên không trả lại được; khách mua thêm thì tạo đơn khác.
- **Giá**: hàng thêm **luôn là dòng mới** theo giá bán hiện tại của khách (`Ordering\Contracts\LinePricing`, Checkout hiện thực vì thuế tính ở Checkout), kể cả khi SKU đã có trên đơn. Không áp mã, không khuyến mãi. Dòng cũ giữ giá và ưu đãi, phí giao giữ nguyên.
- **Khuyến mãi của đơn** không tính dòng thêm (`meta.added_change_id`): huỷ bớt hàng cũ thì điều kiện ưu đãi (§2.1) vẫn chỉ xét hàng đặt lúc đầu; huỷ hàng thêm không làm mất ưu đãi.
- **Trước khi lưu** nhân viên thấy giá, số còn bán được, tổng mới và số khách trả thêm. Server tính lại lúc lưu; tổng khác số nhân viên đã thấy → từ chối. Lý do bắt buộc, phải đánh dấu khách đã đồng ý.
- **Cùng transaction**: giữ hàng vào reservation của đơn, trừ suất giá (vượt giới hạn mỗi khách → từ chối), ghi dòng, cộng `subtotal_amount`, `tax_amount`, `total_amount`, `order_adjustments` và `order_events` `lines_added`, audit, `lock_version`. Thiếu hàng → từ chối toàn bộ.
- **Tiền và vận đơn**: như §2.4, nhưng vận đơn chưa rời kho luôn được tạo lại vì hàng trong kiện đổi. `OrderAmountChanged` mang `kind = lines_added`; `vani.loyalty` tích điểm cho phần mua thêm.
- Luật giỏ hàng của plugin (`vani.cart.validate_line`) không chạy: nhân viên quyết định. Chưa có webhook riêng.

### 2.6 Đổi sang mẫu khác trước khi giao (Implemented, L117)

Admin → đơn → "Đổi mẫu khác" trên dòng (`orders.manage`), `OrderReplacements::replace()`. Đổi một phần hoặc cả số lượng của dòng, lấy cùng số lượng mẫu mới.

- **Điều kiện**: như thêm hàng (§2.5). Từ chối: cùng mẫu (dùng §2.3 để giữ giá), dòng có phí kèm theo (khắc tên, gói quà), đơn COD mà tổng mới về 0.
- **Tiền**: phần đổi rời dòng cũ cùng giảm giá của nó, chia như huỷ một phần (§2.1). Mẫu mới là dòng mới theo giá bán hiện tại, không được giảm. Phí giao giữ nguyên.
- **Khuyến mãi của hàng còn lại** xét trên **cả đơn sau khi đổi**: mẫu mới (`meta.replaced_change_id`) tính vào điều kiện, ví dụ ngưỡng tiền hàng. Mỗi khuyến mãi chỉ bị thu hồi phần đang giữ vượt quá mức mà cả đơn mới được hưởng, và tổng thu hồi không quá tiền của phần đổi đi. Nhờ vậy mã giảm số tiền cố định không bị chia bớt sang mẫu mới. Các lần huỷ một phần sau đó xét theo cùng quy tắc. Đổi một dòng khách thêm sau khi đặt thì mẫu mới vẫn không tính vào khuyến mãi, như dòng cũ.
- **Trước khi lưu** nhân viên thấy tiền hàng đổi đi, giá mẫu mới, phần ưu đãi mất và tổng mới. Bản xem trước chạy đúng phép tính lúc lưu rồi bỏ mọi thay đổi. Lý do, đồng ý của khách và kiểm tổng: như §2.5.
- **Cùng transaction**: trả suất giá của mẫu cũ rồi mới tính giá và trừ suất mẫu mới; hàng giữ chuyển trong một lượt; `order_adjustments` `line_replaced` và `promotion_clawback`, `order_events` `line_replaced`, audit, ngân sách khuyến mãi, `lock_version`.
- **Tiền và vận đơn**: như §2.5; tổng giảm thì trừ tiền thu hộ, phần đã thu thì hoàn. `OrderAmountChanged` mang `kind = line_replaced`, kể cả khi tổng không đổi. Plugin đọc phần đổi đi qua `OrderReader::replacements()`.
- Dòng cũ hiện số lượng đã đổi ở "đã huỷ"; lịch sử đơn ghi từ SKU nào sang SKU nào.

### 2.7 Sửa số điện thoại của đơn (Implemented, L144)

Admin → đơn → thẻ Khách → "Sửa số", `OrderCommands::changePhone()`. Cần `orders.manage` và `customers.pii`, vì form hiện số đang lưu.

- **Chỉ đơn này đổi**: `customer_phone` và `customer_snapshot.phone` mang số mới; `customer_id` và hồ sơ khách giữ nguyên, kể cả khi số mới là của khách khác. Thống kê khách, điểm và giới hạn khuyến mãi theo khách không đổi.
- **Số mới được dùng ngay** cho tra cứu đơn (số cũ không tra được nữa), tin báo, phiếu giao, vận đơn, tìm đơn, lịch sử nhận hàng và tín hiệu rủi ro.
- **Điều kiện**: như đổi địa chỉ, đơn còn mở và hàng chưa rời kho. Số đọc theo luật của nước giao.
- **Vận đơn đã đặt hoặc đang đặt ở hãng**: từ chối, vì hãng vẫn giữ số cũ. Nhân viên huỷ vận đơn, sửa số rồi tạo lại. Fulfillment kiểm trong cùng transaction qua `OrderRecipientChangeRecorded`.
- `order_events` `phone_changed` và audit chỉ ghi số đã che. Khách không nhận tin về lần sửa này.

## 3. Trạng thái: 4 chiều độc lập

| Chiều | Giá trị | Ai kích hoạt |
|---|---|---|
| `order_status` | `pending` → `confirmed` → `processing` → `completed` / `cancelled` | Hệ thống, CSKH |
| `payment_status` | `unpaid`, `authorized`, `paid`, `partially_refunded`, `refunded`, `cod_pending`, `cod_collected`, `failed`, `voided` (đơn huỷ khi chưa thu tiền, 0.4.52) | Payment |
| `fulfillment_status` | `unfulfilled`, `allocated`, `partially_shipped`, `shipped`, `delivered`, `returned_to_sender` (tổng hợp từ shipment) | Fulfillment |
| `return_status` | `none`, `requested`, `in_progress`, `partially_returned`, `returned` | Returns |

### Máy trạng thái `order_status`

```mermaid
stateDiagram-v2
    [*] --> pending: PlaceOrder
    pending --> confirmed: thanh toán thành công / nhân viên xác nhận đơn COD / xác nhận đã nhận chuyển khoản
    pending --> cancelled: hết hạn thanh toán / khách huỷ
    confirmed --> processing: đã phân bổ kho (internal) / đối tác nhận đơn (external)
    confirmed --> cancelled: huỷ trước xử lý
    processing --> completed: mọi shipment delivered + hết hạn đổi trả
    processing --> cancelled: huỷ khi chưa xuất kho (bên fulfillment đồng ý)
    completed --> [*]
    cancelled --> [*]
```

```php
interface OrderTransitions   // public contract — cổng duy nhất để đổi trạng thái
{
    public function transition(OrderId $id, OrderStatus $to, TransitionReason $reason, Actor $actor): void;
    public function can(OrderId $id, OrderStatus $to): bool;
}
```

- Bảng chuyển hợp lệ khai báo trong `Domain\OrderStateMachine` (enum + map), **không** mở rộng được (xem [extension-model §2](../04-extension/extension-model.md)).
- **Đổi trạng thái ngoài trình tự** (0.3.99, `Application\OrderStatusChanger`): nhân viên có quyền `orders.override_status` chọn trạng thái trong ô chọn (thẻ "Trạng thái đơn" hoặc hàng loạt), **bắt buộc lý do**. Chỉ **nhảy tới trước** (`OrderStateMachine::canForce`: vd. chờ xác nhận → hoàn tất); không lùi, không mở lại đơn đã hoàn tất/huỷ; huỷ vẫn theo `OrderPolicy::staffCanCancel`. Ghi `order_events.type = status_overridden` + audit `order.status_overridden`, phát `OrderStatusOverridden` và event của trạng thái đích (tới đang xử lý → `OrderConfirmed` để tạo vận đơn như thường; tới hoàn tất → `OrderCompleted`). Tới hoàn tất: hàng coi như đã giao ngoài hệ thống — Fulfillment huỷ vận đơn chưa rời kho và chốt hàng đang giữ (trừ tồn).
- Mỗi lần chuyển: khoá dòng `orders` (`FOR UPDATE`), kiểm tra hợp lệ, cập nhật, ghi `order_events` (append-only: from, to, reason, actor, source `customer|staff|system|integration:<client>|carrier|gateway`, correlation id; sự kiện `placed` lấy nguồn theo nguồn đơn: `pos` → `staff`, `exchange` → `system`, còn lại `customer`), ghi outbox, phát event sau commit.
- Side effect gắn vào **listener của event**, không đặt trong state machine.
- Chuyển trạng thái trùng (đã ở trạng thái đích) → no-op idempotent.
- Nhãn hiển thị cho khách ("Đang giao", "Chờ thanh toán") được **tính** từ 4 chiều.

### Hết hạn thanh toán

Đơn thanh toán online ở `pending` + `unpaid` quá TTL (mặc định 15 phút, theo gateway) được `vani:payment:expire` chuyển sang `cancelled` với lý do `payment_timeout`. Reservation được nhả cùng transaction. IPN đến muộn sau khi đã huỷ vẫn được ghi nhận, tạo refund và cảnh báo CSKH.

## 4. Một đơn cho nhiều brand

Một giỏ chứa sản phẩm của nhiều brand tạo **một đơn** (một pháp nhân bán, một hoá đơn, một lần thanh toán). Không có order group ([ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md)). Báo cáo theo brand đọc từ snapshot trên dòng đơn.

## 5. Số đơn

`<PREFIX><yymm>-<seq 6 số>`, một dãy cho cả cửa hàng; tiền tố cấu hình (mặc định `VN`), ví dụ `VN2610-000123`. Code hiện dùng tiền tố theo brand — đổi ở slice 12. Sinh từ `number_sequences(scope, period, last_value)` với `FOR UPDATE` trong transaction `PlaceOrder`.

## 6. Domain events

| Event | Phát khi | Listener tiêu biểu |
|---|---|---|
| `OrderPlaced` | Tạo đơn | Notification, Integration |
| `OrderConfirmed` | Thanh toán xong / COD xác nhận | Fulfillment (sourcing), Integration, tracking |
| `OrderCancellationRecorded` | Trong transaction huỷ | Payment ghi nhận tất toán, Fulfillment cập nhật vận đơn cục bộ |
| `OrderCancelled` | Sau commit huỷ | Customer, Notification, Integration và plugin đã đăng ký |
| `OrderCompleted` | Hết hạn đổi trả | Plugin loyalty, plugin e-invoice |
| `OrderStatusOverridden` | Nhân viên đổi trạng thái ngoài trình tự (0.3.99) | Fulfillment (tới hoàn tất: huỷ vận đơn mở, chốt hàng đang giữ) |
| `ReturnResolved` | Hoàn tất đổi trả | Payment refund, Inventory, Integration |

## 7. Returns (RMA)

> **Implemented (slice 9b)** — module `modules/Returns`: `return_requests` (số `<số đơn>-R<n>`, lý do, tiền hoàn tính được, tiền đã hoàn, `lock_version`), `return_lines` (tình trạng `sellable`/`damaged`/`partial`), `return_events` (append-only). Khách gửi yêu cầu qua `POST /orders/{id}/returns` (token đơn + `Idempotency-Key` bắt buộc; cùng key/body replay response, khác body → 409) cho **dòng đã giao** trong hạn; nhân viên duyệt/từ chối/đang gửi về/nhận hàng/hoàn tất trong Admin (`/{admin}/returns/returns`), panel "Đổi/trả" trên trang đơn. Invariant **tổng trả mỗi dòng ≤ số đã giao** (khoá dòng đơn qua `OrderTransitions::lock`; concurrency test 4 yêu cầu cùng lúc → 1). Tiền hoàn = phần của các đơn vị trả trong thành tiền dòng đã phân bổ giảm giá (largest remainder — trả nhiều lần không vượt), **không hoàn phí giao**; nhân viên có thể hoàn ít hơn (trừ phí hư hỏng), không được nhiều hơn. Nhận hàng: dòng bán được nhập lại kho (location của vận đơn đã giao, movement `return`), dòng hư hỏng không nhập. Hoàn tất → `Payments::refundOrder` (cổng hỗ trợ thì tự động, COD/chuyển khoản thì chờ nhân viên chuyển trả). `return_status` của đơn tính lại sau mỗi thay đổi; đơn có yêu cầu đang mở không tự `completed`. `ReturnPolicy` (tag `vani.returns.policies`) mặc định `days_window` (số ngày đặt ở Admin → Cài đặt → Đơn hàng & đổi trả; nhân viên tạo hộ không bị giới hạn ngày). Event `ReturnRequested`, `ReturnResolved`.
>
> **Khác thiết kế:** bước `inspected` gộp vào `received` (ghi tình trạng khi nhận). **Đổi hàng:** §7.1 (0.3.32). Nhân viên tạo yêu cầu hộ khách từ trang đơn (`returns/returns/create/{order}`). **Chưa có:** store credit, nhãn trả hàng của hãng vận chuyển, trả tại cửa hàng (plugin). **Set ([ADR-059](../19-adr/ADR-059-set-sku-components.md)):** trả và đổi cỡ nguyên set; tiền hoàn theo dòng set; nhận hàng chọn bán được (nhập lại mọi món), hư hỏng (không nhập) hoặc **hỏng một phần** (`partial`): nhập số hỏng từng món ở trang chi tiết, phần còn tốt về kho; `return_lines.damaged_components` giữ số hỏng, `restocked_bp` giữ phần giá trị đã về kho để báo cáo lợi nhuận trả lại đúng giá vốn. Tiền hoàn không tự trừ, nhân viên sửa số tiền khi hoàn tất. Nhận hàng loạt chỉ có hai lựa chọn đầu.

```mermaid
stateDiagram-v2
    [*] --> requested
    requested --> approved: CSKH duyệt / ReturnPolicy của plugin tự duyệt (mặc định không — ADR-046)
    requested --> rejected
    approved --> in_transit: khách gửi / hãng lấy
    approved --> received: trả tại cửa hàng (plugin)
    in_transit --> received
    received --> inspected
    inspected --> resolved: hoàn tiền / đổi hàng / store credit
    inspected --> rejected
    resolved --> [*]
    rejected --> [*]
```

| Core | Plugin |
|---|---|
| Trạng thái RMA, `ReturnPolicy` (mặc định `days_window`), tính tiền hoàn từ `line_total` đã phân bổ, nhập lại tồn (movement `return`, sellable hay không), hoàn tiền thủ công | Hoàn tiền tự động qua cổng (plugin payment), trả tại cửa hàng (`vani.store-omnichannel`), nhãn trả hàng của hãng VC |

**CSKH kiểm soát mọi yêu cầu** ([ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md)): khách gửi yêu cầu trên web (token đơn, ảnh đính kèm) hoặc CSKH tạo hộ khi khách gọi/nhắn; `ReturnPolicy` mặc định (`days_window`) chỉ trả lời **được gửi hay không** (hạn đổi trả, dòng đã giao), không tự duyệt; chính sách của plugin được tự duyệt ca đủ điều kiện (`ReturnDecision::$autoApprove`, nguồn `system`, lý do `auto_approved`) — nhận hàng và hoàn tiền thủ công vẫn là CSKH. CSKH duyệt/từ chối (từng yêu cầu hoặc hàng loạt), nhận hàng và ghi tình trạng, chọn hoàn tiền (được hoàn ít hơn để trừ phí) hoặc đổi hàng. COD/chuyển khoản: hoàn tiền là CSKH chuyển trả tay rồi bấm "Đã chuyển trả".

- **Phí ship trả hàng (0.5.31, backlog L10):** khi hoàn tất yêu cầu hoàn tiền, CSKH ghi phí ship hàng gửi về (`return_requests.return_shipping_fee`) và ai chịu (`return_shipping_payer`): khách chịu → trừ vào tiền hoàn (không âm); cửa hàng chịu → không trừ. Lý do có cờ "lỗi do cửa hàng" (mặc định `not_as_described`, `defective`; sửa ở Admin → Đổi trả → Lý do) → form mặc định cửa hàng chịu. Báo cáo "Lý do trả & COD giao thất bại" (`vani.reports` 1.3.1) tách nhóm lỗi do cửa hàng / phía khách và cộng phí ship trả shop chịu. Không áp cho đổi hàng (đơn thay thế tự tính chênh).
- **Tài khoản nhận tiền hoàn (L152):** khách nhập được khi gửi yêu cầu, nhân viên nhập khi tạo hộ; trang yêu cầu hiện tài khoản đang lưu của đơn. Luật: [payment §5](../10-payment/payment.md#5-cod-và-chuyển-khoản-thủ-công-core).

Bất biến: BB21 (số lượng trả) và BB17 (tiền hoàn) trong [danh mục](../07-database/database.md#2-danh-mục-bất-biến).

### 7.1 Đổi hàng (Implemented, 0.3.32)

Yêu cầu đổi/trả có `resolution = exchange` khi khách (API: `lines[].exchange_variant_id`) hoặc nhân viên (Admin: SKU thay thế theo dòng) chọn sản phẩm thay thế cho **mọi** dòng trả; variant phải đang bán. Chính sách (Owner chốt 2026-10-08):

- **Thời điểm:** đơn thay thế chỉ tạo khi hoàn tất — tức **sau khi đã nhận hàng trả** (`received → resolved`). Hàng trả bán được nhập kho như trả hàng thường.
- **Giá trị:** cùng mẫu (đổi size/màu) → giữ đúng đơn giá đã mua, **không tính chênh**; khác mẫu → giá hiện tại, bù trừ với số tiền khách đã trả cho các món trả (`return_lines.refund_amount`): thiếu → khách bù qua thu hộ COD trên đơn thay thế; thừa → hoàn phần thừa trên đơn gốc (`Payments::refundOrder`, COD đã thu → yêu cầu hoàn tay). `ReturnService::exchangeQuote` (Admin hiển thị trước khi hoàn tất).
- **Phí giao:** shop chịu (0đ). Không áp khuyến mãi.
- **Đơn quốc tế** (giao ngoài nước của cửa hàng hoặc dùng tiền tệ khác) chỉ trả hàng hoàn tiền: `Returns::exchangeable()` = false, form của khách và của nhân viên không có lựa chọn đổi ([ADR-061](../19-adr/ADR-061-cross-border-markets.md) §8).
- **Đơn thay thế** (`Checkout\Contracts\ReplacementOrders`): `source = exchange`, `parent_order_id` = đơn gốc, người nhận/địa chỉ/phương thức giao lấy từ đơn gốc, giá trị bù là giảm giá `exchange_credit` trên dòng (adjustment cùng tên), thuế qua TaxCalculator, **giữ hàng** như đơn thường, **xác nhận ngay** → Fulfillment tạo vận đơn. Phải bù → `payment_method = cod`; 0đ → `payment_method = exchange`, `payment_status = paid`, không có khoản thanh toán. Hết hàng/variant ngừng bán → `return.exchange_unavailable`, yêu cầu giữ ở `received` để nhân viên xử lý (đổi lựa chọn → huỷ và tạo lại, hoặc từ chối).
- `return_requests.replacement_order_id`; event `ReturnResolved` có `replacementOrderId`; payload `return.resolved` thêm `resolution`, `replacement_order_number`; `vanishop.order.v1` thêm `parent_order_number`.
- **Giới hạn:** đơn thay thế có dòng 0đ (giá trị nằm ở đơn gốc) nên chỉ cho **đổi tiếp size/màu cùng mẫu**; trả hoàn tiền hoặc đổi mẫu khác từ đơn thay thế bị từ chối (`return.not_eligible` / `exchange_order`) — CSKH xử lý trên đơn gốc. Chưa có: đổi một phần (một số dòng hoàn tiền, số khác đổi trong cùng yêu cầu), gửi hàng thay thế trước khi nhận hàng trả, store credit.

## 8. Kiểm thử

- Unit: mọi cặp trạng thái (hợp lệ/không hợp lệ) của state machine; tính nhãn hiển thị.
- Feature: huỷ đơn giải phóng tồn + hoàn lượt voucher; hết hạn thanh toán; IPN đến muộn; đổi địa chỉ trước/sau fulfillment.
- Snapshot: đổi tên/giá sản phẩm sau khi đặt → đơn cũ không đổi.
- Concurrency: hai lệnh chuyển trạng thái đồng thời → một thành công, một no-op/409.
