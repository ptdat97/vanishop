<?php

use Illuminate\Support\Facades\Mail;
use Modules\Cart\Application\CartedVariants;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Catalog\Testing\VariantUsageContract;
use Modules\Checkout\Application\Calculators\GuardCalculator;
use Modules\Checkout\Application\Calculators\SubtotalCalculator;
use Modules\Checkout\Application\Tax\NoTax;
use Modules\Checkout\Application\Validators\CoreCheckoutValidator;
use Modules\Checkout\Contracts\Data\CheckoutRequest;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\Totals;
use Modules\Checkout\Testing\CheckoutValidatorContract;
use Modules\Checkout\Testing\Samples;
use Modules\Checkout\Testing\TaxCalculatorContract;
use Modules\Checkout\Testing\TotalsCalculatorContract;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\OtpSenders\EmailOtpSender;
use Modules\Fulfillment\Application\ReservedLocationSourcing;
use Modules\Fulfillment\Testing\SourcingStrategyContract;
use Modules\Inventory\Application\StandardInventoryStrategy;
use Modules\Inventory\Application\StockedVariants;
use Modules\Inventory\Testing\InventoryStrategyContract;
use Modules\Notification\Application\Channels\MailChannel;
use Modules\Notification\Contracts\Data\OutgoingMessage;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Testing\NotificationChannelContract;
use Modules\Ordering\Application\OrderedVariants;
use Modules\Ordering\Testing\OrderStatusActionContract;
use Modules\Ordering\Tests\Fixtures\ContractOrders;
use Modules\Ordering\Tests\Fixtures\RequeryPaymentStatusAction;
use Modules\Pricing\Application\PricedVariants;
use Modules\Pricing\Application\PriceListPriorityStrategy;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Testing\PricingStrategyContract;
use Modules\Promotion\Application\Actions\AmountOffAction;
use Modules\Promotion\Application\Actions\PercentOffProductAction;
use Modules\Promotion\Testing\PromotionActionContract;
use Modules\Returns\Application\DaysWindowPolicy;
use Modules\Returns\Application\ReturnedVariants;
use Modules\Returns\Testing\ReturnPolicyContract;
use Modules\Shared\Application\Phone\InternationalPhonePolicy;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Testing\AddressDirectoryContract;
use Modules\Shared\Testing\OtpSenderContract;
use Modules\Shared\Testing\PhoneNumberPolicyContract;
use Modules\Shared\Testing\SettingDefaultsContract;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Support\SampleMarket\SampleAddressDirectory;
use Tests\Support\SampleMarket\SampleInclusiveTax;
use Tests\Support\SampleMarket\SamplePhonePolicy;
use Tests\Support\SampleMarket\SampleSettingDefaults;

/*
| Implementation mặc định của Core chạy cùng bộ contract test mà plugin phải chạy (P1-6).
*/

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

TaxCalculatorContract::define('core none', fn () => app(NoTax::class));
TotalsCalculatorContract::define('core subtotal', fn () => app(SubtotalCalculator::class), plugin: false);
TotalsCalculatorContract::define('core guard', fn () => app(GuardCalculator::class), plugin: false);
PromotionActionContract::define('core percent_off_product', fn () => new PercentOffProductAction, ['basis_points' => 1000], ['basis_points' => -5]);
PromotionActionContract::define('core amount_off', fn () => new AmountOffAction, ['amount' => 50_000], ['amount' => 'abc']);
ReturnPolicyContract::define('core days_window', fn () => app(DaysWindowPolicy::class));
InventoryStrategyContract::define('core standard', fn () => app(StandardInventoryStrategy::class));
SourcingStrategyContract::define('core reserved_locations', fn () => app(ReservedLocationSourcing::class));

PricingStrategyContract::define('core price_list_priority', fn () => app(PriceListPriorityStrategy::class), function (): array {
    ['s' => $s, 'm' => $m] = C::store();

    return [[$s->id, $m->id], new PricingContext(time())];
});

NotificationChannelContract::define(
    'core mail',
    fn () => new MailChannel,
    fn () => new OutgoingMessage(1, 'order_placed:1:mail', 'order_placed', new Recipient(email: 'lan@example.com'), 'Tiêu đề', 'Nội dung', [], 1),
    new Recipient(phone: '+84912345678'),
    succeed: fn () => null,
    failTemporarily: fn () => Mail::shouldReceive('send')->andThrow(new TransportException('SMTP down')),
);

OtpSenderContract::define(
    'core email',
    fn () => new EmailOtpSender,
    succeed: fn () => null,
    fail: fn () => Mail::shouldReceive('raw')->andThrow(new TransportException('SMTP down')),
);

// Củng cố kiến trúc K3 (P4): các tag còn thiếu bộ contract test — implementation của Core chạy cùng bộ test với plugin.
$variantIds = function (): array {
    ['s' => $s, 'm' => $m] = C::store();

    return [$s->id, $m->id];
};
foreach ([
    'ordered' => OrderedVariants::class,
    'stocked' => StockedVariants::class,
    'carted' => CartedVariants::class,
    'returned' => ReturnedVariants::class,
    'priced' => PricedVariants::class,
] as $name => $class) {
    VariantUsageContract::define("core {$name}", fn () => app($class), $variantIds);
}
PhoneNumberPolicyContract::define('core international', fn () => app(InternationalPhonePolicy::class), ['+84912345678', '0084 912 345 678']);

// Thị trường mẫu thay plugin thật trong test Core: phải đúng hợp đồng như plugin thật.
PhoneNumberPolicyContract::define('mẫu vn', fn () => new SamplePhonePolicy, ['0912345678', '+84912345678', '0912 345 678', '84912345678']);
AddressDirectoryContract::define('mẫu vn', fn () => new SampleAddressDirectory);
TaxCalculatorContract::define('mẫu vn', fn () => new SampleInclusiveTax);
SettingDefaultsContract::define('mẫu vn', fn () => new SampleSettingDefaults);

require_once __DIR__.'/../../modules/Ordering/Tests/Fixtures/ContractOrders.php';
require_once __DIR__.'/../../modules/Ordering/Tests/Fixtures/RequeryPaymentStatusAction.php';
OrderStatusActionContract::define('fixture requery (cổng thanh toán)', fn () => app(RequeryPaymentStatusAction::class),
    fn () => ContractOrders::data(ContractOrders::seed(overrides: ['payment_status' => 'unpaid', 'payment_method' => 'manual_bank_transfer'])));
$coreCheckoutRequest = fn (array $contact = []) => new CheckoutRequest(
    new CartKey('01JCONTRACTTESTCART0000001', 'token'),
    [...C::orderPayload()['contact'], ...$contact], C::orderPayload()['shipping_address'], 'standard', 'cod', [], null, 429_000,
);
CheckoutValidatorContract::define('core', fn () => app(CoreCheckoutValidator::class),
    valid: fn () => $coreCheckoutRequest(),
    invalid: fn () => $coreCheckoutRequest(['full_name' => '', 'phone' => 'abc']),
    totals: function () {
        $totals = Samples::totals();

        return new Totals($totals->currencyCode, $totals->lines, [], $totals->subtotal, $totals->discount,
            new ShippingOption('standard', 'Giao tiêu chuẩn', Money::vnd(30_000)),
            $totals->tax, $totals->grandTotal, []);
    });
