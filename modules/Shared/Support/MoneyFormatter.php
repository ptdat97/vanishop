<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Closure;
use Modules\Shared\Domain\Money\Currency;
use Modules\Shared\Domain\Money\Money;

/**
 * Định dạng tiền để hiển thị theo cấu hình cửa hàng `vanishop.locale.money` (VN: 1.250.000 ₫); trên storefront theo
 * ngôn ngữ đang xem (`DisplayLocale`: $1,250.00). Container dựng từ cấu
 * hình (`fromConfig`); khởi tạo trực tiếp dùng mặc định trung lập (1,250,000 VND).
 */
final class MoneyFormatter
{
    /**
     * @param  array<string, string>  $symbols  mã tiền tệ => ký hiệu; thiếu → in mã
     */
    public function __construct(
        private readonly string $thousandsSeparator = ',',
        private readonly string $decimalSeparator = '.',
        private readonly array $symbols = [],
        /** @var array<string, list<string>> ngôn ngữ => đơn vị [nghìn, triệu, tỷ] cho số rút gọn */
        private readonly array $compactUnits = [],
        /** @var (Closure(?string): array<string, mixed>)|null định dạng ghi đè lúc hiển thị theo ngôn ngữ (null = đang xem): thousands_separator, decimal_separator, symbol_first */
        private readonly ?Closure $overrides = null,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (string) config('vanishop.locale.money.thousands_separator', ','),
            (string) config('vanishop.locale.money.decimal_separator', '.'),
            array_map('strval', (array) config('vanishop.locale.money.symbols', [])),
            array_map(fn (mixed $units): array => array_values(array_map('strval', (array) $units)), (array) config('vanishop.locale.compact_units', [])),
            DisplayLocale::overrides(...),
        );
    }

    public function formatAmount(int $amount, string $currency): string
    {
        return $this->format(Money::of($amount, $currency));
    }

    /** `$locale`: viết cho người đọc ngôn ngữ này (email, tin nhắn gửi từ job); null = ngôn ngữ đang xem trên storefront, ngoài ra là định dạng cửa hàng. */
    public function format(Money $money, ?string $locale = null): string
    {
        $exponent = $money->currency->exponent;
        $absolute = abs($money->amount);
        $divisor = 10 ** $exponent;

        $integer = number_format(intdiv($absolute, $divisor), 0, '', $this->thousands($locale));
        $fraction = $exponent > 0 ? $this->decimal($locale).str_pad((string) ($absolute % $divisor), $exponent, '0', STR_PAD_LEFT) : '';
        $sign = $money->amount < 0 ? '-' : '';

        return $sign.$this->withSymbol($integer.$fraction, $money->currency->code, $locale);
    }

    /**
     * Số nguyên để hiển thị (điểm, số lượng, số đơn) với dấu nhóm nghìn của cửa hàng: 1250000 → "1.250.000" (VN).
     */
    public function number(int $value): string
    {
        return number_format($value, 0, $this->decimal(), $this->thousands());
    }

    /**
     * Số rút gọn cho dashboard (reference-parity §3.1-1): 1 250 → "1,3 N", 2 400 000 → "2,4 Tr", 1 200 000 000 → "1,2 Tỷ";
     * một chữ số thập phân (bỏ ",0"), dưới 1 000 giữ nguyên. Đơn vị theo ngôn ngữ (`vanishop.locale.compact_units`),
     * ngôn ngữ chưa khai báo → K/M/B.
     */
    public function compact(int|float $value, string $locale): string
    {
        $units = $this->compactUnits[$locale] ?? ['K', 'M', 'B'];
        $absolute = abs($value);
        $sign = $value < 0 ? '-' : '';
        foreach ([[1_000_000_000, 2], [1_000_000, 1], [1_000, 0]] as [$step, $unit]) {
            // So sau khi làm tròn: 999 950 → "1 Tr", không phải "1.000 N". Dưới 1 000 luôn giữ nguyên.
            $rounded = round($absolute / $step, 1);
            if ($absolute >= $step || ($rounded >= 1 && $step > 1_000)) {
                $text = number_format($rounded, fmod($rounded, 1.0) === 0.0 ? 0 : 1, $this->decimal(), $this->thousands());

                return "{$sign}{$text} ".($units[$unit] ?? '');
            }
        }

        return $sign.number_format($absolute, fmod((float) $absolute, 1.0) === 0.0 ? 0 : 1, $this->decimal(), $this->thousands());
    }

    /**
     * Tiền rút gọn: "2,4 Tr ₫" (tính theo đơn vị tiền chính, không theo đơn vị nhỏ nhất).
     */
    public function compactMoney(Money $money, string $locale): string
    {
        return $this->withSymbol($this->compact($money->amount / (10 ** $money->currency->exponent), $locale), $money->currency->code);
    }

    /**
     * Quy tắc định dạng cho client (Admin `MoneyText` định dạng giống hệt `format()`).
     *
     * @return array{currency: string, exponent: int, thousandsSeparator: string, decimalSeparator: string, symbol: string, symbolFirst: bool, compactUnits: list<string>}
     */
    public function rules(string $currency, ?string $locale = null): array
    {
        $currency = Currency::of($currency);

        return [
            'currency' => $currency->code,
            'exponent' => $currency->exponent,
            'thousandsSeparator' => $this->thousands(),
            'decimalSeparator' => $this->decimal(),
            'symbol' => $this->symbols[$currency->code] ?? $currency->code,
            'symbolFirst' => $this->symbolFirst($currency->code),
            'compactUnits' => $this->compactUnits[$locale ?? ''] ?? array_values($this->compactUnits)[0] ?? ['K', 'M', 'B'],
        ];
    }

    /**
     * @return array{amount: int, currency: string, formatted: string}
     */
    public function toArray(Money $money): array
    {
        return [
            'amount' => $money->amount,
            'currency' => $money->currency->code,
            'formatted' => $this->format($money),
        ];
    }

    /** "1.250 ₫", hoặc "$12.50" khi ngôn ngữ đặt ký hiệu của tiền tệ này ở trước. */
    private function withSymbol(string $number, string $currency, ?string $locale = null): string
    {
        $symbol = $this->symbols[$currency] ?? $currency;

        return $this->symbolFirst($currency, $locale) ? $symbol.$number : "{$number} {$symbol}";
    }

    private function symbolFirst(string $currency, ?string $locale = null): bool
    {
        return in_array($currency, (array) ($this->override('symbol_first', $locale) ?? []), true);
    }

    private function thousands(?string $locale = null): string
    {
        return (string) ($this->override('thousands_separator', $locale) ?? $this->thousandsSeparator);
    }

    private function decimal(?string $locale = null): string
    {
        return (string) ($this->override('decimal_separator', $locale) ?? $this->decimalSeparator);
    }

    private function override(string $key, ?string $locale = null): mixed
    {
        return $this->overrides === null ? null : (($this->overrides)($locale)[$key] ?? null);
    }
}
