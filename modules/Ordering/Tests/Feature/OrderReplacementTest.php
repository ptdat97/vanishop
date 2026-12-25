<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Persistence\Models\OrderLine;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;
use Modules\Pricing\Contracts\Data\ManagedPriceList;
use Modules\Pricing\Contracts\Data\PriceQuotaRule;
use Modules\Pricing\Contracts\ManagedPriceLists;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Promotion\Contracts\PromotionRule;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Tests\Fixtures\MinSubtotalFixtureRule;

require_once __DIR__.'/OrderEditHelpers.php';

/*
| Đổi hàng đã đặt sang mẫu khác trước khi hàng rời kho (L117 đợt 3, phương án 4A): mẫu mới theo giá hiện tại và không được giảm,
| nhưng được tính vào điều kiện khuyến mãi của hàng còn lại. Đơn 2 × S 300.000 + phí giao 30.000.
*/
beforeEach(function () {
    H::prepare($this);
    app(Extensions::class)->tag([MinSubtotalFixtureRule::class], PromotionRule::TAG);
    $this->promotion = function (array $with, int $min = 500_000): Promotion {
        $promotion = C::promotion($with);
        T::seed(fn () => $promotion->rules()->create(['rule_type' => 'fixture_min_subtotal', 'config' => ['min' => $min]]));

        return $promotion;
    };
    $this->preview = fn (Order $order, int $lineId, int $variantId, int $quantity = 1) => $this->postJson("/admin/orders/orders/{$order->id}/lines/{$lineId}/replace/preview", ['variant_id' => $variantId, 'quantity' => $quantity]);
    $this->replace = fn (Order $order, int $lineId, int $variantId, int $expectedTotal, array $with = []) => $this->post("/admin/orders/orders/{$order->id}/lines/{$lineId}/replace", [
        'variant_id' => $variantId, 'quantity' => 1, 'reason' => 'khách đổi ý', 'expected_total' => $expectedTotal, 'customer_agreed' => true, 'lock_version' => $order->fresh()->lock_version, ...$with,
    ]);
    $this->amounts = fn (Order $order): array => $order->lines()->orderBy('id')->get()->map(fn (OrderLine $line): array => [$line->variant_id, $line->quantity, $line->discount_amount, $line->total_amount])->all();
    $this->usage = fn (Promotion $promotion): int => (int) DB::table('promotion_usages')->where('promotion_id', $promotion->id)->value('discount_amount');
});

it('cả đơn sau khi đổi vẫn đủ điều kiện: hàng còn lại giữ mã, mẫu mới giá hiện tại; tiền thu hộ, hàng giữ và vận đơn theo đơn mới', function () {
    $promotion = ($this->promotion)(['action_type' => 'percent_off_order', 'action_config' => ['basis_points' => 1000]]);
    $dress = H::product($this, 'Váy xếp ly', 400_000);
    $order = ($this->place)([], 2);
    expect($order->total_amount)->toBe(570_000);
    $line = $order->lines()->sole();
    $first = ($this->shipment)($order);
    $this->get("/admin/orders/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('can.replace_line', true));

    ($this->preview)($order, $line->id, $dress->id)->assertOk()
        ->assertJson(['line' => ['unit_amount' => 400_000, 'available' => 10], 'removed' => 270_000, 'clawback' => 0, 'issues' => [], 'total' => 700_000]);
    expect(($this->amounts)($order))->toBe([[$this->s->id, 2, 60_000, 540_000]]); // xem trước không ghi gì
    Event::fake([OrderAmountChanged::class]);
    ($this->replace)($order, $line->id, $dress->id, 700_000)->assertSessionHasNoErrors();

    $added = $order->lines()->where('variant_id', $dress->id)->sole();
    expect(($this->amounts)($order))->toBe([[$this->s->id, 1, 30_000, 270_000], [$dress->id, 1, 0, 400_000]])
        ->and($order->fresh()->only(['subtotal_amount', 'discount_amount', 'shipping_amount', 'total_amount']))->toBe(['subtotal_amount' => 700_000, 'discount_amount' => 30_000, 'shipping_amount' => 30_000, 'total_amount' => 700_000])
        ->and(($this->payments)($order))->toBe([[700_000, 0, 'pending']])
        ->and($first->fresh()->status)->toBe(ShipmentStatus::Cancelled)
        ->and([($this->shipment)($order)->cod_amount, ($this->shipped)($order)])->toBe([700_000, [$line->id => 1, $added->id => 1]])
        ->and([($this->reserved)($this->s->id), ($this->reserved)($dress->id)])->toBe([1, 1])
        ->and(($this->usage)($promotion))->toBe(30_000)
        ->and(json_decode((string) DB::table('order_events')->where('type', 'line_replaced')->value('data'), true))->toMatchArray(['line_id' => $line->id, 'new_line_id' => $added->id, 'from_total' => 570_000, 'to_total' => 700_000, 'customer_agreed' => true]);
    Event::assertDispatched(OrderAmountChanged::class, fn (OrderAmountChanged $event) => $event->kind === OrderAmountChanged::LINE_REPLACED && $event->changesLines() && $event->difference() === 130_000);
    ($this->clean)($order);

    // Khách bỏ tiếp mẫu mới: cả đơn còn 300.000, dưới ngưỡng → thu hồi mã.
    ($this->cancelLine)($order, $added->id, 1);
    expect($order->fresh()->total_amount)->toBe(330_000)->and(($this->usage)($promotion))->toBe(0);
    ($this->clean)($order);
});

it('mẫu mới làm cả đơn dưới ngưỡng: xem trước báo phần ưu đãi mất, đơn chỉ giảm phần chênh còn lại', function () {
    ($this->promotion)(['action_type' => 'percent_off_order', 'action_config' => ['basis_points' => 1000]]);
    $scarf = H::product($this, 'Khăn', 100_000);
    $order = ($this->place)([], 2);
    $line = $order->lines()->sole();

    ($this->preview)($order, $line->id, $scarf->id)->assertOk()->assertJson(['removed' => 270_000, 'clawback' => 30_000, 'total' => 430_000]);
    ($this->replace)($order, $line->id, $scarf->id, 430_000, ['customer_agreed' => false])->assertSessionHasNoErrors();
    expect(($this->amounts)($order))->toBe([[$this->s->id, 1, 0, 300_000], [$scarf->id, 1, 0, 100_000]])
        ->and(($this->payments)($order))->toBe([[430_000, 0, 'pending']])
        ->and((int) DB::table('order_adjustments')->whereIn('type', ['line_replaced', 'promotion_clawback'])->sum('amount'))->toBe(430_000 - 570_000)
        ->and(app(OrderReader::class)->replacements($order->id))->toHaveCount(1)
        ->and(app(OrderReader::class)->replacements($order->id)[0])->toMatchArray([
            'reason' => 'khách đổi ý', 'order_line_id' => $line->id, 'variant_id' => $this->s->id, 'new_order_line_id' => $order->lines()->where('variant_id', $scarf->id)->value('id'),
            'new_variant_id' => $scarf->id, 'quantity' => 1, 'amount' => 270_000, 'added_amount' => 100_000, 'promotion_clawback' => 30_000,
        ]);
    ($this->clean)($order);
});

it('mã giảm số tiền cố định: mẫu mới không chia bớt phần giảm của hàng còn lại, kể cả khi khách bớt hàng sau đó', function () {
    ($this->promotion)(['action_type' => 'amount_off', 'action_config' => ['amount' => 90_000]], 400_000);
    $dress = H::product($this, 'Váy xếp ly', 400_000);
    $order = ($this->place)([], 3); // 900.000 − 90.000
    $line = $order->lines()->sole();

    ($this->replace)($order, $line->id, $dress->id, 600_000 - 60_000 + 400_000 + 30_000)->assertSessionHasNoErrors();
    expect(($this->amounts)($order))->toBe([[$this->s->id, 2, 60_000, 540_000], [$dress->id, 1, 0, 400_000]]);
    ($this->cancelLine)($order, $line->id, 1);
    expect(($this->amounts)($order))->toBe([[$this->s->id, 1, 30_000, 270_000], [$dress->id, 1, 0, 400_000]]);
    ($this->clean)($order);
});

it('đơn đã trả: mẫu đắt hơn thu phần thiếu khi giao, mẫu rẻ hơn hoàn phần chênh', function (int $price, array $payments, int $cod) {
    $other = H::product($this, 'Mẫu khác', $price);
    $order = ($this->paid)();
    ($this->replace)($order, $order->lines()->value('id'), $other->id, $price + 30_000)->assertSessionHasNoErrors();

    expect(array_map(fn (array $payment): array => [$payment[0], $payment[2]], ($this->payments)($order)))->toBe($payments)
        ->and((int) DB::table('refunds')->sum('amount'))->toBe(max(0, 300_000 - $price))
        ->and([($this->shipment)($order)->cod_amount, $order->fresh()->supplement_due_amount])->toBe([$cod, $cod])
        ->and([($this->reserved)($this->s->id), ($this->reserved)($other->id)])->toBe([0, 1]);
    ($this->clean)($order);
})->with([
    'đắt hơn' => [450_000, [[330_000, 'paid'], [150_000, 'pending']], 150_000],
    'rẻ hơn' => [200_000, [[330_000, 'partially_refunded']], 0],
]);

it('mẫu cùng giá: không cần khách đồng ý thêm tiền, vận đơn vẫn dựng lại theo hàng mới', function () {
    $other = H::product($this, 'Đầm khác', 300_000);
    $order = ($this->place)();
    $first = ($this->shipment)($order);
    ($this->replace)($order, $order->lines()->value('id'), $other->id, 330_000, ['customer_agreed' => false])->assertSessionHasNoErrors();

    $added = $order->lines()->where('variant_id', $other->id)->sole();
    expect(($this->shipment)($order)->id)->not->toBe($first->id)->and(($this->shipped)($order))->toBe([$added->id => 1]);
    ($this->clean)($order);
    ($this->deliver)($order);
    expect($order->fresh()->payment_status)->toBe('cod_collected');
});

it('đổi hàng khách thêm sau khi đặt: mẫu thay thế vẫn không tính vào khuyến mãi', function () {
    ($this->promotion)(['action_type' => 'percent_off_order', 'action_config' => ['basis_points' => 1000]]);
    [$scarf, $dress] = [H::product($this, 'Khăn', 100_000), H::product($this, 'Váy xếp ly', 400_000)];
    $order = ($this->place)([], 2);
    [$original] = $order->lines()->get()->all();
    ($this->add)($order, [$scarf->id => 1], 670_000)->assertSessionHasNoErrors();
    ($this->replace)($order, $order->lines()->where('variant_id', $scarf->id)->value('id'), $dress->id, 970_000)->assertSessionHasNoErrors();
    expect($original->fresh()->discount_amount)->toBe(60_000);

    ($this->cancelLine)($order, $original->id, 1);
    expect($original->fresh()->discount_amount)->toBe(0); // còn 300.000 hàng đặt lúc đầu
    ($this->clean)($order);
});

it('suất giá: trả suất của mẫu cũ, trừ suất của mẫu mới', function () {
    $dress = H::product($this, 'Váy xếp ly', 400_000);
    $listId = app(ManagedPriceLists::class)->sync('vani.pricing-campaign', '1', new ManagedPriceList(
        'Flash sale', ManagedPriceList::TYPE_SALE, true, [$this->s->id => 200_000, $dress->id => 250_000], priority: 30, quotas: [new PriceQuotaRule(PriceQuotaRule::SCOPE_LIST, 0, 10, 1)],
    ));
    $order = ($this->place)();
    $line = $order->lines()->sole();
    // Khách đã dùng hết lượt cho mẫu cũ; đổi đi thì lượt đó dùng được cho mẫu mới.
    ($this->preview)($order, $line->id, $dress->id)->assertOk()->assertJson(['line' => ['unit_amount' => 250_000], 'issues' => [], 'total' => 280_000]);
    $used = fn (): array => [app(PriceQuotas::class)->status($listId)[0]->sold, (int) DB::table('price_quota_customers')->value('used'), DB::table('price_quota_usages')->where('quantity', '>', 0)->pluck('quantity', 'variant_id')->all()];
    expect($used())->toBe([1, 1, [$this->s->id => 1]]); // xem trước không đụng suất

    ($this->replace)($order, $line->id, $dress->id, 280_000)->assertSessionHasNoErrors();
    expect($used())->toBe([1, 1, [$dress->id => 1]]);
});

it('từ chối và giữ nguyên đơn: cùng mẫu, hết hàng, giá vừa đổi, chưa hỏi khách, có phí kèm, quá số lượng, đơn không cho sửa, thiếu quyền', function () {
    $dress = H::product($this, 'Váy xếp ly', 400_000, stock: 0);
    $coat = H::product($this, 'Áo khoác', 500_000);
    $order = ($this->place)();
    $lineId = (int) $order->lines()->value('id');
    $rejected = function (Order $target, int $variantId, int $total, string $message, array $with = []): void {
        $state = fn (): array => [$target->fresh()->total_amount, ($this->amounts)($target), ($this->reserved)($this->s->id), DB::table('order_events')->where('type', 'line_replaced')->count()];
        $before = $state();
        ($this->replace)($target, (int) $target->lines()->value('id'), $variantId, $total, $with)->assertSessionHasErrors(['business' => $message]);
        expect($state())->toBe($before);
    };
    $why = fn (string $key): string => __("ordering::messages.invalid_replacement.{$key}");

    $rejected($order, $this->m->id, 230_000, $why('same_product'));
    $rejected($order, $dress->id, 430_000, __('ordering::messages.added_line_out_of_stock', ['sku' => $dress->sku, 'available' => 0]));
    $rejected($order, $coat->id, 520_000, $why('price_changed'));
    $rejected($order, $coat->id, 530_000, __('ordering::messages.customer_agreement_required'), ['customer_agreed' => false]);
    $rejected($order, $coat->id, 530_000, $why('quantity'), ['quantity' => 2]);
    $rejected($order, 999_999, 330_000, $why('unavailable'));
    $rejected($order, $coat->id, 530_000, __('ordering::messages.stale'), ['lock_version' => 999]);
    ($this->replace)($order, $lineId, $coat->id, 530_000, ['reason' => ''])->assertSessionHasErrors('reason');

    $other = ($this->place)();
    ($this->replace)($order, (int) $other->lines()->value('id'), $coat->id, 530_000)->assertSessionHasErrors(['business' => $why('quantity')]); // dòng của đơn khác
    DB::table('order_fees')->insert(['order_id' => $other->id, 'order_line_id' => $other->lines()->value('id'), 'source' => 'x', 'code' => 'x', 'label' => 'Khắc tên', 'amount' => 0, 'tax_rate_bp' => 0, 'tax_amount' => 0]);
    $rejected($other, $coat->id, 530_000, $why('line_fees'));

    $closed = __('ordering::messages.cannot_replace_line');
    $rejected(($this->place)(['payment_method' => 'fake_online']), $coat->id, 530_000, $closed);
    ($this->deliver)($order);
    $rejected($order, $coat->id, 530_000, $closed);

    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    ($this->replace)($order, $lineId, $coat->id, 530_000)->assertForbidden();
    ($this->preview)($order, $lineId, $coat->id)->assertForbidden();
});
