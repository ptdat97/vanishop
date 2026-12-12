<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Modules\Fulfillment\Contracts\ShippingCarrier;
use Modules\Tenancy\Contracts\Data\SettingDefinition;
use Modules\Tenancy\Contracts\Data\SettingGroup;
use Modules\Tenancy\Contracts\Settings;

/**
 * Cấu hình giao hàng của cửa hàng (Admin → Cài đặt → Kho & giao hàng).
 * Đọc lúc dùng — đổi có hiệu lực ngay, kể cả worker đang chạy.
 */
final class FulfillmentSettings
{
    public const string AUTO_CREATE = 'fulfillment.auto_create';

    public const string BOOKING = 'fulfillment.booking';

    public const string DEFAULT_CARRIER = 'fulfillment.default_carrier';

    public const string ADMIN_MENU = 'fulfillment.admin_menu';

    public function __construct(private readonly Settings $settings) {}

    public static function define(Settings $settings): void
    {
        $text = fn (string $key): string => "fulfillment::texts.settings.{$key}";
        $group = SettingGroup::Inventory;
        foreach ([
            new SettingDefinition('core', self::AUTO_CREATE, $text('auto_create'), 'bool', true, help: $text('auto_create_help'), group: $group),
            new SettingDefinition('core', self::BOOKING, $text('booking'), 'select', 'manual',
                options: ['manual' => $text('booking_manual'), 'on_create' => $text('booking_on_create')], help: $text('booking_help'), group: $group),
            new SettingDefinition('core', self::DEFAULT_CARRIER, $text('default_carrier'), 'select', 'manual',
                optionsFromTag: ShippingCarrier::CARRIERS_TAG, help: $text('default_carrier_help'), group: $group),
            new SettingDefinition('core', self::ADMIN_MENU, $text('admin_menu'), 'select', 'auto',
                options: ['auto' => $text('admin_menu_auto'), 'always' => $text('admin_menu_always'), 'never' => $text('admin_menu_never')], help: $text('admin_menu_help'), group: $group),
        ] as $definition) {
            $settings->define($definition);
        }
    }

    /** Tự tạo vận đơn khi đơn được xác nhận. */
    public function autoCreate(): bool
    {
        return (bool) $this->settings->get('core', self::AUTO_CREATE);
    }

    /** Đặt vận đơn ở hãng có API ngay khi tạo (`on_create`) hay khi nhân viên bấm "Đẩy lên hãng" (`manual`). */
    public function bookOnCreate(): bool
    {
        return $this->settings->get('core', self::BOOKING) === 'on_create';
    }

    /** Menu Admin "Giao hàng" (ADR-043): `auto` | `always` | `never`. */
    public function adminMenu(): string
    {
        return (string) $this->settings->get('core', self::ADMIN_MENU);
    }

    public function defaultCarrier(): string
    {
        return (string) $this->settings->get('core', self::DEFAULT_CARRIER);
    }
}
