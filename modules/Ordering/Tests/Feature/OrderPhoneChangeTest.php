<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Sửa số điện thoại liên hệ của đơn trước khi giao (L144): chỉ đơn đó đổi, hồ sơ khách giữ nguyên. Đơn đặt bằng 0912345678.
*/
beforeEach(function () {
    C::autoConfirmCod();
    ['s' => $this->s] = C::store();
    $this->place = function (array $payload = []): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000, ...$payload]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    };
    $this->change = fn (Order $order, string $phone, array $with = []) => $this->put("/admin/orders/orders/{$order->id}/phone", [
        'phone' => $phone, 'reason' => 'khách ghi sai số', 'lock_version' => $order->fresh()->lock_version, ...$with,
    ]);
    $this->system = fn (Closure $call) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $call);
    $this->shipment = fn (Order $order): Shipment => Shipment::query()->where('order_id', $order->id)->where('status', '!=', 'cancelled')->sole();
    $this->as = fn (array $permissions) => $this->actingAs(T::staff(['admin.access', 'orders.view', ...$permissions]), 'staff');
    ($this->as)(['orders.manage', 'customers.pii']);
});

it('đổi số của đơn, giữ hồ sơ khách: tra cứu, vận đơn và module khác đọc số mới', function () {
    $order = ($this->place)();
    $customer = Customer::query()->sole();
    $this->get("/admin/orders/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('can.change_phone', true));

    ($this->change)($order, '0987 654 321')->assertSessionHasNoErrors();

    $fresh = $order->fresh();
    expect($fresh->customer_phone)->toBe('+84987654321')
        ->and($fresh->customer_snapshot)->toEqual([...$order->customer_snapshot, 'phone' => '+84987654321'])
        ->and($fresh->customer_id)->toBe($customer->id)
        ->and($fresh->lock_version)->toBe($order->lock_version + 1)
        ->and($customer->fresh()->phone)->toBe('+84912345678')
        ->and(Customer::query()->count())->toBe(1)
        ->and(($this->system)(fn () => app(OrderReader::class)->find($order->id))->recipient['phone'])->toBe('+84987654321')
        ->and(($this->system)(fn () => app(FulfillmentService::class)->data(($this->shipment)($order)))->recipient['phone'])->toBe('+84987654321');

    $this->getJson("/api/storefront/v1/orders/track?number={$order->number}&phone=0987654321")->assertOk();
    $this->getJson("/api/storefront/v1/orders/track?number={$order->number}&phone=0912345678")->assertNotFound();
});

it('số mới là của khách khác: đơn vẫn thuộc khách cũ', function () {
    $order = ($this->place)();
    $other = ($this->place)(['contact' => ['full_name' => 'Trần Mai', 'phone' => '0987654321', 'email' => 'mai@example.com']]);
    expect($other->customer_id)->not->toBe($order->customer_id);

    ($this->change)($order, '0987654321')->assertSessionHasNoErrors();

    expect($order->fresh()->customer_id)->toBe($order->customer_id)->and($other->fresh()->customer_id)->toBe($other->customer_id);
});

it('lịch sử và audit chỉ ghi số đã che', function () {
    $order = ($this->place)();
    ($this->change)($order, '0987654321')->assertSessionHasNoErrors();

    $event = DB::table('order_events')->where('order_id', $order->id)->where('type', 'phone_changed')->sole();
    $audit = DB::table('audit_logs')->where('action', 'order.phone_changed')->sole();
    expect(json_decode((string) $event->data, true))->toEqual(['from' => '091****678', 'to' => '098****321'])
        ->and($event->reason)->toBe('khách ghi sai số')
        ->and(json_encode($audit))->not->toContain('987654321')->not->toContain('912345678');
});

it('từ chối số sai, số trùng, bản cũ và hàng đã rời kho', function () {
    $order = ($this->place)();
    ($this->change)($order, '12345')->assertSessionHasErrors('phone');
    ($this->change)($order, '0912345678')->assertSessionHasErrors('phone');
    ($this->change)($order, '0987654321', ['lock_version' => $order->fresh()->lock_version - 1])->assertSessionHasErrors('business');
    DB::table('orders')->where('id', $order->id)->update(['fulfillment_status' => 'shipped']);
    ($this->change)($order, '0987654321')->assertSessionHasErrors('business');

    expect($order->fresh()->customer_phone)->toBe('+84912345678');
});

it('vận đơn đã đặt hoặc đang đặt ở hãng: từ chối, đơn không đổi; huỷ vận đơn rồi sửa được', function () {
    $order = ($this->place)();
    $shipment = ($this->shipment)($order);

    DB::table('shipments')->where('id', $shipment->id)->update(['booking_started_at' => now(), 'booking_lease' => 'dang-dat']);
    ($this->change)($order, '0987654321')->assertSessionHasErrors('business');
    DB::table('shipments')->where('id', $shipment->id)->update(['booking_started_at' => null, 'booking_lease' => null]);

    ($this->system)(fn () => app(FulfillmentService::class)->book($shipment->id, 'VD-1'));
    ($this->change)($order, '0987654321')->assertSessionHasErrors(['business' => __('fulfillment::messages.recipient_already_booked')]);
    expect($order->fresh()->customer_phone)->toBe('+84912345678')
        ->and(DB::table('order_events')->where('type', 'phone_changed')->exists())->toBeFalse();

    ($this->system)(fn () => app(FulfillmentService::class)->cancel($shipment->id, 'sửa số'));
    ($this->change)($order, '0987654321')->assertSessionHasNoErrors();
    ($this->system)(fn () => app(FulfillmentService::class)->createForOrder($order->id));
    expect(($this->system)(fn () => app(FulfillmentService::class)->data(($this->shipment)($order)))->recipient['phone'])->toBe('+84987654321');
});

it('đổi địa chỉ khi vận đơn đã đặt ở hãng: từ chối, đơn không đổi; huỷ vận đơn rồi đổi được (L148)', function () {
    $order = ($this->place)();
    $shipment = ($this->shipment)($order);
    $change = fn () => $this->put("/admin/orders/orders/{$order->id}/shipping-address", [
        ...$order->shipping_address, 'street_line' => '99 Lê Lai', 'reason' => 'khách đổi', 'lock_version' => $order->fresh()->lock_version,
    ]);
    ($this->system)(fn () => app(FulfillmentService::class)->book($shipment->id, 'VD-1'));

    $change()->assertSessionHasErrors(['business' => __('fulfillment::messages.recipient_already_booked')]);
    expect($order->fresh()->shipping_address)->toEqual($order->shipping_address)
        ->and(DB::table('order_events')->where('type', 'address_changed')->exists())->toBeFalse();

    ($this->system)(fn () => app(FulfillmentService::class)->cancel($shipment->id, 'đổi địa chỉ'));
    $change()->assertSessionHasNoErrors();
    expect($order->fresh()->shipping_address['street_line'])->toBe('99 Lê Lai');
});

it('đơn giao nước ngoài: số đọc theo nước giao', function () {
    $order = ($this->place)();
    $order->update(['shipping_address' => [...$order->shipping_address, 'country_code' => 'US']]);

    ($this->change)($order, '0987654321')->assertSessionHasErrors('phone');
    ($this->change)($order, '+1 512 555 0123')->assertSessionHasNoErrors();
    expect($order->fresh()->customer_phone)->toBe('+15125550123');
});

it('cần cả quyền sửa đơn và quyền xem liên hệ của khách', function (array $permissions) {
    $order = ($this->place)();
    ($this->as)($permissions);

    $this->get("/admin/orders/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('can.change_phone', false));
    ($this->change)($order, '0987654321')->assertForbidden();
})->with([[['orders.manage']], [['customers.pii']]]);
