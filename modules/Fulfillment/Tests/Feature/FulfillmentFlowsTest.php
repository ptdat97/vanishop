<?php

use Illuminate\Support\Facades\Artisan;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Data\FlowStep;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Tests\Feature\FlowTestHelpers as Flow;
use Modules\Fulfillment\Application\CarrierRegistry;
use Modules\Fulfillment\Application\FulfillmentFlows;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Fulfillment\Tests\Feature\Fixtures\FakeApiCarrier;
use Modules\Tenancy\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Extension/Tests/Feature/FlowTestHelpers.php';

/*
| `vani:flows fulfillment.push` (chốt ② ADR-046): mô tả khớp lần đẩy vận đơn thật — hook trước khi đẩy và dữ liệu gửi
| hãng chạy ngoài transaction, hãng có API hiện trong luồng.
*/

beforeEach(function () {
    C::autoConfirmCod();
    app(Extensions::class)->tag([FakeApiCarrier::class], CarrierRegistry::CARRIERS_TAG);
    FakeApiCarrier::$failBooking = false;
    FakeApiCarrier::$duringBooking = null;
    FakeApiCarrier::$booked = [];
});

it('đẩy vận đơn lên hãng gọi hook đúng thứ tự, ngoài transaction như mô tả luồng', function () {
    ['s' => $variant] = C::store();
    app(Settings::class)->set('core', 'fulfillment.default_carrier', 'fake_api');
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'flow-push-1'])->assertCreated();
    $shipment = Shipment::query()->withoutGlobalScopes()->sole();

    $steps = app(FulfillmentFlows::class)->push();
    $fired = Flow::record($steps);
    expect(app(FulfillmentService::class)->pushToCarrier([$shipment->id]))->toBe(1);

    expect($shipment->fresh()->status->value)->toBe('created')
        ->and((array) $fired)->toBe(Flow::described($steps))
        ->and(array_map(fn (FlowStep $step): string => $step->name, $steps))->toContain('ShippingCarrier fake_api::createShipment')
        ->and(Artisan::call('vani:flows', ['flow' => FulfillmentFlows::PUSH]))->toBe(0);
});
