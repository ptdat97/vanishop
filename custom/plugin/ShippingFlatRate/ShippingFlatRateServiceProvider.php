<?php

declare(strict_types=1);

namespace Plugin\ShippingFlatRate;

use Modules\Checkout\Contracts\ShippingRateProvider;
use Modules\Extension\PluginServiceProvider;
use Plugin\ShippingFlatRate\Infrastructure\FlatRateShipping;

/**
 * Plugin hệ thống (ADR-029): phí giao cố định (+ phụ phí theo khối lượng). Miễn phí giao theo ngưỡng là khuyến mãi tự
 * động "Miễn phí vận chuyển" + "đơn tối thiểu" (`vani.promotion-rules`, kèm thanh tiến độ) — 1.3.0 bỏ `free_over`.
 */
final class ShippingFlatRateServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.shipping-flat-rate';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function register(): void
    {
        $this->mergeConfigFrom($this->pluginPath('Config/shipping-flat-rate.php'), 'vani.shipping-flat-rate');
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('resources/lang'), 'vani-shipping-flat-rate');
        $this->settings([
            ['key' => 'fee', 'label' => 'vani-shipping-flat-rate::texts.shipping_flat_rate_service_provider.shipping_fee', 'type' => 'money', 'default' => config('vani.shipping-flat-rate.fee', 30_000), 'help' => 'vani-shipping-flat-rate::texts.shipping_flat_rate_service_provider.leave_empty_use_vani_shipping', 'rules' => ['min:0']],
            // Phụ phí theo khối lượng (1.2.0): khối lượng giỏ (gram, dòng đã chọn) do Checkout truyền vào.
            ['key' => 'included_grams', 'label' => 'vani-shipping-flat-rate::texts.shipping_flat_rate_service_provider.weight_included_shipping_fee_grams', 'type' => 'int', 'help' => 'vani-shipping-flat-rate::texts.shipping_flat_rate_service_provider.above_surcharge_per_kg_rounded', 'rules' => ['min:0']],
            ['key' => 'fee_per_extra_kg', 'label' => 'vani-shipping-flat-rate::texts.shipping_flat_rate_service_provider.surcharge_per_extra_kg', 'type' => 'money', 'rules' => ['min:0']],
        ]);

        $this->contribute(ShippingRateProvider::TAG, FlatRateShipping::class);
    }
}
