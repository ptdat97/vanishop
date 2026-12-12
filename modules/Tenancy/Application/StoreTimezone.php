<?php

declare(strict_types=1);

namespace Modules\Tenancy\Application;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Modules\Shared\Support\StoreClock;
use Modules\Tenancy\Contracts\Data\SettingDefinition;
use Modules\Tenancy\Contracts\Data\SettingGroup;
use Modules\Tenancy\Contracts\Settings;
use Throwable;

/**
 * Múi giờ cửa hàng đặt trong Admin → Cài đặt → Cửa hàng (`core` · `locale.timezone`). Chưa đặt → `vanishop.locale.timezone`.
 * Đổi có hiệu lực ngay cho hiển thị / nhập giờ, số đơn theo tháng, kỳ báo cáo, giờ chạy lịch hằng đêm (khi
 * `APP_SCHEDULE_TIMEZONE` không đặt). Dữ liệu đã lưu (UTC) không đổi.
 */
final class StoreTimezone
{
    public static function register(Application $app, Settings $settings): void
    {
        $settings->define(new SettingDefinition(
            'core', StoreClock::TIMEZONE_SETTING, 'tenancy::texts.timezone.label', 'select',
            (string) config('vanishop.locale.timezone'),
            options: self::options(),
            help: 'tenancy::texts.timezone.help',
            group: SettingGroup::Store,
        ));

        StoreClock::useTimezoneSetting(static function (): mixed {
            try {
                return app(Settings::class)->explicit('core')[StoreClock::TIMEZONE_SETTING] ?? null;
            } catch (Throwable) {
                // Chưa có bảng `settings` (lúc cài đặt) hoặc không có ứng dụng → múi giờ mặc định trong config.
                return null;
            }
        });

        // Lịch được dựng khi cần (mỗi lần `schedule:run`): không đặt APP_SCHEDULE_TIMEZONE → theo múi giờ cửa hàng.
        $app->beforeResolving(Schedule::class, static function (): void {
            if (config('app.schedule_timezone') === null) {
                config(['app.schedule_timezone' => StoreClock::timezone()]);
            }
        });
    }

    /**
     * Mọi múi giờ IANA, nhãn kèm độ lệch hiện tại: `Asia/Ho_Chi_Minh (UTC+07:00)`.
     *
     * @return array<string, string>
     */
    private static function options(): array
    {
        $now = new DateTimeImmutable('now');
        $options = [];
        foreach (DateTimeZone::listIdentifiers() as $identifier) {
            $offset = (new DateTimeZone($identifier))->getOffset($now);
            $options[$identifier] = sprintf('%s (UTC%s%02d:%02d)', $identifier, $offset < 0 ? '-' : '+', intdiv(abs($offset), 3600), intdiv(abs($offset) % 3600, 60));
        }

        return $options;
    }
}
