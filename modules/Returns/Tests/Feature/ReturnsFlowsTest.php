<?php

use Illuminate\Support\Facades\Artisan;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Tests\Feature\FlowTestHelpers as Flow;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Returns\Application\ReturnService;
use Modules\Returns\Application\ReturnsFlows;
use Modules\Returns\Domain\ReturnStatus;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Extension/Tests/Feature/FlowTestHelpers.php';

/*
| `vani:flows returns.approve` (chốt ③ ADR-046): mô tả khớp lần duyệt thật — hook chặn duyệt chạy trong transaction duyệt.
*/

it('duyệt đổi/trả gọi hook đúng thứ tự, trong transaction như mô tả luồng', function () {
    C::autoConfirmCod();
    ['s' => $variant] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    $placed = $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'flow-return-1'])->assertCreated();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        $shipment = Shipment::query()->sole();
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'T'.$shipment->id);
        foreach ([ShipmentStatus::PickedUp, ShipmentStatus::Delivered] as $status) {
            $service->updateStatus($shipment->id, $status, "test:{$status->value}", 'staff');
        }
    });
    $order = Order::query()->withoutGlobalScopes()->sole();
    $this->postJson(
        "/api/storefront/v1/orders/{$order->public_id}/returns",
        ['lines' => [['order_line_id' => $order->lines()->value('id'), 'quantity' => 1]], 'reason_code' => 'wrong_size'],
        ['X-Vani-Order-Token' => $placed->json('data.access_token'), 'Idempotency-Key' => 'flow-return-req-1'],
    )->assertCreated();
    $return = ReturnRequest::query()->sole();

    $steps = app(ReturnsFlows::class)->approve();
    $fired = Flow::record($steps);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(ReturnService::class)->transition($return->id, ReturnStatus::Approved, null, 'staff'));

    expect($return->fresh()->status)->toBe(ReturnStatus::Approved)
        ->and((array) $fired)->toBe(Flow::described($steps))
        ->and(Artisan::call('vani:flows', ['flow' => ReturnsFlows::APPROVE]))->toBe(0);
});
