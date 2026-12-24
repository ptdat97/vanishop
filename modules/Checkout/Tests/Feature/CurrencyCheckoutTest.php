<?php

use Modules\Cart\Contracts\Carts;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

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
