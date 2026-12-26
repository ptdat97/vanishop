<?php

declare(strict_types=1);

namespace Modules\Ordering\Domain;

use Modules\Ordering\Contracts\Data\OrderStatus;

/**
 * Quy tắc thao tác trên đơn ngoài bảng chuyển trạng thái.
 */
final class OrderPolicy
{
    /**
     * Xác nhận đơn: đơn chờ xác nhận, và không còn chờ tiền trả trước. Đơn chuyển khoản/online chưa trả được xác nhận khi
     * ghi nhận đã nhận tiền; xác nhận trước thì vận đơn đi với tiền thu hộ bằng 0. Đơn 0 đồng không có gì phải chờ.
     */
    public static function canConfirm(OrderStatus $status, string $paymentStatus, int $totalAmount): bool
    {
        return OrderStateMachine::can($status, OrderStatus::Confirmed) && ! self::awaitsPrepayment($paymentStatus, $totalAmount);
    }

    public static function awaitsPrepayment(string $paymentStatus, int $totalAmount): bool
    {
        return $totalAmount > 0 && in_array($paymentStatus, ['unpaid', 'failed'], true);
    }

    /** Khách tự huỷ: hàng chưa rời kho (vận đơn đã tạo nhưng chưa lấy hàng vẫn huỷ được). */
    public static function customerCanCancel(OrderStatus $status, string $fulfillmentStatus): bool
    {
        return in_array($status, [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Processing], true)
            && in_array($fulfillmentStatus, ['unfulfilled', 'allocated'], true);
    }

    /**
     * Nhân viên hoàn tất đơn sớm (0.3.98) — không chờ hết hạn đổi trả: đơn đang xử lý, đã giao hết, không có yêu cầu đổi/trả
     * đang mở. Đổi trả không phụ thuộc trạng thái này (tính theo ngày giao).
     */
    public static function staffCanComplete(OrderStatus $status, string $fulfillmentStatus, string $returnStatus): bool
    {
        return OrderStateMachine::can($status, OrderStatus::Completed) && $fulfillmentStatus === 'delivered'
            && ! in_array($returnStatus, ['requested', 'in_progress'], true);
    }

    /** Nhân viên huỷ: theo state machine, khi hàng chưa rời kho hoặc đã bị hoàn về. */
    public static function staffCanCancel(OrderStatus $status, string $fulfillmentStatus): bool
    {
        return OrderStateMachine::can($status, OrderStatus::Cancelled) && in_array($fulfillmentStatus, ['unfulfilled', 'allocated', 'returned_to_sender'], true);
    }

    /**
     * Huỷ một phần (nhân viên, 0.3.18): đơn đã xác nhận/đang xử lý, hàng chưa rời kho; tiền ở trạng thái điều chỉnh được —
     * COD chờ thu (giảm số thu hộ) hoặc đã thu (hoàn phần huỷ). Thanh toán online chưa trả: link đã cấp mang số tiền cũ → không.
     */
    public static function staffCanCancelLines(OrderStatus $status, string $fulfillmentStatus, string $paymentStatus): bool
    {
        return in_array($status, [OrderStatus::Confirmed, OrderStatus::Processing], true)
            && in_array($fulfillmentStatus, ['unfulfilled', 'allocated'], true)
            && in_array($paymentStatus, ['cod_pending', 'paid', 'partially_refunded'], true);
    }

    /** Bỏ phần hàng hoàn về khi kiện khác đã giao: tiền phải còn điều chỉnh được (COD chờ thu, hoặc đã thu thì hoàn). */
    public static function canCancelUndelivered(OrderStatus $status, string $fulfillmentStatus, string $paymentStatus): bool
    {
        return $status === OrderStatus::Processing && $fulfillmentStatus === 'partially_shipped'
            && in_array($paymentStatus, ['cod_pending', 'cod_collected', 'paid', 'partially_refunded'], true);
    }

    /**
     * Sửa phần tiền của đơn trước khi giao (L117): còn mở, hàng chưa rời kho, trong nước. COD chờ thu → sửa số thu hộ; đã thu →
     * thu thêm khi giao hoặc hoàn lại. Online chưa trả: link đã cấp mang số tiền cũ → không.
     */
    public static function staffCanChangeAmounts(OrderStatus $status, string $fulfillmentStatus, string $paymentStatus, bool $international): bool
    {
        return ! $international && self::canChangeAddress($status, $fulfillmentStatus)
            && in_array($paymentStatus, ['cod_pending', 'paid', 'partially_refunded'], true);
    }

    /** Đổi địa chỉ giao: hàng chưa rời kho, đơn còn mở. Vận đơn đã đặt ở hãng: Fulfillment từ chối. */
    public static function canChangeAddress(OrderStatus $status, string $fulfillmentStatus): bool
    {
        return in_array($status, [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Processing], true)
            && in_array($fulfillmentStatus, ['unfulfilled', 'allocated'], true);
    }

    /**
     * Đổi size/màu cùng mẫu (L41): như đổi địa chỉ — đơn còn mở, hàng chưa rời kho. Tổng tiền không đổi nên không phụ
     * thuộc trạng thái thanh toán. Vận đơn nháp/đã đặt ở hãng được huỷ và tạo lại.
     */
    public static function staffCanChangeVariant(OrderStatus $status, string $fulfillmentStatus): bool
    {
        return self::canChangeAddress($status, $fulfillmentStatus);
    }
}
