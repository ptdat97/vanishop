<?php

declare(strict_types=1);

namespace Plugin\ShippingInternational\Infrastructure;

use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\ShippingRateProvider;
use Modules\Shared\Contracts\StoreCurrencies;
use Plugin\ShippingInternational\Persistence\CountryRate;
use Plugin\ShippingInternational\ShippingInternationalServiceProvider;

/**
 * Phương thức `international` cho đơn ở tiền tệ khác tiền tệ cửa hàng (ADR-061 §8). Không có phương thức khi nước chưa có bảng
 * phí, bảng phí nhập bằng tiền tệ khác đơn, thiếu khối lượng hoặc vượt mức cân cao nhất.
 */
final class InternationalShipping implements ShippingRateProvider
{
    public const string METHOD = 'international';

    public function __construct(private readonly StoreCurrencies $currencies) {}

    public function options(TotalsContext $context): array
    {
        $country = strtoupper((string) ($context->shippingAddress['country_code'] ?? ''));
        if ($context->currencyCode === $this->currencies->all()[0] || $country === '' || $context->lines === [] || $context->missingWeight()) {
            return [];
        }

        $fee = CountryRate::query()->where('country_code', $country)->where('currency_code', $context->currencyCode)->first()
            ?->weightBands()->feeFor($context->weight()->grams);

        return $fee === null ? [] : [new ShippingOption(self::METHOD, __('vani-shipping-international::texts.method'), $context->money($fee), ShippingInternationalServiceProvider::ID)];
    }
}
