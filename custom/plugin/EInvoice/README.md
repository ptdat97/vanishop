# vani.einvoice

Khung hoá đơn điện tử — [đặc tả](../../../docs/05-plugin/specs/einvoice.md) (N5, [core-plugin-extraction](../../../docs/20-roadmap/core-plugin-extraction.md)). Nhà cung cấp (VNPT, Viettel, MISA…) là plugin riêng; plugin này lo dữ liệu, hàng đợi và giao diện.

- **Checkout**: ô "Xuất hoá đơn công ty" (tên công ty, MST 10 số hoặc 10-3 số, địa chỉ, email nhận) qua `checkoutFields`; kiểm tra ở `vani.checkout.before_validate`, lưu `orders.meta["vani.einvoice"]` ở `vani.order.before_create`.
- **Lập hoá đơn** theo cài đặt `issue_on`: khi giao thành công (`OrderDelivered`, mặc định), khi hoàn tất (`OrderCompleted`) hoặc nhân viên bấm. `consumer_invoices` (mặc định bật): lập cả cho khách lẻ.
- **Đơn dùng tiền tệ khác của cửa hàng** ([ADR-061](../../../docs/19-adr/ADR-061-cross-border-markets.md)): không tự lập, không báo thiếu; nhân viên bấm lập ở trang đơn khi cần.
- **Dữ liệu hoá đơn** từ `OrderReader` (số liệu đã chốt trên đơn): dòng hàng theo số lượng hiện tại, phí dịch vụ (`feeLines`), phí giao (thuế suất `shipping_tax_rate_bp`, mặc định 10%). Tổng dòng phải khớp tổng đơn.
- **Hàng đợi**: job `ProcessInvoice` + lệnh `vani:einvoice:process` mỗi 5 phút. Lỗi tạm (`EInvoiceRejected::temporary`) thử lại sau 1/5/30/120/480 phút (tối đa 5 lần); lỗi dữ liệu → "Lỗi", nhân viên sửa người mua rồi phát hành lại.
- **Rà hằng ngày**: `vani:einvoice:verify` lập bù hoá đơn điều chỉnh bị thiếu, báo đơn chưa có hoá đơn gốc (không tự lập).
- **Nhà cung cấp `manual`** (mặc định): hoá đơn chờ nhân viên nhập số đã xuất ở phần mềm khác.
- **Trả hàng** (`ReturnResolved`): hoá đơn điều chỉnh giảm theo dòng trả. **Đơn huỷ**: hoá đơn chưa xuất bị huỷ. Nhân viên huỷ / lập hoá đơn thay thế cho hoá đơn đã xuất.
- **Admin**: thẻ "Hoá đơn điện tử" + lịch sử trên trang đơn, trang Bán hàng → Hoá đơn điện tử. Quyền `einvoice.view`, `einvoice.manage`.
- **Storefront API**: `GET /orders/{id}` → `extensions["vani.einvoice"].invoices[]` (ký hiệu, số, mã + link tra cứu) cho hoá đơn đã phát hành.

## Viết plugin nhà cung cấp

```php
// vanishop.json: "requires": {"plugins": {"vani.einvoice": "^1.0"}}
$this->contribute(\Plugin\EInvoice\Contracts\EInvoiceProvider::TAG, VnptProvider::class);
```

Implement `EInvoiceProvider` (`issue`/`adjust`/`replace` idempotent theo `InvoiceDraft::$reference`, lỗi ném `EInvoiceRejected`), chạy `Plugin\EInvoice\Testing\EInvoiceProviderContract::define('vnpt', fn () => app(VnptProvider::class))` với API giả/sandbox. Cửa hàng chọn bằng cài đặt `provider` = `code()`.

## Bảng

`plg_einvoice_invoices` (hoá đơn: gốc / điều chỉnh / thay thế, trạng thái, người mua, bản draft gửi đi, số đã cấp), `plg_einvoice_events` (nhật ký, chỉ insert).
