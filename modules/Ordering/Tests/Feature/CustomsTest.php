<?php

use Modules\Catalog\Contracts\CustomsDirectory;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\ShippingRateProvider;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Dữ liệu hải quan (ADR-061 §8): thiếu thì không bán ra nước ngoài; đơn chụp lúc đặt.
*/
final class CustomsTestShipping implements ShippingRateProvider
{
    public function options(TotalsContext $context): array
    {
        return $context->currencyCode === 'USD' ? [new ShippingOption('world', 'International', $context->money(1_500), 'fake.world')] : [];
    }
}

beforeEach(function () {
    FakeOnlineGateway::$currency = 'USD';
    app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
    app(Extensions::class)->tag([CustomsTestShipping::class], ShippingRateProvider::TAG);
    ['s' => $this->s, 'm' => $this->m] = C::store();
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD', 'customs' => false], [$this->s->id => [2_550], $this->m->id => [2_000]]);
    $this->prices = fn (string $market): array => collect($this->getJson('/api/storefront/v1/products/'.$this->s->product->slug, ['X-Vani-Market' => $market])->assertOk()->json('data.variants'))
        ->mapWithKeys(fn (array $variant): array => [$variant['id'] => $variant['price']['amount']['amount'] ?? null])->all();
    $this->order = function (int $quantity = 2): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $cart = $created->json('data.id');
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $this->putJson("/api/storefront/v1/carts/{$cart}/market", ['country' => 'US'], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => $quantity], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", [
            'contact' => ['full_name' => 'Jane Doe', 'phone' => '+14155550100', 'email' => 'jane@example.com'],
            'shipping_address' => ['country_code' => 'US', 'street_line' => '1 Congress Ave', 'city' => 'Austin', 'region' => 'TX', 'postal_code' => '78701'],
            'shipping_method' => 'world', 'payment_method' => 'fake_online', 'expected_total' => 2_550 * $quantity + 1_500,
        ], [...$headers, 'Idempotency-Key' => "customs-{$cart}"])->assertCreated();

        return Order::query()->with('lines')->sole();
    };
    $this->staff = fn () => $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'customers.pii']), 'staff');
});

afterEach(function () {
    FakeOnlineGateway::$currency = null;
});

it('thiếu dữ liệu hải quan hoặc khối lượng thì không có giá USD; giá VND không đổi', function (Closure $remove) {
    P::customs([$this->s->id, $this->m->id]);
    expect(($this->prices)('intl'))->toBe([$this->s->id => 2_550, $this->m->id => 2_000]);

    T::seed(fn () => $remove($this->s->fresh()));

    expect(($this->prices)('intl')[$this->s->id])->toBeNull()
        ->and(($this->prices)('vn'))->toBe([$this->s->id => 300_000, $this->m->id => 200_000]);
})->with([
    'mã HS' => [fn (Variant $s) => $s->product->update(['hs_code' => null])],
    'xuất xứ' => [fn (Variant $s) => $s->product->update(['origin_country' => null])],
    'mô tả' => [fn (Variant $s) => $s->product->update(['customs_description' => null])],
    'khối lượng của SKU' => [fn (Variant $s) => $s->update(['weight_gram' => null])],
]);

it('set không nhập khối lượng: cộng từ các món, thiếu một món thì chưa đủ', function () {
    $set = C::sets($this->s->product->brand, ['S' => [$this->s->id => 2, $this->m->id => 1]])['S'];
    P::customs([$set->id, $this->s->id, $this->m->id]);
    T::seed(fn () => $set->fresh()->update(['weight_gram' => null]));
    expect(app(CustomsDirectory::class)->forVariants([$set->id])[$set->id]->weightGram)->toBe(900);

    T::seed(fn () => $this->m->fresh()->update(['weight_gram' => null]));
    expect(app(CustomsDirectory::class)->forVariants([$set->id]))->toBe([]);
});

it('đơn chụp dữ liệu hải quan lúc đặt; sửa sản phẩm sau đó không đổi chứng từ', function () {
    P::customs([$this->s->id]);
    $order = ($this->order)();
    T::seed(fn () => $this->s->fresh()->product->update(['hs_code' => '999999']));

    expect($order->lines->sole()->meta['customs'])->toEqual(['hs_code' => '6204430000', 'origin_country' => 'VN', 'description' => "Women's woven dress, 100% silk", 'weight_gram' => 300])
        ->and(app(OrderReader::class)->lines($order->id)[0]->customs)->toEqual(['hs_code' => '6204430000', 'origin_country' => 'VN', 'description' => "Women's woven dress, 100% silk", 'weight_gram' => 300]);
});

it('đổi size một phần dòng: khối lượng trên chứng từ theo SKU mới, dòng còn lại giữ nguyên', function () {
    P::customs([$this->s->id]);
    T::seed(fn () => $this->m->fresh()->update(['weight_gram' => 450]));
    $order = ($this->order)();
    ($this->staff)();
    app(OrderCommands::class)->changeLineVariant($order->id, $order->lines->sole()->id, $this->m->id, 1, 'Khách đổi size', $order->fresh()->lock_version);

    expect($order->fresh()->lines->mapWithKeys(fn (OrderLine $line): array => [$line->variant_id => $line->meta['customs']['weight_gram']])->all())->toBe([$this->s->id => 300, $this->m->id => 450]);
});
