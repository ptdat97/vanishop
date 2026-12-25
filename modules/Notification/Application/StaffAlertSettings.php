<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\Settings;

/**
 * Email nhân viên nhận tin báo đơn mới (Admin → Cài đặt → Đơn hàng & đổi trả, L153). Để trống = không báo.
 */
final class StaffAlertSettings
{
    public const string NEW_ORDER_EMAILS = 'orders.new_order_emails';

    /** Tối đa 10 địa chỉ, cách nhau bằng dấu phẩy, chấm phẩy hoặc khoảng trắng. */
    private const string LIST_PATTERN = '/^[^\s,;@]+@[^\s,;@]+\.[^\s,;@]+(?:[\s,;]+[^\s,;@]+@[^\s,;@]+\.[^\s,;@]+){0,9}$/';

    public function __construct(private readonly Settings $settings) {}

    public static function define(Settings $settings): void
    {
        $settings->define(new SettingDefinition(
            'core', self::NEW_ORDER_EMAILS, 'notification::texts.staff_alerts.new_order_emails', 'string', '',
            help: 'notification::texts.staff_alerts.new_order_emails_help', rules: ['max:500', 'regex:'.self::LIST_PATTERN], group: SettingGroup::Orders,
        ));
    }

    /**
     * @return list<string> chữ thường, không trùng
     */
    public function newOrderEmails(): array
    {
        $emails = preg_split('/[\s,;]+/', mb_strtolower((string) $this->settings->get('core', self::NEW_ORDER_EMAILS)), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($emails === false ? [] : $emails));
    }
}
