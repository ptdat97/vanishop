<?php

use Illuminate\Support\Facades\DB;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\CarrierRegistry;
use Modules\Fulfillment\Contracts\CarrierAssignment;
use Modules\Fulfillment\Contracts\Data\CarrierAssignmentContext;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Fulfillment\Testing\CarrierAssignmentContract;
use Modules\Fulfillment\Tests\Feature\Fixtures\FakeApiCarrier;
use Modules\Fulfillment\Tests\Feature\Fixtures\FakeCarrierAssignment;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| EP v3 X3 (CarrierAssignment): quy tắc của plugin chọn hãng cho vận đơn mới; lý do ghi vào lịch sử vận đơn; hãng chưa bật
| hoặc không quy tắc nào quyết → quy tắc mặc định của Core.
*/

beforeEach(function () {
    C::autoConfirmCod();
    FakeCarrierAssignment::$carrierCode = 'fake_api';
    app(Extensions::class)->tag([FakeApiCarrier::class], CarrierRegistry::CARRIERS_TAG);
    app(Extensions::class)->tag([FakeCarrierAssignment::class], CarrierAssignment::TAG);
    ['s' => $this->s] = C::store(stock: 20);
    $this->place = function (): Shipment {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-'.$created->json('data.id')])->assertCreated();

        return Shipment::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    };
});

CarrierAssignmentContract::define('mẫu cho plugin', fn () => new FakeCarrierAssignment, fn () => [
    new CarrierAssignmentContext(1, 'CT000001', ['province_code' => '01'], 330_000, 330_000, 1, []),
    new CarrierAssignmentContext(2, 'CT000002', ['province_code' => '79'], 0, 200_000, 1, []),
]);

it('quy tắc của plugin chọn hãng + dịch vụ, lý do vào lịch sử vận đơn', function () {
    $shipment = ($this->place)();

    expect([$shipment->carrier_code, $shipment->service_code])->toBe(['fake_api', 'express'])
        ->and(DB::table('shipment_events')->where('shipment_id', $shipment->id)->value('description'))->toBe('Thu hộ 330000');
});

it('hãng được chọn chưa bật, hoặc không quy tắc nào quyết → hãng mặc định', function (?string $carrierCode) {
    FakeCarrierAssignment::$carrierCode = $carrierCode;

    expect(($this->place)()->carrier_code)->toBe('manual');
})->with(['chưa bật' => 'hang_chua_bat', 'không quyết' => null]);
