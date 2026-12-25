# Payment

> Trạng thái: **Partially Implemented (slice 7)**.
>
> **Đã có:** module `modules/Payment`: `payments` (theo đơn + pháp nhân, `expires_at`, `refunded_amount`, CHECK số tiền), `payment_transactions` (append-only, unique `(gateway_code, gateway_transaction_id, type, status)` khử callback cùng trạng thái, vẫn nhận chuyển trạng thái), `refunds` (unique `idempotency_key`); contract `PaymentGateway` (tag `vani.payment.gateways`; khả năng tuỳ chọn `ReceivesCallbacks`, `QueriesStatus`, `RefundsPayments`/`TracksRefunds`, `CapturesLater` — 0.5.60) + `GatewayCapabilities` (partial refund, xác nhận thủ công, TTL, `collectsOnDelivery` — thu tiền khi giao, Core không suy từ mã cổng); cổng là plugin hệ thống: `cod` (`vani.cod`; giới hạn và chế độ tự xác nhận trong Admin → Plugin) và `manual_bank_transfer` (`vani.bank-transfer`; tài khoản trong Admin, nội dung = số đơn, nhân viên xác nhận); IPN chung `/api/payments/{gateway}/callback` (xác minh ở cổng, kiểm tra số tiền trước khi dedupe; sai số tiền vào hàng đợi đối soát; callback trùng trạng thái → trả OK, không xử lý lại); `vani:payment:expire` (mỗi phút: hết hạn → huỷ đơn → nhả hàng + hoàn lượt khuyến mãi), `vani:payment:reconcile` (mỗi phút: chỉ hỏi các cổng triển khai `QueriesStatus` về giao dịch treo > 5 phút); IPN đến sau khi huỷ → ghi nhận rồi tự hoàn tiền; hoàn tiền một phần/toàn bộ (tự động qua cổng nếu hỗ trợ, không thì chờ nhân viên chuyển trả; cổng hoàn bất đồng bộ → "đang hoàn", `vani:payment:refunds` 5 phút/lần chốt — 0.5.61); Admin → Thanh toán (xác nhận chuyển khoản, hoàn tiền, danh sách chờ hoàn); **bộ contract test** `Modules\Payment\Testing\PaymentGatewayContract` (§8); concurrency test IPN trùng.
>
> **Slice 9b:** `Payments::refundOrder` — hoàn theo đơn cho đổi/trả (chọn payment đã thu, ≤ số còn hoàn được).
>
> **Slice 9:** giao thành công vận đơn có COD → payment `paid`, đơn `cod_collected` (idempotent theo vận đơn).
>
> **Chưa có / chưa xác nhận:** ngưỡng phê duyệt hoàn tiền 2 bước, xác nhận tích hợp cổng với nhà cung cấp/sandbox thật, và cấu hình credential riêng theo pháp nhân. Plugin `vani.vietqr` (slice 10) đã có tạo QR động và xác minh callback HMAC; tài khoản và khoá ký cấu hình trong Admin (`Settings`, secret mã hoá); chưa có truy vấn giao dịch/hoàn tiền qua cổng.

## 1. Trách nhiệm

| Core (`modules/Payment`) | Plugin |
|---|---|
| Payment, transaction, refund; trạng thái `payment_status` | Cổng: VietQR, VNPay, MoMo, ZaloPay, ShopeePay, BNPL |
| Khung `PaymentGateway` + registry; sổ đối soát (`Reconciliations`) | Nhập sao kê ngân hàng (`vani.bank-statement`) |
| Xác nhận thủ công của nhân viên, ghi nhận thu COD | COD (`vani.cod`), chuyển khoản (`vani.bank-transfer`), chống bom hàng COD (`vani.cod-risk-guard`) |
| Xử lý IPN/webhook chung: xác thực, idempotency, ghi transaction | |
| Hoàn tiền thủ công, job truy vấn giao dịch treo | |

## 2. Contract

```php
interface PaymentGateway
{
    public function code(): string;                                        // 'cod', 'manual_bank_transfer', 'vietqr'...
    public function isAvailable(PaymentContext $ctx): bool;                // theo số tiền, thiết bị, health
    public function initiate(PaymentData $payment): PaymentInitiation;     // redirect URL / QR / deeplink / none
    public function capabilities(): GatewayCapabilities;                   // refund? partial refund? authorize/capture?
}
```

Callback, query và refund không phải phương thức bắt buộc của `PaymentGateway`: plugin khai báo riêng qua `ReceivesCallbacks`, `QueriesStatus`, `RefundsPayments` khi hỗ trợ. Settings hiện lưu cấu hình một cấp theo cửa hàng; secret VNPay/VietQR được mã hoá, còn profile credential tách theo pháp nhân chưa có.

## 3. Dữ liệu và invariant

| Bảng | Ràng buộc |
|---|---|
| `payments(order_id, gateway_code, amount, currency_code, status, expires_at, lock_version)` | DB: `amount > 0`; [BB19](../07-database/database.md#2-danh-mục-bất-biến) |
| `payment_transactions(payment_id, type[initiate|callback|query|capture|refund], gateway_transaction_id, amount, status, raw_payload_masked, correlation_id)` | [BB18, BB23](../07-database/database.md#2-danh-mục-bất-biến); sai tiền được đưa vào đối soát trước khi ghi giao dịch |
| `refunds(payment_id, amount, status, reason, idempotency_key, requested_by)` | DB: unique `idempotency_key`; tổng hoàn: [BB17](../07-database/database.md#2-danh-mục-bất-biến) |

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

## 5. COD và chuyển khoản thủ công (Core)

- **Đơn tách nhiều kiện (0.5.36, L37):** COD thu theo giá trị từng kiện. Mỗi kiện giao thành công ghi một giao dịch `cod_collected` (idempotent theo vận đơn) với số kỳ vọng của kiện (`Payments::collectCod(..., $expected)`); cộng dồn đủ tổng khoản thanh toán mới chuyển `paid` / đơn `cod_collected`. Số hãng báo khác số của kiện (hoặc khác phần còn phải thu khi không truyền `$expected`) → "Đối soát lệch", không ghi nhận.
- **COD**: đặt hàng → `payment_status = cod_pending` → **nhân viên gọi/nhắn xác nhận** → `confirmed` (chốt ①, [ADR-046](../19-adr/ADR-046-staffed-operations-vietnam.md)). Tự xác nhận (`vani.cod` `auto_confirm_mode` = `trusted`/`all`, hoặc plugin) là điểm mở rộng, mặc định `off` (`vani.cod` 1.2.0, Core 0.4.53). Giao thành công → `cod_collected` (khi hãng báo hoặc đối soát xác nhận). Shop tự giao, hãng không báo, hoặc đơn hoàn tất ngoài trình tự → nhân viên bấm **Đã thu tiền** (danh sách Thanh toán hoặc thẻ Thanh toán trên trang đơn; quyền `payments.confirm`, ghi chú bắt buộc; đơn đã huỷ thì từ chối). Đã thu rồi thì hãng báo giao sau đó không ghi nhận lần hai (0.4.50). Giới hạn giá trị COD theo cấu hình.
- **Chuyển khoản thủ công**: hiển thị số tài khoản của cửa hàng + nội dung = mã đơn; nhân viên có quyền `payments.confirm` xác nhận đã nhận tiền (audit). Chọn ngân hàng ở Admin thì trang đơn có thêm mã VietQR điền sẵn số tiền và mã đơn (L154): plugin dựng nội dung mã (`VietQrPayload`), Storefront vẽ ảnh tại máy chủ (`PaymentQrImage`, trường `action.qr_image`), không gọi dịch vụ ngoài. Mã được lưu lúc đặt hàng, nên đổi tài khoản sau đó không đổi mã của đơn cũ.
- **Huỷ đơn**: cập nhật trạng thái khoản chờ thu hoặc lập yêu cầu hoàn cho khoản đã thu trong cùng transaction với đơn. Huỷ một phần điều chỉnh số COD cần thu hoặc lập khoản hoàn theo mã lần huỷ. Nhân viên vẫn xác nhận chuyển trả trên chứng từ thật.
- **Tài khoản nhận tiền hoàn (L152)**: mỗi đơn lưu một tài khoản (`refund_accounts`, contract `RefundAccounts`), dùng cho mọi khoản hoàn phải chuyển khoản tay của đơn (đổi trả, huỷ, sửa giảm tiền). Chỉ hỏi khi đơn có khoản ở cổng không tự hoàn được. Khách nhập tuỳ chọn khi gửi yêu cầu đổi/trả (form web, Storefront API); nhân viên nhập khi tạo yêu cầu hộ (`returns.manage`) hoặc ở thẻ Thanh toán trên trang đơn (`payments.confirm` hoặc `payments.refund`). Lần nhập sau thay lần trước. Số đầy đủ và tên chủ chỉ hiện cho người có `payments.refund`, người khác thấy bốn số cuối; audit `payment.refund_account_saved` cũng chỉ ghi số đã che. Khách bị ẩn danh thì xoá. Kênh `RefundPayout` chưa nhận tài khoản này.
- **Tổng đơn đổi trước khi giao** (`RefundService::settleAmountChange`: huỷ một phần, sửa phí giao, thêm hàng, đổi mẫu — [order §2.4–§2.6](../09-order/order.md)): giảm thì trừ khoản đang chờ thu khi giao trước, phần vượt hoàn từ khoản đã thu. Tăng thì cộng vào khoản đang chờ thu; đơn đã trả thì mở một **khoản thu thêm** (`payments.meta.supplement`) ở cổng thu khi giao đầu tiên đang nhận giao dịch, không có cổng nào → từ chối. Khoản thu thêm không phải lượt trả trùng nên không tự hoàn; đơn giữ `payment_status` theo khoản chính, số còn phải thu chiếu lên `orders.supplement_due_amount`. Hoàn theo đơn (`Payments::refundOrder`) lấy từ một khoản nếu đủ, không thì chia qua các khoản.
- **Kiểm sổ COD** ghi một giao dịch cho mỗi kiện trong transaction đánh dấu đã giao. Điều chỉnh ghi tay chỉ tăng số thu bằng phần còn thiếu. Số hãng báo vượt phần còn phải thu được đưa vào đối soát. Đơn cũ đã giao còn thiếu ghi nhận xuất hiện ở **Việc cần làm**. Đối chiếu bảng kê hãng, phí vận chuyển và tiền hãng thực chuyển trước khi xác nhận chứng từ.

## 6. Phương thức theo thị trường VN

| Phương thức | Nơi triển khai |
|---|---|
| COD, chuyển khoản thủ công | Core |
| VietQR tự xác nhận (NAPAS QR + webhook ngân hàng/Casso/SePay) | `vani.vietqr` |
| Thẻ nội địa/quốc tế, QR ngân hàng (VNPay, OnePay, Payoo) | Plugin |
| Ví điện tử (MoMo, ZaloPay, ShopeePay) | Plugin |
| Trả góp / BNPL | `vani.bnpl` |

## 7. Bảo mật

Không lưu/không truyền dữ liệu thẻ qua server (hosted page/redirect) → PCI-DSS SAQ-A. Payload lưu log đã che thông tin nhạy cảm. Hoàn tiền cần quyền riêng + ngưỡng phê duyệt 2 bước.

## 8. Kiểm thử

Plugin cổng thanh toán **phải** chạy bộ contract test của Core:

```php
// custom/plugin/<Plugin>/Tests/Feature/GatewayContractTest.php
use Modules\Payment\Testing\PaymentGatewayContract;

PaymentGatewayContract::define('vani.vietqr', fn () => new VietQrGateway(/* client giả */),
    validCallback: fn (PaymentData $p) => Request::create('/callback', 'POST', VietQrFixtures::signed($p)),
    tamperedCallback: fn (PaymentData $p) => Request::create('/callback', 'POST', VietQrFixtures::tampered($p)));
```

Bộ test kiểm tra: mã cổng hợp lệ; `initiate` idempotent; callback đúng chữ ký được chấp nhận và khớp payment/số tiền, bị sửa thì `InvalidCallback`; cổng không có callback luôn từ chối; nếu có `QueriesStatus` thì `query` trả trạng thái chuẩn hoá; nếu có `RefundsPayments`/`TracksRefunds` thì `refund` idempotent theo key. Cổng online mẫu: `modules/Payment/Tests/Feature/Fixtures/FakeOnlineGateway.php`.

- Contract test `PaymentGateway`: chữ ký sai bị từ chối, callback trùng idempotent, `refund` với cùng idempotency key chỉ hoàn một lần.
- Feature: COD end-to-end; online paid; hết hạn thanh toán; IPN muộn; hoàn tiền một phần.
- Concurrency: hai IPN cùng giao dịch đến đồng thời → một lần ghi nhận; lượt cũ và lượt thanh toán lại cùng báo đã trả → đơn thu một lần, lượt còn lại tự hoàn.
