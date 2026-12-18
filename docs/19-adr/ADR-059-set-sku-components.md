# ADR-059 — Set bán một SKU, tồn kho theo SKU thành phần

- Trạng thái: **Accepted** (2026-12-18) · Người quyết định: Owner
- Liên quan: R14 (giữ hàng atomic), R15 (đơn là snapshot), [ADR-047](ADR-047-backorder-incoming-stock.md) (đặt trước), [inventory §2](../08-inventory/inventory.md), plugin `vani.bundles` (combo giảm giá, giữ nguyên).

## Context

Cửa hàng bán set đồ nhiều món nhưng khách chỉ mua một SKU với một giá. `vani.bundles` là khuyến mãi: giỏ và đơn có từng món, giảm % khi đủ bộ, khách bỏ bớt được. Nó không có khái niệm SKU của set.

## Problem

SKU khách mua và SKU nằm trong kho phải khác nhau mà tồn, đơn, vận đơn và đổi trả vẫn đúng.

## Decision

1. **Set là SKU thường có thành phần.** `variant_components` gắn món và số lượng vào **từng biến thể** (set cỡ M gồm áo M, váy M, túi). Giá, ảnh, SEO, khuyến mãi, tìm kiếm dùng như mọi SKU. Món thuộc sản phẩm khác; set chỉ một cấp.
2. **Set không có tồn riêng.** Tồn bán được là số bộ đóng được **trọn ở một kho**, cộng qua các kho; món ngừng bán thì bằng 0. SKU đã có lịch sử kho không chuyển thành set được.
3. **Giữ hàng theo món.** `ReservationLine::$components` mang thành phần; `stock_reservations.variant_id` là món, `set_variant_id` là set khách mua. Set giữ trước SKU lẻ trong cùng đơn.
4. **Đơn chụp thành phần** vào `order_line_components`, đọc một lần cho cả giữ hàng lẫn dòng đơn. Huỷ, đổi cỡ, giữ lại hàng dùng bản chụp, không đọc cấu hình hiện tại.
5. **Tiền chỉ nằm ở dòng set.** Bản chụp giữ giá niêm yết từng món (`list_amount`) làm trọng số chia tiền khi cần.
6. **Nằm trong Core**, không phải plugin: tắt plugin mà set vẫn bán sẽ làm kho không trừ món.
7. Bản đầu chỉ nhận trả nguyên set.

## Alternatives

- **Dòng đơn con cho từng món**: mọi nơi cộng `order_lines` (doanh thu, khuyến mãi, hoá đơn, đổi trả) phải biết bỏ qua dòng con; sót một nơi là tính tiền hai lần. Loại.
- **Mở rộng `vani.bundles`**: khuyến mãi không thể biến nhiều dòng thành một SKU. Loại.
- **Set có tồn riêng (đóng sẵn)**: phải chuyển tồn bằng tay giữa set và món. Vẫn làm được bằng sản phẩm thường, không cần tính năng này.
- **Khách tự chọn cỡ từng món**: dùng combo của `vani.bundles`.

## Consequences

- (+) Một nguồn tồn duy nhất cho món, bán lẻ hay bán theo set đều không vượt tồn.
- (−) Đọc tồn thêm một truy vấn; mỗi lần tồn đổi thêm một truy vấn tìm set chứa món đó.
- (−) Vận đơn, hàng hoàn, đổi trả và phiếu đóng gói phải đọc thành phần. Tiến độ: [§6b L118](../20-roadmap/reference-parity-refactor.md).

## Trade-offs

Không gom món từ nhiều kho cho một bộ: có thể báo hết set dù tổng tồn đủ, đổi lại mỗi bộ luôn đi trong một kiện.
