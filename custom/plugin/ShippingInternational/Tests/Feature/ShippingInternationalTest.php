<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Testing\ShippingRateProviderContract;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;
use Plugin\ShippingInternational\Infrastructure\InternationalShipping;
use Plugin\ShippingInternational\Persistence\CountryRate;
use Plugin\ShippingInternational\ShippingInternationalServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

function internationalContext(?int $grams = 300, int $quantity = 2, string $currency = 'USD', ?string $country = 'US'): TotalsContext
{
    $line = new TotalsLine(key: 1, variantId: 1, brandId: null, productId: 1, sku: 'S', name: 'S', variantOptions: [], imageUrl: null, quantity: $quantity,
        unitPrice: Money::of(1_000, $currency), compareAt: null, subtotal: Money::of(1_000 * $quantity, $currency), discount: Money::of(0, $currency), weightGram: $grams);

    return new TotalsContext(customerId: null, currencyCode: $currency, lines: [$line], adjustments: [], voucherCodes: [], shippingMethod: null,
        shippingAddress: $country === null ? null : ['country_code' => $country], now: 1_760_000_000);
}

function internationalRates(string $country = 'US', string $currency = 'USD'): CountryRate
{
    return CountryRate::query()->create(['country_code' => $country, 'currency_code' => $currency, 'bands' => [['max_grams' => 1_000, 'fee' => 2_500], ['max_grams' => 500, 'fee' => 1_500]]]);
}

beforeEach(function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(ShippingInternationalServiceProvider::ID);
        app(PluginManager::class)->enable(ShippingInternationalServiceProvider::ID);
    });
    app()->register(ShippingInternationalServiceProvider::class);
    $this->admin = '/admin/plugins/vani-shipping-international';
    $this->fees = fn (TotalsContext $context): array => array_map(fn (ShippingOption $option): string => "{$option->code}:{$option->fee->amount}:{$option->fee->currency->code}", app(InternationalShipping::class)->options($context));
});

afterEach(function () {
    FakeOnlineGateway::$currency = null;
});

ShippingRateProviderContract::define('vani.shipping-international', fn () => app(InternationalShipping::class), fn () => internationalContext(), fn () => internationalRates());

it('phí theo mức cân nhỏ nhất đủ chứa cả đơn, tính cả đúng mức', function (int $grams, int $quantity, array $expected) {
    internationalRates();
    expect(($this->fees)(internationalContext($grams, $quantity)))->toBe($expected);
})->with([
    'đúng mức 500 g' => [250, 2, ['international:1500:USD']],
    'hơn 500 g một chút' => [501, 1, ['international:2500:USD']],
    'đúng mức cao nhất' => [500, 2, ['international:2500:USD']],
    'vượt mức cao nhất: không có phương thức' => [1_001, 1, []],
]);

it('không báo phí khi thiếu dữ liệu để tính đúng', function (Closure $context) {
    internationalRates();
    internationalRates('CA', 'CAD');
    internationalRates('VN', 'VND');
    expect(($this->fees)($context()))->toBe([]);
})->with([
    'SKU thiếu khối lượng' => [fn () => internationalContext(null)],
    'nước chưa có phí' => [fn () => internationalContext(country: 'AU')],
    'chưa có địa chỉ' => [fn () => internationalContext(country: null)],
    'bảng phí ở tiền tệ khác đơn' => [fn () => internationalContext(country: 'CA')],
    'đơn trong nước' => [fn () => internationalContext(currency: 'VND', country: 'VN')],
]);

it('Admin: liệt kê nước đang bán ra nước ngoài, lưu mức cân đã xếp, chặn dữ liệu sai và ghi đè', function () {
    $this->actingAs(T::staff(['admin.access', 'shipping_international.view', 'shipping_international.manage']), 'staff');
    $this->get($this->admin)->assertInertia(fn (Assert $page) => $page->component('ShippingInternational::Index')->where('countries', []));

    app(MarketSetup::class)->save('intl', ['US'], false);
    $this->get($this->admin)->assertInertia(fn (Assert $page) => $page->has('countries', 1)->where('countries.0.code', 'US')->where('countries.0.currency', 'USD')->where('countries.0.bands', [])->where('countries.0.lock_version', null));

    $save = fn (array $bands, ?int $lock = null, string $country = 'US') => $this->put("{$this->admin}/{$country}", ['bands' => $bands, 'lock_version' => $lock]);
    $save([['max_grams' => 0, 'fee' => 1]])->assertSessionHasErrors('bands.0.max_grams');
    $save([['max_grams' => 500, 'fee' => -1]])->assertSessionHasErrors('bands.0.fee');
    $save([['max_grams' => 500, 'fee' => 1], ['max_grams' => 500, 'fee' => 2]])->assertSessionHasErrors('bands.0.max_grams');
    $save([['max_grams' => 1_000, 'fee' => 2_500], ['max_grams' => 500, 'fee' => 1_500]])->assertSessionHasNoErrors();
    $sorted = [['max_grams' => 500, 'fee' => 1_500], ['max_grams' => 1_000, 'fee' => 2_500]];
    $this->get($this->admin)->assertInertia(fn (Assert $page) => $page->where('countries.0.bands.0.max_grams', 500)->where('countries.0.bands.1.fee', 2_500)->where('countries.0.lock_version', 0));
    expect(CountryRate::query()->sole()->bands)->toEqual($sorted);

    // Hai người cùng mở trang trống, hoặc cùng sửa: người sau bị báo.
    $save([['max_grams' => 9, 'fee' => 9]])->assertSessionHasErrors('lock_version');
    $save([['max_grams' => 500, 'fee' => 1_600]], 0)->assertSessionHasNoErrors();
    $save([['max_grams' => 500, 'fee' => 1_700]], 0)->assertSessionHasErrors('lock_version');
    expect(CountryRate::query()->sole()->bands)->toEqual([['max_grams' => 500, 'fee' => 1_600]]);

    $save([], null, 'VN')->assertNotFound();
    $save([], null, 'FR')->assertNotFound();
    $save([], 1)->assertSessionHasNoErrors();
    expect(CountryRate::query()->sole()->bands)->toBe([]);
});

it('chỉ có quyền xem thì không sửa được; không có quyền thì không vào được', function () {
    app(MarketSetup::class)->save('intl', ['US'], false);
    $this->actingAs(T::staff(['admin.access', 'shipping_international.view']), 'staff');
    $this->get($this->admin)->assertOk();
    $this->put("{$this->admin}/US", ['bands' => []])->assertForbidden();
    $this->actingAs(T::staff(['admin.access']), 'staff');
    $this->get($this->admin)->assertForbidden();
});

it('đơn đi Mỹ đặt được với phí theo cân; giỏ nặng hơn mức cao nhất không đặt được; đơn trong nước không có phương thức này', function () {
    FakeOnlineGateway::$currency = 'USD';
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    ['s' => $variant] = C::store(stock: 10);
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$variant->id => [2_550]]);
    internationalRates();
    $payload = ['contact' => ['full_name' => 'Jane Doe', 'phone' => '+14155550100', 'email' => 'jane@example.com'],
        'shipping_address' => ['country_code' => 'US', 'street_line' => '1 Congress Ave', 'city' => 'Austin', 'region' => 'TX', 'postal_code' => '78701'],
        'shipping_method' => 'international', 'payment_method' => 'fake_online'];
    $checkout = function (?string $country, int $quantity) use ($variant): Closure {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $cart = $created->json('data.id');
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        if ($country !== null) {
            $this->putJson("/api/storefront/v1/carts/{$cart}/market", ['country' => $country], $headers)->assertOk();
        }
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => $quantity], $headers)->assertOk();

        return fn (string $action, array $body) => $this->postJson("/api/storefront/v1/checkout/{$cart}/{$action}", $body, [...$headers, 'Idempotency-Key' => "ship-{$cart}"]);
    };

    $weight = (int) $variant->fresh()->weight_gram;
    expect($weight)->toBeGreaterThan(0)->toBeLessThanOrEqual(500);
    $order = $checkout('US', 1);
    $quote = $order('quote', $payload)->assertOk();
    expect($quote->json('data.shipping.code'))->toBe('international')->and($quote->json('data.total.amount'))->toBe(2_550 + 1_500);
    $order('orders', [...$payload, 'expected_total' => 4_050])->assertCreated();
    expect(Order::query()->withoutGlobalScopes()->sole()->only(['currency_code', 'shipping_amount', 'total_amount']))->toBe(['currency_code' => 'USD', 'shipping_amount' => 1_500, 'total_amount' => 4_050]);

    $heavy = $checkout('US', intdiv(1_000, $weight) + 1);
    expect($heavy('quote', $payload)->json('data.shipping_options'))->toBe([]);
    $heavy('orders', [...$payload, 'expected_total' => 1])->assertStatus(422);

    expect(array_column($checkout(null, 1)('quote', [])->json('data.shipping_options'), 'code'))->not->toContain('international');
});
