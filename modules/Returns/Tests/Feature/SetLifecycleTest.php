<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Returns\Contracts\ReturnStatistics;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Vòng đời đơn có set (ADR-059, đợt 2): khách mua một SKU, kho đóng/trừ/nhập lại từng món, đổi trả nguyên set.
*/
beforeEach(function () {
    C::freeShipping();
    C::autoConfirmCod();
    ['s' => $this->topS, 'm' => $this->topM, 'brand' => $brand, 'location' => $this->location] = C::store(stock: 5);
    [$this->sock] = P::variants(T::product($brand->id, ['name' => 'Tất']), ['F']);
    I::stock($this->location, $this->sock->id, 10);
    // Set = 1 áo + 2 tất.
    ['S' => $this->setS, 'M' => $this->setM] = C::sets($brand, ['S' => [$this->topS->id => 1, $this->sock->id => 2], 'M' => [$this->topM->id => 1, $this->sock->id => 2]]);

    $this->place = function (array $lines, int $total): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        foreach ($lines as [$variant, $quantity]) {
            $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => $quantity], $headers)->assertOk();
        }
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => $total]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    };
    $this->move = fn (Shipment $shipment, ShipmentStatus ...$statuses) => app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($shipment, $statuses): void {
        $service = app(FulfillmentService::class);
        $service->book($shipment->id, 'T'.$shipment->id);
        foreach ($statuses as $status) {
            $service->updateStatus($shipment->id, $status, "test:{$shipment->id}:{$status->value}", 'staff');
        }
    });
    /** @return array<int, list<int>> SKU => [on_hand, reserved] ở kho */
    $this->levels = fn (?int $locationId = null): array => DB::table('stock_levels')->where('location_id', $locationId ?? $this->location->id)->get()
        ->mapWithKeys(fn (object $level): array => [(int) $level->variant_id => [(int) $level->on_hand, (int) $level->reserved]])->all();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'customers.pii', 'fulfillment.view', 'fulfillment.manage', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
});

it('đơn gồm set và món lẻ cùng SKU: một vận đơn theo dòng đơn; rời kho trừ từng món; hoàn về nhập lại đủ, không lặp', function () {
    $order = ($this->place)([[$this->setS, 2], [$this->topS, 1]], 1_100_000);

    $shipment = Shipment::query()->where('order_id', $order->id)->sole();
    expect($shipment->lines()->orderBy('id')->pluck('quantity', 'variant_id')->all())->toBe([$this->setS->id => 2, $this->topS->id => 1])
        ->and(($this->levels)())->toMatchArray([$this->topS->id => [5, 3], $this->sock->id => [10, 4]]);

    ($this->move)($shipment, ShipmentStatus::PickedUp);
    expect(($this->levels)())->toMatchArray([$this->topS->id => [2, 0], $this->sock->id => [6, 0]]);

    // Cấu hình set đổi sau khi đặt: vẫn nhập lại theo bản chụp của đơn.
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->setS->id, [$this->sock->id => 1]));
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($shipment): void {
        foreach ([ShipmentStatus::Returning, ShipmentStatus::Returned, ShipmentStatus::Returned] as $status) {
            app(FulfillmentService::class)->updateStatus($shipment->id, $status, "back:{$status->value}", 'staff');
        }
    });
    expect(($this->levels)())->toMatchArray([$this->topS->id => [5, 0], $this->sock->id => [10, 0]])
        ->and(($this->levels)())->not->toHaveKey($this->setS->id); // không sinh tồn cho SKU set
});

it('hai kho: mỗi set đi trọn trong kiện của một kho', function () {
    $second = I::location(['code' => 'kho-2', 'name' => 'Kho 2']);
    I::stock($this->location, $this->topS->id, 1);
    I::stock($second, $this->topS->id, 3);
    I::stock($second, $this->sock->id, 4);

    $order = ($this->place)([[$this->setS, 3]], 1_200_000);

    $shipments = Shipment::query()->with('lines')->where('order_id', $order->id)->get()->mapWithKeys(fn (Shipment $shipment): array => [$shipment->location_id => $shipment->lines->pluck('quantity', 'variant_id')->all()])->all();
    expect($shipments)->toEqual([$this->location->id => [$this->setS->id => 1], $second->id => [$this->setS->id => 2]])
        ->and(($this->levels)($second->id))->toMatchArray([$this->topS->id => [3, 2], $this->sock->id => [4, 4]]);
});

it('phiếu đóng gói và trang đơn liệt kê món của set với tổng số phải đóng', function () {
    $order = ($this->place)([[$this->setS, 2], [$this->topM, 1]], 1_000_000);

    $this->get("/admin/orders/orders/print?ids[]={$order->id}")->assertOk()
        ->assertSee('data-component="'.$this->topS->sku.'"', false)->assertSee('data-component="'.$this->sock->sku.'"', false)
        ->assertViewHas('orders', function (mixed $orders): bool {
            $set = collect($orders[0]['lines'])->firstWhere('sku', $this->setS->sku);

            // 2 set × (1 áo + 2 tất) + 1 áo lẻ = 7 món trong kiện.
            return array_column($set['components'], 'quantity', 'sku') === [$this->topS->sku => 2, $this->sock->sku => 4] && $orders[0]['item_count'] === 7;
        });

    $lines = collect($this->get("/admin/orders/orders/{$order->id}")->viewData('page')['props']['order']['lines'])->keyBy('sku');
    expect(array_column($lines[$this->setS->sku]['components'], 'quantity', 'sku'))->toBe([$this->topS->sku => 2, $this->sock->sku => 4])
        ->and($lines[$this->topM->sku]['components'])->toBe([]);
});

it('trả nguyên set: hoàn theo tiền dòng set, nhận hàng bán được nhập lại từng món; hàng hỏng thì không nhập', function (string $condition, array $expected) {
    $order = ($this->place)([[$this->setS, 2]], 800_000);
    ($this->move)(Shipment::query()->where('order_id', $order->id)->sole(), ShipmentStatus::PickedUp, ShipmentStatus::Delivered);
    $lineId = $order->lines()->sole()->id;

    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => [$lineId => 1], 'reason_code' => 'wrong_size'])->assertSessionHasNoErrors();
    $return = ReturnRequest::query()->sole();
    $url = "/admin/returns/returns/{$return->id}";
    $line = $this->get($url)->viewData('page')['props']['return']['lines'][0];
    expect($return->refund_amount)->toBe(400_000)
        ->and(array_column($line['components'], 'quantity', 'sku'))->toBe([$this->topS->sku => 1, $this->sock->sku => 2]);

    $this->post("{$url}/transition", ['to' => 'approved', 'lock_version' => $return->lock_version])->assertSessionHasNoErrors();
    $this->post("{$url}/receive", ['conditions' => [$line['id'] => $condition]])->assertSessionHasNoErrors();

    expect(($this->levels)())->toMatchArray([$this->topS->id => [$expected[0], 0], $this->sock->id => [$expected[1], 0]]);
})->with([
    'còn bán được' => ['sellable', [4, 8]],
    'hàng hỏng' => ['damaged', [3, 6]],
]);

it('set hỏng một phần: chỉ món còn tốt nhập kho, ghi lại số hỏng; số hỏng sai thì không nhận gì', function () {
    $order = ($this->place)([[$this->setS, 2]], 800_000);
    ($this->move)(Shipment::query()->where('order_id', $order->id)->sole(), ShipmentStatus::PickedUp, ShipmentStatus::Delivered);
    $orderLineId = $order->lines()->sole()->id;
    // Áo 300.000; tất chưa có giá → giá trị chia đều theo món.
    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => [$orderLineId => 2], 'reason_code' => 'wrong_size'])->assertSessionHasNoErrors();
    $return = ReturnRequest::query()->sole();
    $url = "/admin/returns/returns/{$return->id}";
    $lineId = $return->lines()->sole()->id;
    $this->post("{$url}/transition", ['to' => 'approved', 'lock_version' => $return->lock_version])->assertSessionHasNoErrors();

    foreach ([[], [$this->sock->id => 5], [$this->topM->id => 1]] as $damaged) {
        $this->post("{$url}/receive", ['conditions' => [$lineId => 'partial'], 'damaged' => [$lineId => $damaged]])->assertSessionHasErrors('business');
    }
    $this->post("{$url}/receive", ['conditions' => [$lineId => 'sellable'], 'damaged' => [$lineId => [$this->sock->id => 1]]])->assertSessionHasErrors('business');
    $this->post('/admin/returns/returns/bulk-receive?condition=mixed', ['ids' => [$return->id], 'conditions' => [$lineId => 'partial']])->assertSessionHasErrors("conditions.{$lineId}");
    expect(($this->levels)())->toMatchArray([$this->topS->id => [3, 0], $this->sock->id => [6, 0]]);

    $this->post("{$url}/receive", ['conditions' => [$lineId => 'partial'], 'damaged' => [$lineId => [$this->topS->id => 0, $this->sock->id => 3]]])->assertSessionHasNoErrors();

    $line = $this->get($url)->viewData('page')['props']['return']['lines'][0];
    expect(($this->levels)())->toMatchArray([$this->topS->id => [5, 0], $this->sock->id => [7, 0]])
        ->and($line['condition'])->toBe('partial')
        ->and(array_column($line['components'], 'damaged_quantity', 'sku'))->toBe([$this->topS->sku => 0, $this->sock->sku => 3])
        // 3 trong 6 món về kho.
        ->and(app(ReturnStatistics::class)->byOrders([$order->id])[$order->id]['lines'][0])->toMatchArray(['restocked' => true, 'restocked_bp' => 5_000]);
});

it('báo hỏng hết mọi món của set thì ghi là hư hỏng, không nhập kho', function () {
    $order = ($this->place)([[$this->setS, 1]], 400_000);
    ($this->move)(Shipment::query()->where('order_id', $order->id)->sole(), ShipmentStatus::PickedUp, ShipmentStatus::Delivered);
    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => [$order->lines()->sole()->id => 1], 'reason_code' => 'wrong_size'])->assertSessionHasNoErrors();
    $return = ReturnRequest::query()->sole();
    $line = $return->lines()->sole();
    $this->post("/admin/returns/returns/{$return->id}/transition", ['to' => 'approved', 'lock_version' => $return->lock_version]);
    $this->post("/admin/returns/returns/{$return->id}/receive", ['conditions' => [$line->id => 'partial'], 'damaged' => [$line->id => [$this->topS->id => 1, $this->sock->id => 2]]])->assertSessionHasNoErrors();

    expect($line->fresh())->condition->toBe('damaged')->restock_location_id->toBeNull()->restocked_bp->toBe(0)
        ->and(($this->levels)())->toMatchArray([$this->topS->id => [4, 0], $this->sock->id => [8, 0]]);
});

it('đổi cỡ cả set: đơn thay thế 0đ giữ đúng món của cỡ mới và tạo được vận đơn', function () {
    $order = ($this->place)([[$this->setS, 1]], 400_000);
    ($this->move)(Shipment::query()->where('order_id', $order->id)->sole(), ShipmentStatus::PickedUp, ShipmentStatus::Delivered);
    $lineId = $order->lines()->sole()->id;

    $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => [$lineId => 1], 'reason_code' => 'wrong_size', 'exchange_skus' => [$lineId => $this->setM->sku]])->assertSessionHasNoErrors();
    $return = ReturnRequest::query()->sole();
    $url = "/admin/returns/returns/{$return->id}";
    $this->post("{$url}/transition", ['to' => 'approved', 'lock_version' => $return->lock_version])->assertSessionHasNoErrors();
    $this->post("{$url}/receive", ['conditions' => []])->assertSessionHasNoErrors();
    $this->post("{$url}/resolve", [])->assertSessionHasNoErrors();

    $replacement = Order::query()->where('parent_order_id', $order->id)->sole();
    expect($replacement->total_amount)->toBe(0)
        ->and(Shipment::query()->where('order_id', $replacement->id)->sole()->lines()->pluck('quantity', 'variant_id')->all())->toBe([$this->setM->id => 1])
        ->and(($this->levels)())->toMatchArray([$this->topS->id => [5, 0], $this->topM->id => [5, 1], $this->sock->id => [10, 2]]);
});
