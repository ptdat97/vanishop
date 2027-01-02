<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\ShippingRateProvider;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Returns\Contracts\ReturnRejected;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| ADR-061 đợt 3: đơn USD giao đi Mỹ qua hết vòng đặt → trả tiền → giao → trả hàng → hoàn tiền (bất biến §11 mục 2, 5, 6).
| Phí giao và cổng thu USD là đồ giả: hai plugin thật thuộc đợt 4 và trước khi bật thị trường.
*/
final class FakeWorldShipping implements ShippingRateProvider
{
    public function options(TotalsContext $context): array
    {
        return $context->currencyCode === 'USD' ? [new ShippingOption('world', 'International', $context->money(1_500), 'fake.world')] : [];
    }
}

beforeEach(function () {
    FakeOnlineGateway::$currency = 'USD';
    FakeOnlineGateway::$refunds = [];
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    app(Extensions::class)->tag([FakeWorldShipping::class], ShippingRateProvider::TAG);
    ['s' => $this->s, 'location' => $this->location] = C::store(stock: 3);
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [2_550]]);
    $this->system = fn (Closure $callback) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $callback);
    $this->us = ['contact' => ['full_name' => 'Jane Doe', 'phone' => '+14155550100', 'email' => 'jane@example.com'],
        'shipping_address' => ['country_code' => 'US', 'street_line' => '1 Congress Ave', 'city' => 'Austin', 'region' => 'TX', 'postal_code' => '78701'],
        'shipping_method' => 'world', 'payment_method' => 'fake_online'];

    /** Giỏ của một nước giao: trả hàm gọi API checkout của giỏ đó. */
    $this->cart = function (?string $country, int $quantity): Closure {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $cart = $created->json('data.id');
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        if ($country !== null) {
            $this->putJson("/api/storefront/v1/carts/{$cart}/market", ['country' => $country], $headers)->assertOk();
        }
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => $quantity], $headers)->assertOk();

        return fn (string $action, array $payload) => $this->postJson("/api/storefront/v1/checkout/{$cart}/{$action}", $payload, [...$headers, 'Idempotency-Key' => "intl-{$cart}"]);
    };
    $this->deliver = fn () => ($this->system)(function (): void {
        $shipment = Shipment::query()->sole();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'US123');
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            $service->updateStatus($shipment->id, $status, "intl:{$status->value}", 'staff', strict: true);
        }
    });
    $this->paidOrder = function (int $quantity): Order {
        ($this->cart)('US', $quantity)('orders', [...$this->us, 'expected_total' => 2_550 * $quantity + 1_500])->assertCreated();
        $payment = Payment::query()->sole();
        $this->postJson('/api/payments/fake_online/callback', FakeOnlineGateway::callbackPayload($payment->public_id, 'TXN-US', 'paid', $payment->amount))->assertOk();

        return Order::query()->withoutGlobalScopes()->sole();
    };
});

afterEach(function () {
    FakeOnlineGateway::$currency = null;
});

it('đơn USD: đặt, trả tiền, giao, trả một phần, hoàn tiền; mọi khoản cùng USD và sổ khớp', function () {
    $checkout = ($this->cart)('US', 2);
    $quote = $checkout('quote', $this->us)->assertOk();
    expect([$quote->json('data.total.amount'), $quote->json('data.total.currency')])->toBe([6_600, 'USD'])
        ->and(array_column($quote->json('data.shipping_options'), 'code'))->toBe(['world'])
        ->and(array_column($quote->json('data.payment_methods'), 'code'))->toBe(['fake_online']);

    $order = ($this->paidOrder)(2);
    expect($order->only(['currency_code', 'fx_rate_micros', 'subtotal_amount', 'shipping_amount', 'total_amount', 'payment_status']))
        ->toBe(['currency_code' => 'USD', 'fx_rate_micros' => $order->fx_rate_micros, 'subtotal_amount' => 5_100, 'shipping_amount' => 1_500, 'total_amount' => 6_600, 'payment_status' => 'paid'])
        ->and($order->fx_rate_micros)->toBeGreaterThan(0)
        ->and(Payment::query()->sole()->only(['currency_code', 'amount']))->toBe(['currency_code' => 'USD', 'amount' => 6_600]);

    // Tỷ giá đổi sau khi đặt không động tới đơn cũ.
    $this->travel(1)->minutes();
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(30_000)));
    expect($order->fresh()->only(['fx_rate_micros', 'total_amount']))->toBe($order->only(['fx_rate_micros', 'total_amount']));

    ($this->deliver)();
    // Email theo cách viết số của người nhận, kèm câu báo thuế nhập khẩu.
    $mails = DB::table('notification_logs')->where('channel', 'mail')->pluck('body', 'type');
    expect($mails['order_placed'])->toContain('66,00 $')->toContain('chưa gồm thuế nhập khẩu')
        ->and($mails['shipment_shipped'])->toContain('chưa gồm thuế nhập khẩu')
        ->and($mails['shipment_delivered'])->not->toContain('thuế nhập khẩu');

    $line = (int) $order->lines()->value('id');
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'returns.manage', 'returns.refund', 'payments.view', 'payments.refund']), 'staff');
    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => [$line => 1], 'reason_code' => 'wrong_size'])->assertSessionHasNoErrors();
    $return = ReturnRequest::query()->sole();
    $this->post("/admin/returns/returns/{$return->id}/transition", ['to' => 'approved', 'lock_version' => $return->lock_version])->assertSessionHasNoErrors();
    $this->post("/admin/returns/returns/{$return->id}/receive", ['conditions' => [$return->lines()->value('id') => 'sellable']])->assertSessionHasNoErrors();
    $this->post("/admin/returns/returns/{$return->id}/resolve", ['amount' => 2_550])->assertSessionHasNoErrors();

    $payment = Payment::query()->sole();
    expect($return->fresh()->only(['currency_code', 'refund_amount', 'refunded_amount']))->toBe(['currency_code' => 'USD', 'refund_amount' => 2_550, 'refunded_amount' => 2_550])
        ->and(Refund::query()->sole()->only(['payment_id', 'amount', 'status']))->toBe(['payment_id' => $payment->id, 'amount' => 2_550, 'status' => 'completed'])
        ->and($payment->only(['currency_code', 'refunded_amount']))->toBe(['currency_code' => 'USD', 'refunded_amount' => 2_550])
        ->and($payment->status->value)->toBe('partially_refunded')
        ->and((int) DB::table('stock_levels')->where(['variant_id' => $this->s->id, 'location_id' => $this->location->id])->value('on_hand'))->toBe(2)
        ->and(DB::table('reconciliation_entries')->where('status', 'mismatch')->count())->toBe(0);
    foreach (['vani:orders:verify-holds' => ['--grace' => 0], 'vani:fulfillment:verify-shipments' => ['--grace' => 0], 'vani:payment:verify' => []] as $command => $options) {
        $this->artisan($command, $options)->assertSuccessful();
    }

    // Admin nhận đúng tiền tệ của từng dòng.
    $this->get('/admin/orders/orders')->assertInertia(fn (Assert $page) => $page->where('orders.0.currency', 'USD')->where('app.currencies.symbols.USD', '$')->where('app.currencies.exponents.JPY', 0)->where('app.money.currency', 'VND'));
    $this->get("/admin/orders/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('order.currencyCode', 'USD'));
    $this->get('/admin/payment/payments')->assertInertia(fn (Assert $page) => $page->where('payments.0.currency', 'USD'));
    $this->get('/admin/returns/returns')->assertInertia(fn (Assert $page) => $page->where('returns.0.currency', 'USD'));
});

it('đơn quốc tế không tính VAT trong nước, có bộ tính thuế riêng và báo khách trả thuế nhập khẩu; đơn trong nước giữ nguyên', function () {
    $abroad = ($this->cart)('US', 1)('quote', $this->us)->assertOk();
    $domestic = ($this->cart)(null, 1)('quote', [])->assertOk();
    expect([$abroad->json('data.tax_included.amount'), $abroad->json('data.import_duties_excluded')])->toBe([0, true])
        ->and([$domestic->json('data.tax_included.amount'), $domestic->json('data.import_duties_excluded')])->toBe([30_000, false]); // (300.000 + phí giao 30.000) × 10/110

    T::seed(fn () => app(Settings::class)->set('core', 'tax.international_calculator', 'vn_vat_inclusive'));
    expect(($this->cart)('US', 1)('quote', $this->us)->json('data.tax_included.amount'))->toBe(232 + 136); // (25,50 + phí giao 15,00) × 10/110

    // Cách tính đã chọn không còn thì không tính thuế, không rơi về VAT trong nước.
    T::seed(fn () => app(Settings::class)->set('core', 'tax.international_calculator', 'none'));
    $order = ($this->paidOrder)(1);
    expect($order->tax_amount)->toBe(0);
});

it('đơn quốc tế chỉ trả hàng hoàn tiền: không nhận đổi hàng, form khách không có lựa chọn đổi', function () {
    $order = ($this->paidOrder)(1);
    ($this->deliver)();
    $line = (int) $order->lines()->value('id');
    $request = fn (array $exchanges) => ($this->system)(fn () => app(Returns::class)->request($order->id, [$line => 1], 'wrong_size', null, 'storefront', $exchanges));

    expect(fn () => $request([$line => $this->s->id]))->toThrow(ReturnRejected::class, __('returns::messages.exchange_invalid.international'))
        ->and(ReturnRequest::query()->exists())->toBeFalse();

    $token = 'intl-order-token';
    DB::table('orders')->where('id', $order->id)->update(['access_token_hash' => hash('sha256', $token)]);
    $this->getJson("/api/storefront/v1/orders/{$order->public_id}/returns/form", ['X-Vani-Order-Token' => $token])->assertOk()->assertJsonPath('data.lines.0.exchange_options', []);
    $page = $this->withSession(["vani.orders.{$order->public_id}" => ['token' => $token]])->get("/don-hang/{$order->public_id}")->assertOk();
    $page->assertSee(__('theme::order.request_return'))->assertDontSee('value="exchange"', false);

    $this->actingAs(T::staff(['admin.access', 'returns.view', 'returns.manage']), 'staff');
    $this->get("/admin/returns/returns/create/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('canExchange', false));
    expect($request([])->currencyCode)->toBe('USD');
});

it('khách hai thị trường tranh món cuối: chỉ một đơn thành công, tồn không âm', function () {
    DB::table('stock_levels')->where('variant_id', $this->s->id)->update(['on_hand' => 1]);
    [$domestic, $international] = [($this->cart)(null, 1), ($this->cart)('US', 1)];

    $international('orders', [...$this->us, 'expected_total' => 4_050])->assertCreated();
    $domestic('orders', C::orderPayload(['expected_total' => 330_000]))->assertStatus(422)->assertJsonPath('error.code', 'checkout.invalid');

    expect(Order::query()->withoutGlobalScopes()->pluck('currency_code')->all())->toBe(['USD'])
        ->and(DB::table('stock_levels')->where('variant_id', $this->s->id)->first(['on_hand', 'reserved']))->toEqual((object) ['on_hand' => 1, 'reserved' => 1]);
});
