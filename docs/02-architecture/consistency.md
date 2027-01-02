# Nhất quán: transaction, idempotency, concurrency

> Trạng thái: **Implemented** (outbox/inbox, idempotency key, `lock_version`, transaction theo use-case — có test bất biến và concurrency). Quyết định: [ADR-013](../19-adr/ADR-013-outbox-inbox.md), [ADR-014](../19-adr/ADR-014-idempotency.md).

## 1. Transaction boundary

- **Một use case = tối đa một DB transaction.** Transaction mở ở Application layer, không mở trong Controller, Domain hay Listener.
- Trong transaction **không** gọi HTTP, không gửi mail, không đẩy queue trực tiếp. Việc giao tiếp đối tác được gửi qua **outbox**. Domain event dispatch sau commit; listener Integration mới ghi event feed/outbox trong transaction riêng, nên không nguyên tử với transaction nghiệp vụ.
- Context sở hữu luồng điều phối qua contract đồng bộ hoặc event Core triển khai `InTransactionEvent` khi các module cùng DB. Mỗi module tự ghi bảng của mình (R11). Listener trong transaction chỉ xử lý dữ liệu cục bộ. Bảng dưới ghi chủ sở hữu từng transaction.

| Use case | Chủ sở hữu | Phạm vi transaction | Ghi chú |
|---|---|---|---|
| `PlaceOrder` | Checkout | Cart (khoá) + Inventory reserve + Ordering create + Payment intent + Promotion usage | `OrderPlaced` phát sau commit. Integration ghi feed/outbox trong transaction riêng. |
| `PaymentSettlement::processCallback` (IPN) | Payment | Payment + `OrderTransitions` + Inventory retain reservation | Idempotent theo mã giao dịch cổng; retain xoá hạn tự nhả hàng sau khi thu/ủy quyền thành công (hàng đã tự nhả → giữ lại; hết hàng → huỷ đơn, hoàn tiền), còn commit diễn ra khi mọi vận đơn rời kho |
| `OrderCommands::cancel` / `cancelLines` | Ordering | Đơn, tồn giữ, voucher, suất giá, tất toán thanh toán cục bộ và vận đơn thủ công | `OrderCancellationRecorded` điều phối các ghi nhận bắt buộc trong transaction. `OrderCancelled` và `OrderLinesCancelled` phát sau commit cho các bên nhận thông báo. Lời gọi cổng và hãng vận chuyển thực hiện sau commit. |
| `OrderCommands::changeShippingFee` | Ordering | Đơn, khoản phải thu/hoàn và vận đơn thủ công | `OrderAmountChangeRecorded` điều phối trong transaction, Payment trước Fulfillment (thứ tự module). `OrderAmountChanged` phát sau commit. Hãng vận chuyển và cổng gọi sau commit. |
| `OrderAdditions::add`, `OrderReplacements::replace` | Ordering | Đơn, tồn giữ, suất giá, ngân sách khuyến mãi (đổi mẫu), khoản phải thu/hoàn và vận đơn thủ công | Cùng cách điều phối với `changeShippingFee`; hàng và suất giá ghi trước khi báo Payment, Fulfillment. |
| `OrderCommands::changePhone`, `changeShippingAddress` | Ordering | Đơn | `OrderRecipientChangeRecorded` trong transaction: Fulfillment khoá vận đơn và từ chối khi đã đặt ở hãng. Không có phần nào chạy sau commit. |
| `FulfillmentService::createForOrder` | Fulfillment | Fulfillment + `OrderTransitions` | Tạo vận đơn ở hãng thực hiện **sau commit** bằng job |
| `FulfillmentService::updateStatus` | Fulfillment | Vận đơn, `OrderTransitions`, tồn kho và COD theo kiện | Khóa đơn trước khi đổi trạng thái kiện. Khi giao thành công, `Payments::collectCod` ghi theo tham chiếu vận đơn trong cùng transaction. `ShipmentStatusChanged` phát sau commit. |
| `StockAdjustmentService::adjust`/`count` | Inventory | Inventory (stock level + movement) | |
| `InventorySync::syncOnHand` | Inventory | Inventory | Kiểm tra `version` để chặn bản cũ |

## 2. Domain event

```php
DB::transaction(function () use ($command) {
    $order = $this->orders->create(/* ... */);
    event(new OrderPlaced(/* dữ liệu bất biến của đơn */)); // event implements ShouldDispatchAfterCommit
});
```

- Event là **DTO bất biến**, không phải Eloquent model.
- `OrderPlaced` cùng các domain event tương tự implements `ShouldDispatchAfterCommit`; listener không chạy trước khi transaction nghiệp vụ commit.
- Listener Integration sau commit dựng payload, rồi ghi event feed và fan-out outbox trong **transaction riêng**. Có khe hở nếu tiến trình dừng sau commit nghiệp vụ nhưng trước khi listener ghi feed; `vani:integration:reconcile-orders` bù các event thuộc phạm vi hỗ trợ. Đây là giới hạn đã biết, không phải outbox nguyên tử với PlaceOrder.
- Listener và callback sau commit có thể mất khi tiến trình dừng ngay sau commit. Việc đụng tiền, hàng, điểm phải có bản ghi hoặc lệnh quét (R40); danh sách từng chỗ và cơ chế bù ở `tests/Architecture/AfterCommitRecoveryTest.php`.
- Việc gửi webhook/đối tác chạy từ outbox; không gọi I/O bên ngoài trong transaction nghiệp vụ.

## 3. Idempotency

| Nơi | Khoá idempotency | Lưu ở |
|---|---|---|
| `POST /checkout/.../orders` | Header `Idempotency-Key` (bắt buộc) | `idempotency_keys(scope, key, request_hash, status, response_*, expires_at)` 24h. **Implemented** (`Modules\Shared\Application\IdempotencyStore`: claim ngoài transaction, `complete` trong transaction nghiệp vụ, lỗi thì nhả key; bản ghi `processing` quá 5 phút cho chạy lại; dọn key hết hạn bằng `model:prune` hằng ngày — model `IdempotencyKey` là `MassPrunable`) |
| `POST /orders/{id}/returns` | Header `Idempotency-Key` (bắt buộc); hash gồm đơn, dòng, lý do, ghi chú và nội dung ảnh | Cùng bảng, scope theo order; `Storefront\Application\ReturnSubmission` lưu ID + số yêu cầu cùng transaction tạo yêu cầu, chi tiết đơn của phản hồi dựng sau commit (order-detail hooks không transaction-safe). Form Blade đi cùng luồng với khoá ở trường ẩn sinh khi hiện form (bấm gửi hai lần → một yêu cầu). **Implemented** |
| `POST /api/integration/v1/orders/{number}/acknowledgements` | Header `Idempotency-Key` (bắt buộc) | Cùng bảng. **Implemented** |
| IPN / webhook cổng thanh toán | `(gateway, gateway_transaction_id, type, status)` | unique trên `payment_transactions` + khoá dòng `payments`; cùng trạng thái bị dedupe, chuyển trạng thái được ghi nhận riêng. Số tiền được xác minh trước khi tiêu thụ khoá; mismatch vào đối soát. **Implemented** (concurrency test: 6 IPN trùng → 1 lần ghi nhận) |
| Webhook / inbox tích hợp | `(system, external_event_id)` | unique trên `integration_inbox` |
| Outbox gửi đi | `message_id` (uuid) gửi kèm header `Idempotency-Key` | phía nhận |
| Job | Thiết kế idempotent (kiểm tra trạng thái trước khi làm) | — |

Cùng một key nhưng body khác (khác `request_hash`) → trả `409 idempotency.conflict`; đang xử lý → `409 idempotency.in_progress`.

## 4. Concurrency

| Tình huống | Cơ chế |
|---|---|
| Nhiều khách cùng mua SKU cuối | Pessimistic lock `SELECT … FOR UPDATE` trên `stock_levels`, khoá theo thứ tự `(location_id, variant_id)` tăng dần để tránh deadlock ([inventory](../08-inventory/inventory.md)) |
| Flash sale | Khoá dòng ở trên; counter Redis chặn trước [không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật) |
| Admin sửa cùng một bản ghi | Optimistic lock: cột `lock_version`, `UPDATE … WHERE id = ? AND lock_version = ?`, hoặc khoá dòng rồi so `lock_version`; lệch thì không ghi. Form Admin nhận lỗi ở trường `lock_version` (422); đơn và đổi/trả trả `409 order.stale`, `409 return.stale` |
| Request đầu tiên của khách đăng nhập đến cùng lúc | Unique `carts.open_customer_id` (cột ảo, chỉ có giá trị khi giỏ đang mở): một giỏ mỗi khách, request thua dùng giỏ vừa tạo |
| Giỏ đổi giữa lúc báo giá và đặt hàng | `cart_version` của báo giá so với `carts.lock_version` trong khoá giỏ; lệch → `409 checkout.cart_changed` |
| Huỷ đơn cùng lúc khách khác đặt bằng cùng mã | Đặt và huỷ đều khoá `vouchers` trước, `promotions` sau |
| Hai IPN đến cùng lúc | Unique `(gateway, gateway_transaction_id, type, status)` + khoá dòng `payments`; khác trạng thái có thể tiến triển payment state machine |
| Nhiều lượt thanh toán của một đơn (thanh toán lại) cùng báo đã trả | Ghi nhận tiền và thanh toán lại khoá **mọi** dòng `payments` của đơn theo id tăng dần; lượt thắng huỷ lượt còn chờ, lượt về sau tự hoàn/huỷ giữ tiền |
| Khách đổi chuyển khoản sang trả khi nhận hàng cùng lúc với xác nhận tiền, hết hạn, hoặc bấm nhiều lần | `switchToCod()` khoá mọi dòng `payments` của đơn, rồi đơn, rồi đọc lại các khoản; bên khoá trước thắng ([payment §4.1](../10-payment/payment.md#41-đổi-chuyển-khoản-sang-trả-khi-nhận-hàng)) |
| Inbound tồn từ ERP đến sai thứ tự | So `version`/`occurred_at`; bản cũ bị bỏ qua và ghi log |
| Outbox dispatcher nhiều worker | `SELECT … FOR UPDATE SKIP LOCKED`; một aggregate chỉ xử lý tuần tự |
| Sinh số đơn | `number_sequences` + `FOR UPDATE` |
| Deadlock | Giao dịch khoá dòng ở Inventory, Ordering, Payment, Fulfillment, Returns chạy lại tối đa 3 lần (`DB::transaction($fn, attempts: 3)`, kiểm bằng `TransactionBoundaryTest`). Closure nạp lại model bên trong: model nạp từ ngoài vẫn giữ thay đổi của lần đã rollback. Hết lượt → `503 server.busy` |

## 5. Xử lý lỗi

| Loại lỗi | Hành vi |
|---|---|
| Vi phạm invariant (hết hàng, chuyển trạng thái sai) | Domain exception → rollback → HTTP 409/422 với mã lỗi ổn định (`inventory.insufficient_stock`) |
| Lỗi hạ tầng tạm thời (deadlock, timeout DB) | Retry có giới hạn; quá giới hạn thì trả 503 |
| Dịch vụ ngoài lỗi | Không ảnh hưởng transaction; outbox retry với backoff → dead letter → replay ([integration-platform](../11-integration/integration-platform.md)) |
| Job lỗi | `tries` + `backoff`; hết lần thử thì vào `failed_jobs` + cảnh báo; nhân viên chạy lại ở Admin → Tác vụ vận hành → Việc nền bị lỗi (trừ job `tries = 1`) |

## 6. Kiểm thử

- Concurrency test chạy trên MySQL thật: N tiến trình cùng reserve SKU có tồn = 1 → đúng 1 thành công ([testing](../17-testing/testing.md)).
- Mỗi kịch bản tranh chấp của đặt hàng, tiền và hàng có test nêu tên ở [testing §Commerce correctness](../17-testing/testing.md#commerce-correctness).
- Test idempotency: gửi cùng request 2 lần → một bản ghi, response giống nhau.
- Test ghi feed/outbox: rollback transaction ghi feed/outbox thì không có message; commit transaction đó thì có đúng 1 message. Đây không kiểm thử tính nguyên tử với transaction nghiệp vụ đặt đơn.
