# ADR-012 — Order Snapshot

- Trạng thái: Accepted · Ngày: 2026-09-28 · **Sửa đổi 2026-12-25**: được sửa đơn trước khi hàng rời kho (mục cuối)

## Context
Catalog, giá, khuyến mãi, địa chỉ khách thay đổi theo thời gian; đơn là chứng từ pháp lý/kế toán.

## Problem
Đơn join ngược catalog sẽ hiển thị sai giá/tên khi dữ liệu nguồn đổi hoặc bị xoá.

## Decision
- Order là **bản ghi bất biến**: snapshot tên, SKU, variant, giá, thuế, giảm giá, khuyến mãi, địa chỉ, khách hàng, vận chuyển ([order](../09-order/order.md)).
- Chỉ trạng thái (qua state machine), địa chỉ trước fulfillment, ghi chú, `meta` được thay đổi, và mọi thay đổi đều có `order_events`.
- Thay đổi dòng/giá bằng huỷ một phần, đổi hàng, hoàn tiền.

## Alternatives
- Tham chiếu động tới catalog: gọn dữ liệu nhưng sai về nghiệp vụ.
- Event sourcing toàn phần: quá nặng so với nhu cầu.

## Consequences
- (+) Chứng từ chính xác; hoá đơn, đổi trả, báo cáo đúng lịch sử.
- (−) Dữ liệu trùng lặp; sửa lỗi nhập liệu sau khi đặt phải qua quy trình.

## Trade-offs
Tốn dung lượng để đổi lấy tính đúng đắn.

## Sửa đổi 2026-12-25 (Owner, L117): sửa đơn trước khi hàng rời kho

Khách nhắn thêm hàng hay đổi ý trước khi giao là việc hằng ngày; huỷ rồi tạo lại đơn mất lịch sử, suất giá và mã giảm giá. Nay nhân viên được sửa thẳng trên đơn phí giao, số lượng, dòng hàng và mẫu, **khi hàng chưa rời kho**. Hàng đã rời kho vẫn chỉ đổi trả hoặc hoàn tiền.

- Một đơn, một lần thu tiền. Tổng tăng: COD chờ thu thì tăng tiền thu hộ, đơn đã trả thì thu phần thiếu khi giao. Tổng giảm: trừ tiền thu hộ, phần đã thu thì hoàn. Online chưa trả và đơn quốc tế: chưa sửa được.
- Snapshot của phần không sửa giữ nguyên: hàng cũ giữ giá và ưu đãi; hàng thêm hoặc mẫu mới tính giá bán lúc sửa.
- Mỗi lần sửa có lý do, `order_events`, `order_adjustments` và audit. Tổng tăng thì nhân viên phải ghi nhận khách đã đồng ý.

Quy tắc chi tiết và phần đã làm: [order §2](../09-order/order.md#2-order-là-bản-ghi-nghiệp-vụ-bất-biến).
