<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Facades\Hook;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Set bán một SKU (ADR-059): đơn có một dòng mang SKU set, thành phần chụp ở `order_line_components`, kho giữ từng món.
*/
beforeEach(function () {
    C::freeShipping();
    // top: món của set (S 300.000, M 200.000); set có hai cỡ, bán 400.000.
    ['s' => $this->topS, 'm' => $this->topM, 'brand' => $brand, 'location' => $this->location] = C::store(stock: 5);
    [$this->bag] = P::variants(T::product($brand->id, ['name' => 'Túi']), ['F']);
    [$this->setS, $this->setM] = P::variants(T::product($brand->id, ['name' => 'Set công sở']), ['S', 'M']);
    I::stock($this->location, $this->bag->id, 5);
    T::seed(function (): void {
        $base = PriceList::query()->where('code', 'base')->sole();
        foreach ([[$this->bag->id, 100_000], [$this->setS->id, 400_000], [$this->setM->id, 400_000]] as [$variantId, $amount]) {
            Price::query()->create(['price_list_id' => $base->id, 'variant_id' => $variantId, 'amount' => $amount]);
        }
        app(VariantComponentEditor::class)->replace($this->setS->id, [$this->topS->id => 1, $this->bag->id => 1]);
        app(VariantComponentEditor::class)->replace($this->setM->id, [$this->topM->id => 1, $this->bag->id => 1]);
    });

    $this->place = function (int $quantity) {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->setS->id, 'quantity' => $quantity], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 400_000 * $quantity]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    };
    $this->reserved = fn (): array => DB::table('stock_levels')->where('reserved', '>', 0)->pluck('reserved', 'variant_id')->map(fn (mixed $quantity): int => (int) $quantity)->all();
});

it('checkout một SKU set: một dòng đơn theo giá set, chụp món kèm giá niêm yết, giữ tồn từng món', function () {
    $order = ($this->place)(2);

    $line = $order->lines()->sole();
    expect([$line->sku, $line->quantity, $line->unit_amount, $order->total_amount])->toBe([$this->setS->sku, 2, 400_000, 800_000])
        ->and(($this->reserved)())->toEqual([$this->topS->id => 2, $this->bag->id => 2]);

    // Sửa set sau khi đặt: đơn cũ giữ bản chụp.
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->setS->id, [$this->bag->id => 3]));
    $components = app(OrderReader::class)->lines($order->id)[0]->components;
    expect(array_map(fn (mixed $component) => [$component->variantId, $component->sku, $component->quantity, $component->listAmount], $components))
        ->toBe([[$this->topS->id, $this->topS->sku, 1, 300_000], [$this->bag->id, $this->bag->sku, 1, 100_000]]);
});

it('thêm vào giỏ quá số bộ đóng được → báo không đủ hàng', function () {
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    I::stock($this->location, $this->bag->id, 1);

    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->setS->id, 'quantity' => 2], ['X-Vani-Cart-Token' => $created->json('meta.token')])
        ->assertConflict();
});

it('huỷ một phần rồi huỷ cả đơn: nhả đúng từng món theo bản chụp', function () {
    $order = ($this->place)(3);
    $line = $order->lines()->sole();
    T::seed(fn () => app(VariantComponentEditor::class)->replace($this->setS->id, [$this->bag->id => 3]));
    $order->update(['order_status' => 'confirmed']); // chỉ xét hàng giữ, không tạo vận đơn
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');

    $this->post("/admin/orders/orders/{$order->id}/cancel-lines", ['lines' => [$line->id => 1], 'reason' => 'khách bớt', 'cause' => 'customer', 'lock_version' => $order->fresh()->lock_version])
        ->assertSessionHasNoErrors();
    expect(($this->reserved)())->toEqual([$this->topS->id => 2, $this->bag->id => 2]);

    $this->post("/admin/orders/orders/{$order->id}/cancel", ['reason' => 'khách huỷ', 'lock_version' => $order->fresh()->lock_version])->assertSessionHasNoErrors();
    expect(($this->reserved)())->toBe([]);
});

it('đổi cỡ một phần set dùng chung túi: tách dòng, mỗi dòng có bản chụp riêng, hàng giữ theo cỡ mới', function () {
    $order = ($this->place)(2);
    I::stock($this->location, $this->bag->id, 2); // hết túi dư: chỉ còn túi đơn này đang giữ
    DB::table('stock_levels')->where('variant_id', $this->bag->id)->update(['reserved' => 2]);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    $this->post("/admin/orders/orders/{$order->id}/change-variant", [
        'line_id' => $order->lines()->sole()->id, 'variant_id' => $this->setM->id, 'quantity' => 1, 'reason' => 'khách đổi size', 'lock_version' => $order->fresh()->lock_version,
    ])->assertSessionHasNoErrors();

    $components = array_map(fn (mixed $line) => [$line->variantId, $line->quantity, array_column($line->components, 'quantity', 'variantId')], app(OrderReader::class)->lines($order->id));
    expect($components)->toBe([
        [$this->setS->id, 1, [$this->topS->id => 1, $this->bag->id => 1]],
        [$this->setM->id, 1, [$this->topM->id => 1, $this->bag->id => 1]],
    ])->and(($this->reserved)())->toEqual([$this->topS->id => 1, $this->topM->id => 1, $this->bag->id => 2]);
});

it('giá vốn của set = tổng giá vốn các món; thiếu một món thì để trống', function () {
    $costs = [$this->topS->id => 120_000, $this->bag->id => 40_000];
    Hook::onFilter('vani.pricing.unit_costs', function (array $known) use (&$costs): array {
        return $known + $costs;
    });
    expect(($this->place)(1)->lines()->sole()->meta['unit_cost_at_sale'] ?? null)->toBe(160_000);

    unset($costs[$this->bag->id]);
    expect(($this->place)(1)->lines()->sole()->meta['unit_cost_at_sale'] ?? null)->toBeNull();
});
