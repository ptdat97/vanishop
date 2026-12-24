<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Collator;
use Modules\Shared\Domain\Money\Currency;
use ResourceBundle;

/**
 * Tên tiền tệ theo ngôn ngữ (dữ liệu CLDR của ext-intl); chưa có tên thì in mã.
 */
final class Currencies
{
    /**
     * Danh sách cho ô chọn, xếp theo tên trong ngôn ngữ đang dùng: "Đô la Mỹ (USD)".
     *
     * @param  list<string>  $except
     * @return list<array{value: string, label: string}>
     */
    public static function options(array $except = [], ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $bundle = ResourceBundle::create($locale, 'ICUDATA-curr');
        $names = [];
        foreach (array_diff(Currency::codes(), $except) as $code) {
            $entry = $bundle?->get('Currencies')?->get($code);
            $name = $entry instanceof ResourceBundle ? $entry->get(1) : null;
            $names[$code] = is_string($name) ? "{$name} ({$code})" : $code;
        }
        (new Collator($locale))->asort($names);

        return array_map(fn (string $code, string $label): array => ['value' => $code, 'label' => $label], array_keys($names), array_values($names));
    }
}
