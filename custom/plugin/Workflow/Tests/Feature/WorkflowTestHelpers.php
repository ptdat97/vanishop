<?php

declare(strict_types=1);

namespace Plugin\Workflow\Tests\Feature;

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\OrderReader;
use Plugin\Workflow\Application\RuleService;
use Plugin\Workflow\Persistence\WorkflowRule;
use Tests\TestCase;

final class WorkflowTestHelpers
{
    /**
     * @param  list<array{type: string, config?: array<string, mixed>}>  $actions
     * @param  list<array{type: string, value?: mixed}>  $conditions
     */
    public static function rule(string $trigger, array $actions, array $conditions = [], string $runLimit = WorkflowRule::PER_SUBJECT, string $name = 'Luật thử'): WorkflowRule
    {
        return app(RuleService::class)->save([
            'name' => $name, 'trigger' => $trigger, 'run_limit' => $runLimit, 'active' => true,
            'conditions' => array_map(fn (array $condition): array => ['value' => null, ...$condition], $conditions),
            'actions' => array_map(fn (array $action): array => ['config' => [], ...$action], $actions),
        ]);
    }

    /** Đặt một đơn COD qua Storefront API (Đầm S 300.000 + phí giao 30.000). */
    public static function placeOrder(TestCase $test, int $variantId, string $phone = '0912 345 678'): OrderData
    {
        $api = '/api/storefront/v1';
        $created = $test->postJson("{$api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $test->postJson("{$api}/carts/{$cart}/lines", ['variant_id' => $variantId, 'quantity' => 1], $headers)->assertOk();
        $placed = $test->postJson("{$api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => 'cod', 'expected_total' => 330_000, 'contact' => ['phone' => $phone]]),
            [...$headers, 'Idempotency-Key' => 'workflow-'.$cart])->assertCreated();

        return app(OrderReader::class)->findByNumber((string) $placed->json('data.number')) ?? throw new \RuntimeException('order not found');
    }
}
