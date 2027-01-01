<?php

declare(strict_types=1);

namespace Modules\Ordering\Contracts;

use Modules\Ordering\Contracts\Data\OrderStatus;

/**
 * Cổng duy nhất đổi trạng thái đơn. Mỗi lần: khoá dòng orders, kiểm tra state machine, ghi order_events,
 * phát event sau commit. Chuyển sang trạng thái đang có → no-op (trả false).
 *
 * @param  string  $source  customer | staff | system | gateway:<code> | integration:<client> | carrier
 */
interface OrderTransitions
{
    /**
     * @throws OrderTransitionRejected
     */
    public function transition(int $orderId, OrderStatus $to, string $reason, string $source, ?string $reasonCode = null): bool;

    public function can(int $orderId, OrderStatus $to): bool;

    /**
     * Cập nhật chiều thanh toán (payment_status) — gọi bởi Payment. Ghi order_events.
     */
    public function setPaymentStatus(int $orderId, string $paymentStatus, string $reason, string $source): void;

    /**
     * Đổi cách thanh toán của đơn (khách chuyển sang trả khi nhận hàng, hoặc tiền chuyển khoản về sau đó) — gọi bởi Payment.
     * Ghi order_events.
     */
    public function setPaymentMethod(int $orderId, string $paymentMethod, string $reason, string $source): void;

    /**
     * Phần đơn đã trả trước còn phải thu thêm khi giao (tổng đơn tăng sau khi trả, L117), 0 = không còn — gọi bởi Payment.
     */
    public function setSupplementDue(int $orderId, int $amount): void;

    /**
     * Cập nhật chiều giao hàng (fulfillment_status, tính từ các shipment) — gọi bởi Fulfillment. Ghi order_events.
     */
    public function setFulfillmentStatus(int $orderId, string $fulfillmentStatus, string $reason, string $source): void;

    /**
     * Ghi sự cố giao hàng đang mở của đơn (`booking_failed` | `failed_attempt` | `returning` | `returned`), null = hết sự cố — gọi bởi
     * Fulfillment khi vận đơn đổi trạng thái. Đơn có sự cố vào hàng đợi "Sự cố giao hàng" của Admin. Ghi order_events.
     */
    public function setDeliveryIssue(int $orderId, ?string $deliveryIssue, string $reason, string $source): void;

    /**
     * Cập nhật chiều đổi/trả (return_status) — gọi bởi Returns. Ghi order_events.
     */
    public function setReturnStatus(int $orderId, string $returnStatus, string $reason, string $source): void;

    /**
     * Khoá dòng đơn (FOR UPDATE) trong transaction của module khác — tuần tự hoá thao tác theo đơn
     * (vd. tạo yêu cầu trả hàng: tổng trả không vượt số đã giao).
     */
    public function lock(int $orderId): void;
}
