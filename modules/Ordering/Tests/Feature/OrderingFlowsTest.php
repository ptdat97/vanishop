<?php

use Illuminate\Support\Facades\Artisan;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Tests\Feature\FlowTestHelpers as Flow;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Application\OrderingFlows;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Extension/Tests/Feature/FlowTestHelpers.php';

/*
| `vani:flows ordering.confirm` (chốt ① ADR-046): mô tả khớp lần xác nhận thật — thứ tự hook, phía của transaction.
*/

it('xác nhận đơn gọi hook đúng thứ tự và đúng phía của transaction như mô tả luồng', function () {
    ['s' => $variant] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'flow-confirm-1'])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->sole();

    $steps = app(OrderingFlows::class)->confirm();
    $fired = Flow::record($steps);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderCommands::class)->confirm($order->id, 'called_customer'));

    expect($order->fresh()->order_status->value)->not->toBe('pending')
        ->and((array) $fired)->toBe(Flow::described($steps))
        ->and(Artisan::call('vani:flows', ['flow' => OrderingFlows::CONFIRM]))->toBe(0);
});
