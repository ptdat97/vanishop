<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Plugin\Workflow\Application\RunProcessor;
use Plugin\Workflow\Persistence\WorkflowRun;
use Plugin\Workflow\Tests\Feature\WorkflowTestHelpers as W;
use Plugin\Workflow\WorkflowServiceProvider;
use Tests\Support\KeepsReferenceData;

/*
| vani.workflow (spec §12 tiêu chí 8): nhiều worker lịch `vani:workflow:run-due` chạy song song (FOR UPDATE SKIP LOCKED)
| → mỗi lượt đến hạn chỉ được xử lý một lần. Worker bị giết sau khi bước đã ghi nhưng trước khi lưu tiến độ → bước rollback,
| lượt quá hạn được nhận lại và chạy đúng một lần.
*/

uses(DatabaseTruncation::class, KeepsReferenceData::class)->group('concurrency');

beforeEach(function () {
    if (DB::getDriverName() !== 'mysql') {
        $this->markTestSkipped('Concurrency test cần MySQL (SQLite in-memory không chia sẻ giữa tiến trình).');
    }
});

/**
 * @return list<Closure>
 */
function workflowWorkerTasks(int $count): array
{
    $tasks = [];
    for ($worker = 0; $worker < $count; $worker++) {
        $tasks[] = static function (): int {
            $processed = 0;
            for ($round = 0; $round < 20; $round++) {
                $processed += app(RunProcessor::class)->processDue(limit: 5);
                usleep(10_000);
            }

            return $processed;
        };
    }

    return $tasks;
}

/** Worker chết (exit) đúng lúc lưu tiến độ — ghi chú khách của bước đã ghi trong cùng transaction. */
function workflowDyingWorker(): Closure
{
    return static function (): int {
        WorkflowRun::saving(function (WorkflowRun $run): void {
            if ($run->status === WorkflowRun::RUNNING && $run->isDirty('step')) {
                exit(1);
            }
        });

        return app(RunProcessor::class)->processDue();
    };
}

it('4 worker song song, 40 lượt hết hạn chờ → mỗi lượt chạy đúng một lần', function () {
    Catalog::seed(function () {
        app(PluginManager::class)->install(WorkflowServiceProvider::ID);
        app(PluginManager::class)->enable(WorkflowServiceProvider::ID);
    });
    app()->register(WorkflowServiceProvider::class);
    app(PluginActivation::class)->flush();
    $rule = W::rule('customer_registered', [
        ['type' => 'wait', 'config' => ['hours' => 1]],
        ['type' => 'customer_note', 'config' => ['note' => 'Chạy']],
    ]);
    $customers = [];
    for ($i = 0; $i < 40; $i++) {
        $customers[] = Customer::query()->create(['public_id' => (string) Str::ulid(), 'phone' => '+8491100'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'status' => 'active'])->id;
        WorkflowRun::query()->create([
            'rule_id' => $rule->id, 'rule_version' => $rule->lock_version, 'trigger' => 'customer_registered', 'customer_id' => $customers[$i],
            'dedupe_key' => "rule:{$rule->id}|customer:{$customers[$i]}", 'status' => WorkflowRun::WAITING,
            'step' => $rule->actions[0]['id'], 'due_at' => now()->subMinute(),
        ]);
    }

    $processed = Concurrency::driver('process')->run(workflowWorkerTasks(4));

    expect(array_sum($processed))->toBe(40)
        ->and(WorkflowRun::query()->where('status', WorkflowRun::DONE)->count())->toBe(40)
        ->and(DB::table('customer_notes')->whereIn('customer_id', $customers)->count())->toBe(40)
        ->and(DB::table('customer_notes')->whereIn('customer_id', $customers)->selectRaw('customer_id, count(*) as total')->groupBy('customer_id')->having('total', '>', 1)->count())->toBe(0);
});

it('giết worker giữa bước và lưu tiến độ: ghi chú không còn; lượt quá hạn được nhận lại và ghi chú đúng một lần', function () {
    Catalog::seed(function () {
        app(PluginManager::class)->install(WorkflowServiceProvider::ID);
        app(PluginManager::class)->enable(WorkflowServiceProvider::ID);
    });
    app()->register(WorkflowServiceProvider::class);
    app(PluginActivation::class)->flush();
    $rule = W::rule('customer_registered', [
        ['type' => 'wait', 'config' => ['hours' => 1]],
        ['type' => 'customer_note', 'config' => ['note' => 'Một lần']],
    ]);
    $customer = Customer::query()->create(['public_id' => (string) Str::ulid(), 'phone' => '+84911009999', 'status' => 'active'])->id;
    WorkflowRun::query()->create([
        'rule_id' => $rule->id, 'rule_version' => $rule->lock_version, 'trigger' => 'customer_registered', 'customer_id' => $customer,
        'dedupe_key' => "rule:{$rule->id}|customer:{$customer}", 'status' => WorkflowRun::WAITING,
        'step' => $rule->actions[0]['id'], 'due_at' => now()->subMinute(),
    ]);

    expect(fn () => Concurrency::driver('process')->run([workflowDyingWorker()]))->toThrow(Exception::class);
    expect(WorkflowRun::query()->sole()->status)->toBe(WorkflowRun::RUNNING)
        ->and(DB::table('customer_notes')->where('customer_id', $customer)->count())->toBe(0);

    $this->travel(RunProcessor::STALE_RUNNING_MINUTES + 1)->minutes();
    expect(app(RunProcessor::class)->processDue())->toBe(1);

    expect(WorkflowRun::query()->sole()->status)->toBe(WorkflowRun::DONE)
        ->and(DB::table('customer_notes')->where('customer_id', $customer)->pluck('note')->all())->toBe(['Một lần']);
});
