# Payment

> Trạng thái: **Partially Implemented**.
>
> **Đã có:** khoản thu, giao dịch và hoàn tiền (§3); khung cổng thanh toán (§2); COD và chuyển khoản là plugin hệ thống (§5); callback chung, hết hạn và đối soát (§4); hoàn theo đơn cho đổi/trả (`Payments::refundOrder`, không vượt số còn hoàn được); hoàn tiền hai bước, mặc định tắt (§5.1); màn Admin → Thanh toán.
>
> **Chưa có:** plugin cổng online ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8). Khung cổng có contract test chạy trên cổng giả (§8).

## 1. Trách nhiệm

| Core (`modules/Payment`) | Plugin |
|---|---|
| Payment, transaction, refund; trạng thái `payment_status` | Cổng thanh toán |
| Khung `PaymentGateway` + registry; sổ đối soát (`Reconciliations`) | Nhập sao kê ngân hàng (`vani.bank-statement`) |
| Xác nhận thủ công của nhân viên, ghi nhận thu COD | COD (`vani.cod`), chuyển khoản (`vani.bank-transfer`), chống bom hàng COD (`vani.cod-risk-guard`) |
| Xử lý IPN/webhook chung: xác thực, idempotency, ghi transaction | |
| Hoàn tiền thủ công, job truy vấn giao dịch treo | |

## 2. Contract

```php
interface PaymentGateway
{
    public function code(): string;                                        // 'cod', 'manual_bank_transfer'...
    public function isAvailable(PaymentContext $ctx): bool;                // theo số tiền, thiết bị, health
    public function initiate(PaymentData $payment): PaymentInitiation;     // redirect URL / QR / deeplink / none
    public function capabilities(): GatewayCapabilities;                   // refund? partial refund? authorize/capture?
}
```

Callback, query và refund không phải phương thức bắt buộc của `PaymentGateway`: plugin khai báo riêng qua `ReceivesCallbacks`, `QueriesStatus`, `RefundsPayments` khi hỗ trợ. Các khả năng tuỳ chọn khác: `TracksRefunds` (cổng hoàn bất đồng bộ), `CapturesLater`. `GatewayCapabilities` khai hoàn một phần, xác nhận thủ công, TTL và `collectsOnDelivery` (thu tiền khi giao; Core không suy từ mã cổng). Cấu hình lưu một cấp theo cửa hàng, secret được mã hoá.

## 3. Dữ liệu và invariant

| Bảng | Ràng buộc |
|---|---|
| `payments(order_id, gateway_code, amount, currency_code, status, expires_at, lock_version)` | DB: `amount > 0`; [BB19](../07-database/database.md#2-danh-mục-bất-biến) |
| `payment_transactions(payment_id, type[initiate|callback|query|capture|refund], gateway_transaction_id, amount, status, raw_payload_masked, correlation_id)` | Chỉ thêm, không sửa; [BB18, BB23](../07-database/database.md#2-danh-mục-bất-biến); callback trùng trạng thái bị khử, chuyển trạng thái vẫn được nhận; sai tiền được đưa vào đối soát trước khi ghi giao dịch |
| `refunds(payment_id, amount, status, reason, idempotency_key, requested_by, owed, decided_by_id, decided_at, decision_note)` | DB: unique `idempotency_key`; tổng hoàn, gồm phần chờ duyệt `payments.refund_pending_amount`: [BB17](../07-database/database.md#2-danh-mục-bất-biến) |

## 4. Flow thanh toán online

```mermaid
sequenceDiagram
    participant K as Khách
    participant V as VaniShop
    participant G as Gateway plugin
    participant P as Cổng thanh toán
    K->>V: PlaceOrder (transaction: order pending + payment unpaid)
    V->>G: initiate (sau commit)
    G->>P: tạo giao dịch
    P-->>K: trang thanh toán / QR
    P-->>V: IPN (webhook)
    V->>G: verifyCallback (chữ ký, số tiền, mã đơn)
    V->>V: transaction: ghi transaction (unique) → payment paid → OrderTransitions(confirmed) → retain reservation
    V-->>P: phản hồi theo format cổng
    K->>V: return URL (chỉ hiển thị trạng thái, KHÔNG xác nhận thanh toán)
```

| Tình huống lỗi | Xử lý |
|---|---|
| IPN trùng | Unique transaction → trả OK cho cổng, không xử lý lại |
| IPN sai chữ ký / sai số tiền | Từ chối, ghi `security` log, cảnh báo |
| Không nhận được IPN | `vani:payment:reconcile` mỗi phút gọi `query()` cho payment treo > 5 phút, chỉ với gateway triển khai `QueriesStatus` |
| IPN đến sau khi đơn đã huỷ vì hết hạn (hoặc nhân viên xác nhận chuyển khoản muộn) | Ghi nhận `paid` và tạo refund **trong cùng transaction**; gọi cổng sau commit, `vani:payment:refunds` gửi lại nếu tiến trình chết giữa chừng |
| IPN đến khi đơn còn chờ nhưng hàng giữ đã tự nhả (job hết hạn thanh toán chạy chậm) | Giữ lại hàng theo dòng đơn rồi xác nhận; không đủ hàng → huỷ đơn (`stock_unavailable_after_payment`), tự hoàn tiền / huỷ giữ tiền — không xác nhận đơn không có hàng |
| Khách thanh toán lại, lượt cũ vẫn báo đã trả (hoặc hai lượt cùng trả) | Lượt về trước thắng: đơn `paid`, các lượt còn chờ bị huỷ, không mở thêm lượt thanh toán lại. Lượt về sau ghi nhận `paid` và tạo lệnh hoàn (`duplicate_payment`) trong cùng transaction; trạng thái thanh toán của đơn giữ theo lượt đã thu |
| Cổng báo giữ tiền (`authorized`) cho khoản đã huỷ/hết hạn, cho đơn đã huỷ, hoặc khi đơn đã có lượt thu/giữ tiền khác | Ghi lệnh huỷ giữ tiền cùng transaction, gọi cổng (`void`) sau commit, không xác nhận đơn. Khoản `failed` (khách thử lại trên trang cổng) vẫn được chuyển `authorized` |
| Cổng lỗi hoặc tiến trình chết khi thu/huỷ khoản giữ tiền | `vani:payment:authorizations` mỗi 5 phút gửi lại với cùng khoá idempotency, tối đa 5 lần, giãn dần. Cổng từ chối hoặc hết lượt → dừng, đưa vào "Đối soát lệch"; nhân viên bấm "Thu tiền" thì lệnh thu mở lại. Lệnh quét cũng thu khoản còn giữ của đơn đã rời kho mà chưa có lệnh (chỉ khi cấu hình thu lúc giao hàng) |
| Còn giữ tiền phải trả lại khách mà không có lệnh hoàn (đơn đã huỷ, hoặc thu hai lượt) | `vani:payment:verify` hằng ngày đưa vào "Đối soát lệch", mọi cổng kể cả chuyển khoản và COD; không tự hoàn |
| Cổng không ghi nhận khoản đã thu, hoặc số thu, số hoàn ở cổng khác số đã ghi | `vani:payment:verify` đưa vào "Đối soát lệch", không tự sửa. Nhân viên đã xử lý thì không báo lại cùng chênh lệch; số lệch đổi khác là dòng mới |
| `initiate` lỗi | Đơn vẫn `pending`; khách thử lại/chọn phương thức khác |

Reservation online được giữ đến khi hết hạn thanh toán cộng 10 phút dự phòng. Khi payment được ủy quyền hoặc thu thành công, Inventory xoá hạn tự nhả hàng trong cùng transaction (đã tự nhả thì giữ lại, xem bảng trên); hàng chỉ được commit khi mọi vận đơn rời kho.

### 4.1 Đổi chuyển khoản sang trả khi nhận hàng

**Implemented.** Khách bấm "Chuyển sang trả khi nhận hàng" ở trang đơn, hoặc gọi `POST /orders/{order}/payment/cod`. Chỉ một chiều, không chọn cổng. `Payments::switchToCod()` kiểm lại mọi điều kiện trong khoá:

- Đơn còn `pending`, chưa khoản nào từng thu hoặc đang giữ tiền; khoản hiện tại thuộc cổng `manualConfirmation`, còn `pending`, chưa quá hạn.
- Có cổng `collectsOnDelivery` nhận đơn này: đang bật, đúng tiền tệ, `isAvailable()` với số tiền, nơi giao và phương thức giao của đơn. Bước này **không** gọi filter `vani.checkout.payment_methods`; giới hạn COD phải nằm ở `isAvailable()` của cổng.
- Hàng của đơn còn được giữ. Hàng đã nhả thì từ chối, không tự giữ lại.

Trong một transaction: huỷ khoản chuyển khoản, tạo khoản COD cùng số tiền và không có hạn, đơn đổi `payment_method` và `payment_status = cod_pending`, bỏ hạn giữ hàng. Giá, khuyến mãi và tổng tiền giữ nguyên. Đơn vào hàng đợi "Cần xác nhận"; `OrderPlaced` không phát lại nên `vani.cod` không tự xác nhận. Gửi lặp thì trả lại khoản đã đổi.

| Tình huống | Kết quả |
|---|---|
| Nhân viên xác nhận tiền, hoặc lệnh hết hạn chạy cùng lúc | Bên khoá các khoản của đơn trước thắng |
| Tiền chuyển khoản thấy sau khi đã đổi | Nhân viên bấm "Xác nhận đã nhận tiền" trên khoản chuyển khoản đã huỷ: đơn `paid`, `payment_method` về chuyển khoản, khoản COD bị huỷ. Vận đơn chưa đặt ở hãng được dựng lại với thu hộ 0 đ trong cùng transaction (`LateTransferRecorded`) |
| Như trên, nhưng vận đơn đã đặt ở hãng hoặc đã rời kho | Từ chối (`shipment.cod_already_booked`), không ghi nhận gì. Nhân viên huỷ vận đơn rồi xác nhận lại, hoặc nhờ hãng bỏ thu hộ, hoặc hoàn tay |
| Như trên, nhưng tổng đơn đã sửa sau khi đổi | Không có nút xác nhận, vì số đã chuyển khác tổng đơn mới |
| Nhập sao kê (`vani.bank-statement`) gặp khoản này | Không tự khớp; dòng nằm ở "Đối soát lệch" để nhân viên xử lý |

## 5. COD và chuyển khoản thủ công (Core)

- **Đơn tách nhiều kiện (0.5.36, L37):** COD thu theo giá trị từng kiện. Mỗi kiện giao thành công ghi một giao dịch `cod_collected` (idempotent theo vận đơn) với số kỳ vọng của kiện (`Payments::collectCod(..., $expected)`); cộng dồn đủ tổng khoản thanh toán mới chuyển `paid` / đơn `cod_collected`. Số hãng báo khác số của kiện (hoặc khác phần còn phải thu khi không truyền `$expected`) → "Đối soát lệch", không ghi nhận.
- **COD**: đặt hàng → `payment_status = cod_pending` → **nhân viên gọi/nhắn xác nhận** → `confirmed` (chốt ①, [ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md)). Tự xác nhận (`vani.cod` `auto_confirm_mode` = `trusted`/`all`, hoặc plugin) là điểm mở rộng, mặc định `off` (`vani.cod` 1.2.0, Core 0.4.53). Giao thành công → `cod_collected` (khi hãng báo hoặc đối soát xác nhận). Shop tự giao, hãng không báo, hoặc đơn hoàn tất ngoài trình tự → nhân viên bấm **Đã thu tiền** (danh sách Thanh toán hoặc thẻ Thanh toán trên trang đơn; quyền `payments.confirm`, ghi chú bắt buộc; đơn đã huỷ thì từ chối). Đã thu rồi thì hãng báo giao sau đó không ghi nhận lần hai (0.4.50). Giới hạn giá trị COD theo cấu hình.
- **Chuyển khoản thủ công**: hiển thị số tài khoản của cửa hàng + nội dung = mã đơn; nhân viên có quyền `payments.confirm` xác nhận đã nhận tiền (audit). Chọn ngân hàng ở Admin thì trang đơn có thêm mã VietQR điền sẵn số tiền và mã đơn (L154): plugin dựng nội dung mã (`VietQrPayload`), Storefront vẽ ảnh tại máy chủ (`PaymentQrImage`, trường `action.qr_image`), không gọi dịch vụ ngoài. Mã được lưu lúc đặt hàng, nên đổi tài khoản sau đó không đổi mã của đơn cũ.
- **Huỷ đơn**: cập nhật trạng thái khoản chờ thu hoặc lập yêu cầu hoàn cho khoản đã thu trong cùng transaction với đơn. Huỷ một phần điều chỉnh số COD cần thu hoặc lập khoản hoàn theo mã lần huỷ. Nhân viên vẫn xác nhận chuyển trả trên chứng từ thật. `refunded`/`partially_refunded` có hiệu lực từ lúc lập lệnh hoàn, nên Admin ghi "Hoàn toàn bộ"/"Hoàn một phần" và tách dòng "Chờ chuyển trả" tới khi nhân viên xác nhận.
- **Tài khoản nhận tiền hoàn (L152)**: mỗi đơn lưu một tài khoản (`refund_accounts`, contract `RefundAccounts`), dùng cho mọi khoản hoàn phải chuyển khoản tay của đơn (đổi trả, huỷ, sửa giảm tiền). Chỉ hỏi khi đơn có khoản ở cổng không tự hoàn được. Khách nhập tuỳ chọn khi gửi yêu cầu đổi/trả (form web, Storefront API); nhân viên nhập khi tạo yêu cầu hộ (`returns.manage`) hoặc ở thẻ Thanh toán trên trang đơn (`payments.confirm` hoặc `payments.refund`). Lần nhập sau thay lần trước. Số đầy đủ và tên chủ chỉ hiện cho người có `payments.refund`, người khác thấy bốn số cuối; audit `payment.refund_account_saved` cũng chỉ ghi số đã che. Khách bị ẩn danh thì xoá. Kênh `RefundPayout` chưa nhận tài khoản này.
- **Tổng đơn giảm khi COD đã thu một phần** (chốt đơn theo phần đã giao, [fulfillment §3.1](../09-order/fulfillment.md#31-luồng-kỹ-thuật)): `PaymentSettlement::settleAmountChange()` không giảm khoản COD xuống dưới số đã thu. Vừa đủ thì ghi nhận đã thu, phần thu thừa thì lập khoản hoàn.
- **Tổng đơn đổi trước khi giao** (`RefundService::settleAmountChange`: huỷ một phần, sửa phí giao, thêm hàng, đổi mẫu — [order §2.4–§2.6](../09-order/order.md)): giảm thì trừ khoản đang chờ thu khi giao trước, phần vượt hoàn từ khoản đã thu. Tăng thì cộng vào khoản đang chờ thu; đơn đã trả thì mở một **khoản thu thêm** (`payments.meta.supplement`) ở cổng thu khi giao đầu tiên đang nhận giao dịch, không có cổng nào → từ chối. Khoản thu thêm không phải lượt trả trùng nên không tự hoàn; đơn giữ `payment_status` theo khoản chính, số còn phải thu chiếu lên `orders.supplement_due_amount`. Hoàn theo đơn (`Payments::refundOrder`) lấy từ một khoản nếu đủ, không thì chia qua các khoản.
- **Kiểm sổ COD** ghi một giao dịch cho mỗi kiện trong transaction đánh dấu đã giao. Điều chỉnh ghi tay chỉ tăng số thu bằng phần còn thiếu. Số hãng báo vượt phần còn phải thu được đưa vào đối soát. Đơn cũ đã giao còn thiếu ghi nhận xuất hiện ở **Việc cần làm**. Đối chiếu bảng kê hãng, phí vận chuyển và tiền hãng thực chuyển trước khi xác nhận chứng từ.

### 5.1 Hoàn tiền hai bước

**Implemented.** Bật ở Admin → Cài đặt → Đơn hàng & đổi trả → **Hoàn tiền cần người khác duyệt** (`payment.refund_approval`, mặc định tắt). Tắt thì mọi khoản hoàn có hiệu lực ngay như trước.

| Khoản hoàn | Khi bật |
|---|---|
| Nhập tay ở Thanh toán hoặc trang đơn; đổi/trả; plugin gọi `Payments::refund()`, `refundOrder()` | Chờ duyệt |
| Hệ thống phải trả: huỷ đơn, sửa đơn làm giảm tổng, tiền về trùng hoặc sau khi huỷ, COD thu dư | Hoàn ngay, không chờ |

- **Chờ duyệt** (`pending_approval`): số tiền chỉ giữ chỗ ở `payments.refund_pending_amount`, tính vào tổng hoàn tối đa. Chưa đổi trạng thái khoản thanh toán và đơn, chưa gọi cổng, chưa phát `RefundCreated`.
- **Duyệt** (quyền `payments.approve_refund`): ghi nhận hoàn, rồi gọi cổng hoặc chờ chuyển trả như khoản hoàn thường. Người tạo không tự duyệt được, kể cả Owner. Tắt cài đặt thì khoản chờ còn lại vẫn cần bấm duyệt, nhưng người tạo có quyền duyệt cũng duyệt được.
- **Từ chối** (cùng quyền, ghi chú bắt buộc): trả lại phần giữ chỗ. Khoản từ đổi/trả (`owed`) thì thêm một dòng "Đối soát lệch", vì yêu cầu đổi/trả đã đóng mà khách chưa nhận tiền: tạo khoản hoàn đúng số hoặc ghi cách xử lý.
- **Huỷ đơn khi đang chờ duyệt:** yêu cầu thành `superseded`, khách được hoàn đủ phần còn lại ngay.
- **Sửa đơn khi đang chờ duyệt:** phần phải hoàn vượt số còn lại sau khi trừ phần giữ chỗ thì bị từ chối; quyết yêu cầu đang chờ trước.

Việc chờ duyệt hiện ở Thanh toán, thẻ Thanh toán của đơn và **Việc cần làm**; chưa có email báo người duyệt. Chưa có ngưỡng tiền: bật là mọi khoản trong nhóm trên đều chờ. Audit: `payment.refund_requested`, `refund_approved`, `refund_rejected`, `refund_superseded`.

## 6. Phương thức theo thị trường VN

| Phương thức | Nơi triển khai |
|---|---|
| COD, chuyển khoản thủ công kèm mã QR | `vani.cod`, `vani.bank-transfer` |
| Tự xác nhận chuyển khoản qua ngân hàng, VNPay | Không làm ([ADR-033](../19-adr/ADR-033-out-of-scope.md) mục 8) |
| Thẻ nội địa/quốc tế (OnePay, Payoo) | Plugin; cổng nhận USD: [ADR-061](../19-adr/ADR-061-cross-border-markets.md) |
| Ví điện tử (MoMo, ZaloPay, ShopeePay) | Plugin |
| Trả góp / BNPL | `vani.bnpl` |

## 7. Bảo mật

Không lưu/không truyền dữ liệu thẻ qua server (hosted page/redirect) → PCI-DSS SAQ-A. Payload lưu log đã che thông tin nhạy cảm. Hoàn tiền cần quyền riêng (`payments.refund`, `returns.refund`); cửa hàng tách người duyệt thì bật hoàn hai bước (§5.1).

## 8. Kiểm thử

Plugin cổng thanh toán **phải** chạy bộ contract test của Core:

```php
// custom/plugin/<Plugin>/Tests/Feature/GatewayContractTest.php
use Modules\Payment\Testing\PaymentGatewayContract;

PaymentGatewayContract::define('shop.sample-pay', fn () => new SamplePayGateway(/* client giả */),
    validCallback: fn (PaymentData $p) => Request::create('/callback', 'POST', SamplePayFixtures::signed($p)),
    tamperedCallback: fn (PaymentData $p) => Request::create('/callback', 'POST', SamplePayFixtures::tampered($p)));
```

Bộ test kiểm tra: mã cổng hợp lệ; `initiate` idempotent; callback đúng chữ ký được chấp nhận và khớp payment/số tiền, bị sửa thì `InvalidCallback`; cổng không có callback luôn từ chối; nếu có `QueriesStatus` thì `query` trả trạng thái chuẩn hoá; nếu có `RefundsPayments`/`TracksRefunds` thì `refund` idempotent theo key. Cổng online mẫu: `modules/Payment/Tests/Feature/Fixtures/FakeOnlineGateway.php`.

- Contract test `PaymentGateway`: chữ ký sai bị từ chối, callback trùng idempotent, `refund` với cùng idempotency key chỉ hoàn một lần.
- Feature: COD end-to-end; online paid; hết hạn thanh toán; IPN muộn; hoàn tiền một phần.
- Concurrency: hai IPN cùng giao dịch đến đồng thời → một lần ghi nhận; lượt cũ và lượt thanh toán lại cùng báo đã trả → đơn thu một lần, lượt còn lại tự hoàn; đổi sang COD cùng lúc với xác nhận tiền, với lệnh hết hạn, và bấm đổi nhiều lần → mỗi đơn một kết cục.
