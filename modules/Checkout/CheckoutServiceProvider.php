<?php

declare(strict_types=1);

namespace Modules\Checkout;

use Illuminate\Contracts\Foundation\Application;
use Modules\Checkout\Application\Calculators\FeeStage;
use Modules\Checkout\Application\Calculators\GuardCalculator;
use Modules\Checkout\Application\Calculators\PromotionCalculator;
use Modules\Checkout\Application\Calculators\ShippingCalculator;
use Modules\Checkout\Application\Calculators\SubtotalCalculator;
use Modules\Checkout\Application\Calculators\TaxStage;
use Modules\Checkout\Application\CheckoutFieldResolver;
use Modules\Checkout\Application\CheckoutFlows;
use Modules\Checkout\Application\CheckoutService;
use Modules\Checkout\Application\CurrentLinePricing;
use Modules\Checkout\Application\LineDiscountAllowance;
use Modules\Checkout\Application\ReplacementOrderService;
use Modules\Checkout\Application\Tax\ConfiguredTaxCalculator;
use Modules\Checkout\Application\Tax\NoTax;
use Modules\Checkout\Application\TotalsPipeline;
use Modules\Checkout\Application\Validators\CoreCheckoutValidator;
use Modules\Checkout\Application\Validators\ExtraFieldsValidator;
use Modules\Checkout\Contracts\Checkout;
use Modules\Checkout\Contracts\CheckoutFields;
use Modules\Checkout\Contracts\CheckoutValidator;
use Modules\Checkout\Contracts\DiscountAllowance;
use Modules\Checkout\Contracts\ReplacementOrders;
use Modules\Checkout\Contracts\ShippingRateProvider;
use Modules\Checkout\Contracts\TaxCalculator;
use Modules\Checkout\Contracts\TotalsCalculator;
use Modules\Checkout\Contracts\VoucherPreview;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Flows;
use Modules\Extension\Contracts\Requirement;
use Modules\Ordering\Contracts\LinePricing;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\ModuleServiceProvider;

final class CheckoutServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Checkout';
    }

    public function register(): void
    {
        $this->app->bind(Checkout::class, CheckoutService::class);
        $this->app->bind(DiscountAllowance::class, LineDiscountAllowance::class);
        $this->app->bind(VoucherPreview::class, CheckoutService::class);
        $this->app->bind(LinePricing::class, CurrentLinePricing::class);
        $this->app->bind(ReplacementOrders::class, ReplacementOrderService::class);
        $this->app->bind(CheckoutFields::class, CheckoutFieldResolver::class);

        $this->app->make(Extensions::class)->tag([SubtotalCalculator::class, PromotionCalculator::class, ShippingCalculator::class, FeeStage::class, TaxStage::class, GuardCalculator::class], TotalsCalculator::TAG);
        $this->app->make(Extensions::class)->tag([CoreCheckoutValidator::class, ExtraFieldsValidator::class], CheckoutValidator::TAG);

        // Phí giao và thuế theo thị trường là plugin (vani.shipping-flat-rate, vani.tax-vn-vat — ADR-029);
        // Core chỉ giữ `none` (không thuế) làm dự phòng trung lập.
        $this->app->make(Extensions::class)->requires(ShippingRateProvider::TAG, Requirement::AtLeastOne, 'checkout::texts.checkout_service_provider.shipping_fee');
        $this->app->make(Extensions::class)->kindContract('shipping_rate', ShippingRateProvider::TAG);
        $this->app->make(Extensions::class)->tag([NoTax::class], TaxCalculator::TAG);
        $this->app->make(Extensions::class)->requires(TaxCalculator::TAG, Requirement::ExactlyOne, 'checkout::texts.checkout_service_provider.tax_calculation');
        $this->app->make(Extensions::class)->kindContract('tax', TaxCalculator::TAG);
        $this->app->make(Extensions::class)->doctorCheck('totals_calculator_priority', function (): ?string {
            $misplaced = $this->app->make(TotalsPipeline::class)->misplacedPluginCalculators();

            return $misplaced === [] ? null : __('checkout::texts.checkout_service_provider.misplaced_calculators', ['calculators' => implode(', ', $misplaced)]);
        });
        $this->app->make(Extensions::class)->doctorCheck('tax_calculator_inactive', function (): ?string {
            $codes = $this->app->make(ConfiguredTaxCalculator::class)->inactiveCodes();

            return $codes === [] ? null : __('checkout::texts.checkout_service_provider.tax_calculator_inactive', ['codes' => implode(', ', $codes)]);
        });
        $this->app->bind(TaxCalculator::class, ConfiguredTaxCalculator::class);
        $this->app->bind(ConfiguredTaxCalculator::class, fn (Application $app): ConfiguredTaxCalculator => new ConfiguredTaxCalculator(
            $app->make(Extensions::class), $app->make(Settings::class), (string) config('vanishop.tax.calculator', NoTax::CODE),
        ));
    }

    public function boot(): void
    {
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', ConfiguredTaxCalculator::DOMESTIC, 'checkout::texts.checkout_service_provider.tax_calculation', 'select', (string) config('vanishop.tax.calculator', NoTax::CODE),
            optionsFromTag: TaxCalculator::TAG, help: 'checkout::texts.checkout_service_provider.store_s_taxcalculator_if_chosen',
            group: SettingGroup::Sales,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', ConfiguredTaxCalculator::INTERNATIONAL, 'checkout::texts.checkout_service_provider.international_tax_calculation', 'select', NoTax::CODE,
            optionsFromTag: TaxCalculator::TAG, help: 'checkout::texts.checkout_service_provider.international_tax_calculation_help',
            group: SettingGroup::Sales,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', CheckoutService::GUEST_CHECKOUT, 'checkout::texts.checkout_service_provider.allow_guest_checkout', 'bool', true,
            help: 'checkout::texts.checkout_service_provider.off_customers_must_sign_place',
            group: SettingGroup::Sales,
        ));
        // `vani:flows`: bước dựng lúc xem (plugin đang bật).
        $flows = $this->app->make(Flows::class);
        $flows->describe(CheckoutFlows::QUOTE, 'checkout::texts.flows.quote', fn (): array => $this->app->make(CheckoutFlows::class)->quote());
        $flows->describe(CheckoutFlows::PLACE_ORDER, 'checkout::texts.flows.place_order', fn (): array => $this->app->make(CheckoutFlows::class)->placeOrder());

        $this->bootModuleResources();
    }
}
