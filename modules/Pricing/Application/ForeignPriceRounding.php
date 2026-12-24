<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Modules\Pricing\Contracts\PriceRounding;
use Modules\Shared\Domain\Money\Currency;

/**
 * Làm tròn cho bảng giá tiền tệ khác tiền tệ cửa hàng (ADR-061 §3): đuôi lẻ (19,99) hoặc số chẵn (20,00) theo đơn vị chính.
 */
final readonly class ForeignPriceRounding implements PriceRounding
{
    public const string CHARM = 'charm';

    public const string WHOLE = 'whole';

    public function __construct(private string $code, private Currency $currency) {}

    public function code(): string
    {
        return $this->code;
    }

    public function label(): string
    {
        return __("pricing::texts.foreign_prices.rounding_{$this->code}");
    }

    public function round(int $amount): int
    {
        if ($amount <= 0) {
            return 0;
        }
        $unit = 10 ** $this->currency->exponent;

        return $this->code === self::CHARM
            ? max(1, intdiv($amount + $unit - 1, $unit) * $unit - 1)
            : max($unit, intdiv(2 * $amount + $unit, 2 * $unit) * $unit);
    }
}
