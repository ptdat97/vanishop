<?php

declare(strict_types=1);

namespace Modules\Notification\Application;

use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\Settings;

/**
 * Email nhân viên nhận tin báo việc mới, mỗi việc một danh sách vì người lo đơn, kho và kế toán thường khác nhau
 * (Admin → Cài đặt → Đơn hàng & đổi trả, Tồn kho). Để trống = không báo.
 */
final class StaffAlertSettings
{
    public const string NEW_ORDER_EMAILS = 'orders.new_order_emails';

    public const string RETURN_EMAILS = 'orders.return_request_emails';

    public const string REFUND_EMAILS = 'orders.refund_payout_emails';

    public const string LOW_STOCK_EMAILS = 'inventory.low_stock_emails';

    /** Cấu hình => [khoá chữ, nhóm] */
    private const array LISTS = [
        self::NEW_ORDER_EMAILS => ['new_order_emails', SettingGroup::Orders],
        self::RETURN_EMAILS => ['return_request_emails', SettingGroup::Orders],
        self::REFUND_EMAILS => ['refund_payout_emails', SettingGroup::Orders],
        self::LOW_STOCK_EMAILS => ['low_stock_emails', SettingGroup::Inventory],
    ];

    /** Tối đa 10 địa chỉ, cách nhau bằng dấu phẩy, chấm phẩy hoặc khoảng trắng. */
    private const string LIST_PATTERN = '/^[^\s,;@]+@[^\s,;@]+\.[^\s,;@]+(?:[\s,;]+[^\s,;@]+@[^\s,;@]+\.[^\s,;@]+){0,9}$/';

    public function __construct(private readonly Settings $settings) {}

    public static function define(Settings $settings): void
    {
        foreach (self::LISTS as $key => [$text, $group]) {
            $settings->define(new SettingDefinition(
                'core', $key, "notification::texts.staff_alerts.{$text}", 'string', '',
                help: "notification::texts.staff_alerts.{$text}_help", rules: ['max:500', 'regex:'.self::LIST_PATTERN], group: $group,
            ));
        }
    }

    /**
     * @param  self::*_EMAILS  $key
     * @return list<string> chữ thường, không trùng
     */
    public function emails(string $key): array
    {
        $emails = preg_split('/[\s,;]+/', mb_strtolower((string) $this->settings->get('core', $key)), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($emails === false ? [] : $emails));
    }
}
