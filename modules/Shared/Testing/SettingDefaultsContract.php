<?php

declare(strict_types=1);

namespace Modules\Shared\Testing;

use Closure;
use Modules\Shared\Contracts\SettingDefaults;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\Countries;

/**
 * Contract test cho SettingDefaults: mã nước hợp lệ; giá trị ổn định, không rỗng; đọc được qua `Settings` ở đúng nước, không áp cho
 * nước khác, và nhường giá trị Admin đã đặt. Plugin phải đang bật.
 *
 *   SettingDefaultsContract::define('vani.sample', fn () => app(SampleDefaults::class));
 */
final class SettingDefaultsContract
{
    /**
     * @param  Closure(): SettingDefaults  $defaults
     */
    public static function define(string $label, Closure $defaults): void
    {
        describe("SettingDefaults contract: {$label}", function () use ($defaults): void {
            it('mã nước hợp lệ; giá trị ổn định và không rỗng', function () use ($defaults): void {
                expect(Countries::exists($defaults()->countryCode()))->toBeTrue()
                    ->and($defaults()->defaults())->not->toBeEmpty()->toBe($defaults()->defaults())
                    ->and(array_filter($defaults()->defaults(), is_null(...)))->toBe([]);
            });

            it('có hiệu lực ở đúng nước, nhường giá trị Admin đã đặt', function () use ($defaults): void {
                config(['vanishop.locale.country' => $defaults()->countryCode()]);
                $settings = app(Settings::class);
                foreach ($defaults()->defaults() as $key => $value) {
                    expect($settings->get('core', $key))->toBe($value);
                    $settings->set('core', $key, ['admin' => true]);
                    expect($settings->get('core', $key))->toBe(['admin' => true]);
                    $settings->forget('core', $key);
                    config(['vanishop.locale.country' => $defaults()->countryCode() === 'US' ? 'FR' : 'US']);
                    expect($settings->get('core', $key))->not->toBe($value);
                    config(['vanishop.locale.country' => $defaults()->countryCode()]);
                }
            });
        });
    }
}
