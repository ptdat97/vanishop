# Đặc tả: Hoá đơn điện tử — khung (`vani.einvoice`)

> Trạng thái: **Approved** — lập 2026-12-09 theo [core-plugin-extraction N5](../../20-roadmap/core-plugin-extraction.md). Owner duyệt 2026-12-09: đặc tả, sửa Core C1–C5 (§7, làm ở Core 0.5.186), mặc định §6 (thuế phí giao 10% có cài đặt, lập khi giao thành công, lập cả cho khách lẻ). **Khung đã làm** ở Core 0.5.187: `custom/plugin/EInvoice` 1.0.0 (chưa có plugin nhà cung cấp; cài đặt người bán dùng khoá `issuer_*`). Nền pháp lý và mô hình: [vietnam-localization §5](../../03-domains/vietnam-localization.md#5-hoá-đơn-điện-tử-plugin-vanieinvoice--plugin-nhà-cung-cấp). Không phải tư vấn thuế — mô hình phát hành do kế toán của cửa hàng quyết.

## 1. Mục tiêu và phạm vi

Plugin `vani.einvoice` là **khung**: quản lý vòng đời hoá đơn của đơn hàng (khi nào lập, lập cho ai, trạng thái, phát hành lại, điều chỉnh khi trả hàng) và công bố contract `EInvoiceProvider` cho plugin nhà cung cấp (`vani.einvoice-vnpt`, `-viettel`, `-misa`…). Khung **không** gọi nhà cung cấp nào.

Trong phạm vi:
- Contract `EInvoiceProvider` + DTO + contract test cho plugin nhà cung cấp.
- Nhà cung cấp tham chiếu `manual`: kế toán xuất hoá đơn ở phần mềm riêng rồi nhập số hoá đơn, mã tra cứu vào đơn. Dùng được ngay khi chưa chọn nhà cung cấp.
- Thu thông tin xuất hoá đơn công ty ở checkout.
- Tự tạo yêu cầu hoá đơn theo thời điểm cấu hình; hàng đợi phát hành, thử lại khi lỗi.
- Hoá đơn điều chỉnh giảm khi đổi trả có hoàn tiền; huỷ/thay thế do nhân viên thao tác.
- Admin: panel trên trang đơn, danh sách hoá đơn, cài đặt. Storefront: số hoá đơn + link tra cứu trên trang đơn của khách.

Ngoài phạm vi: plugin nhà cung cấp cụ thể; hoá đơn khởi tạo từ máy tính tiền; báo cáo thuế; tra cứu MST tự điền (thêm khi có dịch vụ).

## 2. Contract cho plugin nhà cung cấp (`Plugin\EInvoice\Contracts`)

```php
interface EInvoiceProvider            // tag `vani.einvoice.providers`, chọn theo cài đặt `provider`
{
    public function code(): string;
    public function label(): string;
    /** true = phát hành ngay qua API; false = chờ nhân viên nhập số hoá đơn (vd. `manual`). */
    public function automatic(): bool;
    public function issue(InvoiceDraft $draft): IssuedInvoice;
    public function adjust(IssuedInvoice $original, InvoiceDraft $adjustment): IssuedInvoice;   // điều chỉnh giảm
    public function replace(IssuedInvoice $original, InvoiceDraft $replacement): IssuedInvoice;
    public function cancel(IssuedInvoice $invoice, string $reason): void;
}
```

- `InvoiceDraft`: `reference` (khoá idempotent, gửi kèm cho nhà cung cấp), `kind` (`original|adjustment|replacement`), người bán (từ cài đặt), người mua, dòng hàng, tổng theo thuế suất, tiền tệ, ngày.
  - Người mua: cá nhân (họ tên, SĐT, email; "Người mua không lấy hoá đơn" khi khách không yêu cầu) hoặc công ty (tên, MST, địa chỉ, email nhận hoá đơn).
  - Dòng: tên + phân loại SKU, đơn vị, số lượng, đơn giá, chiết khấu, thuế suất, tiền thuế, thành tiền — từ snapshot dòng đơn; phí dịch vụ (`FeeProvider`) và phí giao là dòng riêng.
- `IssuedInvoice`: mã nhà cung cấp, ký hiệu mẫu + ký hiệu hoá đơn, số hoá đơn, mã tra cứu, URL tra cứu, mã của CQT (nếu có), thời điểm phát hành.
- `EInvoiceRejected` (exception): `retryable` = lỗi tạm (mạng, nhà cung cấp bận) → thử lại; ngược lại = dữ liệu sai (MST không hợp lệ…) → chờ nhân viên sửa.
- Contract test `Plugin\EInvoice\Testing\EInvoiceProviderContract`: mã ổn định; `issue` cùng `reference` hai lần không phát hành hai hoá đơn; trả đủ trường; lỗi ném `EInvoiceRejected`.
- Gọi nhà cung cấp chỉ trong job hàng đợi, không trong request của khách hay nhân viên.

## 3. Hành vi

### 3.1 Thu thông tin ở checkout

`checkoutFields()`: `company_invoice` (bool), `company_name`, `tax_code`, `company_address`, `invoice_email`. Bốn trường sau chỉ hiện khi khách tích `company_invoice` (`onlyWhen`); khi đó bắt buộc tên, MST (10 số hoặc 10 số-3 số), địa chỉ. Lưu vào `orders.meta['vani.einvoice']` qua hook `vani.order.before_create`. Nhân viên sửa được trên trang đơn khi hoá đơn chưa phát hành.

### 3.2 Thời điểm lập

Cài đặt `issue_on`:
- `delivered` (mặc định): khi đơn giao thành công — thời điểm chuyển giao hàng hoá.
- `completed`: khi đơn hoàn tất.
- `manual`: chỉ khi nhân viên bấm "Lập hoá đơn".

Cài đặt `consumer_invoices` (mặc định bật): lập cả cho khách không yêu cầu hoá đơn công ty. Tắt → chỉ lập khi khách yêu cầu.

Đơn huỷ trước khi lập → không lập. Huỷ một phần trước khi lập → hoá đơn theo số liệu còn lại của đơn. Đơn thay thế của đổi hàng (`source = exchange`) lập hoá đơn như đơn thường nếu có tiền.

### 3.3 Trạng thái và hàng đợi

`pending` → `issuing` → `issued` | `failed`. `failed` có lý do; lỗi tạm thử lại tự động (lùi dần, tối đa 5 lần/24 giờ), sau đó chờ nhân viên. Kẹt `issuing` quá 15 phút (tiến trình bị ngắt sau khi giành quyền) → lệnh `vani:einvoice:process` gửi lại theo cùng `reference` (nhà cung cấp idempotent), hết lượt thử thì `failed`. Nhà cung cấp `manual`: `pending` đến khi nhân viên nhập số hoá đơn. Không có nhà cung cấp đang bật → `pending`, panel đơn báo "Chưa cấu hình nhà cung cấp".

Mất sự kiện (R40): `vani:einvoice:verify` hằng ngày lập bù hoá đơn điều chỉnh của đơn đã có hoá đơn gốc, và báo đơn đến lúc lập mà chưa có hoá đơn gốc. Không tự lập hoá đơn gốc, vì đơn giao trước khi bật plugin trông giống hệt đơn mất sự kiện. Trước khi phát hành luôn kiểm đơn đã huỷ chưa.

### 3.4 Đổi trả, huỷ, thay thế

- Đổi trả có hoàn tiền sau khi đã phát hành → yêu cầu hoá đơn **điều chỉnh giảm** theo dòng và số lượng trả (cùng hàng đợi).
- Huỷ hoặc thay thế hoá đơn đã phát hành: nhân viên có quyền `einvoice.manage` thao tác trên panel đơn, nhập lý do; ghi audit.
- Mọi thao tác ghi lịch sử hoá đơn (ai, khi nào, kết quả).

### 3.5 Hiển thị

- Admin → trang đơn: panel `vani.admin.order.sidebar` (trạng thái, số hoá đơn, link tra cứu, nút lập/thử lại/nhập số/huỷ/thay thế), mục lịch sử `vani.admin.order.timeline` (loại `payment` — lọc chung nhóm Thanh toán).
- Admin → Hoá đơn điện tử: danh sách lọc theo trạng thái/ngày, thử lại hàng loạt; Cài đặt: người bán (tên, MST, địa chỉ), ký hiệu mẫu/hoá đơn, `issue_on`, `consumer_invoices`, nhà cung cấp, thuế suất phí giao (§6).
- Storefront: trang đơn (Blade và `GET /orders/{id}` qua `StorefrontEnricher` `order`) hiện số hoá đơn + link tra cứu khi đã phát hành.

## 4. Dữ liệu (plugin sở hữu)

- `plg_einvoice_invoices`: `order_id`, `kind`, `parent_id` (hoá đơn gốc của điều chỉnh/thay thế), `return_id` (điều chỉnh), `reference` (unique), `provider`, `status`, `buyer` (JSON), `draft` (JSON snapshot gửi đi), `template_code`, `series`, `number`, `lookup_code`, `lookup_url`, `authority_code`, `issued_at`, `total_amount`, `tax_amount`, `attempts`, `next_attempt_at`, `error`.
- `plg_einvoice_events`: lịch sử theo hoá đơn.
- Tham chiếu Core: `orders.id` (không FK cứng, theo quy ước plugin); dữ liệu đọc qua `OrderReader`, không query bảng Core.

## 5. Quyền

`einvoice.view` (xem panel, danh sách), `einvoice.manage` (lập, thử lại, nhập số, huỷ, thay thế, sửa thông tin người mua, cài đặt).

## 6. Quyết định của Owner (2026-12-09)

1. **Thuế suất phí giao trên hoá đơn**: Core không tính thuế phí giao (`tax_amount` của đơn chỉ gồm hàng và phí dịch vụ). Cài đặt `shipping_tax_rate_bp`, mặc định 1000 (10%); dòng phí giao tách thuế đã gồm. Kế toán đổi được.
2. **Thời điểm lập mặc định**: `delivered` (event `OrderDelivered`).
3. **Lập cho khách lẻ không yêu cầu**: bật (`consumer_invoices`).

## 7. Sửa Core (đã duyệt, làm ở 0.5.186 — [plugin-system §10a](../plugin-system.md#10a-thiếu-điểm-mở-rộng--đề-xuất-sửa-core))

| # | Chỗ thiếu | Đề xuất sửa Core (tổng quát) | Nếu không sửa thì sao |
|---|---|---|---|
| C1 | Event đơn chưa mở cho plugin: `OrderCompleted`, `OrderCancelled`, `OrderLinesCancelled` (chỉ `OrderPlaced` có `#[PluginApi]`) | Thêm `#[PluginApi]` cho 3 event (không đổi trường). Dùng được cho loyalty, báo cáo… | Không biết đơn hoàn tất/huỷ → không lập đúng thời điểm, lập cả đơn đã huỷ |
| C2 | Không có tín hiệu "đơn đã giao xong" cho plugin (`ShipmentStatusChanged` theo từng vận đơn, đơn nhiều vận đơn không biết đã giao hết chưa) | Event `OrderDelivered` (`#[PluginApi]`): phát khi `fulfillment_status` của đơn chuyển sang `delivered` | Phải tự gom trạng thái vận đơn trong plugin — chép logic của Core |
| C3 | `OrderLineData` thiếu số liệu lập hoá đơn | Thêm `subtotalAmount`, `discountAmount`, `taxRateBp`, `taxAmount` (tham số mặc định, chỉ thêm) | Hoá đơn sai thuế/chiết khấu, hoặc phải query bảng Core |
| C4 | `PriceBreakdown::$feeLines` thiếu thuế suất | Thêm `tax_rate_bp` vào từng phí | Dòng phí dịch vụ trên hoá đơn không có thuế suất |
| C5 | Event đổi trả chưa mở và không mang dòng trả: `ReturnResolved` chỉ có số tiền | `#[PluginApi]` cho `ReturnResolved` + thêm `lines` (`order_line_id`, `quantity`, `refund_amount`) | Không lập được hoá đơn điều chỉnh theo dòng |

Mức version: Extension API tăng số giữa (chỉ thêm). Core làm trước, commit riêng (C1–C5), rồi mới làm plugin.

## 8. Kiểm thử (khi làm)

Contract test `EInvoiceProviderContract` cho `manual` và provider giả trong test; luồng: giao xong → lập → phát hành; lỗi tạm → thử lại; lỗi dữ liệu → `failed`; trả hàng → điều chỉnh; đơn huỷ → không lập; `consumer_invoices` tắt; MST sai bị từ chối ở checkout; quyền; trang đơn storefront hiện link tra cứu.
