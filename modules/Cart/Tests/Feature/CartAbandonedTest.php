<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Cart\Contracts\AbandonedCarts;
use Modules\Cart\Events\CartAbandoned;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

beforeEach(function () {
    H::fakeOtp();
    ['s' => $this->s] = C::store();
    $this->events = [];
    Event::listen(CartAbandoned::class, function (CartAbandoned $event): void {
        $this->events[] = $event;
    });
    $this->detect = fn () => $this->artisan('vani:cart:detect-abandoned')->assertSuccessful();
});

it('giỏ của khách còn hàng, không hoạt động quá ngưỡng → phát một lần; quay lại rồi bỏ tiếp → phát lại', function () {
    $token = H::login($this);
    $cartId = $this->getJson(H::API.'/me/cart', H::auth($token))->json('data.id');
    $this->postJson(H::API."/carts/{$cartId}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], H::auth($token))->assertOk();

    ($this->detect)();
    expect($this->events)->toBe([]);

    // Admin đặt ngưỡng 120 phút → 61 phút chưa phát; về mặc định (60) → phát.
    $this->travel(61)->minutes();
    app(Settings::class)->set('core', 'cart.abandoned_after_minutes', 120);
    ($this->detect)();
    expect($this->events)->toBe([]);
    app(Settings::class)->forget('core', 'cart.abandoned_after_minutes');
    ($this->detect)();
    ($this->detect)();
    expect($this->events)->toHaveCount(1)
        ->and($this->events[0]->cartPublicId)->toBe($cartId)
        ->and($this->events[0]->itemCount)->toBe(2)
        ->and($this->events[0]->subtotal)->toBe(600_000);

    $this->travel(5)->minutes(); // khách quay lại sau đó
    $this->postJson(H::API."/carts/{$cartId}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], H::auth($token))->assertOk();
    $this->travel(61)->minutes();
    ($this->detect)();
    expect($this->events)->toHaveCount(2)->and($this->events[1]->itemCount)->toBe(3);
});

it('giỏ vãng lai hoặc giỏ trống không phát', function () {
    $created = $this->postJson(H::API.'/carts')->assertCreated();
    $this->postJson(H::API."/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], ['X-Vani-Cart-Token' => $created->json('meta.token')])->assertOk();
    $token = H::login($this);
    $this->getJson(H::API.'/me/cart', H::auth($token))->assertOk();

    $this->travel(2)->hours();
    ($this->detect)();

    expect($this->events)->toBe([])
        ->and(DB::table('carts')->whereNotNull('abandoned_notified_at')->count())->toBe(0);
});

it('hỏi lại một đợt bỏ quên: còn đúng tới khi khách sửa giỏ, bỏ hết hàng hoặc đặt đơn', function (string $change, bool $still) {
    $token = H::login($this);
    $cartId = $this->getJson(H::API.'/me/cart', H::auth($token))->json('data.id');
    $lines = H::API."/carts/{$cartId}/lines";
    $lineId = $this->postJson($lines, ['variant_id' => $this->s->id, 'quantity' => 2], H::auth($token))->assertOk()->json('data.lines.0.id');
    $this->travel(61)->minutes();
    ($this->detect)();
    $event = $this->events[0];

    match ($change) {
        'chỉ mở giỏ xem' => $this->getJson(H::API.'/me/cart', H::auth($token))->assertOk(),
        'sửa giỏ' => $this->postJson($lines, ['variant_id' => $this->s->id, 'quantity' => 1], H::auth($token))->assertOk(),
        'bỏ hết hàng' => $this->deleteJson("{$lines}/{$lineId}", [], H::auth($token))->assertOk(),
        'đặt đơn' => $this->postJson(H::API."/checkout/{$cartId}/orders", C::orderPayload(['expected_total' => 630_000]), [...H::auth($token), 'Idempotency-Key' => 'dat-sau-khi-bo-quen'])->assertCreated(),
    };

    expect(app(AbandonedCarts::class)->isStillAbandoned($event->cartPublicId, $event->lastActivityAt))->toBe($still);
})->with([['chỉ mở giỏ xem', true], ['sửa giỏ', false], ['bỏ hết hàng', false], ['đặt đơn', false]]);

it('giỏ không tồn tại thì không còn là giỏ bỏ quên', function () {
    expect(app(AbandonedCarts::class)->isStillAbandoned('khong-co', now()->toIso8601String()))->toBeFalse();
});
