<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Application\Listeners\CreateShipmentsOnConfirm;
use Modules\Fulfillment\Application\Listeners\RebuildShipmentsOnLinesChanged;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Events\OrderConfirmed;
use Modules\Ordering\Events\OrderLineVariantChanged;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| vani:fulfillment:verify-shipments (roadmap P1-7, R40): việc huỷ/dựng lại vận đơn chạy sau commit; mất nó thì kho vẫn thấy
| vận đơn cũ để đóng gói.
*/
beforeEach(function () {
    C::autoConfirmCod();
    ['s' => $this->s, 'm' => $this->m] = C::store();
    $this->place = function (int $quantity = 1): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => $quantity], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 300_000 * $quantity + 30_000]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    };
    $this->system = fn (Closure $call) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $call);
    $this->changeSize = fn (Order $order) => ($this->system)(fn () => app(OrderCommands::class)
        ->changeLineVariant($order->id, OrderLine::query()->where('order_id', $order->id)->value('id'), $this->m->id, 1, 'khách đổi size', $order->fresh()->lock_version));
    $this->verify = fn (array $options = ['--grace' => 0]) => $this->artisan('vani:fulfillment:verify-shipments', $options);
});

it('mất sự kiện đổi size: báo vận đơn sai hàng, không tự sửa; dựng lại xong thì sạch', function () {
    $order = ($this->place)();
    $listeners = Event::getFacadeRoot()->getRawListeners()[OrderLineVariantChanged::class] ?? [];
    expect($listeners)->toContain(RebuildShipmentsOnLinesChanged::class);
    Event::forget(OrderLineVariantChanged::class);
    ($this->changeSize)($order);

    ($this->verify)()->expectsOutputToContain("{$order->number}: hàng trong vận đơn khác hàng trong đơn")->assertFailed();
    expect(Shipment::query()->sole()->status->value)->toBe('pending_booking');

    app(RebuildShipmentsOnLinesChanged::class)->rebuild($order->id, 'line_variant_changed');
    ($this->verify)()->expectsOutputToContain('0 đơn lệch')->assertSuccessful();
});

it('đơn đã huỷ mà vận đơn còn mở: báo', function () {
    $order = ($this->place)();
    DB::table('orders')->where('id', $order->id)->update(['order_status' => 'cancelled']);

    ($this->verify)()->expectsOutputToContain("{$order->number}: đơn đã huỷ hoặc hoàn tất mà vận đơn còn mở")->assertFailed();
});

it('tiền thu hộ khác số phải thu: báo', function (array $order, array $shipment) {
    $placed = ($this->place)();
    DB::table('orders')->where('id', $placed->id)->update([...$order, 'updated_at' => now()]);
    DB::table('shipments')->where('order_id', $placed->id)->update([...$shipment, 'updated_at' => now()]);

    ($this->verify)()->expectsOutputToContain("{$placed->number}: tiền thu hộ khác số phải thu")->assertFailed();
})->with([
    'thu hộ cũ' => [[], ['cod_amount' => 630_000]],
    'khách đã trả trước' => [['payment_status' => 'paid'], []],
]);

it('không báo đơn khớp, đơn huỷ đúng cách, vận đơn tách và kiện đã rời kho', function () {
    ($this->place)();
    $cancelled = ($this->place)();
    ($this->system)(fn () => app(OrderCommands::class)->cancel($cancelled->id, 'khách đổi ý', 'staff'));
    $split = ($this->place)(2);
    $lineId = OrderLine::query()->where('order_id', $split->id)->value('id');
    app(FulfillmentService::class)->split(Shipment::query()->where('order_id', $split->id)->value('id'), [$lineId => 1]);
    $gone = ($this->place)();
    DB::table('shipments')->where('order_id', $gone->id)->update(['status' => 'in_transit', 'cod_amount' => 0]);

    ($this->verify)()->expectsOutputToContain('Đã rà 2 đơn có vận đơn chưa rời kho, 0 đơn lệch')->assertSuccessful();
});

it('đơn vừa đổi thì chờ lượt sau: việc dựng lại có thể đang chạy', function () {
    $order = ($this->place)();
    Event::forget(OrderLineVariantChanged::class);
    ($this->changeSize)($order);

    ($this->verify)([])->assertSuccessful();
    $this->travel(11)->minutes();
    ($this->verify)([])->assertFailed();
});

it('mất sự kiện xác nhận: đơn vẫn nằm trong hàng đợi đóng gói để nhân viên tạo vận đơn', function () {
    expect(Event::getFacadeRoot()->getRawListeners()[OrderConfirmed::class] ?? [])->toContain(CreateShipmentsOnConfirm::class);
    Event::forget(OrderConfirmed::class);
    $order = ($this->place)();

    expect(Shipment::query()->count())->toBe(0)
        ->and([$order->order_status->value, DB::table('orders')->where('id', $order->id)->value('stage')])->toBe(['confirmed', 'to_ship']);
});
