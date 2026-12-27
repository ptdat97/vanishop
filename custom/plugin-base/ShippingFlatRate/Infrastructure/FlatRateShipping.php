<?php

declare(strict_types=1);

namespace Plugin\ShippingFlatRate\Infrastructure;

use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\ShippingRateProvider;
use Modules\Shared\Contracts\Settings;
use Plugin\ShippingFlatRate\ShippingFlatRateServiceProvider;

/**
 * Phí giao cố định (miễn phí theo ngưỡng là khuyến mãi tự động của `vani.promotion-rules`, 1.3.0). Mã phương thức
 * `standard` giữ nguyên từ khi còn nằm trong Core. Tuỳ chọn (1.2.0): phụ phí mỗi kg vượt `included_grams` (theo khối lượng giỏ; dòng chưa
 * nhập khối lượng tính 0). Phí nhập bằng tiền tệ của cửa hàng nên đơn dùng tiền tệ khác không có phương thức này (ADR-061).
 */
final class FlatRateShipping implements ShippingRateProvider
{
    public function __construct(private readonly Settings $settings) {}

    public function options(TotalsContext $context): array
    {
        if ($context->currencyCode !== config('vanishop.currency')) {
            return [];
        }
        $fee = (int) ($this->settings->get(ShippingFlatRateServiceProvider::ID, 'fee') ?? config('vani.shipping-flat-rate.fee', 30_000));

        $included = $this->settings->get(ShippingFlatRateServiceProvider::ID, 'included_grams');
        $perKg = (int) ($this->settings->get(ShippingFlatRateServiceProvider::ID, 'fee_per_extra_kg') ?? 0);
        if ($included !== null && $perKg > 0) {
            $extraGrams = max(0, $context->weight()->grams - (int) $included);
            $fee += (int) ceil($extraGrams / 1000) * $perKg;
        }

        return [new ShippingOption('standard', __('vani-shipping-flat-rate::messages.standard'), $context->money($fee), ShippingFlatRateServiceProvider::ID)];
    }
}
