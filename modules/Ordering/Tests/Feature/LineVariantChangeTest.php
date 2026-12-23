<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Contracts\Data\ManagedPriceList;
use Modules\Pricing\Contracts\Data\PriceQuotaRule;
use Modules\Pricing\Contracts\ManagedPriceLists;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    C::freeShipping();
    C::autoConfirmCod();
    ['s' => $this->s, 'm' => $this->m, 'brand' => $this->brand, 'location' => $this->location] = C::store();
    $this->place = function (int $quantity = 2, ?int $expected = null) {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => $quantity], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['payment_method' => 'cod', 'expected_total' => $expected ?? 300_000 * $quantity]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->first();
    };
    $this->url = fn (Order $order) => "/admin/orders/orders/{$order->id}";
    $this->change = fn (Order $order, int $lineId, int $variantId, int $quantity) => $this->post(($this->url)($order).'/change-variant', [
        'line_id' => $lineId, 'variant_id' => $variantId, 'quantity' => $quantity, 'reason' => 'khách đổi size', 'lock_version' => $order->fresh()->lock_version,
    ]);
    $this->reserved = fn (Order $order) => DB::table('stock_reservations')->where('reservation_key', $order->reservation_key)->where('status', 'active')
        ->selectRaw('variant_id, sum(quantity) as quantity')->groupBy('variant_id')->pluck('quantity', 'variant_id')->map(fn (mixed $quantity): int => (int) $quantity)->all();
    $this->openShipmentLines = fn () => Shipment::query()->where('status', '!=', 'cancelled')->sole()->lines()->pluck('quantity', 'variant_id')->map(fn (mixed $quantity): int => (int) $quantity)->all();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');
});

it('đổi hết số lượng của dòng: snapshot SKU mới, giá và tổng giữ nguyên, hàng giữ và vận đơn chuyển sang size mới (L41)', function () {
    $order = ($this->place)();
    $line = $order->lines()->sole();
    $this->get(($this->url)($order))->assertInertia(fn (Assert $page) => $page->where('can.change_variant', true)->missing('variantChoices')
        ->reloadOnly('variantChoices', fn (Assert $reload) => $reload->has("variantChoices.{$line->id}", 1)
            ->where("variantChoices.{$line->id}.0.variant_id", $this->m->id)->where("variantChoices.{$line->id}.0.available", 10)));

    ($this->change)($order, $line->id, $this->m->id, 2)->assertSessionHasNoErrors();

    $line->refresh();
    $order->refresh();
    expect([$line->variant_id, $line->sku, $line->quantity, $line->unit_amount, $line->total_amount])->toBe([$this->m->id, $this->m->sku, 2, 300_000, 600_000])
        ->and($order->total_amount)->toBe(600_000)
        ->and($order->lines()->count())->toBe(1)
        ->and(($this->reserved)($order))->toEqual([$this->m->id => 2])
        ->and(DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved'))->toBe(0)
        ->and(($this->openShipmentLines)())->toEqual([$this->m->id => 2])
        ->and(DB::table('order_events')->where('order_id', $order->id)->where('type', 'line_variant_changed')->value('reason'))->toBe('khách đổi size');
});

it('đổi một phần: tách dòng, tiền và khuyến mãi theo dòng chia theo tỷ lệ, tầng giá vẫn khớp tổng (L41)', function () {
    C::promotion(['name' => 'Giảm 10%', 'action_type' => 'percent_off_product', 'action_config' => ['basis_points' => 1000]]);
    $order = ($this->place)(3, 810_000);
    $line = $order->lines()->sole();
    $before = [$order->total_amount, $order->discount_amount, $order->tax_amount];
    expect($line->discount_amount)->toBe(90_000);

    ($this->change)($order, $line->id, $this->m->id, 1)->assertSessionHasNoErrors();

    $order->refresh();
    [$kept, $moved] = $order->lines()->orderBy('id')->get()->all();
    $pricing = app(OrderReader::class)->priceBreakdown($order->id);
    expect([$kept->variant_id, $kept->quantity, $kept->discount_amount, $kept->total_amount])->toBe([$this->s->id, 2, 60_000, 540_000])
        ->and([$moved->variant_id, $moved->quantity, $moved->unit_amount, $moved->discount_amount, $moved->total_amount])->toBe([$this->m->id, 1, 300_000, 30_000, 270_000])
        ->and($kept->tax_amount + $moved->tax_amount)->toBe($line->tax_amount)
        ->and([$order->total_amount, $order->discount_amount, $order->tax_amount])->toBe($before)
        ->and($pricing->promotionDiscount)->toBe(90_000)
        ->and($pricing->subtotal - $pricing->promotionDiscount - $pricing->voucherDiscount - $pricing->otherDiscount + $pricing->shipping)->toBe($order->total_amount)
        ->and(($this->reserved)($order))->toEqual([$this->s->id => 2, $this->m->id => 1])
        ->and(($this->openShipmentLines)())->toEqual([$this->s->id => 2, $this->m->id => 1]);
});

it('từ chối: cùng size, mẫu khác, vượt số lượng, hết hàng (không nhả gì), hàng đã rời kho, khoá lạc quan, thiếu quyền (L41)', function () {
    $order = ($this->place)();
    $line = $order->lines()->sole();
    [$other] = P::variants(T::product($this->brand->id, ['name' => 'Áo khác']), ['S']);
    I::stock($this->location, $other->id, 5);

    $rejected = fn (string $why) => ['business' => __("ordering::messages.invalid_variant_change.{$why}")];
    ($this->change)($order, $line->id, $this->s->id, 1)->assertSessionHasErrors($rejected('same_variant'));
    ($this->change)($order, $line->id, $other->id, 1)->assertSessionHasErrors($rejected('other_product'));
    ($this->change)($order, $line->id, $this->m->id, 3)->assertSessionHasErrors($rejected('quantity'));

    DB::table('stock_levels')->where('variant_id', $this->m->id)->update(['on_hand' => 1]);
    ($this->change)($order, $line->id, $this->m->id, 2)->assertSessionHasErrors($rejected('out_of_stock'));
    expect(($this->reserved)($order))->toEqual([$this->s->id => 2]);

    $this->post(($this->url)($order).'/change-variant', ['line_id' => $line->id, 'variant_id' => $this->m->id, 'quantity' => 1, 'reason' => 'x', 'lock_version' => $order->lock_version + 5])
        ->assertSessionHasErrors('business');

    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        $shipment = Shipment::query()->where('status', '!=', 'cancelled')->sole();
        app(FulfillmentService::class)->book($shipment->id, 'T1');
        app(FulfillmentService::class)->updateStatus($shipment->id, ShipmentStatus::PickedUp, 'e1', 'staff');
    });
    $this->get(($this->url)($order))->assertInertia(fn (Assert $page) => $page->where('can.change_variant', false));
    ($this->change)($order, $line->id, $this->m->id, 1)->assertSessionHasErrors('business');

    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    ($this->change)($order, $line->id, $this->m->id, 1)->assertForbidden();
});

it('đơn giá flash sale đổi size nhiều lần rồi huỷ một phần, huỷ cả đơn: suất giá hoàn đúng số đã huỷ (L117)', function () {
    $listId = app(ManagedPriceLists::class)->sync('vani.pricing-campaign', '1', new ManagedPriceList(
        'Flash sale', ManagedPriceList::TYPE_SALE, true, [$this->s->id => 200_000], priority: 30,
        quotas: [new PriceQuotaRule(PriceQuotaRule::SCOPE_PRODUCT, $this->s->product_id, 10, 5)],
    ));
    $used = fn (): array => [app(PriceQuotas::class)->status($listId)[0]->sold, (int) DB::table('price_quota_customers')->value('used')];
    $order = ($this->place)(4, 800_000);
    $line = $order->lines()->sole();

    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');

    // Hai lần đổi sang cùng size: lượt dùng phải gộp, không thì lần huỷ sau hoàn gấp đôi.
    ($this->change)($order, $line->id, $this->m->id, 1)->assertSessionHasNoErrors();
    ($this->change)($order, $line->id, $this->m->id, 2)->assertSessionHasNoErrors();
    expect($used())->toBe([4, 4]);

    $moved = $order->lines()->where('variant_id', $this->m->id)->orderByDesc('quantity')->first();
    $this->post(($this->url)($order).'/cancel-lines', ['lines' => [$moved->id => 1], 'reason' => 'khách bớt', 'cause' => 'customer', 'lock_version' => $order->fresh()->lock_version])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($used())->toBe([3, 3]);

    $this->post(($this->url)($order).'/cancel', ['reason' => 'khách huỷ'])->assertRedirect()->assertSessionHasNoErrors();
    expect($used())->toBe([0, 0]);
});
