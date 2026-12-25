<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Modules\Extension\Contracts\Extensions;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Application\OrderAdditions;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Application\OrderReplacements;
use Modules\Ordering\Contracts\Data\LineCancellationCause;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Tests\Feature\Fixtures\FakeOnlineGateway;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Domain\BusinessRuleViolation;
use Tests\Support\KeepsReferenceData;

/*
| Sửa đơn trước khi giao (L117) chạy cùng lúc với nhau, với huỷ đơn và với hãng lấy hàng: đơn, tồn giữ, khoản phải thu và vận
| đơn phải luôn khớp, không deadlock ra tới người dùng. Đơn S 300.000 + phí giao 30.000; mẫu khác 400.000.
*/

require_once __DIR__.'/../../modules/Ordering/Tests/Feature/OrderEditHelpers.php';

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
    H::prepare($this);
    $this->consistent = function (Order ...$orders): void {
        $expected = [];
        foreach ($orders as $order) {
            $order = $order->fresh();
            $cancelled = $order->order_status->value === 'cancelled';
            $lines = $order->lines()->where('quantity', '>', 0)->get();
            expect((int) $lines->sum('total_amount') + $order->shipping_amount)->toBe($order->total_amount)
                ->and((int) DB::table('payments')->where('order_id', $order->id)->where('status', 'pending')->sum('amount'))->toBe($cancelled ? 0 : $order->total_amount);
            $shipments = Shipment::query()->where('order_id', $order->id)->where('status', '!=', 'cancelled')->get();
            expect($shipments->count())->toBe($cancelled ? 0 : 1);
            if (! $cancelled) {
                expect($shipments->sole()->cod_amount)->toBe($order->total_amount)
                    ->and($shipments->sole()->lines()->pluck('quantity', 'order_line_id')->sortKeys()->all())->toBe($lines->pluck('quantity', 'id')->sortKeys()->all());
                // Hàng đã rời kho thì trừ tồn thật, không còn giữ.
                foreach ($shipments->sole()->status === ShipmentStatus::PickedUp ? [] : $lines as $line) {
                    $expected[$line->variant_id] = ($expected[$line->variant_id] ?? 0) + $line->quantity;
                }
            }
        }
        foreach (DB::table('stock_levels')->get() as $level) {
            expect((int) $level->reserved)->toBe($expected[$level->variant_id] ?? 0);
        }
        $this->artisan('vani:payment:verify')->assertSuccessful();
        $this->artisan('vani:fulfillment:verify-shipments', ['--grace' => 0])->assertSuccessful();
    };
});

/**
 * Một thao tác trên đơn ở tiến trình riêng; trả 'ok' hoặc mã lỗi nghiệp vụ. Lỗi khác (deadlock…) làm test đỏ.
 *
 * @param  array<string, int>  $with
 */
function orderEditTask(string $operation, int $orderId, array $with): Closure
{
    return static function () use ($operation, $orderId, $with): string {
        app(Extensions::class)->tag([FakeOnlineGateway::class], GatewayRegistry::TAG);
        try {
            app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => match ($operation) {
                'fee' => app(OrderCommands::class)->changeShippingFee($orderId, 50_000, 'test', $with['version'], true),
                'add' => app(OrderAdditions::class)->add($orderId, [$with['variant'] => 1], 'test', $with['version'], $with['total'], true),
                'replace' => app(OrderReplacements::class)->replace($orderId, $with['line'], $with['variant'], 1, 'test', $with['version'], $with['total'], true),
                'cancel_line' => app(OrderCommands::class)->cancelLines($orderId, [$with['line'] => 1], 'test', $with['version'], LineCancellationCause::Customer),
                'cancel' => app(OrderCommands::class)->cancel($orderId, 'test', 'staff'),
                'pickup' => app(FulfillmentService::class)->updateStatus($with['shipment'], ShipmentStatus::PickedUp, 'carrier-pickup', 'carrier'),
            });

            return 'ok';
        } catch (BusinessRuleViolation $exception) {
            return $exception->errorCode();
        }
    };
}

it('bốn nhân viên sửa cùng một bản của đơn → đúng một lần sửa được ghi, các lần khác bị báo bản cũ', function () {
    $dress = H::product($this, 'Váy xếp ly', 400_000);
    $order = ($this->place)([], 2);
    $line = (int) $order->lines()->value('id');
    $version = (int) $order->fresh()->lock_version;

    $results = Concurrency::driver('process')->run([
        orderEditTask('fee', $order->id, ['version' => $version]),
        orderEditTask('add', $order->id, ['version' => $version, 'variant' => $dress->id, 'total' => 1_030_000]),
        orderEditTask('replace', $order->id, ['version' => $version, 'line' => $line, 'variant' => $dress->id, 'total' => 730_000]),
        orderEditTask('cancel_line', $order->id, ['version' => $version, 'line' => $line]),
    ]);

    expect(array_count_values($results))->toEqualCanonicalizing(['ok' => 1, 'order.stale' => 3]);
    ($this->consistent)($order);
});

it('hai cặp đơn đổi chéo hai mẫu cho nhau cùng lúc → không deadlock, hàng giữ đúng', function () {
    $dress = H::product($this, 'Váy xếp ly', 300_000);
    $tasks = [];
    $orders = [];
    for ($i = 0; $i < 4; $i++) {
        $order = ($this->place)();
        if ($i % 2 === 1) {
            ($this->system)(fn () => app(OrderReplacements::class)->replace($order->id, (int) $order->lines()->value('id'), $dress->id, 1, 'setup', (int) $order->fresh()->lock_version, 330_000, true));
        }
        $line = $order->lines()->where('quantity', '>', 0)->sole();
        $tasks[] = orderEditTask('replace', $order->id, ['version' => (int) $order->fresh()->lock_version, 'line' => $line->id, 'variant' => $i % 2 === 1 ? $this->s->id : $dress->id, 'total' => 330_000]);
        $orders[] = $order;
    }

    expect(Concurrency::driver('process')->run($tasks))->toBe(['ok', 'ok', 'ok', 'ok']);
    ($this->consistent)(...$orders);
});

it('bốn đơn cùng thêm món chỉ còn một cái → một đơn được, ba đơn báo hết hàng và giữ nguyên', function () {
    $last = H::product($this, 'Món cuối', 400_000, stock: 1);
    $orders = array_map(fn (): Order => ($this->place)(), range(1, 4));

    $results = Concurrency::driver('process')->run(array_map(fn (Order $order): Closure => orderEditTask('add', $order->id, ['version' => (int) $order->fresh()->lock_version, 'variant' => $last->id, 'total' => 730_000]), $orders));

    expect(array_count_values($results))->toEqualCanonicalizing(['ok' => 1, 'order.added_line_out_of_stock' => 3])
        ->and(($this->reserved)($last->id))->toBe(1);
    ($this->consistent)(...$orders);
});

it('đổi mẫu cùng lúc với huỷ cả đơn → đơn huỷ, nhả hết hàng', function () {
    $dress = H::product($this, 'Váy xếp ly', 400_000);
    $order = ($this->place)();

    $results = Concurrency::driver('process')->run([
        orderEditTask('replace', $order->id, ['version' => (int) $order->fresh()->lock_version, 'line' => (int) $order->lines()->value('id'), 'variant' => $dress->id, 'total' => 430_000]),
        orderEditTask('cancel', $order->id, []),
    ]);

    expect($results[1])->toBe('ok')->and($results[0])->toBeIn(['ok', 'order.stale', 'order.cannot_replace_line']);
    ($this->consistent)($order);
});

it('hãng lấy hàng cùng lúc nhân viên đổi mẫu → hoặc hàng cũ đã đi và không sửa được, hoặc đơn đã sửa và kiện cũ bị huỷ', function () {
    $dress = H::product($this, 'Váy xếp ly', 400_000);
    $order = ($this->place)();
    $shipment = ($this->shipment)($order);
    ($this->system)(fn () => app(FulfillmentService::class)->book($shipment->id, 'T1'));

    $results = Concurrency::driver('process')->run([
        orderEditTask('pickup', $order->id, ['shipment' => $shipment->id]),
        orderEditTask('replace', $order->id, ['version' => (int) $order->fresh()->lock_version, 'line' => (int) $order->lines()->value('id'), 'variant' => $dress->id, 'total' => 430_000]),
    ]);

    $picked = $shipment->fresh()->status === ShipmentStatus::PickedUp;
    expect($results[1] === 'ok')->toBe(! $picked)
        ->and($order->fresh()->total_amount)->toBe($picked ? 330_000 : 430_000)
        ->and($picked ? $results[1] : 'order.stale')->toBeIn(['order.stale', 'order.cannot_replace_line']);
    ($this->consistent)($order);
});
