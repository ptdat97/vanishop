<?php

use Modules\Checkout\Contracts\Data\Adjustment;
use Modules\Checkout\Contracts\Data\ShippingOption;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\Data\TotalsLine;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Application\Hooks\HookRegistry;
use Modules\Extension\Domain\Hooks\HookDefinition;
use Modules\Extension\Domain\Hooks\HookNotDeclared;
use Modules\Extension\Domain\Hooks\HookType;
use Modules\Extension\Facades\Hook;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Pricing\Contracts\Data\DiscountCap;
use Modules\Tenancy\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Điểm hook tại kết quả service nghiệp vụ (ADR-036): Hook::filter('vani.service.<module>.<kết quả>', ...).
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $this->cartId = $created->json('data.id');
    $this->headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$this->cartId}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $this->headers)->assertOk();
    $this->quote = fn () => $this->postJson("/api/storefront/v1/checkout/{$this->cartId}/quote", [], $this->headers)->assertOk();
});

/**
 * Listener của plugin `vani.cod` (đang bật): giảm $amount trên mọi dòng và ghi một Adjustment.
 */
function discountEveryLine(int $amount): void
{
    app(HookManager::class)->onFilter('vani.service.checkout.totals', function (TotalsContext $context) use ($amount): TotalsContext {
        return $context
            ->withLines(array_map(fn (TotalsLine $line): TotalsLine => $line->withDiscount($line->discount->add($context->money($amount))), $context->lines))
            ->withAdjustment(new Adjustment('loyalty', 'vani.cod', null, 'Đổi điểm', $context->money(-$amount)));
    }, 10, 'vani.cod');
}

it('Hook::filter đi qua HookManager: hook phải khai báo', function () {
    app(HookRegistry::class)->declare(new HookDefinition('vani.service.test.result', HookType::Filter, true, '0.1'));
    app(HookManager::class)->onFilter('vani.service.test.result', fn (array $tree): array => [...$tree, ['slug' => 'them']]);

    expect(Hook::filter('vani.service.test.result', [], 'vi'))->toBe([['slug' => 'them']])
        ->and(fn () => Hook::filter('vani.service.khong.khai.bao', 1))->toThrow(HookNotDeclared::class)
        ->and(app(HookRegistry::class)->get('vani.service.checkout.totals')->onError)->toBe('fail');
});

it('vani.service.checkout.totals: plugin giảm giá dòng → quote và đơn đặt cùng tổng, Adjustment lưu vào đơn', function () {
    $before = ($this->quote)()->json('data.total.amount');
    discountEveryLine(50_000);

    $quote = ($this->quote)();
    expect($quote->json('data.total.amount'))->toBe($before - 50_000)
        ->and($quote->json('data.adjustments.0.type'))->toBe('loyalty');

    $this->postJson("/api/storefront/v1/checkout/{$this->cartId}/orders", C::orderPayload(['expected_total' => $before - 50_000]), [...$this->headers, 'Idempotency-Key' => 'service-hook-1'])->assertCreated();

    $order = Order::query()->with('adjustments')->sole();
    expect($order->total_amount)->toBe($before - 50_000)
        ->and($order->adjustments->pluck('type')->all())->toContain('loyalty');
});

it('vani.service.checkout.totals chạy trước guard: giảm giá vượt tổng dòng bị cắt về 0đ', function () {
    app(Settings::class)->set('core', DiscountCap::SETTING, 100); // không trần giảm: chỉ còn giới hạn thành tiền dòng
    $quote = ($this->quote)()->json('data');
    discountEveryLine(10_000_000);

    $after = ($this->quote)()->json('data');
    expect($after['lines'][0]['total']['amount'])->toBe(0)
        ->and($after['total']['amount'])->toBe($quote['shipping_fee']['amount']);
});

it('guard (trước thuế) kẹp giảm giá của hook theo trần giảm cửa hàng và đưa phí giao âm về 0', function () {
    app(Settings::class)->set('core', DiscountCap::SETTING, 50);
    $quote = ($this->quote)()->json('data');
    $subtotal = $quote['lines'][0]['subtotal']['amount'];
    discountEveryLine(10_000_000);
    app(HookManager::class)->onFilter('vani.service.checkout.totals', fn (TotalsContext $context): TotalsContext => $context->withShipping(
        new ShippingOption($context->shipping->code, $context->shipping->label, $context->money(-20_000), $context->shipping->source), $context->shippingOptions,
    ), 20, 'vani.cod');

    $after = ($this->quote)()->json('data');
    expect($after['lines'][0]['total']['amount'])->toBe(intdiv($subtotal, 2))
        ->and($after['shipping_fee']['amount'])->toBe(0)
        ->and($after['total']['amount'])->toBe(intdiv($subtotal, 2));
});

it('hook on_error skip: listener lỗi bị bỏ, listener khác vẫn chạy', function () {
    app(HookRegistry::class)->declare(new HookDefinition('vani.service.test.view', HookType::Filter, true, '0.1', onError: 'skip'));
    app(HookManager::class)->onFilter('vani.service.test.view', fn (array $product): array => [...$product, 'vani.cod' => ['badge' => 'Mới']], 10, 'vani.cod');
    app(HookManager::class)->onFilter('vani.service.test.view', fn (array $product): array => throw new RuntimeException('plugin hỏng'), 20, 'vani.cod');

    expect(Hook::filter('vani.service.test.view', ['id' => 1]))->toBe(['id' => 1, 'vani.cod' => ['badge' => 'Mới']]);
});
