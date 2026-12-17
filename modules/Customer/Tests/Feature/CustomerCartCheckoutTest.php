<?php

use Illuminate\Support\Facades\DB;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/CustomerTestHelpers.php';

beforeEach(function () {
    ['brand' => $this->brand, 's' => $this->s, 'm' => $this->m] = C::store();
    $this->guestCart = function (int $variantId, int $quantity = 1): array {
        $created = $this->postJson(H::API.'/carts', [], H::CHANNEL)->assertCreated();
        $token = $created->json('meta.token');
        $this->postJson(H::API."/carts/{$created->json('data.id')}/lines", ['variant_id' => $variantId, 'quantity' => $quantity], [...H::CHANNEL, 'X-Vani-Cart-Token' => $token])->assertOk();

        return [$created->json('data.id'), $token];
    };
});

it('đăng nhập kèm giỏ vãng lai: chưa có giỏ → giỏ thành của khách (token cũ vô hiệu); truy cập bằng phiên, không cần token', function () {
    [$cartId, $cartToken] = ($this->guestCart)($this->s->id);

    $token = H::login($this, extra: ['cart_id' => $cartId], headers: ['X-Vani-Cart-Token' => $cartToken]);

    $this->getJson(H::API.'/me/cart', H::auth($token))->assertOk()->assertJsonPath('data.id', $cartId)->assertJsonPath('data.item_count', 1);
    $this->getJson(H::API."/carts/{$cartId}", H::auth($token))->assertOk();
    $this->getJson(H::API."/carts/{$cartId}", [...H::CHANNEL, 'X-Vani-Cart-Token' => $cartToken])->assertStatus(404);

    $other = H::login($this, '0987654321');
    $this->getJson(H::API."/carts/{$cartId}", H::auth($other))->assertStatus(404);
});

it('đăng nhập trên thiết bị khác kèm giỏ vãng lai → gộp vào giỏ đang có của khách', function () {
    $token = H::login($this);
    $mine = $this->getJson(H::API.'/me/cart', H::auth($token))->json('data.id');
    $this->postJson(H::API."/carts/{$mine}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], H::auth($token))->assertOk();

    [$guestId, $guestToken] = ($this->guestCart)($this->m->id, 2);
    $this->postJson(H::API.'/auth/login', ['email' => H::email(), 'password' => H::PASSWORD, 'cart_id' => $guestId], [...H::CHANNEL, 'X-Vani-Cart-Token' => $guestToken])
        ->assertOk()->assertJsonPath('meta.cart_id', $mine);

    expect($this->getJson(H::API.'/me/cart', H::auth($token))->json('data.item_count'))->toBe(3)
        ->and(DB::table('carts')->where('public_id', $guestId)->value('status'))->toBe('merged');
});

it('đăng nhập kèm giỏ sai token → 404 cart.not_found trước khi tạo phiên (không sinh token); giỏ vãng lai giữ nguyên', function () {
    [$cartId, $cartToken] = ($this->guestCart)($this->s->id);
    H::account();

    $this->postJson(H::API.'/auth/login', ['email' => H::email(), 'password' => H::PASSWORD, 'cart_id' => $cartId], [...H::CHANNEL, 'X-Vani-Cart-Token' => 'sai'])
        ->assertNotFound()->assertJsonPath('error.code', 'cart.not_found');

    expect(DB::table('personal_access_tokens')->count())->toBe(0);
    $this->getJson(H::API."/carts/{$cartId}", [...H::CHANNEL, 'X-Vani-Cart-Token' => $cartToken])->assertOk()->assertJsonPath('data.item_count', 1);
});

it('khách đăng nhập đặt hàng từ giỏ của mình → đơn gắn khách, cập nhật thống kê; huỷ đơn thì tính lại', function () {
    $token = H::login($this);
    $cartId = $this->getJson(H::API.'/me/cart', H::auth($token))->json('data.id');
    $this->postJson(H::API."/carts/{$cartId}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], H::auth($token))->assertOk();

    $number = $this->postJson(H::API."/checkout/{$cartId}/orders", C::orderPayload(['expected_total' => 330_000, 'contact' => ['phone' => '0900000000']]), [...H::auth($token), 'Idempotency-Key' => 'member-order-1'])
        ->assertCreated()->json('data.number');

    $customer = Customer::query()->where('phone', '+84912345678')->sole();
    $order = Order::query()->withoutGlobalScopes()->where('number', $number)->sole();
    expect($order->customer_id)->toBe($customer->id)
        ->and(Customer::query()->where('phone', '+84900000000')->exists())->toBeFalse(); // SĐT người nhận khác không tạo hồ sơ

    $profile = $customer->fresh();
    expect((int) $profile->orders_count)->toBe(1)->and((int) $profile->total_spent)->toBe(330_000);

    $this->postJson(H::API."/me/orders/{$order->public_id}/cancel", ['reason' => 'đổi ý'], H::auth($token))->assertOk();
    expect((int) $customer->fresh()->orders_count)->toBe(0)->and((int) $customer->fresh()->total_spent)->toBe(0);
});

it('đơn vãng lai dùng SĐT của tài khoản chưa có email → không ghi email người đặt vào tài khoản (chặn chiếm tài khoản qua quên mật khẩu)', function () {
    $account = H::account('0912345678');
    $account->update(['email' => null, 'email_verified_at' => null]);

    H::guestOrder($this, $this->s->id, 'takeover-1', ['phone' => '0912345678', 'email' => 'ke-gian@example.com']);

    expect(Order::query()->withoutGlobalScopes()->sole()->customer_id)->toBe($account->id)
        ->and($account->fresh()->email)->toBeNull();
});

it('hai đơn vãng lai cùng SĐT → cùng một profile ẩn', function () {
    H::guestOrder($this, $this->s->id, 'same-phone-1');
    H::guestOrder($this, $this->s->id, 'same-phone-2', ['phone' => '+84 912 345 678']);

    $customer = Customer::query()->sole();
    expect(Order::query()->withoutGlobalScopes()->where('customer_id', $customer->id)->count())->toBe(2)
        ->and((int) $customer->fresh()->orders_count)->toBe(2);
});

it('G38: khách đăng nhập (Bearer) xem và thao tác /orders/{order}* trên đơn của mình mà không cần token đơn; khách khác → 404, Bearer sai → 401', function () {
    $token = H::login($this);
    $cartId = $this->getJson(H::API.'/me/cart', H::auth($token))->json('data.id');
    $this->postJson(H::API."/carts/{$cartId}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], H::auth($token))->assertOk();
    $number = $this->postJson(H::API."/checkout/{$cartId}/orders", C::orderPayload(['expected_total' => 330_000]), [...H::auth($token), 'Idempotency-Key' => 'member-order-g38'])
        ->assertCreated()->json('data.number');
    $order = Order::query()->withoutGlobalScopes()->where('number', $number)->sole();

    $this->getJson(H::API."/orders/{$order->public_id}", H::auth($token))->assertOk()->assertJsonPath('data.number', $number);
    $this->getJson(H::API."/orders/{$order->public_id}/returns/form", H::auth($token))->assertOk()->assertJsonPath('data', null);
    $this->getJson(H::API."/orders/{$order->public_id}", H::CHANNEL)->assertNotFound();
    $this->getJson(H::API."/orders/{$order->public_id}", H::auth(H::login($this, '0987654321')))->assertNotFound();
    $this->getJson(H::API."/orders/{$order->public_id}", H::auth('sai'))->assertUnauthorized();

    $this->postJson(H::API."/orders/{$order->public_id}/cancel", ['reason' => 'đổi ý'], H::auth($token))->assertOk()
        ->assertJsonPath('data.order_status', 'cancelled');
});
