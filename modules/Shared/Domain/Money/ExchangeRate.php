<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Money;

use InvalidArgumentException;

/**
 * Tỷ giá: 1 đơn vị `base` đổi được `rateMicros` / 1.000.000 đơn vị `quote`. Chỉ dùng cho báo cáo và gợi ý giá (ADR-061 §5).
 */
final readonly class ExchangeRate
{
    public const int SCALE = 1_000_000;

    public function __construct(
        public Currency $base,
        public Currency $quote,
        public int $rateMicros,
    ) {
        if ($rateMicros < 1 || $base->equals($quote)) {
            throw new InvalidArgumentException('Tỷ giá phải lớn hơn 0 và giữa hai tiền tệ khác nhau.');
        }
    }

    /** Dựng từ số tiền `quote` (minor unit) đổi được cho 1 đơn vị `base`. */
    public static function perUnit(Currency|string $base, Money $quoteAmount): self
    {
        $base = $base instanceof Currency ? $base : Currency::of($base);

        return new self($base, $quoteAmount->currency, intdiv($quoteAmount->amount * self::SCALE, 10 ** $quoteAmount->currency->exponent));
    }

    /** Số tiền `quote` cho 1 đơn vị `base`. */
    public function unitAmount(): Money
    {
        return $this->convert(Money::of(10 ** $this->base->exponent, $this->base));
    }

    /**
     * Quy đổi hai chiều, làm tròn nửa lên. Tính bằng số nguyên lớn vì tích số tiền và tỷ giá có thể vượt 64 bit.
     */
    public function convert(Money $money): Money
    {
        if ($money->currency->equals($this->base)) {
            return $this->scaled($money, $this->quote, $this->rateMicros, self::SCALE);
        }
        if ($money->currency->equals($this->quote)) {
            return $this->scaled($money, $this->base, self::SCALE, $this->rateMicros);
        }

        throw new CurrencyMismatch($this->base, $money->currency);
    }

    private function scaled(Money $money, Currency $target, int $multiplier, int $divisor): Money
    {
        $numerator = bcmul(bcmul((string) abs($money->amount), (string) $multiplier), bcpow('10', (string) $target->exponent));
        $denominator = bcmul((string) $divisor, bcpow('10', (string) $money->currency->exponent));
        $rounded = (int) bcdiv(bcadd(bcmul($numerator, '2'), $denominator), bcmul($denominator, '2'), 0);

        return Money::of($money->isNegative() ? -$rounded : $rounded, $target);
    }
}
