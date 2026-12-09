<?php

use Illuminate\Support\Facades\Artisan;
use Modules\Checkout\Application\CheckoutFlows;
use Modules\Checkout\Application\TotalsPipeline;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Contracts\TotalsCalculator;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginEventListeners;
use Modules\Extension\Contracts\Data\FlowStep;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Tests\Feature\FlowTestHelpers as Flow;
use Modules\Ordering\Events\OrderPlaced;

require_once __DIR__.'/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Extension/Tests/Feature/FlowTestHelpers.php';

final class FlowTestCalculator implements TotalsCalculator
{
    public static int $priority = 350;

    public function code(): string
    {
        return 'flow_test';
    }

    public function priority(): int
    {
        return self::$priority;
    }

    public function calculate(TotalsContext $context): TotalsContext
    {
        return $context;
    }
}

/*
| `vani:flows` (học từ step list của Lunar 2.x): mô tả luồng phải khớp lần chạy thật — thứ tự hook đúng như khi xem trước
| và đặt hàng, mọi hook trong mô tả đều thật sự được gọi.
*/

beforeEach(function () {
    FlowTestCalculator::$priority = 350;
    ['s' => $this->variant] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $this->headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$this->cart}/lines", ['variant_id' => $this->variant->id, 'quantity' => 1], $this->headers)->assertOk();
});

it('xem trước checkout gọi hook đúng thứ tự trong mô tả luồng, ngoài transaction', function () {
    $steps = app(CheckoutFlows::class)->quote();
    $fired = Flow::record($steps);

    $this->postJson("/api/storefront/v1/checkout/{$this->cart}/quote", C::orderPayload(), $this->headers)->assertOk();

    expect((array) $fired)->toBe(Flow::described($steps));
});

it('đặt hàng gọi hook đúng thứ tự, đúng phía của transaction như mô tả luồng', function () {
    $steps = app(CheckoutFlows::class)->placeOrder();
    $fired = Flow::record($steps);

    $this->postJson("/api/storefront/v1/checkout/{$this->cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$this->headers, 'Idempotency-Key' => 'flow-0001'])->assertCreated();

    expect((array) $fired)->toBe(Flow::described($steps));
});

it('vani:flows in các bước của luồng và báo thành công khi khai báo hook khớp', function () {
    $this->artisan('vani:flows', ['flow' => CheckoutFlows::PLACE_ORDER])
        ->expectsOutputToContain('hook vani.order.after_create')
        ->expectsOutputToContain('TotalsCalculator guard')
        ->assertSuccessful();

    $this->artisan('vani:flows', ['flow' => 'khong.co'])->assertFailed();
});

it('vani:flows hiện plugin nghe domain event sau commit (onEvent), kể cả plugin đang tắt', function () {
    app(PluginEventListeners::class)->listen(OrderPlaced::class, fn (): null => null, 'vani.cod');
    app(PluginEventListeners::class)->listen(OrderPlaced::class, fn (): null => null, 'vani.not-enabled');

    expect(Artisan::call('vani:flows', ['flow' => CheckoutFlows::PLACE_ORDER]))->toBe(0)
        ->and(Artisan::output())->toContain('event OrderPlaced (sau commit)')
        ->toContain('vani.cod, vani.not-enabled — đang tắt');
});

it('calculator của plugin hiện đúng chỗ trong luồng; ngoài dải 300–399 thì doctor cảnh báo', function () {
    app(Extensions::class)->contribute(TotalsCalculator::TAG, FlowTestCalculator::class, 'vani.cod');
    $position = function (string $name): int {
        $names = array_map(fn (FlowStep $step): string => $step->name, app(CheckoutFlows::class)->quote());

        return (int) array_search($name, $names, true);
    };

    expect($position('TotalsCalculator flow_test'))->toBe($position('TotalsCalculator promotion') + 1)
        ->and(app(TotalsPipeline::class)->misplacedPluginCalculators())->toBe([]);

    // Chốt chặn chạy trước thuế (0.5.190): hook totals → guard → tax.
    expect($position('TotalsCalculator guard'))->toBe($position('TotalsCalculator fees') + 2)
        ->and($position('TotalsCalculator tax'))->toBe($position('TotalsCalculator guard') + 1)
        ->and(app(TotalsPipeline::class)->steps()[array_search('guard', array_map(fn ($step) => is_string($step) ? $step : $step->code(), app(TotalsPipeline::class)->steps()), true) - 1])
        ->toBe(TotalsPipeline::TOTALS_HOOK);

    FlowTestCalculator::$priority = 950;
    expect($position('TotalsCalculator flow_test'))->toBe($position('TotalsCalculator tax') + 1)
        ->and(app(TotalsPipeline::class)->misplacedPluginCalculators())->toBe(['vani.cod:flow_test (950)']);
});
