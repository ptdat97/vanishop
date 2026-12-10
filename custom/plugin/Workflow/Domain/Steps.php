<?php

declare(strict_types=1);

namespace Plugin\Workflow\Domain;

/**
 * Hành động "Thì" (spec §5). `needs`: đối tượng bắt buộc — thiếu thì bước bị bỏ qua và ghi lý do vào lượt chạy
 * (đơn không gắn khách). `notify` cần khách hoặc đơn.
 */
final class Steps
{
    public const string NOTIFY = 'notify';

    public const string ISSUE_VOUCHER = 'issue_voucher';

    public const string TAG = 'tag';

    public const string UNTAG = 'untag';

    public const string ASSIGN_GROUP = 'assign_group';

    public const string CUSTOMER_NOTE = 'customer_note';

    public const string ORDER_NOTE = 'order_note';

    public const string WAIT = 'wait';

    public const int MIN_WAIT_HOURS = 1;

    public const int MAX_WAIT_HOURS = 90 * 24;

    /** @var array<string, string|null> loại bước => đối tượng cần (`any` = khách hoặc đơn) */
    public const array NEEDS = [
        self::NOTIFY => 'any',
        self::ISSUE_VOUCHER => Triggers::CUSTOMER,
        self::TAG => Triggers::CUSTOMER,
        self::UNTAG => Triggers::CUSTOMER,
        self::ASSIGN_GROUP => Triggers::CUSTOMER,
        self::CUSTOMER_NOTE => Triggers::CUSTOMER,
        self::ORDER_NOTE => Triggers::ORDER,
        self::WAIT => null,
    ];

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_keys(self::NEEDS);
    }

    /** Bước dùng được với sự kiện (sự kiện có thể cung cấp đối tượng bước cần). */
    public static function allowed(string $type, string $trigger): bool
    {
        if (! array_key_exists($type, self::NEEDS)) {
            return false;
        }
        $needs = self::NEEDS[$type];

        return $needs === null
            || ($needs === 'any' ? Triggers::provides($trigger, Triggers::CUSTOMER) || Triggers::provides($trigger, Triggers::ORDER) : Triggers::provides($trigger, $needs));
    }

    /** Mã loại tin của bước "Gửi tin" (spec §7.4): theo ULID của bước, không đổi khi sắp xếp lại. */
    public static function notificationType(string $stepId): string
    {
        return 'vani_workflow_'.strtolower($stepId);
    }

    /** Lược SĐT, email khỏi thông báo lỗi trước khi lưu (spec §11). */
    public static function redact(string $message): string
    {
        $message = (string) preg_replace('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '[email]', $message);
        $message = (string) preg_replace('/\+?\d[\d .-]{7,}\d/', '[phone]', $message);

        return mb_substr($message, 0, 500);
    }
}
