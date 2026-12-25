# Notification

> Trạng thái: **Partially Implemented** (2026-10-13). Module `modules/Notification` (context "CRUD domain", [ADR-002](../19-adr/ADR-002-ddd-boundaries.md)). Kênh ngoài email là plugin: [`vani.zalo-zns`](../../custom/plugin/ZaloZns/README.md). Plugin SMS brandname chưa có (chưa chốt nhà cung cấp).
>
> Theo [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), mẫu tin và consent không có phạm vi brand: mẫu được chọn theo **loại × kênh gửi × locale**. ("Kênh" trong tài liệu này luôn là **kênh gửi tin**: mail, sms, zns.)

## 1. Trách nhiệm

| Core (`modules/Notification`) | Plugin |
|---|---|
| Mẫu tin theo **loại × kênh gửi × locale**, render biến `{{ ten_bien }}` | Kênh gửi: SMS brandname, Zalo ZNS, web push… (`NotificationChannel`) |
| Chọn kênh, kiểm consent (tin marketing), nhật ký gửi, retry | Loại tin riêng (abandoned cart, loyalty…) gửi qua `Notifier` |
| Tin giao dịch theo domain event của đơn/giao hàng | OTP qua SMS/ZNS (`OtpSender` của Customer) |
| Kênh `mail` (văn bản thuần, mailer Laravel `vani`: SMTP + người gửi theo Admin → Cài đặt → Email gửi đi, chưa đặt thì theo `MAIL_*`; nút gửi thử — 0.5.52) | |

## 2. Luồng gửi

```mermaid
flowchart LR
    E[Domain event<br/>OrderPlaced, ShipmentStatusChanged…] --> L[SendOrderNotifications]
    P[Plugin / module khác] --> N
    L --> N[Notifier::notify]
    N -->|mỗi kênh có mẫu tin đang bật + liên lạc được| LOG[(notification_logs<br/>unique idempotency_key)]
    LOG -->|afterCommit| J[SendNotificationJob<br/>queue notifications]
    J --> C{{NotificationChannel<br/>mail · sms · zns}}
```

- **Chọn mẫu tin**: với mỗi kênh, mẫu đang bật của loại tin; locale của người nhận ghi đè `vi` (tin đơn hàng: `orders.locale` — 0.3.62). Kênh chỉ dùng khi plugin cung cấp kênh đang bật và `canReach()` người nhận (email cho `mail`, SĐT cho `sms`/`zns`).
- **Render lúc xếp hàng**: `subject`, `body` và mọi chuỗi trong `meta` (tham số riêng của kênh, vd. ZNS `template_id` + `params`) được render rồi lưu vào nhật ký → mọi lần thử gửi cùng một nội dung.
- **Idempotent (R18)**: `idempotency_key = <key của sự việc>:<kênh>` unique; listener chạy lại không gửi trùng. Key của Core: `order_placed:<order id>` (cả đơn đổi hàng), `order_updated:<mã lần sửa>`, `order_cancelled:<order id>`, `shipment_shipped:<shipment id>`, `shipment_delivered:<shipment id>`, `staff_order_placed:<order id>:<sha1 email>`.
- **Retry**: `SendResult::retryable` → thử lại (backoff 1m, 5m, 15m, 1h; tối đa 5 lần), `permanent` → `failed`. Exception bất ngờ coi như retryable.
- Tin marketing cần consent theo kênh. Email nhận phải khớp email hiện tại đã xác minh của khách. Core kiểm tra khi xếp hàng và trước mỗi lần gửi. Nhật ký ghi `skipped` với `consent.missing` hoặc `email.unverified`. Tin giao dịch dùng thông tin liên hệ trên đơn.
- **Biến rỗng:** dòng của mẫu chỉ có một biến mà biến đó rỗng thì bỏ cả dòng. `{{ import_duties_note }}` (tin đặt đơn và đang giao) chỉ có nội dung ở đơn quốc tế ([ADR-061 §8](../19-adr/ADR-061-cross-border-markets.md)). Tiền trong tin viết theo ngôn ngữ người nhận.
- **Link huỷ nhận tin (0.5.85):** tin `marketing` gửi qua email có biến `{{ unsubscribe_url }}` (`CustomerAccounts::unsubscribeUrl`). Mẫu không đặt biến này thì Core tự thêm một dòng cuối email (`notification::messages.unsubscribe_footer`), nên tin marketing của Core hay plugin đều không thiếu cách huỷ (Nghị định 91/2020).
- Lỗi xếp hàng tin không làm hỏng nghiệp vụ (listener bắt lỗi, ghi log).

## 3. Loại tin của Core

| Loại | Khi | Biến |
|---|---|---|
| `order_placed` | `OrderPlaced` | `store_name`, `customer_name`, `order_number`, `total`, `order_url` (trang tra cứu điền sẵn mã đơn; khách nhập số điện thoại để xem), `items` (mỗi dòng một món) |
| `exchange_placed` | `OrderPlaced` của đơn thay thế khi đổi hàng (`source = exchange`), thay cho `order_placed` | như `order_placed` + `original_order_number`; `total` là phần khách bù khi nhận hàng |
| `order_updated` | nhân viên sửa đơn trước khi giao ([order §2](../09-order/order.md)): `OrderAmountChanged` (phí giao, thêm hàng, đổi mẫu), `OrderLinesCancelled`, `OrderLineVariantChanged`; mỗi lần sửa một tin | như `order_placed` (trừ `import_duties_note`) + `change` (đã đổi gì), `total_note` (tăng/giảm bao nhiêu), `payment_note` (số cần trả khi nhận hàng, hoặc hoàn phần trả thừa); hai biến cuối rỗng khi không áp dụng. Lý do nhân viên ghi là nội bộ, không có trong tin. Đổi địa chỉ chưa có tin |
| `order_cancelled` | `OrderCancelled` | như trên, không có `items` |
| `shipment_shipped` | vận đơn sang `picked_up`/`in_transit` (một lần mỗi vận đơn) | + `carrier`, `tracking_number` |
| `shipment_delivered` | vận đơn `delivered` | + `carrier`, `tracking_number` |
| `staff_order_placed` (L153) | `OrderPlaced`, trừ đơn nhân viên tạo hộ và đơn đổi hàng. **Gửi nhân viên**: mỗi địa chỉ ở Admin → Cài đặt → Đơn hàng & đổi trả → Email nhận báo đơn mới một tin; để trống thì không báo | `store_name`, `customer_name`, `order_number`, `total`, `items`, `payment_note` (thu khi giao, đã trả hoặc chờ trả), `order_url` (trang đơn trong Admin, cần đăng nhập). Không có số điện thoại, địa chỉ của khách. Theo ngôn ngữ mặc định của cửa hàng |

Loại tin được khai báo qua `NotificationCatalog` (Core: 7 loại trên; plugin: loại riêng kèm mẫu mặc định theo kênh — dùng khi DB chưa có mẫu của kênh đó ở ngôn ngữ người nhận lẫn ngôn ngữ mặc định; gửi theo ngôn ngữ người nhận khi đủ bản dịch, thiếu thì theo ngôn ngữ mặc định). Đã tự viết mẫu cho một loại tin thì cần viết cho từng ngôn ngữ đang bán: mẫu tự viết ở ngôn ngữ mặc định thắng bản dịch của mẫu mặc định. Migration tạo sẵn mẫu **email tiếng Việt và tiếng Anh** cho 7 loại; bản mặc định mới (danh sách món, link tra cứu) chỉ thay mẫu nhân viên chưa sửa. Mẫu SMS/ZNS tạo trong Admin → Thông báo khi bật plugin (SMS phải khớp mẫu đăng ký với nhà mạng; ZNS cần template Zalo đã duyệt).

## 4. Contract

```php
interface NotificationChannel            // tag vani.notification.channels
{
    public function code(): string;                          // mail | sms | zns | …
    public function canReach(Recipient $recipient): bool;
    public function send(OutgoingMessage $message): SendResult; // sent(id) | retryable(err) | permanent(err)
}

interface Notifier
{
    /** @return list<string> kênh đã xếp hàng */
    public function notify(NotificationRequest $request): array;  // type, key, Recipient, variables, category
}
```

## 5. Dữ liệu

`notification_templates(type, channel, locale, subject, body, meta json, active, lock_version)`, `notification_logs(idempotency_key unique, type, category, channel, template_id, customer_id, recipient, subject, body, meta, status[queued|sent|failed|skipped], attempts, provider_message_id, error, correlation_id, created_at, sent_at)`.

## 6. Admin

`/{admin}/notifications/templates` (quyền `notifications.view` / `notifications.manage`, cấp Owner): danh sách, thêm/sửa/xoá mẫu tin (khoá lạc quan, không trùng loại × kênh × locale, audit). `/{admin}/notifications/logs`: nhật ký gửi, người nhận đã che.

**Chép tin cho khách (L151):** trang đơn có thẻ "Nhắn khách" (quyền `customers.pii`): nút chép tin đã điền sẵn để dán vào Zalo, Messenger, SMS, cho khách không để email. Nội dung là mẫu `mail` đang bật, dựng bằng đúng biến và filter của tin tự gửi (`OrderMessages`). Chỉ hiện tin hợp tình trạng đơn: chưa giao → đã nhận đơn, và lần sửa gần nhất nếu có; đã giao cho hãng → đang giao/đã giao theo từng kiện; đã huỷ → tin huỷ; hàng hoàn → không có. Tắt mẫu thì mất nút. Chép không ghi vào nhật ký gửi.

## 7. Chưa có

Email HTML theo theme cửa hàng, mẫu tin do plugin khai báo (`notificationTemplates()`), gửi lại tin lỗi từ Admin, chiến dịch marketing, kênh dự phòng cho tin giao dịch (ZNS lỗi → SMS; hiện chỉ OTP có dự phòng).
