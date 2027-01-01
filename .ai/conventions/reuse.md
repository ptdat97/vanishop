# Tái sử dụng trước khi viết mới

Trước khi viết helper, service hay component: tìm trong danh sách dưới, rồi `grep` trong module đang sửa. Viết mới chỉ khi chắc chắn chưa có; nếu thứ cần đã có ở module khác nhưng là nội bộ, **không** import thẳng (R7) — dùng Contract của module đó hoặc đề xuất công bố.

## Backend — `modules/Shared` (mọi module dùng được)

| Cần | Dùng |
|---|---|
| Tiền, SĐT, khối lượng, lỗi nghiệp vụ | `Shared\Domain\{Money,Phone,Weight}`, `BusinessRuleViolation` |
| Hiển thị tiền / giờ / ngôn ngữ theo cửa hàng | `Support\MoneyFormatter`, `Support\StoreClock`, `Support\StoreLocale` |
| Đọc SĐT người dùng nhập | `Support\Phones` |
| Gọi dịch vụ ngoài | `Support\ExternalCalls::guard()` trước lời gọi (không trong transaction) |
| Chống gửi lặp request tạo | `Application\IdempotencyStore` (ADR-014) |
| Số chứng từ liên tục | `Application\NumberSequences` (gọi trong transaction) |
| Đọc file nhân viên tải lên (xlsx/csv, Excel VN dùng `;`) | `Support\SpreadsheetRows`; xuất file: `Support\SimpleXlsx` |
| Việc hàng loạt lớn chạy nền có tiến độ | `Support\BulkRun` |
| Thao tác hàng loạt trong Admin, báo mục bị bỏ qua kèm lý do | `Http\BulkResult` (`skip()` rồi `flash()`) |
| Danh sách Admin lớn | `Support\DeferredPage`; sắp xếp theo query: `Http\ListSort`; URL quay lại giữ bộ lọc (`listUrl`): `Http\ListFilters` |
| Che SĐT/email khách theo quyền | `Support\ContactMask` |
| Xoá dữ liệu cũ bảng lớn | `Support\ChunkedPrune` |
| Cache phải giữ tới hạn (token, bản xem trước) | `Support\DurableCache`; khoá: `Support\CacheLocks` |
| Nhớ một giá trị dùng chung, xoá khi dữ liệu đổi | `Support\VersionedCache` (không dùng `Cache::remember` + `forget`: bản cũ có thể bị ghi lại sau khi xoá) |
| Xoá cache trang theo tag | `Application\PageCache\*` ([ADR-051](../../docs/19-adr/ADR-051-tagged-page-cache.md)) |
| Địa chỉ theo danh mục địa giới | `Application\Addresses` |
| URL storefront theo ngôn ngữ | Class PHP: `Support\LocalizedUrls::route()`; view Blade (theme, plugin): `vani_route()` |
| SĐT hiển thị dạng trong nước | Class PHP: `Support\Phones::display()` (Core); view Blade: `vani_phone()` |

## Backend — trong module thương mại

- Đọc dữ liệu module khác: `Contracts\*Reader` / `*Directory` (vd. `Ordering\Contracts\OrderReader`). Danh sách: `ls modules/<M>/Contracts`.
- Thao tác đơn/vận đơn/thanh toán đã có service — thêm method hoặc gọi method sẵn có thay vì viết luồng song song (vd. bulk status gọi lại `FulfillmentService::updateStatus` để COD, nhập kho, `shipment_events` chạy như thao tác đơn lẻ).
- Bộ contract test cho implementation mới: `modules/<M>/Testing/*Contract.php` ([testing §6](../../docs/17-testing/testing.md#6-contract-test-cho-plugin)).

## Frontend

Admin: bảng `@admin` ở [frontend](frontend.md). Storefront: `window.vani.*` của theme ([storefront](../../docs/14-storefront/storefront.md)).

## Chống overengineering

- Không thêm interface/abstraction cho một implementation duy nhất, trừ khi đó là extension point đã được duyệt.
- Không thêm config/flag cho hành vi chưa ai cần; không tham số "để sau này".
- Không xây trước luồng của doanh nghiệp lớn (R36) — giữ điểm mở rộng, không giữ giao diện.
- Không thêm dependency (Composer/npm) khi chưa được duyệt (R25).
