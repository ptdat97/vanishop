<?php

declare(strict_types=1);

namespace Modules\Returns\Contracts;

use DateTimeImmutable;
use DateTimeInterface;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract (đọc, 0.5.19): số liệu đổi/trả cho báo cáo (plugin `vani.reports`). Tính yêu cầu tạo trong [from, to),
 * trừ yêu cầu bị từ chối hoặc đã huỷ.
 *
 * `refund_amount` ở `byVariant`, `byOrders`: đã hoàn tất → số thực hoàn chia theo dòng (không trừ phí ship khách chịu), đổi hàng
 * chỉ tính phần thừa trả lại khách; chưa hoàn tất → số dự kiến, đổi hàng tính 0.
 */
#[PluginApi]
interface ReturnStatistics
{
    public const int MAX_BATCH = 1000;

    /**
     * Số lượng trả và tiền hoàn theo SKU, số lượng giảm dần.
     *
     * @return list<array{variant_id: int, quantity: int, refund_amount: int}>
     */
    public function byVariant(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Số yêu cầu và số lượng theo lý do (nhãn theo ngôn ngữ hiện tại), số yêu cầu giảm dần. `store_fault` (0.5.31) = lý
     * do "lỗi do cửa hàng"; `store_shipping_fee` = tổng phí ship trả hàng cửa hàng chịu của các yêu cầu đã hoàn tất.
     *
     * @return list<array{reason_code: string, label: string, store_fault: bool, requests: int, quantity: int, store_shipping_fee: int}>
     */
    public function byReason(DateTimeImmutable $from, DateTimeImmutable $to): array;

    /**
     * Đổi/trả theo đơn gốc (0.5.95 — lợi nhuận sau trả hàng theo kỳ bán của đơn, reference-parity L43): mọi yêu cầu của các
     * đơn này, trừ yêu cầu bị từ chối hoặc đã huỷ, bất kể tạo lúc nào. `restocked` = dòng đã nhập lại kho;
     * `restocked_bp` = phần giá trị đã nhập lại (phần vạn, dưới 10.000 khi set hỏng một phần — ADR-059). `store_shipping_fee` = phí ship trả hàng cửa hàng chịu của yêu cầu đã hoàn tất.
     *
     * @param  list<int>  $orderIds
     * @return array<int, array{store_shipping_fee: int, lines: list<array{order_line_id: int, quantity: int, refund_amount: int, restocked: bool, restocked_bp: int}>}> order id => số liệu (đơn không có yêu cầu thì không có mặt)
     */
    public function byOrders(array $orderIds): array;

    /**
     * Yêu cầu đã hoàn tất theo đơn gốc, cùng dữ liệu với event `ReturnResolved` — cho plugin đối chiếu khi event bị mất
     * (điểm thưởng, chứng từ điều chỉnh). Thứ tự theo id yêu cầu. `resolved_at`: ISO-8601.
     *
     * @param  list<int>  $orderIds
     * @return array<int, list<array{return_id: int, refunded_amount: int, replacement_order_id: ?int, resolved_at: ?string, lines: list<array{order_line_id: int, quantity: int, refund_amount: int}>}>> order id => yêu cầu (đơn không có thì không có mặt)
     */
    public function resolvedByOrders(array $orderIds): array;

    /**
     * Yêu cầu đổi/trả tạo trong [from, to), id tăng dần, theo lô (keyset: gọi lại với `afterId` = `return_id` cuối của lô
     * trước) — cho plugin đối chiếu khi mất event `ReturnRequested`. Gồm cả yêu cầu đã huỷ hoặc bị từ chối sau đó.
     * `requested_at`: ISO-8601.
     *
     * @return list<array{return_id: int, order_id: int, requested_at: string}> tối đa `min($limit, MAX_BATCH)` yêu cầu
     */
    public function requestedBetween(DateTimeInterface $from, DateTimeInterface $to, int $afterId = 0, int $limit = 500): array;
}
