<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Modules\Shared\Domain\Money\Currency;

/**
 * Tiền tệ của cửa hàng (`vanishop.currency`): tiền tệ mặc định khi nơi gọi không nêu, và tiền tệ của báo cáo.
 */
final class StoreCurrency
{
    public static function code(): string
    {
        return Currency::of((string) config('vanishop.currency'))->code;
    }

    /**
     * Biểu thức SQL cho cột tiền trong báo cáo gộp nhiều đơn: dòng khác tiền tệ cửa hàng tính 0, để `sum()` không cộng lẫn
     * hai tiền tệ (ADR-061). Số đơn và số lượng không đi qua hàm này nên vẫn đếm đủ. Tên cột là hằng trong mã, mã tiền tệ
     * đã qua danh sách của `Currency`.
     */
    public static function amountSql(string $column, string $currencyColumn = 'currency_code'): string
    {
        return "(case when {$currencyColumn} = '".self::code()."' then {$column} else 0 end)";
    }
}
