<?php

use Illuminate\Support\Facades\Event;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderDelivered;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Returns\Events\ReturnResolved;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| 0.5.186 (N5 — hoá đơn điện tử): event cho plugin — OrderDelivered khi đơn giao hết, ReturnResolved mang dòng trả;
| OrderLineData có tạm tính, giảm giá, thuế suất, thuế để lập hoá đơn.
*/

beforeEach(function () {
    C::freeShipping();
    C::autoConfirmCod();
    ['s' => $this->s] = C::store();
    $api = '/api/storefront/v1';
    $created = $this->postJson("{$api}/carts")->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("{$api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $headers)->assertOk();
    $placed = $this->postJson("{$api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 600_000]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();
    $this->order = Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    $this->orderHeaders = ['X-Vani-Order-Token' => $placed->json('data.access_token')];
    $this->deliver = function (): void {
        app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
            $shipment = Shipment::query()->latest('id')->firstOrFail();
            $service = app(FulfillmentService::class);
            $service->book($shipment->id, 'T'.$shipment->id);
            foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
                $service->updateStatus($shipment->id, $status, "test:{$shipment->id}:{$status->value}", 'staff');
            }
        });
    };
});

it('OrderDelivered phát một lần khi đơn giao hết', function () {
    Event::fake([OrderDelivered::class]);
    ($this->deliver)();

    Event::assertDispatchedTimes(OrderDelivered::class, 1);
    Event::assertDispatched(OrderDelivered::class, fn (OrderDelivered $event): bool => $event->orderId === $this->order->id && $event->number === $this->order->number);
});

it('OrderLineData mang tạm tính, giảm giá, thuế suất, thuế của dòng', function () {
    $line = $this->order->lines()->sole();
    $data = app(OrderReader::class)->lines($this->order->id)[0];

    expect([$data->subtotalAmount, $data->discountAmount, $data->taxRateBp, $data->taxAmount])
        ->toBe([$line->subtotal_amount, $line->discount_amount, $line->tax_rate_bp, $line->tax_amount])
        ->and($data->taxRateBp)->toBeGreaterThan(0);
});

it('ReturnResolved mang dòng đơn và số lượng trả', function () {
    ($this->deliver)();
    $lineId = $this->order->lines()->value('id');
    $this->postJson("/api/storefront/v1/orders/{$this->order->public_id}/returns", [
        'lines' => [['order_line_id' => $lineId, 'quantity' => 1]], 'reason_code' => 'wrong_size',
    ], [...$this->orderHeaders, 'Idempotency-Key' => 'event-return-0001'])->assertCreated();
    $return = ReturnRequest::query()->latest('id')->firstOrFail();

    $this->actingAs(T::staff(['admin.access', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
    $admin = "/admin/returns/returns/{$return->id}";
    $this->post("{$admin}/transition", ['to' => 'approved', 'lock_version' => $return->fresh()->lock_version])->assertSessionHasNoErrors();
    $this->post("{$admin}/receive", ['conditions' => []])->assertSessionHasNoErrors();
    Event::fake([ReturnResolved::class]);
    $this->post("{$admin}/resolve", ['amount' => 300_000])->assertSessionHasNoErrors();

    Event::assertDispatched(ReturnResolved::class, fn (ReturnResolved $event): bool => $event->lines === [['order_line_id' => $lineId, 'quantity' => 1, 'refund_amount' => 300_000]]);
});
