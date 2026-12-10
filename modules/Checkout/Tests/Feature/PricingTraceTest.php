<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Contracts\Data\LineCancellationCause;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Pricing\Contracts\Data\PriceDecision;
use Modules\Pricing\Contracts\Data\ResolvedPrice;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Promotion\Contracts\PromotionRule;
use Modules\Promotion\Tests\Fixtures\MinSubtotalFixtureRule;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\Money\Money;
use Modules\Tenancy\Contracts\Settings;

require_once __DIR__.'/CheckoutTestHelpers.php';

/*
| Decision trace (0.5.198): vì sao dòng có giá này, khuyến mãi bị kẹp trần/bị thay thế, chốt chặn cắt giảm giá — chụp lúc đặt
| (order_lines.meta.pricing_trace, order_adjustments.meta), đọc qua PriceBreakdown và hiện ở Admin → Đơn hàng.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m] = C::store();
    $this->api = '/api/storefront/v1';
    $this->cart = function (array $lines, array $codes = []): array {
        $created = $this->postJson("{$this->api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        foreach ($lines as [$variant, $quantity]) {
            $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => $quantity], $headers)->assertOk();
        }
        if ($codes !== []) {
            $this->putJson("{$this->api}/carts/{$cart}/vouchers", ['voucher_codes' => $codes], $headers)->assertOk();
        }

        return [$cart, $headers];
    };
    $this->place = function (array $lines, array $codes = []): Order {
        [$cart, $headers] = ($this->cart)($lines, $codes);
        $total = $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()->json('data.total.amount');
        $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => $total]), [...$headers, 'Idempotency-Key' => "trace-{$cart}"])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    };
    $this->lineTrace = fn (Order $order, int $variantId): array => (array) json_decode((string) DB::table('order_lines')->where('order_id', $order->id)->where('variant_id', $variantId)->value('meta'), true)['pricing_trace'];
});

it('dòng đơn chụp vì sao có giá: giá thấp nhất thắng, bảng ưu tiên cao nhưng đắt hơn ghi kết quả, bảng ngoài khung giờ bị loại', function () {
    P::priceList(['code' => 'sale-he', 'type' => 'sale', 'priority' => 10], [$this->s->id => [240_000]]);
    P::priceList(['code' => 'vip', 'type' => 'member', 'priority' => 50], [$this->s->id => [270_000]]);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 11:00', 'Asia/Ho_Chi_Minh'));
    $golden = P::priceList(['code' => 'gio-vang', 'type' => 'sale', 'priority' => 90], [$this->s->id => [150_000]]);
    T::seed(fn () => DB::table('price_lists')->where('id', $golden->id)->update(['recurrence' => json_encode([['days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '12:00', 'to' => '14:00']])]));

    $order = ($this->place)([[$this->s, 1], [$this->m, 1]]);
    $price = ($this->lineTrace)($order, $this->s->id)['price'];

    expect($price['strategy'])->toBe('price_list_priority')
        ->and($price['reason'])->toBe(PriceDecision::REASON_LOWEST_PRICE)
        ->and(array_map(fn (array $candidate): array => [$candidate['price_list_code'], $candidate['amount'], $candidate['outcome']], $price['candidates']))->toBe([
            ['sale-he', 240_000, PriceDecision::OUTCOME_SELECTED],
            ['vip', 270_000, PriceDecision::OUTCOME_HIGHER_PRICE],
            ['base', 300_000, PriceDecision::OUTCOME_HIGHER_PRICE],
        ])
        ->and($price['excluded'])->toBe([['price_list_code' => 'gio-vang', 'reason' => PriceDecision::EXCLUDED_OUTSIDE_SCHEDULE]])
        ->and($price['adjustment'])->toBeNull()
        ->and(($this->lineTrace)($order, $this->m->id)['price']['reason'])->toBe(PriceDecision::REASON_ONLY_PRICE);
});

it('mã độc quyền: ghi số đề xuất trước khi kẹp trần và khuyến mãi bị thay thế; Admin hiện đủ, payload tích hợp không đổi', function () {
    T::seed(fn () => app(Settings::class)->set('core', DiscountCap::SETTING, 30));
    P::priceList(['code' => 'sale-he', 'type' => 'sale', 'priority' => 10], [$this->s->id => [240_000]]);
    $automatic = C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false, 'priority' => 10]);
    $vip = C::promotion(['name' => 'VIP 30%', 'stacking' => 'exclusive', 'action_config' => ['basis_points' => 3000]], ['VIP30' => null]);

    // 640.000 × 30% = 192.000 đề xuất; dòng S đã sale 20% chỉ còn chỗ 30.000 dưới trần 30% → áp 150.000, thay tự động 64.000.
    $order = ($this->place)([[$this->s, 1], [$this->m, 2]], ['VIP30']);
    $meta = json_decode((string) DB::table('order_adjustments')->where('order_id', $order->id)->where('code', 'VIP30')->value('meta'), true);

    expect($meta['requested_amount'])->toBe(192_000)
        ->and($meta['displaced'])->toBe([['promotion_id' => $automatic->id, 'name' => 'Tự động 10%', 'amount' => 64_000]]);

    $breakdown = app(OrderReader::class)->priceBreakdown($order->id);
    expect($breakdown->promotions)->toBe([[
        'promotion_id' => $vip->id, 'name' => 'VIP 30%', 'code' => 'VIP30', 'voucher' => true, 'requested_amount' => 192_000,
        'displaced' => [['promotion_id' => $automatic->id, 'name' => 'Tự động 10%', 'amount' => 64_000]], 'amount' => 150_000,
    ]])
        ->and($breakdown->toArray())->not->toHaveKey('line_traces')
        ->and($breakdown->toArray()['promotions'][0])->toBe(['promotion_id' => $vip->id, 'name' => 'VIP 30%', 'code' => 'VIP30', 'voucher' => true, 'amount' => 150_000]);

    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    $this->get("/admin/orders/orders/{$order->id}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.pricing.promotions.0.requested_amount', 192_000)
        ->where('order.pricing.promotions.0.displaced.0.name', 'Tự động 10%')
        ->where('order.pricing.line_traces.0.sku', $this->s->sku)
        ->where('order.pricing.line_traces.0.price.reason', PriceDecision::REASON_LOWEST_PRICE)
        ->etc());
});

it('khuyến mãi không bị kẹp thì không ghi số đề xuất', function () {
    C::promotion(['name' => 'Giảm 50k', 'action_type' => 'amount_off_order', 'action_config' => ['amount' => 50_000]], ['GIAM50' => null]);

    $order = ($this->place)([[$this->s, 1]], ['GIAM50']);
    $meta = json_decode((string) DB::table('order_adjustments')->where('order_id', $order->id)->value('meta'), true);

    expect($meta)->not->toHaveKey('requested_amount')->not->toHaveKey('displaced')
        ->and(($this->lineTrace)($order, $this->s->id))->not->toHaveKey('guard');
});

it('plugin đổi giá: trace ghi giá trước khi đổi; đổi vượt trần thì ghi đã kẹp', function (int $pluginPrice, string $by) {
    T::seed(fn () => app(Settings::class)->set('core', DiscountCap::SETTING, 50));
    app(HookManager::class)->onFilter('vani.service.pricing.prices', fn (array $prices): array => array_map(
        fn (ResolvedPrice $price): ResolvedPrice => new ResolvedPrice($price->variantId, Money::vnd($pluginPrice), null, null, $price->priceListCode),
        $prices,
    ), 10, 'vani.cod');

    $order = ($this->place)([[$this->s, 1]]);
    $price = ($this->lineTrace)($order, $this->s->id)['price'];

    expect($price['adjustment'])->toBe(['by' => $by, 'original_amount' => 300_000, 'original_compare_at' => null])
        ->and($price['reason'])->toBe(PriceDecision::REASON_ONLY_PRICE);
})->with([
    'trong trần' => [250_000, PriceDecision::ADJUSTED_BY_PLUGIN],
    'vượt trần' => [1_000, PriceDecision::ADJUSTED_BY_PLUGIN_CAPPED],
]);

it('plugin dựng lại giá cùng số tiền không làm mất trace', function () {
    app(HookManager::class)->onFilter('vani.service.pricing.prices', fn (array $prices): array => array_map(
        fn (ResolvedPrice $price): ResolvedPrice => new ResolvedPrice($price->variantId, $price->amount, $price->compareAt, $price->discountPercent, $price->priceListCode),
        $prices,
    ), 10, 'vani.cod');

    $price = ($this->lineTrace)(($this->place)([[$this->s, 1]]), $this->s->id)['price'];

    expect($price['reason'])->toBe(PriceDecision::REASON_ONLY_PRICE)->and($price['adjustment'])->toBeNull();
});

it('chốt chặn checkout cắt giảm giá của hook: dòng đơn ghi số đề xuất và số được phép', function () {
    T::seed(fn () => app(Settings::class)->set('core', DiscountCap::SETTING, 50));
    app(HookManager::class)->onFilter('vani.service.checkout.totals', fn (TotalsContext $context): TotalsContext => $context->withLines(array_map(
        fn (TotalsLine $line): TotalsLine => $line->withDiscount($line->discount->add($context->money(200_000))),
        $context->lines,
    )), 10, 'vani.cod');

    $order = ($this->place)([[$this->s, 1]]);

    expect(($this->lineTrace)($order, $this->s->id)['guard'])->toBe(['requested' => 200_000, 'allowed' => 150_000])
        ->and(app(OrderReader::class)->priceBreakdown($order->id)->lineTraces[0]['guard'])->toBe(['requested' => 200_000, 'allowed' => 150_000]);
});

it('vani:pricing:explain giải thích giá hiện tại của SKU; SKU không có thì báo lỗi', function () {
    P::priceList(['code' => 'sale-he', 'type' => 'sale', 'priority' => 10], [$this->s->id => [240_000]]);

    $this->artisan('vani:pricing:explain', ['sku' => $this->s->sku])
        ->expectsOutputToContain(__('pricing::texts.explain.reason.lowest_price', ['list' => 'sale-he']))
        ->expectsOutputToContain(__('pricing::texts.explain.outcome.higher_price'))
        ->assertSuccessful();
    $this->artisan('vani:pricing:explain', ['sku' => 'KHONG-CO'])->assertFailed();
});

/*
| 0.5.199: giải thích cho khách (Storefront API + theme), khuyến mãi tự động bị bỏ qua, tính lại khi huỷ một phần.
*/

function vipOverAutomatic(): array
{
    T::seed(fn () => app(Settings::class)->set('core', DiscountCap::SETTING, 30));
    P::priceList(['code' => 'sale-he', 'type' => 'sale', 'priority' => 10], [test()->s->id => [240_000]]);
    $automatic = C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false, 'priority' => 10]);
    $vip = C::promotion(['name' => 'VIP 30%', 'stacking' => 'exclusive', 'action_config' => ['basis_points' => 3000]], ['VIP30' => null]);

    return [$automatic, $vip];
}

it('khách thấy lý do ở báo giá (API và trang thanh toán): mã bị giới hạn theo mức giảm tối đa và đã thay khuyến mãi tự động', function () {
    vipOverAutomatic();
    [$cart, $headers] = ($this->cart)([[$this->s, 1], [$this->m, 2]], ['VIP30']);

    $adjustment = $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()->json('data.adjustments.0');
    $note = __('storefront::messages.pricing_note.capped', ['applied' => '150.000 ₫', 'requested' => '192.000 ₫', 'percent' => 30])
        .' '.__('storefront::messages.pricing_note.displaced', ['promotions' => 'Tự động 10%']);

    expect($adjustment['code'])->toBe('VIP30')
        ->and($adjustment['requested_amount']['amount'])->toBe(192_000)
        ->and($adjustment['note'])->toBe($note);

    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $this->post('/gio-hang/ma-giam-gia', ['code' => 'VIP30']);
    $this->get('/thanh-toan')->assertOk()->assertSee('data-pricing-note', false)->assertSee('vì mỗi sản phẩm được giảm tối đa 30%');
});

it('khuyến mãi không bị giới hạn: không có note, requested_amount null', function () {
    C::promotion(['name' => 'Giảm 50k', 'action_type' => 'amount_off_order', 'action_config' => ['amount' => 50_000]], ['GIAM50' => null]);
    [$cart, $headers] = ($this->cart)([[$this->s, 1]], ['GIAM50']);

    $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()
        ->assertJsonPath('data.adjustments.0.requested_amount', null)
        ->assertJsonPath('data.adjustments.0.note', null)
        ->assertJsonPath('data.skipped_promotions', []);
});

it('khuyến mãi tự động bị kẹp về 0 không còn im lặng: khách thấy lý do ở giỏ và báo giá, đơn lưu trace, Admin hiện', function () {
    T::seed(fn () => app(Settings::class)->set('core', DiscountCap::SETTING, 50));
    P::priceList(['code' => 'sale-sau', 'type' => 'sale', 'priority' => 10], [$this->s->id => [150_000]]);
    $automatic = C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false]);
    [$cart, $headers] = ($this->cart)([[$this->s, 1]]);
    $message = __('storefront::messages.pricing_note.skipped_discount_cap', ['name' => 'Tự động 10%', 'percent' => 50]);

    $this->getJson("{$this->api}/carts/{$cart}", $headers)->assertOk()
        ->assertJsonPath('data.skipped_promotions', [['name' => 'Tự động 10%', 'reason' => 'discount_cap', 'message' => $message]]);
    $total = $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()
        ->assertJsonPath('data.skipped_promotions.0.message', $message)
        ->assertJsonPath('data.discount.amount', 0)
        ->json('data.total.amount');
    $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => $total]), [...$headers, 'Idempotency-Key' => "trace-skip-{$cart}"])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->sole();

    $skipped = [['promotion_id' => $automatic->id, 'name' => 'Tự động 10%', 'reason' => 'discount_cap', 'requested_amount' => 15_000]];
    expect($order->meta['pricing_trace']['skipped_promotions'])->toBe($skipped)
        ->and(app(OrderReader::class)->priceBreakdown($order->id)->skippedPromotions)->toBe($skipped)
        ->and(app(OrderReader::class)->priceBreakdown($order->id)->toArray())->not->toHaveKey('skipped_promotions');

    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    $this->get("/admin/orders/orders/{$order->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('order.pricing.skipped_promotions.0.reason', 'discount_cap')->etc());
});

it('khuyến mãi tự động vượt ngân sách: ghi vào trace đơn, không hiện cho khách', function () {
    $automatic = C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false, 'budget_amount' => 10_000]);
    [$cart, $headers] = ($this->cart)([[$this->s, 1]]);

    $quote = $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()->assertJsonPath('data.skipped_promotions', [])->json('data');
    $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => $quote['total']['amount']]), [...$headers, 'Idempotency-Key' => "trace-budget-{$cart}"])->assertCreated();

    expect(Order::query()->withoutGlobalScopes()->sole()->meta['pricing_trace']['skipped_promotions'])
        ->toBe([['promotion_id' => $automatic->id, 'name' => 'Tự động 10%', 'reason' => 'budget_exhausted', 'requested_amount' => 30_000]]);
});

it('huỷ một phần (lỗi shop): số đề xuất trước trần tính lại theo số lượng còn lại', function () {
    C::autoConfirmCod();
    [, $vip] = vipOverAutomatic();
    $order = ($this->place)([[$this->s, 1], [$this->m, 2]], ['VIP30']);
    $mLine = $order->lines()->where('variant_id', $this->m->id)->sole();

    // Lúc đặt: S đề xuất 72.000 (áp 30.000), M 120.000 (áp 120.000) → 192.000 / 150.000.
    expect(app(OrderReader::class)->priceBreakdown($order->id)->promotions[0])->toMatchArray(['requested_amount' => 192_000, 'amount' => 150_000]);

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderCommands::class)->cancelLines($order->id, [$mLine->id => 1], 'hết hàng', $order->fresh()->lock_version));

    // Còn 1 M: đề xuất 72.000 + 60.000 = 132.000, áp 30.000 + 60.000 = 90.000.
    expect(app(OrderReader::class)->priceBreakdown($order->id)->promotions[0])->toMatchArray(['promotion_id' => $vip->id, 'requested_amount' => 132_000, 'amount' => 90_000]);
});

it('huỷ một phần (khách bớt, thu hồi): dòng bị thu hồi bỏ số đề xuất, không còn nói "bị giới hạn"', function () {
    C::autoConfirmCod();
    T::seed(fn () => app(Settings::class)->set('core', DiscountCap::SETTING, 30));
    P::priceList(['code' => 'sale-he', 'type' => 'sale', 'priority' => 10], [$this->s->id => [240_000]]);
    app(Extensions::class)->tag([MinSubtotalFixtureRule::class], PromotionRule::TAG);
    $vip = C::promotion(['name' => 'VIP 30% đơn từ 600k', 'action_config' => ['basis_points' => 3000]], ['VIP30' => null]);
    T::seed(fn () => $vip->rules()->create(['rule_type' => 'fixture_min_subtotal', 'config' => ['min' => 600_000]]));
    $order = ($this->place)([[$this->s, 1], [$this->m, 2]], ['VIP30']);
    $mLine = $order->lines()->where('variant_id', $this->m->id)->sole();
    expect(app(OrderReader::class)->priceBreakdown($order->id)->promotions[0]['requested_amount'])->toBe(192_000);

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderCommands::class)->cancelLines($order->id, [$mLine->id => 1], 'khách bớt', $order->fresh()->lock_version, LineCancellationCause::Customer));

    $metas = $order->lines()->get()->mapWithKeys(fn ($line): array => [$line->variant_id => $line->meta]);
    expect($metas[$this->s->id]['promotions_requested'])->not->toHaveKey($vip->id)
        ->and(collect(app(OrderReader::class)->priceBreakdown($order->id)->promotions)->firstWhere('promotion_id', $vip->id)['requested_amount'] ?? null)->toBeNull();
});
