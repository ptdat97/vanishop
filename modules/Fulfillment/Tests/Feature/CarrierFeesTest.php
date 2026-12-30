<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Contracts\DeliveryStatistics;
use Modules\Fulfillment\Contracts\ShipmentFees;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Payment\Contracts\Reconciliations;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Phí hãng thực tế, tuổi COD và tra vận đơn theo mã: phần Core mà plugin đối soát bảng kê dựa vào.
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    C::autoConfirmCod();
    $api = '/api/storefront/v1';
    $this->placeCod = function (string $tracking, string $status, string $key) use ($api): int {
        $created = $this->postJson("{$api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("{$api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => 'cod', 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => $key])->assertCreated();
        $shipment = DB::table('shipments')->latest('id')->first();
        DB::table('shipments')->where('id', $shipment->id)->update(['tracking_number' => $tracking, 'status' => $status]);

        return (int) $shipment->order_id;
    };
    $this->delivered = ($this->placeCod)('GHN001', 'delivered', 'cod-key-0001');
    $this->short = ($this->placeCod)('GHN002', 'delivered', 'cod-key-0002');
    $this->transit = ($this->placeCod)('GHN003', 'in_transit', 'cod-key-0003');
    $this->actingAs(T::staff(['admin.access', 'fulfillment.view', 'payments.confirm']), 'staff');
});

it('tính tuổi COD của kiện đã giao chưa khớp bảng kê và bỏ kiện đã khớp', function () {
    $asOf = new DateTimeImmutable('2026-11-20T00:00:00+00:00');
    DB::table('shipments')->where('order_id', $this->delivered)->update(['delivered_at' => '2026-11-16 00:00:00']);
    DB::table('shipments')->where('order_id', $this->short)->update(['delivered_at' => '2026-11-13 00:00:00']);
    app(Reconciliations::class)->record(Reconciliations::SOURCE_CARRIER_COD, 'GHN001', true, $this->delivered, null, 330_000, 330_000);

    expect(app(DeliveryStatistics::class)->codAging($asOf->modify('-30 days'), $asOf, $asOf))
        ->toBe([['carrier' => 'manual', 'bucket' => '7-14', 'shipments' => 1, 'amount' => 330_000]]);
});

it('tra vận đơn theo mã không phân biệt hoa thường, trả mọi kiện dùng chung mã', function () {
    DB::table('shipments')->where('order_id', $this->transit)->update(['tracking_number' => 'GHN001', 'carrier_code' => 'other']);
    $found = app(ShipmentReader::class)->byTrackingNumbers(['ghn001', 'KHONGCO']);

    expect(array_keys($found))->toBe(['GHN001'])
        ->and(array_column($found['GHN001'], 'order_id'))->toEqualCanonicalizing([$this->delivered, $this->transit])
        ->and($found['GHN001'][0])->toMatchArray(['cod_amount' => 330_000, 'carrier_fee' => null]);
});

it('phí hãng chỉ ghi lần đầu; sửa số đã ghi phải qua adjust và để lại nhật ký', function () {
    $fees = app(ShipmentFees::class);
    $id = (int) DB::table('shipments')->where('tracking_number', 'GHN001')->value('id');

    expect($fees->record($id, 20_000))->toBeTrue()
        ->and($fees->record($id, 25_000))->toBeFalse()
        ->and(DB::table('shipments')->where('id', $id)->value('actual_carrier_fee'))->toBe(20_000)
        ->and($fees->adjust($id, 25_000, 'Phí theo bảng kê', 'vani.test'))->toBeTrue()
        ->and($fees->adjust($id, 25_000, 'Phí theo bảng kê', 'vani.test'))->toBeFalse()
        ->and(DB::table('shipments')->where('id', $id)->value('actual_carrier_fee'))->toBe(25_000)
        ->and(json_decode((string) DB::table('audit_logs')->where('action', 'fulfillment.carrier_fee_adjusted')->sole()->changes, true))->toMatchArray(['from' => 20_000, 'to' => 25_000, 'source' => 'vani.test']);
});

it('sửa tay phí hãng trên thẻ Giao hàng của trang đơn: cần quyền xác nhận thanh toán, ghi nhật ký (L42)', function () {
    $shipment = DB::table('shipments')->where('tracking_number', 'GHN001')->first();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'fulfillment.view', 'payments.confirm']), 'staff');
    $this->get("/admin/orders/orders/{$this->delivered}")->assertInertia(fn (Assert $page) => $page
        ->where('panels', fn (mixed $panels) => collect($panels)->pluck('actions')->flatten(1)->contains('key', "{$shipment->id}-carrier-fee")));

    $this->post("/admin/fulfillment/shipments/{$shipment->id}/carrier-fee", ['fee' => '32.000', 'reason' => 'hãng tính thêm phí vùng xa'])->assertSessionHas('success');
    expect(DB::table('shipments')->where('id', $shipment->id)->value('actual_carrier_fee'))->toBe(32_000)
        ->and(json_decode((string) DB::table('audit_logs')->where('action', 'fulfillment.carrier_fee_adjusted')->value('changes'), true))->toMatchArray(['from' => null, 'to' => 32_000]);

    $this->post("/admin/fulfillment/shipments/{$shipment->id}/carrier-fee", ['fee' => 'abc', 'reason' => 'x'])->assertSessionHasErrors('fee');
    $this->actingAs(T::staff(['admin.access', 'fulfillment.view', 'fulfillment.manage']), 'staff');
    $this->post("/admin/fulfillment/shipments/{$shipment->id}/carrier-fee", ['fee' => '1000', 'reason' => 'x'])->assertForbidden();
});
