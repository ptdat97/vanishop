<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts;

use DateTimeInterface;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\Data\PriceBreakdown;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract: đọc đơn (snapshot).
 */
#[PluginApi]
interface OrderReader
{
    public function find(int $orderId): ?OrderData;

    public function findByPublicId(string $publicId): ?OrderData;

    public function findByNumber(string $number): ?OrderData;

    /**
     * Số đơn theo lô (danh sách Admin của module khác: vận đơn, thanh toán, đổi trả — tránh tra từng dòng).
     *
     * @param  list<int>  $orderIds
     * @return array<int, string> order id => số đơn (id không tồn tại thì không có mặt)
     */
    public function numbers(array $orderIds): array;

    /**
     * @return list<OrderLineData>
     */
    public function lines(int $orderId): array;

    /**
     * Dòng đơn theo lô (0.5.90 — đồng bộ/xuất nhiều đơn không tra từng đơn). Một truy vấn cho cả lô.
     *
     * @param  list<int>  $orderIds
     * @return array<int, list<OrderLineData>> order id => dòng theo id tăng dần (đơn không tồn tại thì không có mặt)
     */
    public function linesOf(array $orderIds): array;

    /**
     * Khách đã từng đặt đơn (không tính đơn đã huỷ) chưa — dùng cho rule "đơn đầu tiên".
     */
    public function customerHasPlacedOrder(int $customerId): bool;

    /**
     * Id mọi đơn của một khách (kể cả đơn huỷ) — 0.5.30, để module/plugin xoá dữ liệu cá nhân gắn với đơn khi khách bị ẩn
     * danh hoá (vd. ảnh đổi trả).
     *
     * @return list<int>
     */
    public function customerOrderIds(int $customerId): array;

    /**
     * Thống kê đơn (không tính đơn đã huỷ) của một khách. Đơn thay thế khi đổi hàng không tính vào số đơn và ngày mua
     * đầu/cuối; tiền khách bù chênh vẫn cộng vào `total_spent`. `total_spent` chỉ cộng đơn dùng tiền tệ của cửa hàng (ADR-061).
     *
     * @return array{orders_count: int, total_spent: int, first_order_at: ?string, last_order_at: ?string}
     */
    public function customerStats(int $customerId): array;

    /**
     * Lịch sử nhận hàng theo số điện thoại (cả khách vãng lai, 0.3.96) — đánh giá rủi ro đơn COD: đơn đã giao hết, đơn bị
     * hoàn về, đơn đã huỷ, tổng số đơn. `$exceptOrderId`: bỏ đơn đang xét. SĐT không hợp lệ → toàn 0.
     *
     * @return array{orders: int, delivered: int, returned_to_sender: int, cancelled: int}
     */
    public function deliveryHistory(string $phone, ?int $exceptOrderId = null): array;

    /**
     * Các lần huỷ một phần của đơn (đọc, 0.3.21): theo thứ tự thời gian.
     *
     * `amount` = tổng đơn giảm ròng (đã trừ `promotion_clawback` — khuyến mãi thu hồi khi khách bớt hàng, 0.3.31).
     *
     * @return list<array{cancellation_id: string, reason: string, amount: int, promotion_clawback: int, lines: list<array{order_line_id: int, variant_id: int, quantity: int, amount: int}>}>
     */
    public function cancellations(int $orderId): array;

    /**
     * Các lần đổi hàng đã đặt sang mẫu khác trước khi giao (L117), theo thứ tự thời gian.
     *
     * `amount` = tiền của phần đổi đi, đã trừ giảm giá của nó; `added_amount` = tiền của mẫu mới; `promotion_clawback` = ưu đãi
     * của hàng còn lại bị thu hồi. Tổng đơn đổi `added_amount − amount + promotion_clawback`.
     *
     * @return list<array{change_id: string, reason: string, order_line_id: int, variant_id: int, new_order_line_id: int, new_variant_id: int, quantity: int, amount: int, added_amount: int, promotion_clawback: int}>
     */
    public function replacements(int $orderId): array;

    /**
     * Tầng giá của đơn (0.3.37): niêm yết, giảm giá bán, khuyến mãi, mã giảm giá, phí giao, thuế — từ snapshot.
     */
    public function priceBreakdown(int $orderId): ?PriceBreakdown;

    /**
     * Tầng giá theo lô (0.5.90): ba truy vấn cho cả lô (đơn, dòng, điều chỉnh).
     *
     * @param  list<int>  $orderIds
     * @return array<int, PriceBreakdown> order id => tầng giá (đơn không tồn tại thì không có mặt)
     */
    public function priceBreakdowns(array $orderIds): array;

    /**
     * Đơn thay đổi sau một mốc, theo thứ tự (updated_at, id) tăng dần — cho đồng bộ kéo (keyset pagination).
     * Trang sau: truyền updated_at + id của đơn cuối trang trước.
     *
     * @return list<OrderData>
     */
    public function changedSince(?DateTimeInterface $since, ?int $afterId, int $limit): array;

    /**
     * Lần gần nhất đơn được xác nhận, giao thành công, hoàn tất, huỷ — cùng thời điểm Core phát `OrderConfirmed`,
     * `OrderDelivered`, `OrderCompleted`, `OrderCancelled`, cho plugin đối chiếu khi mất event. `at`: ISO-8601; mốc chưa xảy
     * ra thì không có mặt. Một truy vấn cho cả lô.
     *
     * @param  list<int>  $orderIds
     * @return array<int, array{confirmed?: array{at: string, reason: string}, delivered?: array{at: string, reason: string}, completed?: array{at: string, reason: string}, cancelled?: array{at: string, reason: string}}> order id => mốc (đơn chưa có mốc nào thì không có mặt)
     */
    public function milestones(array $orderIds): array;
}
