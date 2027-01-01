<?php

use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\ProvisioningPlan;
use Modules\Notification\Application\SendNotificationJob;

/*
| Hai cấu hình queue (ADR-052, ADR-056) phải cho cùng kết quả khi job được phát giữa transaction: commit thì job vào queue,
| rollback thì không có job. `database` nhờ dòng job nằm cùng transaction, `redis` nhờ `after_commit`.
*/
it('queue redis: job phát giữa transaction chỉ vào Redis sau commit, rollback thì không', function () {
    $pushed = 0;
    $connection = Mockery::mock(Connection::class)->shouldIgnoreMissing();
    $connection->shouldReceive('eval')->andReturnUsing(function () use (&$pushed): int {
        return ++$pushed;
    });
    $connection->shouldReceive('pipeline')->andReturn([]);
    $this->app->instance('redis', Mockery::mock(RedisFactory::class, ['connection' => $connection]));
    $this->app->instance(RedisFactory::class, $this->app->make('redis'));
    $this->app->forgetInstance('queue');
    Queue::clearResolvedInstances();

    DB::transaction(function () use (&$pushed): void {
        Queue::connection('redis')->push(new SendNotificationJob(1));
        expect($pushed)->toBe(0);
    });
    expect($pushed)->toBe(1);

    rescue(fn () => DB::transaction(function (): void {
        Queue::connection('redis')->push(new SendNotificationJob(2));
        throw new RuntimeException('huỷ');
    }), report: false);
    expect($pushed)->toBe(1);
});

it('queue database: job phát giữa transaction bị huỷ cùng transaction', function () {
    rescue(fn () => DB::transaction(function (): void {
        Queue::connection('database')->push(new SendNotificationJob(1));
        expect(DB::table('jobs')->count())->toBe(1);
        throw new RuntimeException('huỷ');
    }), report: false);

    expect(DB::table('jobs')->count())->toBe(0);
});

it('worker của hai cấu hình đọc cùng các queue và cùng thời gian nghỉ', function () {
    $supervisors = collect((new ProvisioningPlan('test', config('horizon.environments'), config('horizon.defaults')))->toSupervisorOptions()['production']);
    preg_match_all('/queue:work database --queue=(\S+) --sleep=(\d+)/', (string) file_get_contents(base_path('docker/supervisord.conf')), $docker);
    preg_match_all('/queue:work database --queue=(\S+) --sleep=(\d+)/', (string) file_get_contents(base_path('docs/18-operations/production.md')), $docs);

    expect($docker)->toBe($docs)
        ->and(explode(',', implode(',', $docker[1])))->toEqualCanonicalizing(explode(',', $supervisors->pluck('queue')->implode(',')))
        ->and(array_unique([...array_map(intval(...), $docker[2]), ...$supervisors->pluck('sleep')]))->toBe([1]);
});
