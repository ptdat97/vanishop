<?php

declare(strict_types=1);

namespace Modules\Promotion\Application;

use Modules\Shared\Contracts\Markets;
use Modules\Shared\Support\MoneyFormatter;

/**
 * Tiền tệ chọn được cho khuyến mãi ở Admin, kèm quy tắc hiển thị số tiền.
 */
final readonly class PromotionCurrencies
{
    public function __construct(private Markets $markets, private MoneyFormatter $money) {}

    /**
     * @param  string|null  ...$used  tiền tệ khuyến mãi đang dùng, giữ lại dù thị trường của nó đã bỏ
     * @return list<array{code: string, money: array<string, mixed>}> tiền tệ cửa hàng đứng đầu
     */
    public function options(?string ...$used): array
    {
        $codes = array_values(array_unique(array_filter([...$this->markets->currencies(), ...$used])));

        return array_map(fn (string $code): array => ['code' => $code, 'money' => $this->money->rules($code, app()->getLocale())], $codes);
    }
}
