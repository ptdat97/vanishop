<?php

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;

final class FailingTestJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public static bool $broken = true;

    public static int $done = 0;

    public function __construct(public int $tries) {}

    public function handle(): void
    {
        if (self::$broken) {
            $this->fail(new RuntimeException("Hãng không trả lời\nchi tiết"));

            return;
        }
        self::$done++;
    }
}

/*
| Admin → Tác vụ vận hành → Việc nền bị lỗi, chạy trên queue `database` thật.
*/
beforeEach(function () {
    config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false]);
    FailingTestJob::$broken = true;
    FailingTestJob::$done = 0;
    $this->url = '/admin/operations/failed-jobs';
    $this->as = fn (array $permissions) => $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', ...$permissions])->create(), 'staff');
    $this->work = fn () => $this->artisan('queue:work', ['--once' => true, '--sleep' => 0]);
    $this->fail = function (int $tries): string {
        FailingTestJob::dispatch($tries);
        ($this->work)();

        return (string) DB::table('failed_jobs')->latest('id')->value('uuid');
    };
});

it('hiện việc lỗi mới nhất trước, dòng đầu của lỗi; việc chỉ được chạy một lần thì đánh dấu không chạy lại được', function () {
    $retryable = ($this->fail)(3);
    $once = ($this->fail)(1);
    ($this->as)(['system.monitor']);

    $this->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Extension::Operations/FailedJobs')
        ->where('canRun', false)->where('pagination.total', 2)
        ->where('jobs.0.id', $once)->where('jobs.0.retryable', false)
        ->where('jobs.1.id', $retryable)->where('jobs.1.retryable', true)->where('jobs.1.name', 'Failing Test Job')
        ->where('jobs.1.error', fn (string $error): bool => str_contains($error, 'Hãng không trả lời') && ! str_contains($error, 'chi tiết')));
});

it('chạy lại: việc được xếp hàng và chạy xong, ghi nhật ký; bấm lần hai không chạy thêm', function () {
    $id = ($this->fail)(3);
    FailingTestJob::$broken = false;
    ($this->as)(['system.monitor', 'system.operations.run']);

    $this->post("{$this->url}/retry", ['ids' => [$id]])->assertSessionHas('success');
    $this->post("{$this->url}/retry", ['ids' => [$id]])->assertSessionHas('error');
    expect(DB::table('jobs')->count())->toBe(1)->and(DB::table('failed_jobs')->count())->toBe(0);
    ($this->work)();

    expect(FailingTestJob::$done)->toBe(1)
        ->and(AuditLog::query()->where('action', 'operations.failed_jobs_retried')->count())->toBe(1);
});

it('không chạy lại việc chỉ được chạy một lần hoặc đang có người khác bấm', function () {
    $once = ($this->fail)(1);
    $locked = ($this->fail)(3);
    ($this->as)(['system.monitor', 'system.operations.run']);
    $lock = Cache::lock("vani:failed-job:{$locked}", 30);
    $lock->get();

    $this->post("{$this->url}/retry", ['ids' => [$once, $locked]])->assertSessionHas('error');

    $lock->release();
    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(2);
});

it('bỏ khỏi danh sách: chỉ xoá việc đã chọn, nhật ký giữ tên việc', function () {
    $id = ($this->fail)(1);
    $kept = ($this->fail)(3);
    ($this->as)(['system.monitor', 'system.operations.run']);

    $this->post("{$this->url}/dismiss", ['ids' => [$id]])->assertSessionHas('success');

    expect(DB::table('failed_jobs')->pluck('uuid')->all())->toBe([$kept])
        ->and(json_encode(AuditLog::query()->where('action', 'operations.failed_jobs_dismissed')->sole()->toArray()))->toContain('FailingTestJob');
});

it('thiếu quyền thì không xem, không thao tác được', function () {
    $id = ($this->fail)(3);
    ($this->as)([]);
    $this->get($this->url)->assertForbidden();
    ($this->as)(['system.monitor']);
    $this->post("{$this->url}/retry", ['ids' => [$id]])->assertForbidden();
    $this->post("{$this->url}/dismiss", ['ids' => [$id]])->assertForbidden();
    expect(DB::table('failed_jobs')->count())->toBe(1);
});
