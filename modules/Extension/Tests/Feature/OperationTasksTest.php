<?php

use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Extension\Application\Operations\ArtisanProcess;
use Modules\Extension\Application\Operations\OperationLocks;
use Modules\Extension\Application\Operations\OperationRunRecorder;
use Modules\Extension\Application\Operations\OperationSchedules;
use Modules\Extension\Application\Operations\OperationTaskExecutor;
use Modules\Extension\Application\Operations\OperationTaskRegistry;
use Modules\Extension\Application\Operations\RunOperationTaskJob;
use Modules\Extension\Persistence\Models\OperationTaskRun;
use Modules\Extension\Persistence\Models\OperationTaskState;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\OperationTasks;

/*
| Admin → Hệ thống → Tác vụ vận hành (production.md §14): danh mục tác vụ do module/plugin khai, lịch đọc từ scheduler,
| ghi nhận lượt chạy (lịch/dòng lệnh, chạy ngay qua queue), quyền xem system.monitor, chạy system.operations.run.
*/

beforeEach(function () {
    // Laravel chỉ phát CommandStarting/CommandFinished ngoài unit test; bật lại để thấy lượt chạy như trên máy chủ.
    app(Kernel::class)->rerouteSymfonyCommandEvents();
    $this->as = fn (array $permissions) => $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', ...$permissions])->create(), 'staff');
    $this->define = function (string $key, string $command, ?string $manual = null): OperationTask {
        $task = new OperationTask($key, $command, 'test.label', 'test.description', OperationTask::CLEANUP, $manual);
        app(OperationTasks::class)->define($task);

        return $task;
    };
    // Tiến trình `php artisan …` của tác vụ RUN_NOW: nhận Context như tiến trình thật rồi chạy lệnh trong tiến trình test.
    $this->fakeChildProcess = fn () => Process::fake(function (PendingProcess $process) {
        Context::hydrate(json_decode((string) $process->environment['__LARAVEL_CONTEXT'], true));
        preg_match("/artisan'? (.+?) >/", (string) $process->command, $command);

        return Process::result(exitCode: Artisan::call($command[1]));
    });
});

it('mọi tác vụ Core trỏ tới lệnh có thật và có nhãn, mô tả đủ vi + en', function () {
    $tasks = app(OperationTaskRegistry::class)->all();
    $commands = array_keys(Artisan::all());

    expect(count($tasks))->toBeGreaterThan(25);
    foreach ($tasks as $task) {
        expect($commands)->toContain($task->commandName());
        foreach (['vi', 'en'] as $locale) {
            expect(trans($task->label, [], $locale))->not->toBe($task->label, "{$task->key} thiếu nhãn {$locale}")
                ->and(trans($task->description, [], $locale))->not->toBe($task->description, "{$task->key} thiếu mô tả {$locale}");
        }
    }
});

it('không đưa lệnh quản trị hệ thống vào danh mục', function () {
    $commands = array_map(fn (OperationTask $task): string => $task->commandName(), app(OperationTaskRegistry::class)->all());

    expect($commands)->not->toContain('vani:install')
        ->not->toContain('vani:plugin:enable')
        ->not->toContain('vani:admin-path')
        ->not->toContain('vani:staff:create-owner')
        ->not->toContain('vani:production:check');
});

it('mọi lệnh chạy theo lịch của Core đều có trong danh mục, trừ lệnh nội bộ của framework', function () {
    // auth:clear-resets nhận tên broker làm tham số vị trí; horizon:snapshot và vani:pulse:digest chỉ phục vụ màn giám sát riêng.
    $internal = ['auth:clear-resets', 'horizon:snapshot', 'vani:pulse:digest'];
    $lines = array_map(fn (OperationTask $task): string => $task->command, app(OperationTaskRegistry::class)->all());
    $scheduled = collect(app(Schedule::class)->events())
        ->map(fn (ScheduledEvent $event): string => trim(Str::after((string) $event->command, ConsoleApplication::artisanBinary().' ')))
        ->reject(fn (string $line): bool => $line === '' || in_array(explode(' ', $line)[0], $internal, true));

    expect($scheduled)->not->toBeEmpty()
        ->and($scheduled->diff($lines)->values()->all())->toBe([]);
});

it('sửa số đang giữ và diễn tập khôi phục là tác vụ riêng, không lẫn với lượt chạy theo lịch', function () {
    $tasks = app(OperationTaskRegistry::class);

    expect($tasks->find('inventory.verify')->manualCommand)->toBe('vani:inventory:verify')
        ->and($tasks->find('inventory.repair-reserved')->manualCommand)->toBe('vani:inventory:verify --repair-reserved')
        ->and(app(OperationSchedules::class)->describe('vani:inventory:verify --repair-reserved'))->toBeNull()
        ->and($tasks->find('backup.drill')->unlimited)->toBeTrue()
        ->and(app(OperationSchedules::class)->describe($tasks->find('backup.drill')->command))->toBeNull();
});

it('đọc lịch từ scheduler theo dòng lệnh', function () {
    $schedules = app(OperationSchedules::class);

    expect($schedules->describe('vani:payment:expire'))->toBe(['kind' => 'every_minute', 'value' => null])
        ->and($schedules->describe('vani:payment:refunds'))->toBe(['kind' => 'minutes', 'value' => 5])
        ->and($schedules->describe('vani:cache:prune-durable'))->toBe(['kind' => 'hourly', 'value' => null])
        ->and($schedules->describe('model:prune'))->toBe(['kind' => 'daily', 'value' => '03:30'])
        ->and($schedules->describe('vani:inventory:verify'))->toBe(['kind' => 'daily', 'value' => '03:30'])
        ->and($schedules->describe('vani:catalog:rebuild-listing'))->toBeNull()
        ->and($schedules->intervalMinutes('vani:payment:expire'))->toBe(1)
        ->and($schedules->intervalMinutes('vani:cache:prune-durable'))->toBe(60);
});

it('chỉ nhân viên có system.monitor xem được; nút chạy theo system.operations.run', function () {
    ($this->as)(['orders.view']);
    $this->get('/admin/operations')->assertForbidden();
    $this->get('/admin/operations/payment.expire')->assertForbidden();

    ($this->as)(['system.monitor']);
    $this->get('/admin/operations')->assertInertia(fn (Assert $page) => $page
        ->component('Extension::Operations/Index')
        ->where('canRun', false)
        ->where('tasks', fn (mixed $tasks) => collect($tasks)->firstWhere('key', 'payment.expire')['schedule'] === __('extension::texts.operations.schedule.every_minute')));
    $this->get('/admin/operations/payment.expire')->assertInertia(fn (Assert $page) => $page->component('Extension::Operations/Show')->where('task.key', 'payment.expire'));
    $this->get('/admin/operations/khong-co')->assertNotFound();
    $this->post('/admin/operations/run', ['keys' => ['payment.expire']])->assertForbidden();

    ($this->as)(['system.monitor', 'system.operations.run']);
    $this->get('/admin/operations')->assertInertia(fn (Assert $page) => $page->where('canRun', true));
});

it('ẩn tác vụ của plugin không bật', function () {
    app(OperationTasks::class)->define(new OperationTask('ghost.task', 'vani:cache:prune-durable', 'test.label', 'test.description', OperationTask::CLEANUP), 'vani.khong-ton-tai');

    ($this->as)(['system.monitor']);
    $this->get('/admin/operations')->assertInertia(fn (Assert $page) => $page
        ->where('tasks', fn (mixed $tasks) => collect($tasks)->pluck('key')->doesntContain('ghost.task')));
    $this->get('/admin/operations/ghost.task')->assertNotFound();
});

it('ghi nhận lượt chạy theo lịch/dòng lệnh: tác vụ mỗi phút chỉ giữ trạng thái, tác vụ hằng giờ giữ lịch sử', function () {
    Artisan::call('vani:page-cache:invalidate');
    Artisan::call('model:prune');

    $frequent = OperationTaskState::query()->find('page-cache.invalidate');
    expect($frequent->status)->toBe(OperationRunRecorder::SUCCEEDED)
        ->and($frequent->trigger)->toBe(OperationRunRecorder::TRIGGER_SCHEDULE)
        ->and($frequent->last_succeeded_at)->not->toBeNull()
        ->and(OperationTaskRun::query()->where('task_key', 'page-cache.invalidate')->exists())->toBeFalse()
        ->and(OperationTaskState::query()->find('models.prune')->status)->toBe(OperationRunRecorder::SUCCEEDED)
        ->and(OperationTaskRun::query()->where('task_key', 'models.prune')->sole()->status)->toBe(OperationRunRecorder::SUCCEEDED);
});

it('lượt lỗi luôn vào lịch sử; tác vụ có tuỳ chọn cố định khớp đúng dòng lệnh', function () {
    Artisan::command('vani:test:op {--deep}', function () {
        return $this->option('deep') ? 0 : 3;
    });
    ($this->define)('test.op', 'vani:test:op');
    ($this->define)('test.op-deep', 'vani:test:op --deep');

    Artisan::call('vani:test:op');
    Artisan::call('vani:test:op --deep');

    expect(OperationTaskState::query()->find('test.op'))
        ->status->toBe(OperationRunRecorder::FAILED)
        ->exit_code->toBe(3)
        ->last_failed_at->not->toBeNull()
        ->and(OperationTaskState::query()->find('test.op-deep')->status)->toBe(OperationRunRecorder::SUCCEEDED)
        ->and(OperationTaskRun::query()->where('task_key', 'test.op')->sole()->status)->toBe(OperationRunRecorder::FAILED);
});

it('lệnh ném lỗi: lượt chạy là lỗi và giữ thông điệp lỗi được báo sau đó', function () {
    Artisan::command('vani:test:boom', function () {
        throw new RuntimeException('hết bộ nhớ giữa chừng');
    });
    ($this->define)('test.boom', 'vani:test:boom');

    try {
        Artisan::call('vani:test:boom');
    } catch (RuntimeException $exception) {
        report($exception);
    }

    expect(OperationTaskState::query()->find('test.boom'))
        ->status->toBe(OperationRunRecorder::FAILED)
        ->error->toContain('hết bộ nhớ giữa chừng')
        ->and(OperationTaskRun::query()->where('task_key', 'test.boom')->sole()->error)->toContain('hết bộ nhớ giữa chừng');
});

it('chạy ngay: tác vụ ngắn chạy xong trong request, tác vụ dài xếp queue bulk, ghi audit, bấm lại khi đang chờ thì bỏ qua', function () {
    Queue::fake();
    ($this->fakeChildProcess)();
    $staff = StaffUser::factory()->withPermissions(['admin.access', 'system.monitor', 'system.operations.run'])->create();
    $this->actingAs($staff, 'staff');

    $this->post('/admin/operations/run', ['keys' => ['catalog.rebuild-listing', 'cache.prune-durable']])->assertRedirect()
        ->assertSessionHas('success', __('extension::messages.operations_done', ['tasks' => __('shared::texts.operations.durable_cache.label')]).' '.__('extension::messages.operations_queued', ['count' => 1]));

    Queue::assertPushedOn('bulk', RunOperationTaskJob::class);
    Queue::assertPushed(RunOperationTaskJob::class, 1);
    Process::assertRan(fn (PendingProcess $process): bool => str_contains((string) $process->command, 'vani:cache:prune-durable > ') && $process->timeout === OperationTaskExecutor::NOW_TIMEOUT_SECONDS);
    expect(OperationTaskState::query()->find('catalog.rebuild-listing')->queued_at)->not->toBeNull()
        ->and(OperationTaskState::query()->find('cache.prune-durable'))->status->toBe(OperationRunRecorder::SUCCEEDED)->trigger->toBe(OperationRunRecorder::TRIGGER_MANUAL)
        ->and(OperationTaskRun::query()->where('task_key', 'cache.prune-durable')->sole()->staff_id)->toBe($staff->id)
        ->and(AuditLog::query()->where('action', 'operations.task_run')->count())->toBe(2);

    $this->post('/admin/operations/run', ['keys' => ['catalog.rebuild-listing']])->assertSessionHas('error');
    Queue::assertPushed(RunOperationTaskJob::class, 1);

    $this->post('/admin/operations/run', ['keys' => []])->assertSessionHasErrors('keys');
    $this->get('/admin/operations')->assertInertia(fn (Assert $page) => $page
        ->where('tasks', fn (mixed $tasks) => collect($tasks)->firstWhere('key', 'catalog.rebuild-listing')['status'] === 'queued'));
});

it('hết thời gian của request thì tác vụ chạy luôn còn lại chuyển sang chạy ngầm, job chạy chính lệnh đó', function () {
    Queue::fake();
    Artisan::command('vani:test:first', fn () => 0);
    Artisan::command('vani:test:second', fn () => 0);
    $test = $this;
    Process::fake(function (PendingProcess $process) use ($test) {
        Context::hydrate(json_decode((string) $process->environment['__LARAVEL_CONTEXT'], true));
        $code = Artisan::call('vani:test:first');
        $test->travel(16)->seconds();

        return Process::result(exitCode: $code);
    });
    foreach (['first' => 'vani:test:first', 'second' => 'vani:test:second'] as $key => $command) {
        app(OperationTasks::class)->define(new OperationTask("test.{$key}", $command, "test.{$key}", 'test.description', OperationTask::CLEANUP, run: OperationTask::RUN_NOW));
    }
    ($this->as)(['system.monitor', 'system.operations.run']);

    $this->post('/admin/operations/run', ['keys' => ['test.first', 'test.second']])
        ->assertSessionHas('success', __('extension::messages.operations_done', ['tasks' => 'test.first']).' '.__('extension::messages.operations_queued', ['count' => 1]));

    Process::assertRanTimes(fn (): bool => true, 1);
    Queue::assertPushed(RunOperationTaskJob::class, fn (RunOperationTaskJob $job): bool => $job->taskKey === 'test.second');
    expect(AuditLog::query()->where('action', 'operations.task_run')->where('subject_id', 'test.second')->sole()->changes['run'] ?? null)->toBe(OperationTask::RUN_BACKGROUND);

    app()->call([new RunOperationTaskJob('test.second', null), 'handle']);
    Process::assertRanTimes(fn (): bool => true, 1);
    expect(OperationTaskState::query()->find('test.second'))->status->toBe(OperationRunRecorder::SUCCEEDED)->queued_at->toBeNull();
});

it('khai tác vụ: mặc định chạy ngầm; loại chạy lạ hoặc chạy luôn không giới hạn thời gian bị từ chối', function () {
    $define = fn (mixed ...$options): OperationTask => new OperationTask('test.type', 'vani:test:type', 'l', 'd', OperationTask::CLEANUP, ...$options);

    expect($define()->run)->toBe(OperationTask::RUN_BACKGROUND)
        ->and(fn () => $define(run: 'queue'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $define(run: OperationTask::RUN_NOW, unlimited: true))->toThrow(InvalidArgumentException::class);
});

it('tác vụ ngắn chạy lỗi: báo lỗi ngay trên trang', function () {
    Queue::fake();
    ($this->fakeChildProcess)();
    Artisan::command('vani:test:quick-fail', fn () => 2);
    app(OperationTasks::class)->define(new OperationTask('test.quick-fail', 'vani:test:quick-fail', 'test.label', 'test.description', OperationTask::CLEANUP, run: OperationTask::RUN_NOW));
    ($this->as)(['system.monitor', 'system.operations.run']);

    $this->post('/admin/operations/run', ['keys' => ['test.quick-fail']])->assertSessionHas('error', __('extension::messages.operations_failed', ['tasks' => 'test.label']));

    Queue::assertNothingPushed();
    expect(OperationTaskRun::query()->where('task_key', 'test.quick-fail')->sole())->status->toBe(OperationRunRecorder::FAILED)->exit_code->toBe(2);
});

it('tác vụ ngắn không mở được tiến trình con: ghi lượt lỗi thay vì để đang chạy', function () {
    Process::fake(fn () => Process::result(errorOutput: 'sh: php: command not found', exitCode: 127));
    ($this->as)(['system.monitor', 'system.operations.run']);

    $this->post('/admin/operations/run', ['keys' => ['cache.prune-durable']])->assertSessionHas('error');

    expect(OperationTaskState::query()->find('cache.prune-durable'))->status->toBe(OperationRunRecorder::FAILED)
        ->and(OperationTaskRun::query()->where('task_key', 'cache.prune-durable')->sole())
        ->status->toBe(OperationRunRecorder::FAILED)
        ->error->toBe(__('extension::texts.operations.not_started', ['code' => 127]))
        ->output->toBe('sh: php: command not found');
});

it('job chạy dòng lệnh khi chạy ngay, ghi lượt chạy tay kèm nhân viên và đầu ra', function () {
    Artisan::command('vani:test:manual {--all}', function () {
        $this->line($this->option('all') ? 'đã chạy tất cả' : 'chạy một phần');

        return 0;
    });
    ($this->define)('test.manual', 'vani:test:manual', 'vani:test:manual --all');
    $staff = StaffUser::factory()->create();

    app()->call([new RunOperationTaskJob('test.manual', $staff->id), 'handle']);

    $run = OperationTaskRun::query()->where('task_key', 'test.manual')->sole();
    expect($run)
        ->trigger->toBe(OperationRunRecorder::TRIGGER_MANUAL)
        ->staff_id->toBe($staff->id)
        ->status->toBe(OperationRunRecorder::SUCCEEDED)
        ->output->toContain('đã chạy tất cả')
        ->and(OperationTaskState::query()->find('test.manual'))->trigger->toBe(OperationRunRecorder::TRIGGER_MANUAL)->queued_at->toBeNull();
});

it('job bỏ lượt chạy tay khi tác vụ đang chạy theo lịch (cùng khoá withoutOverlapping)', function () {
    $event = app(OperationSchedules::class)->event('vani:inventory:verify');
    expect($event->mutex->create($event))->toBeTrue();

    app()->call([new RunOperationTaskJob('inventory.verify', null), 'handle']);

    expect(OperationTaskRun::query()->where('task_key', 'inventory.verify')->sole()->status)->toBe(OperationRunRecorder::SKIPPED)
        ->and(OperationTaskState::query()->find('inventory.verify')->status)->toBeNull();
    $event->mutex->forget($event);
});

it('khoá của lượt chạy tay hết hạn theo giới hạn của lượt đó, không giữ 24 giờ làm lịch ngừng chạy', function () {
    $this->useArrayCache(); // travel() vượt TTL: Redis tính TTL theo đồng hồ thật
    $task = app(OperationTaskRegistry::class)->find('payment.reconcile');
    $event = app(OperationSchedules::class)->event($task->command);

    expect(app(OperationLocks::class)->acquire($task, RunOperationTaskJob::TIMEOUT_SECONDS))->toBeTrue()
        ->and($event->mutex->exists($event))->toBeTrue()
        ->and($event->expiresAt)->toBe(1440);

    expect($event->mutex->create($event))->toBeFalse();
    $this->travel(12)->minutes(); // worker bị kill, không ai nhả khoá
    expect($event->mutex->create($event))->toBeTrue();
});

it('job quá giờ: ghi lượt lỗi và nhả khoá để lịch chạy tiếp; lượt của tiến trình khác thì không đụng tới', function () {
    $task = app(OperationTaskRegistry::class)->find('payment.reconcile');
    $event = app(OperationSchedules::class)->event($task->command);
    $staff = StaffUser::factory()->create();
    app(OperationLocks::class)->acquire($task, RunOperationTaskJob::TIMEOUT_SECONDS);
    $state = OperationTaskState::query()->create(['task_key' => $task->key, 'status' => OperationRunRecorder::RUNNING, 'trigger' => OperationRunRecorder::TRIGGER_MANUAL, 'started_at' => now()->subMinutes(10), 'pid' => getmypid() + 1, 'host' => gethostname()]);

    (new RunOperationTaskJob($task->key, $staff->id))->failed(null);
    expect($event->mutex->exists($event))->toBeTrue()->and($state->refresh()->status)->toBe(OperationRunRecorder::RUNNING);

    $state->update(['pid' => getmypid()]);
    (new RunOperationTaskJob($task->key, $staff->id))->failed(null);
    expect($event->mutex->exists($event))->toBeFalse()
        ->and($state->refresh()->status)->toBe(OperationRunRecorder::FAILED)
        ->and(OperationTaskRun::query()->where('task_key', $task->key)->sole())->staff_id->toBe($staff->id)->error->toBe(__('extension::texts.operations.queue_timed_out', ['seconds' => 600]));
});

it('plugin bị tắt trong lúc job chờ thì không chạy', function () {
    $ran = false;
    Artisan::command('vani:test:ghost', function () use (&$ran) {
        $ran = true;
    });
    app(OperationTasks::class)->define(new OperationTask('ghost.queued', 'vani:test:ghost', 'test.label', 'test.description', OperationTask::CLEANUP), 'vani.khong-ton-tai');
    OperationTaskState::query()->create(['task_key' => 'ghost.queued', 'queued_at' => now()]);

    app()->call([new RunOperationTaskJob('ghost.queued', null), 'handle']);

    expect($ran)->toBeFalse()
        ->and(OperationTaskRun::query()->where('task_key', 'ghost.queued')->sole())->status->toBe(OperationRunRecorder::SKIPPED)->error->toBe('extension::texts.operations.skipped_plugin_inactive')
        ->and(OperationTaskState::query()->find('ghost.queued')->queued_at)->toBeNull();
});

it('hai lượt chạy tay cùng lúc chỉ một lượt chạy, kể cả tác vụ không có lịch', function () {
    $tasks = app(OperationTaskRegistry::class);
    $recorder = app(OperationRunRecorder::class);
    $listing = $tasks->find('catalog.rebuild-listing');
    expect($recorder->claimQueued($listing, 1))->toBeTrue()->and($recorder->claimQueued($listing, 2))->toBeFalse()
        ->and(OperationTaskState::query()->find($listing->key)->queued_by)->toBe(1);

    $locks = app(OperationLocks::class);
    expect($locks->acquire($listing, 60))->toBeTrue();
    app()->call([new RunOperationTaskJob($listing->key, null), 'handle']);
    expect(OperationTaskRun::query()->where('task_key', $listing->key)->sole()->status)->toBe(OperationRunRecorder::SKIPPED);
    $locks->release($listing);
    expect($locks->acquire($listing, 60))->toBeTrue();
    $locks->release($listing);

    Process::fake();
    app()->call([new RunOperationTaskJob('media.warm', null), 'handle']);
    app()->call([new RunOperationTaskJob('media.warm', null), 'handle']);
    Process::assertRanTimes(fn (): bool => true, 1);
});

it('báo trễ lịch khi tác vụ theo lịch lâu không chạy, bị ngắt khi đang chạy quá lâu', function () {
    OperationTaskState::query()->create(['task_key' => 'payment.expire', 'status' => OperationRunRecorder::SUCCEEDED, 'started_at' => now()->subHour()]);
    OperationTaskState::query()->create(['task_key' => 'payment.reconcile', 'status' => OperationRunRecorder::RUNNING, 'started_at' => now()->subHours(3)]);
    OperationTaskState::query()->create(['task_key' => 'payment.refunds', 'status' => OperationRunRecorder::SUCCEEDED, 'started_at' => now()]);

    ($this->as)(['system.monitor']);
    $this->get('/admin/operations')->assertInertia(fn (Assert $page) => $page->where('tasks', fn (mixed $tasks) => collect($tasks)->pluck('status', 'key')->only(['payment.expire', 'payment.reconcile', 'payment.refunds', 'payment.verify'])->sortKeys()->all() === [
        'payment.expire' => 'overdue',
        'payment.reconcile' => 'interrupted',
        'payment.refunds' => 'ok',
        'payment.verify' => 'never',
    ]));
});

it('lượt đang chạy mà tiến trình đã chết (worker bị kill, tiến trình nền dừng) là bị ngắt ngay', function () {
    $host = gethostname();
    $dead = 2_147_483_647;
    OperationTaskState::query()->create(['task_key' => 'payment.expire', 'status' => OperationRunRecorder::RUNNING, 'started_at' => now()->subMinute(), 'pid' => $dead, 'host' => $host]);
    OperationTaskState::query()->create(['task_key' => 'payment.reconcile', 'status' => OperationRunRecorder::RUNNING, 'started_at' => now()->subMinute(), 'pid' => getmypid(), 'host' => $host]);
    OperationTaskState::query()->create(['task_key' => 'payment.refunds', 'status' => OperationRunRecorder::RUNNING, 'started_at' => now()->subMinute(), 'pid' => $dead, 'host' => 'may-khac']);
    OperationTaskState::query()->create(['task_key' => 'media.warm', 'status' => OperationRunRecorder::RUNNING, 'started_at' => now()->subMinutes(5)]);
    expect(app(OperationTaskRegistry::class)->find('media.warm')->unlimited)->toBeTrue();

    ($this->as)(['system.monitor']);
    $this->get('/admin/operations')->assertInertia(fn (Assert $page) => $page->where('tasks', fn (mixed $tasks) => collect($tasks)->pluck('status', 'key')->only(['payment.expire', 'payment.reconcile', 'payment.refunds', 'media.warm'])->sortKeys()->all() === [
        'media.warm' => 'interrupted',
        'payment.expire' => 'interrupted',
        'payment.reconcile' => 'running',
        'payment.refunds' => 'running',
    ]));
});

it('ghi tiến trình của lượt đang chạy', function () {
    Artisan::command('vani:test:pid', function () {
        expect(OperationTaskState::query()->find('test.pid'))->pid->toBe(getmypid())->host->toBe(gethostname());

        return 0;
    });
    ($this->define)('test.pid', 'vani:test:pid');

    Artisan::call('vani:test:pid');

    expect(OperationTaskState::query()->find('test.pid')->status)->toBe(OperationRunRecorder::SUCCEEDED);
});

it('cảnh báo chưa có worker khi lượt chạy tay chờ quá 2 phút, kèm lệnh chạy worker', function () {
    OperationTaskState::query()->create(['task_key' => 'models.prune', 'queued_at' => now()->subMinutes(5)]);
    OperationTaskState::query()->create(['task_key' => 'catalog.rebuild-listing', 'queued_at' => now()->subSeconds(30)]);

    ($this->as)(['system.monitor']);
    $this->get('/admin/operations')->assertInertia(fn (Assert $page) => $page
        ->where('worker.horizon', false)
        ->where('worker.command', 'php artisan queue:work --queue=bulk --timeout=620')
        ->where('tasks', fn (mixed $tasks) => collect($tasks)->pluck('waiting_long', 'key')->only(['models.prune', 'catalog.rebuild-listing', 'payment.expire'])->sortKeys()->all() === [
            'catalog.rebuild-listing' => false,
            'models.prune' => true,
            'payment.expire' => false,
        ]));
    $this->get('/admin/operations/models.prune')->assertInertia(fn (Assert $page) => $page->where('task.waiting_long', true)->where('task.status', 'queued'));
});

it('queue Redis: cảnh báo trỏ tới Horizon, job gắn tag tìm được trong Horizon', function () {
    config(['queue.default' => 'redis']);
    ($this->as)(['system.monitor']);

    $this->get('/admin/operations')->assertInertia(fn (Assert $page) => $page
        ->where('worker.horizon', true)
        ->where('worker.command', 'php artisan horizon'));
    expect((new RunOperationTaskJob('media.warm', 7))->tags())->toBe(['operation-task:media.warm', 'staff:7'])
        ->and((new RunOperationTaskJob('media.warm', null))->tags())->toBe(['operation-task:media.warm']);
});

it('tác vụ không giới hạn thời gian: job mở tiến trình tách rời, tác vụ thành đang chạy ngay', function () {
    Process::fake();
    $staff = StaffUser::factory()->create();

    app()->call([new RunOperationTaskJob('media.warm', $staff->id), 'handle']);

    Process::assertRan(function (PendingProcess $process): bool {
        $context = json_decode((string) $process->environment['__LARAVEL_CONTEXT'], true);

        return str_contains((string) $process->command, 'vani:media:cache --warm > ')
            && str_ends_with((string) $process->command, ' 2>&1 &')
            && $process->timeout === null
            && str_contains((string) json_encode($context['hidden'] ?? []), 'media.warm');
    });
    expect(OperationTaskState::query()->find('media.warm'))
        ->status->toBe(OperationRunRecorder::RUNNING)
        ->trigger->toBe(OperationRunRecorder::TRIGGER_MANUAL)
        ->queued_at->toBeNull()
        ->and(OperationTaskRun::query()->where('task_key', 'media.warm')->exists())->toBeFalse();

    ($this->as)(['system.monitor']);
    $this->get('/admin/operations/media.warm')->assertInertia(fn (Assert $page) => $page->where('task.run', 'background')->where('task.unlimited', true)->where('task.log', 'storage/logs/operations/media.warm.log'));
});

it('tiến trình nền ghi lượt chạy tay của nhân viên kèm phần cuối file log', function () {
    Artisan::command('vani:test:long', fn () => 0);
    $task = new OperationTask('test.long', 'vani:test:long', 'test.label', 'test.description', OperationTask::CATALOG, unlimited: true);
    app(OperationTasks::class)->define($task);
    $log = ArtisanProcess::logPath($task);
    File::ensureDirectoryExists(dirname($log));
    File::put($log, "Đã có 1200 bản thu nhỏ trong cache.\n");
    $staff = StaffUser::factory()->create();

    Context::addHidden(ArtisanProcess::CONTEXT_KEY, ['task' => 'test.long', 'staff' => $staff->id, 'output' => $log]);
    Artisan::call('vani:test:long');
    File::delete($log);

    expect(OperationTaskRun::query()->where('task_key', 'test.long')->sole())
        ->trigger->toBe(OperationRunRecorder::TRIGGER_MANUAL)
        ->staff_id->toBe($staff->id)
        ->status->toBe(OperationRunRecorder::SUCCEEDED)
        ->output->toBe('Đã có 1200 bản thu nhỏ trong cache.')
        ->and(Context::hasHidden(ArtisanProcess::CONTEXT_KEY))->toBeFalse();
});

it('model:prune xoá lịch sử lượt chạy quá 30 ngày, giữ lịch sử mới', function () {
    OperationTaskRun::query()->create(['task_key' => 'payment.expire', 'trigger' => 'schedule', 'status' => 'succeeded', 'started_at' => now()->subDays(31)]);
    OperationTaskRun::query()->create(['task_key' => 'payment.expire', 'trigger' => 'schedule', 'status' => 'succeeded', 'started_at' => now()->subDays(2)]);

    $this->artisan('model:prune')->assertSuccessful();

    expect(OperationTaskRun::query()->where('task_key', 'payment.expire')->count())->toBe(1);
});
