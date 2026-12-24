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
