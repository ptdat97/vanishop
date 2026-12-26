<?php

use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Carts;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

require_once __DIR__.'/CheckoutTestHelpers.php';

/*
| ADR-061 đợt 1: có bảng giá USD mà giá, giỏ và đơn VND không đổi; giỏ USD chỉ dùng giá USD và không trả bằng cổng VND.
*/
beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m] = C::store();
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD', 'priority' => 999], [$this->s->id => [2_500]]);
    $this->cart = function (string $currency): array {
        $cart = T::seed(fn () => app(Carts::class)->create($currency));

        return [$cart->key->publicId, ['X-Vani-Cart-Token' => $cart->key->token]];
    };
});

it('đơn VND giữ nguyên giá, tổng và khoản thu khi đã có bảng giá USD', function () {
    [$cart, $headers] = ($this->cart)('VND');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertSuccessful();
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'currency-vnd-0001'])->assertCreated();

    $order = Order::query()->sole();
    expect([$order->currency_code, $order->total_amount])->toBe(['VND', 330_000])
        ->and(Payment::query()->sole()->only(['currency_code', 'amount']))->toBe(['currency_code' => 'VND', 'amount' => 330_000]);
});

it('giỏ USD tính bằng giá USD; SKU chưa có giá USD không thêm được', function () {
    [$cart, $headers] = ($this->cart)('USD');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $headers)->assertSuccessful();
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->m->id, 'quantity' => 1], $headers)->assertClientError();

    $view = $this->getJson("/api/storefront/v1/carts/{$cart}", $headers)->assertOk();
    expect($view->json('data.subtotal.amount'))->toBe(5_000)->and($view->json('data.subtotal.currency'))->toBe('USD');
});

it('từ chối nước không giao tới và giỏ khác tiền tệ với nước giao (ADR-061 §4)', function (string $currency, array $address, array $expected) {
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);
    [$cart, $headers] = ($this->cart)($currency);
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertSuccessful();
    $payload = C::orderPayload(['expected_total' => 330_000]);
    $payload['shipping_address'] = [...$payload['shipping_address'], ...$address];

    $issues = $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", $payload, [...$headers, 'Idempotency-Key' => 'country-'.md5($currency.json_encode($address))])
        ->assertStatus(422)->assertJsonPath('error.code', 'checkout.invalid')->json('error.details.issues');
    $address = array_values(array_filter($issues, fn (array $issue): bool => str_starts_with((string) $issue['field'], 'shipping_address.')));

    expect(array_map(fn (array $issue): string => $issue['code'].':'.$issue['field'], $address))->toBe($expected)
        ->and(Order::query()->exists())->toBeFalse();
})->with([
    'nước không giao tới' => ['VND', ['country_code' => 'FR', 'city' => 'Paris', 'postal_code' => '75001'], ['country_unavailable:shipping_address.country_code']],
    'giỏ VND giao tới Mỹ' => ['VND', ['country_code' => 'US', 'city' => 'Oakland', 'region' => 'CA', 'postal_code' => '94601'], ['country_currency_mismatch:shipping_address.country_code']],
    'giỏ USD giao trong nước' => ['USD', [], ['country_currency_mismatch:shipping_address.country_code']],
    'thiếu bang và mã bưu chính' => ['USD', ['country_code' => 'US', 'city' => 'Oakland', 'region' => ''], ['required:shipping_address.region', 'required:shipping_address.postal_code']],
]);

it('đơn lưu địa chỉ theo khuôn chung; migration đổi đơn cũ (tỉnh/phường, chưa có mã nước) sang khuôn này', function () {
    [$cart, $headers] = ($this->cart)('VND');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertSuccessful();
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'country-old-0001'])->assertCreated();
    $order = Order::query()->sole();
    $stored = json_decode((string) $order->getRawOriginal('shipping_address'), true);
    $vn = ['country_code' => 'VN', 'region_code' => '29', 'region' => 'Thành phố Hồ Chí Minh', 'city_code' => '70101065', 'city' => 'Phường Bến Thành', 'postal_code' => '', 'street_line' => '12 Lê Lợi'];
    expect($stored)->toEqual($vn);

    $old = ['province_code' => '29', 'province_name' => 'Thành phố Hồ Chí Minh', 'ward_code' => '70101065', 'ward_name' => 'Phường Bến Thành', 'street_line' => '12 Lê Lợi'];
    $oldUs = ['country_code' => 'US', 'province_code' => '', 'province_name' => '', 'ward_code' => '', 'ward_name' => '', 'city' => 'Austin', 'region' => 'TX', 'postal_code' => '78701', 'street_line' => '1 Main St'];
    DB::table('orders')->where('id', $order->id)->update(['shipping_address' => json_encode($old)]);
    $event = DB::table('order_events')->insertGetId(['order_id' => $order->id, 'type' => 'address_changed', 'data' => json_encode(['from' => $old, 'to' => $oldUs]), 'source' => 'staff', 'created_at' => now()]);
    $migration = require base_path('modules/Ordering/Persistence/Database/migrations/2026_12_26_001200_use_neutral_keys_in_order_addresses.php');
    $change = fn (): array => json_decode((string) DB::table('order_events')->where('id', $event)->value('data'), true);

    $migration->up();
    expect($order->fresh()->shipping_address)->toEqual($vn)
        ->and($change())->toEqual(['from' => $vn, 'to' => ['country_code' => 'US', 'region_code' => '', 'region' => 'TX', 'city_code' => '', 'city' => 'Austin', 'postal_code' => '78701', 'street_line' => '1 Main St']]);
    $migration->down();
    expect($change())->toEqual(['from' => [...$old, 'country_code' => 'VN'], 'to' => $oldUs]);
});
