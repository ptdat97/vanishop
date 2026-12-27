<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Plugin\PromotionRules\PromotionRulesServiceProvider;

require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Tổ hợp các tầng giảm giá (đánh giá rủi ro sau Core 0.5.189–0.5.196): bảng giá (giá thấp nhất thắng) × khuyến mãi tự
| động (cộng dồn / độc quyền) × mã giảm tiền hàng (cộng dồn / độc quyền / đơn tối thiểu sau giảm, cả hai mã cùng loại)
| × giảm phí giao (mã freeship / freeship tự động theo ngưỡng) × trần giảm của cửa hàng; thuế VAT 10% đã gồm trong giá.
| Đi trọn giỏ → báo giá → đặt hàng qua Storefront API, rồi kiểm bất biến trên đơn đã ghi:
|   T1 giá bán = giá thấp nhất trong các bảng đang hiệu lực, không cao hơn niêm yết; giá gạch = niêm yết khi có giảm.
|   T2 báo giá = đơn: tổng đặt bằng đúng tổng báo giá (expected_total), từng dòng cùng giảm giá.
|   T3 0 ≤ giảm giá dòng ≤ thành tiền dòng; phí giao ≥ 0.
|   T4 khuyến mãi không đẩy tổng giảm của dòng (giá gạch + giảm dòng) vượt trần so với niêm yết.
|   T5 quy ra được: Σ điều chỉnh tiền hàng = Σ giảm giá dòng; điều chỉnh phí giao = phí gốc − phí đã giảm.
|   T6 thuế tính trên số sau giảm: thuế dòng = VAT gồm trong (thành tiền − giảm); thuế đơn = Σ thuế dòng.
|   T7 tầng giá cân (I7): niêm yết − giảm bằng giá = tạm tính; tạm tính − các khoản giảm + phí giao = tổng.
|   T8 mã: mỗi mã khách nhập hoặc được áp hoặc có lý do từ chối (không mất im lặng); tối đa một mã mỗi loại.
|   T9 độc quyền: khuyến mãi độc quyền tiền hàng đang áp thì là khoản giảm tiền hàng duy nhất.
|   T10 thêm mã không bao giờ làm giảm phần giảm tiền hàng khách đã có (mã kém hơn thì bị từ chối, lợi hơn thì thay).
|   T11 freeship theo ngưỡng (sau giảm): phí giao 0 khi tiền hàng sau giảm ≥ ngưỡng, ngược lại gợi ý đúng số còn thiếu.
*/

const STACK_LIST_S = 300_000;

const STACK_LIST_M = 200_000;

const STACK_SHIPPING = 30_000;

const STACK_FREESHIP_OVER = 500_000;

dataset('stack_prices', [
    'niêm yết' => [[]],
    'sale 20%' => [[['type' => 'sale', 'priority' => 10, 's' => 240_000]]],
    'bảng priority cao nhưng đắt hơn' => [[['type' => 'sale', 'priority' => 10, 's' => 240_000], ['type' => 'member', 'priority' => 50, 's' => 270_000]]],
    'sale sâu 45%' => [[['type' => 'sale', 'priority' => 10, 's' => 165_000]]],
]);

dataset('stack_automatic', [
    'không' => [null],
    'tự động 10% cộng dồn' => ['combinable'],
    'tự động 15% độc quyền' => ['exclusive'],
]);

dataset('stack_vouchers', [
    'không mã' => [[]],
    'GIAM50' => [['GIAM50']],
    'VIP30 độc quyền' => [['VIP30']],
    'MIN700 sau giảm' => [['MIN700']],
    'hai mã cùng loại' => [['GIAM50', 'VIP30']],
    'mã + freeship' => [['GIAM50', 'FREESHIP']],
]);

dataset('stack_shipping', [
    'phí thường' => [false],
    'freeship từ 500k' => [true],
]);

dataset('stack_cap', [
    'trần 50%' => [50],
    'trần 30%' => [30],
]);

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m] = C::store();
    config(['vani.shipping-flat-rate.fee' => STACK_SHIPPING]);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install('vani.promotion-rules');
        app(PluginManager::class)->enable('vani.promotion-rules');
    });
    app()->register(PromotionRulesServiceProvider::class);
    app(PluginActivation::class)->flush();
    $this->api = '/api/storefront/v1';
});

/**
 * Dựng tầng giảm theo tổ hợp; trả về giá S kỳ vọng (T1).
 *
 * @param  list<array{type: string, priority: int, s: int}>  $lists
 */
function stackSetup(object $test, array $lists, ?string $automatic, bool $autoFreeShipping, int $capPercent): int
{
    T::seed(fn () => app(Settings::class)->set('core', DiscountCap::SETTING, $capPercent));
    foreach ($lists as $list) {
        P::priceList(['type' => $list['type'], 'priority' => $list['priority']], [$test->s->id => [$list['s']]]);
    }
    if ($automatic !== null) {
        C::promotion($automatic === 'exclusive'
            ? ['name' => 'Tự động 15% độc quyền', 'requires_voucher' => false, 'priority' => 20, 'stacking' => 'exclusive', 'action_config' => ['basis_points' => 1500]]
            : ['name' => 'Tự động 10%', 'requires_voucher' => false, 'priority' => 10]);
    }
    C::promotion(['name' => 'Mã giảm 50k', 'action_type' => 'amount_off_order', 'action_config' => ['amount' => 50_000]], ['GIAM50' => null]);
    C::promotion(['name' => 'VIP 30% độc quyền', 'stacking' => 'exclusive', 'action_config' => ['basis_points' => 3000]], ['VIP30' => null]);
    $min = C::promotion(['name' => 'Giảm 50k đơn từ 700k', 'action_type' => 'amount_off_order', 'action_config' => ['amount' => 50_000]], ['MIN700' => null]);
    C::promotion(['name' => 'Mã freeship', 'action_type' => 'free_shipping', 'action_config' => []], ['FREESHIP' => null]);
    T::seed(fn () => $min->rules()->create(['rule_type' => 'min_order_subtotal', 'config' => ['min_subtotal' => 700_000]]));
    if ($autoFreeShipping) {
        $free = C::promotion(['name' => 'Freeship từ 500k', 'requires_voucher' => false, 'action_type' => 'free_shipping', 'action_config' => []]);
        T::seed(fn () => $free->rules()->create(['rule_type' => 'min_order_subtotal', 'config' => ['min_subtotal' => STACK_FREESHIP_OVER]]));
    }

    return min([STACK_LIST_S, ...array_column($lists, 's')]);
}

it('mọi tổ hợp giá + khuyến mãi + mã + phí giao + thuế giữ bất biến từ báo giá tới đơn', function (array $lists, ?string $automatic, array $codes, bool $autoFreeShipping, int $capPercent) {
    $expectedUnitS = stackSetup($this, $lists, $automatic, $autoFreeShipping, $capPercent);

    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->m->id, 'quantity' => 2], $headers)->assertOk();

    $baseline = $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()->json('data');
    $goodsDiscount = fn (array $quote): int => array_sum(array_map(fn (array $line): int => $line['discount']['amount'], $quote['lines']));
    $rejectedOnApply = [];
    if ($codes !== []) {
        $rejectedOnApply = $this->putJson("{$this->api}/carts/{$cart}/vouchers", ['voucher_codes' => $codes], $headers)->assertOk()->json('meta.rejected_vouchers') ?? [];
    }
    $quote = $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()->json('data');

    // T10 thêm mã không làm khách mất phần giảm tiền hàng đang có.
    expect($goodsDiscount($quote))->toBeGreaterThanOrEqual($goodsDiscount($baseline), 'T10 giảm tiền hàng sau khi thêm mã');

    // T8 mã không mất im lặng; tối đa một mã mỗi loại.
    $applied = array_values(array_filter(array_column($quote['adjustments'], 'code')));
    // Mã bị từ chối khi nhập (PUT) có lý do ở meta và không được lưu vào giỏ; mã đã lưu mà không áp thì có lý do ở báo giá.
    $rejected = [...array_column($rejectedOnApply, 'code'), ...array_column($quote['rejected_vouchers'], 'code')];
    expect(array_filter(array_column([...$rejectedOnApply, ...$quote['rejected_vouchers']], 'reason'), fn ($reason): bool => $reason === null || $reason === ''))->toBe([], 'T8 từ chối không có lý do');
    foreach ($codes as $code) {
        expect(in_array($code, $applied, true) || in_array($code, $rejected, true))->toBeTrue("T8 mã {$code} không được áp cũng không bị từ chối");
    }
    expect(count(array_intersect($applied, ['GIAM50', 'VIP30', 'MIN700'])))->toBeLessThanOrEqual(1, 'T8 hai mã tiền hàng cùng áp')
        ->and(count($applied))->toBeLessThanOrEqual(2, 'T8 quá hai mã');

    $placed = $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['expected_total' => $quote['total']['amount']]), [...$headers, 'Idempotency-Key' => "stack-{$cart}"]);
    $placed->assertCreated();

    $order = Order::query()->withoutGlobalScopes()->sole();
    $lines = DB::table('order_lines')->where('order_id', $order->id)->orderBy('id')->get();
    $adjustments = DB::table('order_adjustments')->where('order_id', $order->id)->get();
    $capBasisPoints = $capPercent * 100;

    // T2 báo giá = đơn.
    expect($order->total_amount)->toBe($quote['total']['amount'], 'T2 tổng')
        ->and($lines->pluck('discount_amount')->map(fn ($amount): int => (int) $amount)->all())->toBe(array_map(fn (array $line): int => $line['discount']['amount'], $quote['lines']), 'T2 giảm từng dòng');

    // T1 giá thấp nhất thắng, không nâng giá.
    $lineS = $lines->firstWhere('variant_id', $this->s->id);
    expect((int) $lineS->unit_amount)->toBe($expectedUnitS, 'T1 giá S')
        ->and((int) $lineS->compare_at_amount)->toBe($expectedUnitS < STACK_LIST_S ? STACK_LIST_S : 0, 'T1 giá gạch S');

    $lineTaxTotal = 0;
    foreach ($lines as $line) {
        $subtotal = (int) $line->subtotal_amount;
        $discount = (int) $line->discount_amount;
        $reference = $line->compare_at_amount !== null && (int) $line->compare_at_amount > (int) $line->unit_amount ? (int) $line->compare_at_amount * (int) $line->quantity : $subtotal;
        $markdown = $reference - $subtotal;
        $ceiling = intdiv($reference * $capBasisPoints, 10_000);

        // T3, T4, T6.
        expect($discount)->toBeGreaterThanOrEqual(0, 'T3 giảm âm')->toBeLessThanOrEqual($subtotal, 'T3 giảm quá thành tiền')
            ->and($discount)->toBeLessThanOrEqual(max(0, $ceiling - $markdown), "T4 vượt trần dòng {$line->variant_id}")
            ->and((int) $line->total_amount)->toBe($subtotal - $discount, 'T6 thành tiền dòng')
            ->and((int) $line->tax_amount)->toBe(Money::vnd($subtotal - $discount)->includedTax(1000)->amount, "T6 thuế dòng {$line->variant_id}");
        $lineTaxTotal += (int) $line->tax_amount;
    }
    expect($order->tax_amount)->toBe($lineTaxTotal, 'T6 thuế đơn');

    // T5 quy ra được.
    $shippingAdjustments = $adjustments->filter(fn ($row): bool => (json_decode((string) $row->meta, true)['target'] ?? null) === 'shipping');
    $goodsAdjustments = $adjustments->reject(fn ($row): bool => (json_decode((string) $row->meta, true)['target'] ?? null) === 'shipping');
    expect(-(int) $goodsAdjustments->sum('amount'))->toBe((int) $lines->sum('discount_amount'), 'T5 điều chỉnh tiền hàng ≠ Σ giảm dòng')
        ->and(-(int) $shippingAdjustments->sum('amount'))->toBe(STACK_SHIPPING - $order->shipping_amount, 'T5 điều chỉnh phí giao')
        ->and($order->shipping_amount)->toBeGreaterThanOrEqual(0, 'T3 phí giao âm');

    // T7 tầng giá cân.
    $pricing = app(OrderReader::class)->priceBreakdown($order->id);
    $discounts = $pricing->promotionDiscount + $pricing->voucherDiscount + $pricing->otherDiscount;
    expect($pricing->listAmount - $pricing->markdown)->toBe($pricing->subtotal, 'T7 niêm yết')
        ->and($pricing->subtotal - $discounts + $pricing->shipping)->toBe($order->total_amount, 'T7 tổng')
        ->and($pricing->taxIncluded)->toBe($order->tax_amount, 'T7 thuế');

    // T9 độc quyền.
    $exclusiveIds = DB::table('promotions')->where('stacking', 'exclusive')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    $goodsPromotionIds = $goodsAdjustments->map(fn ($row): int => (int) json_decode((string) $row->meta, true)['promotion_id'])->values()->all();
    if (array_intersect($goodsPromotionIds, $exclusiveIds) !== []) {
        expect($goodsPromotionIds)->toHaveCount(1, 'T9 độc quyền đi kèm khoản giảm tiền hàng khác');
    }

    // T11 freeship theo ngưỡng tính sau giảm.
    $afterDiscount = (int) $lines->sum('total_amount');
    if ($autoFreeShipping && ! in_array('FREESHIP', $applied, true)) {
        expect($order->shipping_amount)->toBe($afterDiscount >= STACK_FREESHIP_OVER ? 0 : STACK_SHIPPING, 'T11 phí giao theo ngưỡng');
        if ($afterDiscount < STACK_FREESHIP_OVER) {
            expect(collect($quote['promotion_hints'])->firstWhere('target', 'shipping')['shortfall']['amount'] ?? null)->toBe(STACK_FREESHIP_OVER - $afterDiscount, 'T11 số còn thiếu');
        }
    }
})->with('stack_prices')->with('stack_automatic')->with('stack_vouchers')->with('stack_shipping')->with('stack_cap');

/*
| Kịch bản đối chiếu bằng số tính tay (oracle), để bất biến không xanh nhờ hai bên cùng sai.
*/

it('số tính tay: sale 20% + tự động 10% + mã 50k + freeship ngưỡng + VAT gồm', function () {
    stackSetup($this, [['type' => 'sale', 'priority' => 10, 's' => 240_000]], 'combinable', true, 50);
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->m->id, 'quantity' => 2], $headers)->assertOk();
    $this->putJson("{$this->api}/carts/{$cart}/vouchers", ['voucher_codes' => ['GIAM50']], $headers)->assertOk();

    // Tạm tính 240k + 400k = 640k; tự động 10% = 64k; mã 50k; còn 526k ≥ 500k → miễn phí giao.
    // VAT gồm: 526.000 × 10/110 phân theo dòng (S 197.250 → 17.932; M 328.750 → 29.886) = 47.818.
    $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()
        ->assertJsonPath('data.subtotal.amount', 640_000)
        ->assertJsonPath('data.discount.amount', 114_000)
        ->assertJsonPath('data.shipping_discount.amount', STACK_SHIPPING)
        ->assertJsonPath('data.shipping_fee.amount', 0)
        ->assertJsonPath('data.tax_included.amount', 47_818)
        ->assertJsonPath('data.total.amount', 526_000);
});

it('số tính tay: sale 20% + VIP30 độc quyền thay khuyến mãi tự động, bị kẹp trần 30% ở dòng đã sale', function () {
    stackSetup($this, [['type' => 'sale', 'priority' => 10, 's' => 240_000]], 'combinable', false, 30);
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->m->id, 'quantity' => 2], $headers)->assertOk();
    $this->putJson("{$this->api}/carts/{$cart}/vouchers", ['voucher_codes' => ['VIP30']], $headers)->assertOk();

    // S: niêm yết 300k, đã sale 60k (20%); trần 30% = 90k → VIP30 còn được giảm tối đa 30k (thay vì 72k).
    // M: 400k × 30% = 120k (chạm đúng trần). VIP30 = 150k > tự động 10% (64k) → thay thế.
    $quote = $this->postJson("{$this->api}/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk();
    $quote->assertJsonPath('data.lines.0.discount.amount', 30_000)
        ->assertJsonPath('data.lines.1.discount.amount', 120_000)
        ->assertJsonPath('data.rejected_vouchers', [])
        ->assertJsonPath('data.total.amount', 640_000 - 150_000 + STACK_SHIPPING);
    expect(array_column($quote->json('data.adjustments'), 'label'))->toBe(['VIP 30% độc quyền']);
});
