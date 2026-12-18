<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Persistence\Models\Payment;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| L116: tab trạng thái kèm số đếm trên danh sách Vận đơn (gom theo hàng đợi việc), Thanh toán và Đổi trả.
*/

beforeEach(function () {
    C::autoConfirmCod();
    ['s' => $this->s] = C::store(stock: 100);
    config(['vanishop.rate_limits.cart_create' => 1000, 'vanishop.rate_limits.checkout' => 1000]);
    $this->place = function (): Order {
        $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token')];
        $this->postJson("/api/storefront/v1/carts/{$cart->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $total = $this->postJson("/api/storefront/v1/checkout/{$cart->json('data.id')}/quote", C::orderPayload(), $headers)->assertOk()->json('data.total.amount');
        $this->postJson("/api/storefront/v1/checkout/{$cart->json('data.id')}/orders", C::orderPayload(['expected_total' => $total]), [...$headers, 'Idempotency-Key' => "tabs-{$cart->json('data.id')}"])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    };
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'fulfillment.view', 'payments.view', 'returns.view'])->create(), 'staff');
});

it('vận đơn: tab hàng đợi gom trạng thái, đếm theo bộ lọc đơn (không theo tab), lọc theo tab; mã tab lạ bị bỏ qua', function () {
    $orders = [($this->place)(), ($this->place)(), ($this->place)()];
    $shipments = Shipment::query()->orderBy('id')->get();
    expect($shipments)->toHaveCount(3);
    $shipments[0]->forceFill(['status' => 'booking_failed'])->save();
    $shipments[1]->forceFill(['status' => 'in_transit'])->save();
    $shipments[2]->forceFill(['status' => 'out_for_delivery'])->save();

    $this->get('/admin/fulfillment/shipments?queue=in_transit')->assertInertia(fn (Assert $page) => $page
        ->where('filters.queue', 'in_transit')
        ->has('shipments', 2)
        ->where('queues.0', ['key' => 'to_book', 'count' => 1, 'needs_action' => true])
        ->where('queues', fn (mixed $queues) => collect($queues)->pluck('count', 'key')->all() === [
            'to_book' => 1, 'to_hand_over' => 0, 'in_transit' => 2, 'failed_attempt' => 0, 'returning' => 0, 'delivered' => 0, 'returned' => 0, 'cancelled' => 0,
        ]));

    // Lọc theo đơn: số đếm theo đơn đó.
    $this->get("/admin/fulfillment/shipments?queue=to_book&order={$orders[1]->number}")->assertInertia(fn (Assert $page) => $page
        ->has('shipments', 0)
        ->where('queues', fn (mixed $queues) => collect($queues)->firstWhere('key', 'in_transit')['count'] === 1 && collect($queues)->sum('count') === 1));

    // Tab và trạng thái chi tiết cùng áp.
    $this->get('/admin/fulfillment/shipments?queue=in_transit&status=in_transit')->assertInertia(fn (Assert $page) => $page->has('shipments', 1));

    $this->get('/admin/fulfillment/shipments?queue=khong-co')->assertInertia(fn (Assert $page) => $page->where('filters.queue', '')->has('shipments', 3));
});

it('thanh toán: số khoản theo trạng thái theo bộ lọc đơn, không theo trạng thái đang chọn', function () {
    $orders = [($this->place)(), ($this->place)()];
    Payment::query()->where('order_id', $orders[0]->id)->firstOrFail()->forceFill(['status' => 'paid'])->save();

    $this->get('/admin/payment/payments?status=paid')->assertInertia(fn (Assert $page) => $page
        ->has('payments', 1)
        ->where('counts.paid', 1)
        ->where('counts', fn (mixed $counts) => collect($counts)->sum() === 2));

    $this->get("/admin/payment/payments?q={$orders[1]->number}")->assertInertia(fn (Assert $page) => $page
        ->where('counts', fn (mixed $counts) => collect($counts)->sum() === 1 && ! collect($counts)->has('paid')));
});

it('đổi trả: trạng thái chờ nhân viên xử lý (tô nổi số đếm) do server khai báo', function () {
    $this->get('/admin/returns/returns')->assertInertia(fn (Assert $page) => $page->where('needsAction', ['requested', 'received']));
});
