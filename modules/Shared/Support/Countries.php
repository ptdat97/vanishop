<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Collator;
use Locale;

/**
 * Mã nước ISO 3166-1 alpha-2 và tên theo ngôn ngữ (dữ liệu CLDR của ext-intl).
 */
final class Countries
{
    private const string CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ '
        .'CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO '
        .'FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE '
        .'JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO '
        .'MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW '
        .'PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM '
        .'TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';

    /** Nước không dùng mã bưu chính hoặc không bắt buộc (dữ liệu Universal Postal Union). */
    private const string NO_POSTAL_CODE = 'AE AG AO AW BF BI BJ BO BQ BS BW BZ CD CF CG CI CK CM CW DJ DM ER FJ GA GD GH GM GQ GY HK JM KI KM KN KP '
        .'LC ML MO MR MW NR NU PA QA RW SB SC SL SR SS ST SX SY TD TF TG TK TL TO TT TV UG VU YE ZW';

    /** Nước mà bưu chính cần bang/tỉnh trong địa chỉ. */
    private const string REGION_REQUIRED = 'AU BR CA CN IN MX US';

    /** Nước của cửa hàng (`vanishop.locale.country`). */
    public static function store(): string
    {
        return strtoupper((string) config('vanishop.locale.country'));
    }

    public static function exists(string $code): bool
    {
        return in_array($code, self::codes(), true);
    }

    public static function requiresPostalCode(string $code): bool
    {
        return ! in_array($code, explode(' ', self::NO_POSTAL_CODE), true);
    }

    public static function requiresRegion(string $code): bool
    {
        return in_array($code, explode(' ', self::REGION_REQUIRED), true);
    }

    /**
     * Bộ ô địa chỉ của một nước: nước cửa hàng dùng tỉnh/phường, nước khác (`international`) dùng thành phố, bang/vùng, mã bưu chính.
     *
     * @return array{international: bool, region_required: bool, postal_code_required: bool}
     */
    public static function addressFormat(string $code): array
    {
        $international = $code !== self::store();

        return [
            'international' => $international,
            'region_required' => $international && self::requiresRegion($code),
            'postal_code_required' => $international && self::requiresPostalCode($code),
        ];
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return explode(' ', self::CODES);
    }

    public static function name(string $code, ?string $locale = null): string
    {
        return (string) Locale::getDisplayRegion('-'.$code, $locale ?? app()->getLocale());
    }

    /**
     * Danh sách cho ô chọn, xếp theo tên trong ngôn ngữ đang dùng.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $names = [];
        foreach (self::codes() as $code) {
            $names[$code] = self::name($code, $locale);
        }
        (new Collator($locale))->asort($names);

        return array_map(fn (string $code, string $name): array => ['value' => $code, 'label' => $name], array_keys($names), array_values($names));
    }
}
