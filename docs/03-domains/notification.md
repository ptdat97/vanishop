# Notification

> Trạng thái: **Partially Implemented**. Module `modules/Notification` (context "CRUD domain", [ADR-002](../19-adr/ADR-002-ddd-boundaries.md)). Kênh ngoài email là plugin: `vani.zalo-zns` gửi tin và mã xác thực qua Zalo, chưa chạy với tài khoản thật (L160). Khi chưa bật kênh nào, nhân viên chép tin ở trang đơn (§6).
>
> Theo [ADR-028](../19-adr/ADR-028-single-store-brand-as-catalog.md), mẫu tin và consent không có phạm vi brand: mẫu được chọn theo **loại × kênh gửi × locale**. ("Kênh" trong tài liệu này luôn là **kênh gửi tin**: mail, sms…)

## 1. Trách nhiệm

| Core (`modules/Notification`) | Plugin |
|---|---|
| Mẫu tin theo **loại × kênh gửi × locale**, render biến `{{ ten_bien }}` | Kênh gửi khác (`NotificationChannel`) |
| Chọn kênh, kiểm consent (tin marketing), nhật ký gửi, retry | Loại tin riêng (abandoned cart, loyalty…) gửi qua `Notifier` |
| Tin giao dịch theo domain event của đơn/giao hàng | Kênh gửi mã một lần (`OtpSender` của Shared) |
| Kênh `mail` (mẫu là chữ thuần, bản HTML thêm lúc gửi; mailer Laravel `vani`: SMTP + người gửi theo Admin → Cài đặt → Email gửi đi, chưa đặt thì theo `MAIL_*`; nút gửi thử — 0.5.52) | |

## 2. Luồng gửi

```mermaid
flowchart LR
    E[Domain event<br/>OrderPlaced, ShipmentStatusChanged…] --> L[SendOrderNotifications]
    P[Plugin / module khác] --> N
    L --> N[Notifier::notify]
    N -->|mỗi kênh có mẫu tin đang bật + liên lạc được| LOG[(notification_logs<br/>unique idempotency_key)]
    LOG -->|afterCommit| J[SendNotificationJob<br/>queue notifications]
    J --> C{{NotificationChannel<br/>mail · kênh của plugin}}
```

- **Chọn mẫu tin**: với mỗi kênh, mẫu đang bật của loại tin; locale của người nhận ghi đè `vi` (tin đơn hàng: `orders.locale` — 0.3.62). Kênh chỉ dùng khi plugin cung cấp kênh đang bật và `canReach()` người nhận (email cho `mail`, SĐT cho kênh nhắn tin).
- **Cách gửi khi có nhiều kênh** (Admin → Thông báo → Kênh gửi, `DeliverySettings`): *gửi mọi kênh đang bật* (mặc định), hoặc *lần lượt theo thứ tự ưu tiên*. Kiểu lần lượt ghi một dòng nhật ký cho mỗi kênh dùng được, chung `group_key`: kênh đầu xếp hàng, các kênh sau chờ ở `standby`. Kênh đang gửi báo lỗi vĩnh viễn, hoặc lỗi tạm thời hai lần, thì tin sang kênh kế tiếp (`DeliveryFallback`); dòng cũ thành `skipped` với `fallback.used: <lỗi>`, không tính là tin lỗi cần gửi lại. Gửi được thì các kênh chờ thành `skipped` với `fallback.not_needed`. Kênh cuối cùng vẫn thử đủ 5 lần. Event chạy lại sau khi cửa hàng đổi thứ tự không gửi thêm kênh nào.
- **Render lúc xếp hàng**: `subject`, `body` và mọi chuỗi trong `meta` (tham số riêng của kênh) được render rồi lưu vào nhật ký → mọi lần thử gửi cùng một nội dung.
- **Idempotent (R18)**: `idempotency_key = <key của sự việc>:<kênh>` unique; listener chạy lại không gửi trùng. Key của Core: `order_placed:<order id>` (cả đơn đổi hàng), `order_updated:<mã lần sửa>`, `order_cancelled:<order id>`, `shipment_shipped:<shipment id>`, `shipment_delivered:<shipment id>`, `order_settled:<mã lần chốt>`, `staff_order_placed:<order id>:<sha1 email>`, `payment_request:<mã công khai khoản tiền>`, `payment_received:<payment id>`, `refund_completed:<refund id>`, `return_<trạng thái>:<return id>`.
- **Retry**: `SendResult::retryable` → thử lại (backoff 1m, 5m, 15m, 1h; tối đa 5 lần), `permanent` → `failed`. Exception bất ngờ coi như retryable.
- Tin marketing cần consent theo kênh. Email nhận phải khớp email hiện tại đã xác minh của khách. Core kiểm tra khi xếp hàng và trước mỗi lần gửi. Nhật ký ghi `skipped` với `consent.missing` hoặc `email.unverified`. Tin giao dịch dùng thông tin liên hệ trên đơn.
- **Khung giờ gửi tin quảng cáo** (Admin → Thông báo → Kênh gửi, giờ cửa hàng; để trống = mặc định theo nước của cửa hàng qua `SettingDefaults`, không có thì gửi mọi lúc): áp cho tin `marketing` ở mọi kênh, kể cả lần thử lại, kênh dự phòng và nhân viên gửi lại. Tin tới lượt gửi khi ngoài giờ giữ `queued` với `marketing.waiting`, không tính là một lần thử; `vani:notifications:release-marketing` (5 phút một lần) xếp hàng lại khi tới giờ. Đồng ý nhận tin được kiểm lại lúc gửi. Loại tin có khai `NotificationType::$relevance` thì bên tạo tin kiểm lại điều kiện ngay trước mỗi lần gửi (`RelevanceCheck`): không còn đúng → `skipped` với `notification.outdated` ở mọi kênh; kiểm bị lỗi → không gửi, thử lại như một lần gửi lỗi. Tin giao dịch, mã một lần không bị giữ. Áp cả cho email để cửa hàng chỉ có một quy tắc. Khung giờ của Việt Nam do `vani.compliance-vn` đặt.
- **Biến rỗng:** dòng của mẫu chỉ có một biến mà biến đó rỗng thì bỏ cả dòng. `{{ import_duties_note }}` (tin đặt đơn và đang giao) chỉ có nội dung ở đơn quốc tế ([ADR-061 §8](../19-adr/ADR-061-cross-border-markets.md)). Tiền trong tin viết theo ngôn ngữ người nhận.
- **Email HTML theo giao diện cửa hàng:** mẫu tin vẫn chỉ là chữ. Lúc gửi, `ApplyMailTheme` (Storefront, nghe `MessageSending` của Laravel) thêm bản HTML cho **mọi** email chỉ có chữ: tin đơn hàng, tài khoản, mã xác thực, thư nhân viên, tin của plugin. Email đã có HTML thì giữ nguyên; bản chữ luôn đi kèm; dựng HTML lỗi thì vẫn gửi bản chữ.
  - Khung (`storefront::mail.message`): logo cửa hàng (chưa đặt thì tên cửa hàng), màu và góc bo từ token theme (chỉ nhận màu hex và góc bo `px`), địa chỉ, điện thoại, email từ Đầu & chân trang theo ngôn ngữ của mẫu tin.
  - Nội dung (`MailBody`): dòng `- …` thành danh sách; dòng kết thúc bằng link tới host của cửa hàng (`Xem đơn (ghi chú): https://…`) thành nút, nhãn quá 30 ký tự thì giữ câu văn và nút ghi "Mở liên kết"; phần sau dòng chỉ có `—` là chữ nhỏ. Link ra ngoài cửa hàng không bao giờ thành nút, vì tên hay lý do khách nhập có thể chứa link.
  - Ảnh món: tin về đơn, kiện hàng và đổi/trả gửi khách hiện ảnh lúc đặt cạnh tên món. Bên tạo tin truyền `NotificationRequest::$itemImages` (dòng danh sách, không có `- ` => URL ảnh); chỉ kênh `mail` lưu vào `meta.item_images` của nhật ký. Mẫu tin và bản chữ không có ảnh; dòng không khớp thì chỉ có chữ. Email báo nhân viên không kèm ảnh. Ảnh dùng định dạng của Thư viện ảnh: bật `vani.media-webp` thì Outlook cổ điển trên Windows không hiện được ảnh WebP.
- **Link huỷ nhận tin (0.5.85):** tin `marketing` gửi qua email có biến `{{ unsubscribe_url }}` (`CustomerAccounts::unsubscribeUrl`). Mẫu không đặt biến này thì Core tự thêm một dòng cuối email (`notification::messages.unsubscribe_footer`), nên tin marketing của Core hay plugin đều không thiếu cách huỷ (Nghị định 91/2020).
- Lỗi xếp hàng tin không làm hỏng nghiệp vụ (listener bắt lỗi, ghi log).
- **Chỉ production gửi tin thật** (`vanishop.live_delivery`, đặt bằng `VANI_LIVE_DELIVERY` trong `.env`; không đặt thì theo `APP_ENV`). Khi tắt: email bỏ qua SMTP nhập ở Admin và đi theo `MAIL_*`; kênh ngoài email không được gọi, nhật ký ghi bỏ qua (`delivery.not_live`), kênh dự phòng nhận thay nếu có; mã xác thực không đi qua kênh của plugin. Nhờ vậy bản thử chạy trên DB chép từ cửa hàng thật không nhắn nhầm khách. Cờ không chặn webhook của Integration.

## 3. Loại tin của Core

| Loại | Khi | Biến |
|---|---|---|
| `order_placed` | `OrderPlaced` | `store_name`, `customer_name`, `order_number`, `total`, `order_url` (trang tra cứu điền sẵn mã đơn; khách nhập số điện thoại để xem), `items` (mỗi dòng một món), `payment_note` (đơn trả trước chưa có tiền: đang chờ thanh toán và hạn trả; rỗng với đơn thu khi giao) |
| `exchange_placed` | `OrderPlaced` của đơn thay thế khi đổi hàng (`source = exchange`), thay cho `order_placed` | như `order_placed` + `original_order_number`; `total` là phần khách bù khi nhận hàng |
| `order_updated` | nhân viên sửa đơn trước khi giao ([order §2](../09-order/order.md)): `OrderAmountChanged` (phí giao, thêm hàng, đổi mẫu), `OrderLinesCancelled`, `OrderLineVariantChanged`; mỗi lần sửa một tin | như `order_placed` (trừ `import_duties_note`) + `change` (đã đổi gì), `total_note` (tăng/giảm bao nhiêu), `payment_note` (số cần trả khi nhận hàng, hoặc hoàn phần trả thừa); hai biến cuối rỗng khi không áp dụng. Lý do nhân viên ghi là nội bộ, không có trong tin. Đổi địa chỉ chưa có tin |
| `order_cancelled` | `OrderCancelled` | `store_name`, `customer_name`, `order_number`, `total`, `order_url`, `cancel_reason` (chỉ có chữ khi đơn tự huỷ vì quá hạn thanh toán; lý do nhân viên ghi là nội bộ) |
| `shipment_shipped` | vận đơn sang `picked_up`/`in_transit` (một lần mỗi vận đơn) | + `carrier`, `tracking_number`, `shipment_items` (hàng trong kiện), `package_note` (câu báo đơn giao nhiều kiện và kiện này gồm gì; rỗng khi đơn chỉ có một kiện) |
| `shipment_delivered` | vận đơn `delivered`, mọi món của đơn đã tới khách | + `carrier`, `tracking_number`, `shipment_items` |
| `shipment_part_delivered` | vận đơn `delivered` khi đơn còn món chưa tới khách; thay cho `shipment_delivered`, cùng khoá chống trùng | như `shipment_delivered` + `remaining_note` (phần còn lại sẽ giao riêng; rỗng khi phần còn lại đã hoàn về) |
| `order_settled` | `UndeliveredLinesSettled`: nhân viên chốt đơn theo phần đã giao; thay cho các tin `order_updated` của lần chốt đó | + `items` (hàng đã giao), `total_note`, `payment_note` như `order_updated` |
| `payment_request` | `PaymentInstructed`: khoản tiền có hướng dẫn tự trả (chuyển khoản), một lần mỗi khoản. Cổng online không tự gửi; nhân viên chép ở trang đơn khi còn chờ tiền | + `amount_due`, `payment_instructions` (ngân hàng, số và chủ tài khoản, nội dung chuyển khoản; rỗng với cổng online), `payment_deadline` |
| `payment_received` | `PaymentCaptured`, trừ tiền thu khi giao và đơn đã huỷ | + `paid_amount` |
| `refund_completed` | `RefundCompleted`: tiền đã chuyển xong, không phải lúc tạo khoản hoàn | + `refund_amount` |
| `return_requested` | `ReturnRequested`; chính sách tự duyệt thì chỉ gửi tin đã duyệt | + `return_number`, `return_items` |
| `return_approved` | `ReturnStatusChanged` sang `approved` | + `return_address`: địa chỉ kho đã giao đơn nếu kho đó nhận hàng trả, không thì kho nhận hàng trả ưu tiên cao nhất; chưa kho nào có địa chỉ thì bỏ dòng này |
| `return_received` | sang `received` | như `return_requested` |
| `return_resolved` | sang `resolved` mà không có tiền hoàn (trừ đổi hàng). Có tiền hoàn thì khách nhận `refund_completed` lúc tiền chuyển xong | như `return_requested` |
| `return_rejected` | sang `rejected` | + `reject_reason`: lý do nhân viên ghi, **khách đọc được** |
| `staff_order_placed` (L153) | `OrderPlaced`, trừ đơn đổi hàng. **Gửi nhân viên**: mỗi địa chỉ ở Admin → Cài đặt → Đơn hàng & đổi trả → Email nhận báo đơn mới một tin; để trống thì không báo | `store_name`, `customer_name`, `order_number`, `total`, `items`, `payment_note` (thu khi giao, đã trả hoặc chờ trả), `order_url` (trang đơn trong Admin, cần đăng nhập). Không có số điện thoại, địa chỉ của khách. Theo ngôn ngữ mặc định của cửa hàng |
| `staff_return_requested` | `ReturnRequested` do khách gửi (nhân viên tạo hộ thì không báo). **Gửi nhân viên**: Cài đặt → Đơn hàng & đổi trả → Email nhận báo yêu cầu đổi/trả | `store_name`, `order_number`, `return_number`, `return_reason`, `return_items`, `return_url` |
| `staff_refund_waiting` | `RefundAwaitingPayout`: khoản hoàn nhân viên phải tự chuyển, gồm khoản cổng hoàn lỗi; một lần mỗi khoản. **Gửi nhân viên**: Cài đặt → Đơn hàng & đổi trả → Email nhận báo khoản hoàn chờ chuyển | `store_name`, `order_number`, `refund_amount`, `order_url`, `refunds_url` |
| `staff_low_stock` | `StockRanLow`: mỗi giờ một email gộp các SKU vừa sắp hết hoặc hết hàng ([inventory](../08-inventory/inventory.md)). **Gửi nhân viên**: Cài đặt → Tồn kho → Email nhận báo hàng sắp hết | `store_name`, `stock_count`, `stock_items` (tối đa 50 dòng), `stock_url` |

Loại tin được khai báo qua `NotificationCatalog` (Core: 20 loại trên; plugin: loại riêng kèm mẫu mặc định theo kênh — dùng khi DB chưa có mẫu của kênh đó ở ngôn ngữ người nhận lẫn ngôn ngữ mặc định; gửi theo ngôn ngữ người nhận khi đủ bản dịch, thiếu thì theo ngôn ngữ mặc định). Đã tự viết mẫu cho một loại tin thì cần viết cho từng ngôn ngữ đang bán: mẫu tự viết ở ngôn ngữ mặc định thắng bản dịch của mẫu mặc định. Migration tạo sẵn mẫu **email tiếng Việt và tiếng Anh** cho 20 loại; bản mặc định mới (danh sách món, link tra cứu) chỉ thay mẫu nhân viên chưa sửa. Mẫu cho kênh khác tạo trong Admin → Thông báo khi bật plugin của kênh đó.

## 4. Contract

```php
interface NotificationChannel            // tag vani.notification.channels
{
    public function code(): string;                          // mail | sms | …
    public function canReach(Recipient $recipient): bool;
    public function send(OutgoingMessage $message): SendResult; // sent(id) | retryable(err) | permanent(err)
}

interface NamedChannel                   // tuỳ chọn: tên kênh hiện trong Admin
{
    public function label(): string;
}

interface Notifier
{
    /** @return list<string> kênh đã xếp hàng */
    public function notify(NotificationRequest $request): array;  // type, key, Recipient, variables, category, itemImages
}
```

## 5. Dữ liệu

`notification_templates(type, channel, locale, subject, body, meta json, active, lock_version)`, `notification_logs(idempotency_key unique, group_key, position, type, category, channel, template_id, customer_id, recipient, subject, body, meta, status[queued|standby|sent|failed|skipped], attempts, provider_message_id, error, correlation_id, created_at, sent_at)`.

**Dữ liệu cá nhân (L157):** khách bị ẩn danh (`CustomerAnonymized`) thì người nhận, tiêu đề, nội dung và `meta` của mọi tin gửi khách đó bị xoá, kể cả tin báo nhân viên có đơn mới của họ. Giữ loại tin, kênh, trạng thái, thời gian và khoá idempotency. Tin đang chờ hoặc lỗi chuyển sang `skipped` với `customer.anonymized`, không gửi và không gửi lại được. Tin gửi sau khi ẩn danh (vd. hoàn tiền đơn cũ) được xoá nội dung ngay khi gửi xong. Gộp hồ sơ thì nhật ký chuyển sang hồ sơ được giữ. `vani:customers:replay` chạy bù khi mất event.

## 6. Admin

`/{admin}/notifications/channels`: bảng sự kiện × kênh. Ô bật khi kênh có mẫu đang dùng (cùng dữ liệu với màn mẫu tin); kênh chưa có mẫu thì có link tạo mẫu. Tắt loại tin đang dùng mẫu mặc định thì mẫu đó được ghi vào DB ở trạng thái tắt, và loại tin không quay về mẫu mặc định nữa. Có từ hai kênh trở lên thì chọn được cách gửi và thứ tự ưu tiên.

`/{admin}/notifications/templates` (quyền `notifications.view` / `notifications.manage`, cấp Owner): danh sách, thêm/sửa/xoá mẫu tin (khoá lạc quan, không trùng loại × kênh × locale, audit). `/{admin}/notifications/logs`: nhật ký gửi, người nhận đã che.

**Xem trước mẫu tin:** nút ở form sửa mẫu (quyền `notifications.manage`) dựng nội dung đang gõ, chưa lưu và không gửi. Email hiện trong đúng khung của cửa hàng (contract `MailLayout`, Storefront cung cấp), xem được khổ máy tính và điện thoại; kênh khác hiện chữ và tham số của kênh. Dữ liệu mẫu (`SampleVariables`) là khách và đơn bịa cùng sản phẩm đang bán, không đọc đơn thật. Biến chỉ có ở một số đơn vẫn được điền. Biến không thuộc loại tin thì để trống như lúc gửi và được báo; biến của plugin hiện `[tên_biến]`, tên kết thúc bằng `_url` thì là link cửa hàng. Không có dòng huỷ nhận tin mà Core tự thêm vào tin quảng cáo.

**Gửi lại tin lỗi:** chọn tin ở nhật ký rồi bấm Gửi lại (quyền `notifications.manage`, tối đa 100 tin một lần, có audit). Dùng lại nội dung và khoá idempotency cũ; tin không ở trạng thái lỗi bị bỏ qua, tin marketing được kiểm consent lần nữa. Tổng quan có ô "Tin gửi khách bị lỗi" đếm 7 ngày gần nhất.

**Chép tin cho khách (L151):** trang đơn có thẻ "Nhắn khách" (quyền `customers.pii`): nút chép tin đã điền sẵn để dán vào Zalo, Messenger, SMS, cho khách không để email. Nội dung là mẫu `mail` đang bật, dựng bằng đúng biến và filter của tin tự gửi (`OrderMessages`). Chỉ hiện tin hợp tình trạng đơn: chưa giao → đã nhận đơn, và lần sửa gần nhất nếu có; đã giao cho hãng → đang giao/đã giao theo từng kiện; đã huỷ → tin huỷ; hàng hoàn → không có. Đơn trả trước chưa giao có thêm tin nhắc thanh toán hoặc đã nhận tiền; yêu cầu đổi/trả và khoản hoàn gần nhất có tin theo trạng thái lúc đó. Tắt mẫu thì mất nút. Chép không ghi vào nhật ký gửi.

## 7. Còn cần

Không còn việc mở. Email quảng cáo hàng loạt dùng dịch vụ chuyên bên ngoài (Owner, 2027-01-02), nên không làm giới hạn số tin mỗi khách (L163) và công cụ chiến dịch trong VaniShop; tin tự động theo hành vi (giỏ bỏ quên, điểm sắp hết hạn…) vẫn gửi từ đây, chỉ tới khách đã đồng ý: [không làm khi chưa có nhu cầu thật](../20-roadmap/reference-parity-refactor.md#không-làm-chỉ-xét-lại-khi-cửa-hàng-gặp-nhu-cầu-thật).
