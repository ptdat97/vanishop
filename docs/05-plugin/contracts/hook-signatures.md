# Contract: viết listener cho hook và domain event

> Trạng thái: **Implemented**. Loại hook, khai báo, priority, luật chạy và cách chọn cơ chế: [extension-model §1, §4](../../04-extension/extension-model.md). Danh sách hook và event: [extension-point-catalog §3, §4](../../04-extension/extension-point-catalog.md), `php artisan vani:plugin:hooks`. Tài liệu này chỉ có ví dụ, điểm dễ sai và checklist.

## 1. Filter và validate

```php
// validate: trả lỗi của mình, rỗng = hợp lệ
$this->onValidate('vani.checkout.after_validate', function (CheckoutRequest $request, Totals $totals): array {
    return $totals->grandTotal->amount > 20_000_000 && $request->paymentMethod === 'cod'
        ? ['Đơn trên 20 triệu không hỗ trợ thu tiền khi giao.']
        : [];
});

// filter: trả cùng kiểu, chỉ thêm khoá của mình
$this->onFilter('vani.order.before_create', fn (array $meta, CheckoutRequest $request): array
    => $meta + ['vani.gift-wrap' => ['wrap' => (bool) ($request->extra['vani.gift-wrap']['wrap'] ?? false)]]);
```

DTO: `modules/Checkout/Contracts/Data/CheckoutRequest.php`, `Totals.php`. Dữ liệu khách nhập cho plugin nằm ở `CheckoutRequest::$extra[<plugin id>]`; khai ô nhập bằng `checkoutFields()`. Câu báo lỗi trong plugin thật lấy từ khoá dịch.

Hai hook trên chạy **trong transaction đặt hàng**: chỉ ghi DB của plugin, không gọi mạng, ném lỗi thì cả đơn rollback. `TotalsCalculator` là contract, không phải hook, và có dải priority riêng cho plugin: 300–399.

## 2. Slot

- Slot Admin (`vani.admin.dashboard.tasks`, `vani.admin.order.sidebar`, `vani.admin.order.timeline`) trả **dữ liệu có cấu trúc**, Admin Vue tự dựng. Plugin không trả HTML cho Admin.
- Slot storefront trả `SlotView` (view Blade của plugin + dữ liệu) hoặc `Htmlable`. Slot chỉ **nối thêm**; muốn thay khối thì sửa view trong theme `vani-base`.

## 3. Domain event

```php
$this->onEvent(OrderPlaced::class, AwardPendingPoints::class);   // class-string → handle(OrderPlaced $event)
```

- Chỉ nghe được event có `#[PluginApi]`; listener chạy với actor `system` khi plugin đang bật.
- Event thường phát **sau commit**: lỗi được ghi log, **không** làm hỏng luồng gốc. Event `InTransactionEvent` (`Checkout\Events\OrderPlacing`) phát trong transaction: chỉ ghi DB, ném lỗi thì thao tác rollback.
- Việc phải tới nơi (gửi ERP, webhook) đi qua Integration outbox, không gọi HTTP trực tiếp trong listener.
- Handler phải idempotent (R18): event có thể tới lại qua replay hay đối soát.

## 4. Checklist

- [ ] Hook có trong `vani:plugin:hooks`, `visibility: public`; không đoán tên, thiếu thì [đề xuất sửa Core](../plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core)
- [ ] Filter trả **cùng kiểu**; validate trả danh sách lỗi; slot trả **một** phần tử
- [ ] Không gọi mạng trong hook `transaction: true` và `InTransactionEvent`; listener < 50 ms
- [ ] Chỉ thêm khoá của mình, khoá theo plugin id
- [ ] Event handler idempotent; việc phải tới nơi đi qua outbox
- [ ] Priority tường minh khi thứ tự quan trọng (mặc định 100, nhỏ chạy trước)
