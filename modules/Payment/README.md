# Payment

> Vòng 1 · Mức domain: **Rich** · Tài liệu: [payment.md](../../docs/10-payment/payment.md)

## Trách nhiệm

Khoản thanh toán, cổng (plugin), callback/IPN, thu khi giao, hoàn tiền, chuyển trả, đối soát lệch.

## Bất biến

Bất biến thương mại: [danh mục](../../docs/07-database/database.md#2-danh-mục-bất-biến), cột *Sở hữu* = Payment. Dưới đây chỉ ghi luật riêng của module.

- Ghi nhận tiền: khoá payment → ghi giao dịch (unique) → so số tiền → đổi trạng thái theo `PaymentStatus::transitionTo()`.
- Chỉ hoàn khoản đang giữ tiền (`RefundRules`).
- Tiền phải trả lại khách (đơn huỷ, thu trùng): lệnh hoàn ghi cùng transaction với việc thu/huỷ, không để trong callback sau commit.
- Số tiền lệch không ghi nhận, vào "Đối soát lệch"; gọi cổng ngoài transaction.

## Bảng sở hữu

- `payments`
- `payment_transactions`
- `refunds`
- `refund_accounts` (tài khoản khách nhận tiền hoàn, một mỗi đơn; số và tên chủ mã hoá)
- `payment_authorization_commands`
- `payment_reconciliations`
- `reconciliation_entries` ("Đối soát lệch", gồm chênh lệch với cổng; thay `payment_reconciliation_lines` — migration cũ còn tạo, migration `drop_payment_reconciliation_lines` gỡ)

## Contract công bố

| Contract | Loại | Ghi chú |
|---|---|---|
| `CallbackResponder` | interface | plugin |
| `CapturesLater` | interface | plugin |
| `HandlesReturn` | interface | plugin |
| `InvalidCallback` | class | plugin |
| `PaymentGateway` | interface | tag `vani.payment.gateways`, plugin |
| `PaymentRejected` | class | plugin |
| `Payments` | interface | plugin |
| `QueriesStatus` | interface | plugin |
| `ReceivesCallbacks` | interface | plugin |
| `Reconciliations` | interface | plugin (experimental) |
| `RefundAccounts` | interface | giữa module |
| `RefundPayout` | interface | tag `vani.payment.refund_payouts`, plugin (experimental) |
| `RefundsPayments` | interface | plugin |
| `TracksRefunds` | interface | plugin |

## Event

`PaymentAuthorized`, `PaymentCaptured`, `PaymentFailed`, `RefundAwaitingPayout`, `RefundCompleted`, `RefundCreated`

---

Bảng sở hữu và contract lấy từ code (migration `Schema::create`, `Contracts/`, `#[PluginApi]`); arch test D5 kiểm README liệt kê đủ bảng sở hữu. "plugin" = API cho plugin (ADR-048); "giữa module" = chỉ module khác của Core dùng.
