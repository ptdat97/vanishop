<?php

namespace Tests\Support\SampleMarket;

use Illuminate\Contracts\Foundation\Application;
use Modules\Checkout\Contracts\TaxCalculator;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Contracts\Extensions;
use Modules\Shared\Contracts\AddressDirectory;
use Modules\Shared\Contracts\PhoneNumberPolicy;
use Modules\Shared\Contracts\SettingDefaults;

/**
 * Thị trường Việt Nam thu gọn cho test Core. Plugin thị trường thật ở repo vanishop-plugins (ADR-064), test Core không được
 * dựa vào chúng (ADR-063 mục 3). Có plugin thật trong mã nguồn (test của repo plugin) thì bản mẫu tương ứng không nạp.
 */
final class SampleMarket
{
    /** @var array<string, array{string, class-string}> plugin thật => [tag, bản mẫu] */
    private const array STAND_INS = [
        'vani.provinces-vn' => [AddressDirectory::TAG, SampleAddressDirectory::class],
        'vani.tax-vn-vat' => [TaxCalculator::TAG, SampleInclusiveTax::class],
        'vani.phone-vn' => [PhoneNumberPolicy::TAG, SamplePhonePolicy::class],
        'vani.compliance-vn' => [SettingDefaults::TAG, SampleSettingDefaults::class],
    ];

    /** Plugin thị trường thật mà bản mẫu đứng thay. */
    public static function replacedBy(string $plugin): bool
    {
        return isset(self::STAND_INS[$plugin]);
    }

    public static function register(Application $app): void
    {
        $manifests = $app->make(ManifestRepository::class);
        foreach (self::STAND_INS as $plugin => [$tag, $standIn]) {
            if ($manifests->find($plugin) === null) {
                $app->make(Extensions::class)->tag([$standIn], $tag);
            }
        }
    }

    /** Như cửa hàng đã tắt các plugin thị trường: bản mẫu thuộc về một plugin không bật nên hết hiệu lực. */
    public static function disable(Application $app): void
    {
        foreach (self::STAND_INS as [$tag, $standIn]) {
            $app->make(Extensions::class)->contribute($tag, $standIn, 'fixture.disabled-market');
        }
    }
}
