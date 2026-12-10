<?php

declare(strict_types=1);

namespace Plugin\Workflow\Domain;

/**
 * Sự kiện "Khi" (spec §3) và đối tượng mỗi sự kiện cung cấp. Mã ổn định: lưu trong luật.
 */
final class Triggers
{
    public const string ORDER = 'order';

    public const string CUSTOMER = 'customer';

    public const string SHIPMENT = 'shipment';

    public const string ORDER_PLACED = 'order_placed';

    public const string ORDER_CONFIRMED = 'order_confirmed';

    public const string PAYMENT_CAPTURED = 'payment_captured';

    public const string ORDER_DELIVERED = 'order_delivered';

    public const string SHIPMENT_STATUS_CHANGED = 'shipment_status_changed';

    public const string ORDER_COMPLETED = 'order_completed';

    public const string ORDER_CANCELLED = 'order_cancelled';

    public const string CUSTOMER_REGISTERED = 'customer_registered';

    public const string RETURN_REQUESTED = 'return_requested';

    public const string RETURN_RESOLVED = 'return_resolved';

    /** @var array<string, list<string>> sự kiện => đối tượng */
    public const array SUBJECTS = [
        self::ORDER_PLACED => [self::ORDER, self::CUSTOMER],
        self::ORDER_CONFIRMED => [self::ORDER, self::CUSTOMER],
        self::PAYMENT_CAPTURED => [self::ORDER, self::CUSTOMER],
        self::ORDER_DELIVERED => [self::ORDER, self::CUSTOMER],
        self::SHIPMENT_STATUS_CHANGED => [self::ORDER, self::CUSTOMER, self::SHIPMENT],
        self::ORDER_COMPLETED => [self::ORDER, self::CUSTOMER],
        self::ORDER_CANCELLED => [self::ORDER, self::CUSTOMER],
        self::CUSTOMER_REGISTERED => [self::CUSTOMER],
        self::RETURN_REQUESTED => [self::ORDER, self::CUSTOMER],
        self::RETURN_RESOLVED => [self::ORDER, self::CUSTOMER],
    ];

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::SUBJECTS);
    }

    public static function provides(string $trigger, string $subject): bool
    {
        return in_array($subject, self::SUBJECTS[$trigger] ?? [], true);
    }

    /**
     * Đơn của sự kiện phải "còn đứng": kiểm lại khi hết hạn chờ. Đơn đã huỷ hoặc đã trả hết thì luật dừng — trừ sự kiện
     * chính là huỷ / đổi trả (spec §5 "Chờ", tiêu chí 2).
     */
    public static function requiresStandingOrder(string $trigger): bool
    {
        return self::provides($trigger, self::ORDER)
            && ! in_array($trigger, [self::ORDER_CANCELLED, self::RETURN_REQUESTED, self::RETURN_RESOLVED], true);
    }
}
