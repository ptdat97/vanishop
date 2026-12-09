<?php

use Illuminate\Support\Facades\DB;
use Modules\Cart\Contracts\Data\CartKey;
use Modules\Checkout\Contracts\VoucherPreview;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Promotion\Contracts\PromotionAction;
use Modules\Promotion\Contracts\PromotionRule;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\PromotionRuleRecord;
use Modules\Promotion\Tests\Fixtures\MinSubtotalFixtureRule;
use Modules\Promotion\Tests\Fixtures\ShippingOffFixtureAction;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Quy tắc kết hợp mã (0.5.194): chỉ hai loại mã — giảm giá sản phẩm (`product_discount`) và giảm phí giao
| (`shipping_discount`, action là ShippingPromotionAction); mỗi loại tối đa một mã, mỗi đơn tối đa hai mã. Mã cùng loại thứ hai
| bị từ chối `duplicate_type` (mã đứng trước giữ chỗ), không tự thay. "Không dùng chung" chỉ chặn trong cùng loại. Giá và
| khuyến mãi tự động không tính vào giới hạn mã. Luật ở engine khuyến mãi — một nguồn cho Storefront API, Blade và đặt hàng.
*/

beforeEach(function () {
    ['s' => $this->s] = C::store(); // 300.000 ₫; phí giao cố định 30.000 ₫
    app(Extensions::class)->tag([ShippingOffFixtureAction::class], PromotionAction::TAG);
    app(Extensions::class)->tag([MinSubtotalFixtureRule::class], PromotionRule::TAG);
    $this->promotions = [
        'SP10' => C::promotion(['name' => 'Giảm 10%'], ['SP10' => null]),
        'SP50K' => C::promotion(['name' => 'Giảm 50k', 'action_type' => 'amount_off', 'action_config' => ['amount' => 50_000]], ['SP50K' => null]),
        'FREESHIP' => C::promotion(['name' => 'Miễn phí giao', 'action_type' => 'fixture_shipping_off', 'action_config' => []], ['FREESHIP' => null]),
        'SHIP10K' => C::promotion(['name' => 'Giảm 10k phí giao', 'action_type' => 'fixture_shipping_off', 'action_config' => ['amount' => 10_000]], ['SHIP10K' => null]),
    ];
    $this->api = '/api/storefront/v1';
    $created = $this->postJson("{$this->api}/carts")->assertCreated();
    $this->cart = $created->json('data.id');
    $this->token = $created->json('meta.token');
    $this->headers = ['X-Vani-Cart-Token' => $this->token];
    $this->add = fn (int $quantity = 1) => $this->postJson("{$this->api}/carts/{$this->cart}/lines", ['variant_id' => $this->s->id, 'quantity' => $quantity], $this->headers)->assertOk();
    $this->vouchers = fn (array $codes) => $this->putJson("{$this->api}/carts/{$this->cart}/vouchers", ['voucher_codes' => $codes], $this->headers)->assertOk();
    $this->quote = fn () => $this->postJson("{$this->api}/checkout/{$this->cart}/quote", C::orderPayload(), $this->headers)->assertOk();
    $this->place = fn (int $expected, string $key = 'combo-order-0001') => $this->postJson("{$this->api}/checkout/{$this->cart}/orders", C::orderPayload(['expected_total' => $expected]), [...$this->headers, 'Idempotency-Key' => $key]);
});

it('mỗi loại một mã, tối đa hai mã; mã cùng loại thứ hai bị từ chối duplicate_type, mã đứng trước giữ chỗ', function (array $codes, array $kept, array $rejected) {
    ($this->add)();

    $response = ($this->vouchers)($codes)->assertJsonPath('data.voucher_codes', $kept);

    expect(collect($response->json('meta.rejected_vouchers'))->pluck('reason', 'code')->all())->toBe($rejected);
    $quote = ($this->quote)()->assertJsonPath('data.rejected_vouchers', []);
    expect(collect($quote->json('data.adjustments'))->pluck('code')->filter()->sort()->values()->all())->toBe(collect($kept)->sort()->values()->all());
})->with([
    'một mã sản phẩm' => [['SP10'], ['SP10'], []],
    'một mã phí giao' => [['FREESHIP'], ['FREESHIP'], []],
    'sản phẩm + phí giao' => [['SP10', 'FREESHIP'], ['SP10', 'FREESHIP'], []],
    'phí giao + sản phẩm' => [['FREESHIP', 'SP10'], ['FREESHIP', 'SP10'], []],
    'hai mã sản phẩm' => [['SP10', 'SP50K'], ['SP10'], ['SP50K' => 'duplicate_type']],
    'hai mã sản phẩm, đảo thứ tự' => [['SP50K', 'SP10'], ['SP50K'], ['SP10' => 'duplicate_type']],
    'hai mã phí giao' => [['FREESHIP', 'SHIP10K'], ['FREESHIP'], ['SHIP10K' => 'duplicate_type']],
    'bốn mã: giữ hai mã khác loại' => [['SP10', 'FREESHIP', 'SP50K', 'SHIP10K'], ['SP10', 'FREESHIP'], ['SP50K' => 'duplicate_type', 'SHIP10K' => 'duplicate_type']],
    'mã hỏng đứng trước không giữ chỗ' => [['KHONGCO', 'SP50K'], ['SP50K'], ['KHONGCO' => 'not_found']],
]);

it('hai mã khác loại cùng áp vào báo giá và đơn: giảm tiền hàng và giảm phí giao', function () {
    ($this->add)();
    ($this->vouchers)(['SP10', 'FREESHIP']);

    ($this->quote)()
        ->assertJsonPath('data.shipping_fee.amount', 0)
        ->assertJsonPath('data.shipping_discount.amount', 30_000)
        ->assertJsonPath('data.total.amount', 270_000);
    ($this->place)(270_000)->assertCreated()->assertJsonPath('meta.dropped_vouchers', []);

    $order = Order::query()->withoutGlobalScopes()->sole();
    expect($order->total_amount)->toBe(270_000)->and($order->shipping_amount)->toBe(0)
        ->and($order->adjustments()->pluck('code')->sort()->values()->all())->toBe(['FREESHIP', 'SP10']);
});

it('"không dùng chung" chỉ chặn trong cùng loại: mã sản phẩm độc quyền vẫn đi với mã phí giao; khuyến mãi tự động độc quyền không chặn ưu đãi phí giao', function () {
    $this->promotions['SP10']->update(['stacking' => 'exclusive']);
    ($this->add)();
    ($this->vouchers)(['SP10', 'FREESHIP'])->assertJsonPath('data.voucher_codes', ['SP10', 'FREESHIP']);
    ($this->quote)()->assertJsonPath('data.shipping_fee.amount', 0)->assertJsonPath('data.total.amount', 270_000);

    // Khuyến mãi tự động độc quyền giảm 20% (priority cao): mã sản phẩm bị chặn (not_combinable), mã phí giao vẫn áp.
    C::promotion(['name' => 'Tự động 20% độc quyền', 'requires_voucher' => false, 'stacking' => 'exclusive', 'priority' => 100, 'action_config' => ['basis_points' => 2000]]);
    $this->promotions['SP10']->update(['stacking' => 'combinable']);
    $quote = ($this->quote)()->assertJsonPath('data.shipping_fee.amount', 0)->assertJsonPath('data.total.amount', 240_000);
    expect(collect($quote->json('data.rejected_vouchers'))->pluck('reason', 'code')->all())->toBe(['SP10' => 'not_combinable']);
});

it('khuyến mãi tự động không tính vào giới hạn mã: tự động + mã sản phẩm + mã phí giao cùng áp', function () {
    C::promotion(['name' => 'Tự động 10%', 'requires_voucher' => false, 'priority' => 10]);
    ($this->add)();
    ($this->vouchers)(['SP50K', 'FREESHIP'])->assertJsonPath('data.voucher_codes', ['SP50K', 'FREESHIP']);

    $quote = ($this->quote)()->assertJsonPath('data.rejected_vouchers', [])->assertJsonPath('data.shipping_fee.amount', 0);
    expect($quote->json('data.total.amount'))->toBe(300_000 - 30_000 - 50_000)
        ->and(collect($quote->json('data.adjustments'))->where('type', 'promotion'))->toHaveCount(3);
});

it('xác thực lại khi giỏ đổi và khi đặt hàng: mã hết điều kiện → báo giá từ chối, đặt hàng 422 checkout.voucher_rejected, không tự bỏ mã', function () {
    minSubtotalRule($this->promotions['FREESHIP'], 500_000);
    ($this->add)(2); // 600.000 ₫
    ($this->vouchers)(['SP10', 'FREESHIP'])->assertJsonPath('data.voucher_codes', ['SP10', 'FREESHIP']);
    $total = ($this->quote)()->assertJsonPath('data.shipping_fee.amount', 0)->json('data.total.amount');

    // Khách bớt một món: 300.000 ₫ < 500.000 ₫ — mã phí giao không còn đủ điều kiện.
    $line = $this->getJson("{$this->api}/carts/{$this->cart}", $this->headers)->json('data.lines.0.id');
    $this->patchJson("{$this->api}/carts/{$this->cart}/lines/{$line}", ['quantity' => 1], $this->headers)->assertOk();
    ($this->quote)()->assertJsonPath('data.rejected_vouchers.0.code', 'FREESHIP')->assertJsonPath('data.shipping_fee.amount', 30_000);

    ($this->place)($total)->assertUnprocessable()
        ->assertJsonPath('error.code', 'checkout.voucher_rejected')
        ->assertJsonPath('error.details.vouchers.0.code', 'FREESHIP')
        ->assertJsonPath('error.details.vouchers.0.reason', 'not_applicable');
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);

    // Khách bỏ mã phí giao rồi đặt lại.
    ($this->vouchers)(['SP10']);
    ($this->place)(300_000 - 30_000 + 30_000, 'combo-order-0002')->assertCreated();
});

it('ô mã Blade: thêm mã, mã cùng loại bị từ chối và giỏ giữ nguyên, "Đổi sang mã này" thay có chủ đích, bỏ từng mã', function () {
    $this->post('/gio-hang', ['variant_id' => $this->s->id]);
    $codes = fn (): array => json_decode((string) DB::table('carts')->latest('id')->value('voucher_codes'), true) ?? [];

    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'SP10'])->assertOk()->assertJsonPath('voucher.codes.0.code', 'SP10')->assertJsonPath('voucher.can_add', true);
    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'FREESHIP'])->assertOk()->assertJsonPath('voucher.can_add', false);
    expect($codes())->toBe(['SP10', 'FREESHIP']);

    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'SP50K'])->assertUnprocessable()
        ->assertJsonValidationErrors(['code' => 'Đơn đã có mã cùng loại với mã SP50K']);
    expect($codes())->toBe(['SP10', 'FREESHIP']);

    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'SP50K', 'replace' => 'SP10'])->assertOk()->assertJsonPath('message', 'Đã đổi mã SP10 sang mã SP50K.');
    expect($codes())->toBe(['FREESHIP', 'SP50K']);

    $this->postJson('/gio-hang/ma-giam-gia', ['remove' => 'FREESHIP'])->assertOk()->assertJsonPath('voucher.codes', [['code' => 'SP50K', 'discount' => ['amount' => 50_000, 'currency' => 'VND', 'formatted' => '50.000 ₫']]]);
    expect($codes())->toBe(['SP50K']);
    $this->get('/gio-hang')->assertSee('data-cart-voucher-code="SP50K"', false)->assertSee('name="remove" value="SP50K"', false);
});

it('checkout Blade: mã đã gắn không còn dùng được → không đặt đơn, lý do ở ô mã; nút "Bỏ mã" bỏ đúng một mã', function () {
    minSubtotalRule($this->promotions['FREESHIP'], 500_000);
    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 2]);
    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'SP10'])->assertOk();
    $this->postJson('/gio-hang/ma-giam-gia', ['code' => 'FREESHIP'])->assertOk();
    $this->get('/thanh-toan')->assertOk()->assertSee('data-checkout-voucher="SP10"', false)->assertSee('data-checkout-voucher="FREESHIP"', false);

    // Ngưỡng tăng sau khi khách xem: đặt theo tổng đã thấy → từ chối, không có đơn.
    DB::table('promotion_rules')->where('promotion_id', $this->promotions['FREESHIP']->id)->update(['config' => json_encode(['min' => 900_000])]);
    $this->post('/thanh-toan', [...C::orderPayload(), 'expected_total' => 540_000, 'idempotency_key' => 'combo-blade-0001'])
        ->assertRedirect()->assertSessionHasErrors(['voucher_code' => 'Mua thêm 300000đ để dùng mã']); // gợi ý của rule
    expect(Order::query()->withoutGlobalScopes()->count())->toBe(0);
    $this->get('/thanh-toan')->assertSee('data-voucher-rejected', false);

    $this->post('/thanh-toan', [...C::orderPayload(), 'voucher_remove' => 'FREESHIP', 'idempotency_key' => 'combo-blade-0002'])->assertRedirect();
    $this->get('/thanh-toan')->assertSee('data-checkout-voucher="SP10"', false)->assertDontSee('data-checkout-voucher="FREESHIP"', false);
    $this->post('/thanh-toan', [...C::orderPayload(), 'expected_total' => 570_000, 'idempotency_key' => 'combo-blade-0003'])->assertSessionHasNoErrors();
    expect(Order::query()->withoutGlobalScopes()->sole()->total_amount)->toBe(570_000);
});

it('ví mã: mã cùng loại với mã đang gắn có `replaces` (nút "Đổi sang mã này"), mã đang gắn thì không', function () {
    ($this->add)();
    ($this->vouchers)(['SP10', 'FREESHIP']);

    $results = collect(app(VoucherPreview::class)->forCart(new CartKey($this->cart, $this->token), ['SP50K', 'SHIP10K', 'SP10']))->keyBy('code');

    expect($results['SP50K']->replaces)->toBe('SP10')
        ->and($results['SHIP10K']->replaces)->toBe('FREESHIP')
        ->and($results['SP10']->replaces)->toBeNull()
        ->and($results['SP10']->attached)->toBeTrue();
});

function minSubtotalRule(Promotion $promotion, int $min): void
{
    PromotionRuleRecord::query()->create(['promotion_id' => $promotion->id, 'rule_type' => 'fixture_min_subtotal', 'config' => ['min' => $min]]);
}
