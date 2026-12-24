<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Modules\Pricing\Contracts\BulkPriceMode;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

/**
 * Gợi ý giá ngoại tệ (ADR-061 §3): giá niêm yết ở tiền tệ cửa hàng × tỷ giá, cộng thêm phần trăm. Chỉ tính để nhân viên xem
 * trước rồi áp; giá đã lưu không tự đổi theo tỷ giá.
 */
final readonly class ConvertedPriceMode implements BulkPriceMode
{
    public const string CODE = 'convert';

    public function __construct(private ExchangeRate $rate) {}

    public function code(): string
    {
        return self::CODE;
    }

    public function label(): string
    {
        return __('pricing::texts.foreign_prices.convert', ['currency' => $this->rate->quote->code]);
    }

    public function hint(): string
    {
        return __('pricing::texts.foreign_prices.convert_hint');
    }

    public function compute(array $variantIds, float $value, array $listAmounts): array
    {
        $markup = (int) round($value * 100);
        $result = [];
        foreach ($variantIds as $id) {
            $source = $listAmounts[$id] ?? null;
            $result[$id] = $source === null ? null : $this->rate->convert(Money::of($source, $this->rate->quote)->percentage(10_000 + $markup))->amount;
        }

        return $result;
    }
}
