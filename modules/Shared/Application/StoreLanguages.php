<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

use Illuminate\Contracts\Foundation\Application;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\InstalledLocales;
use Modules\Shared\Support\StoreLocale;
use Throwable;

/**
 * Bật/tắt từng ngôn ngữ đã cài trong Admin → Cài đặt → Cửa hàng (`core` · `locale.enabled.<mã>`). Ngôn ngữ mặc định luôn bật.
 */
final class StoreLanguages
{
    public const string SETTING = 'locale.enabled.';

    public static function register(Application $app, Settings $settings): void
    {
        $initial = (array) config('vanishop.locale.supported', []);
        foreach (array_diff(InstalledLocales::codes(), [StoreLocale::default()]) as $code) {
            $settings->define(new SettingDefinition(
                'core', self::SETTING.$code, 'shared::texts.languages.label', 'bool', in_array($code, $initial, true),
                help: 'shared::texts.languages.help', group: SettingGroup::Store,
            ));
        }

        InstalledLocales::useChoices(static function () use ($app): ?array {
            // Lúc khởi động, provider khai route và cấu hình cho mọi ngôn ngữ đã cài; không đọc cấu hình trong DB.
            if (! $app->isBooted()) {
                return null;
            }
            try {
                $choices = [];
                foreach (app(Settings::class)->explicit('core') as $key => $value) {
                    if (str_starts_with($key, self::SETTING)) {
                        $choices[substr($key, strlen(self::SETTING))] = (bool) $value;
                    }
                }

                return $choices;
            } catch (Throwable) {
                // Chưa có bảng `settings` (lúc cài đặt) → theo config.
                return [];
            }
        });
    }
}
