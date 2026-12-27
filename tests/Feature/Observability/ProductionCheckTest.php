<?php

use App\Observability\HealthCheck;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Application\Seo\StoreShare;

require_once __DIR__.'/../../plugins.php';

/** @return list<string> trang Admin và trình soạn thảo của plugin, theo khoá trong manifest Vite */
function adminPagesOfPlugins(): array
{
    $files = array_filter(iterator_to_array(pluginFiles(), false), fn (SplFileInfo $file): bool => preg_match('#/Resources/js/(Pages|AdminEditors)/.+\.vue$#', $file->getPathname()) === 1);

    return array_values(array_map(fn (SplFileInfo $file): string => substr($file->getPathname(), strlen(base_path()) + 1), $files));
}

beforeEach(function () {
    $this->useArrayCache();
    app()->detectEnvironment(fn () => 'production');
    config([
        'app.debug' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)), 'app.url' => 'https://shop.example',
        'session.driver' => 'array', 'session.secure' => true, 'queue.default' => 'sync',
        'vanishop.admin.path' => 'quan-tri-x9', 'vanishop.plugins.safe_mode' => false, 'vanishop.customer.otp.log_sender' => false,
        'vanishop.load_test.bypass_ips' => [], 'mail.mailers.vani.fallback' => 'smtp',
        'backup.backup.destination.disks' => ['s3_backup'], 'filesystems.disks.s3_backup.bucket' => 'shop-backup-fixture',
    ]);
    app()->usePublicPath(Storage::fake('local')->path('release'));
    File::ensureDirectoryExists(public_path('build/assets'));
    File::put(public_path('build/assets/entry.js'), '/* build */');
    File::put(public_path('build/manifest.json'), json_encode(array_fill_keys(
        ['resources/js/admin.ts', 'custom/theme/vani-base/css/app.css', 'custom/theme/vani-base/js/app.js', ...adminPagesOfPlugins()],
        ['file' => 'assets/entry.js'],
    ), JSON_THROW_ON_ERROR));
});

it('kiểm tra release trước cutover và xuất JSON không cần worker đang chạy', function () {
    expect(Artisan::call('vani:production:check', ['--json' => true]))->toBe(0);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($report['checks']['security']['status'])->toBe('ok')
        ->and($report['checks']['backup_destination']['status'])->toBe('ok')
        ->and($report['checks']['assets']['status'])->toBe('ok')
        ->and($report['checks']['database']['status'])->toBe('ok')
        ->and($report['checks'])->not->toHaveKey('queue_worker')
        ->and($report['checks'])->not->toHaveKey('scheduler');
});

it('nhắc nhập mô tả và ảnh chia sẻ link nhưng không chặn release', function () {
    $check = function (): array {
        expect(Artisan::call('vani:production:check', ['--json' => true]))->toBe(0);

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks']['link_sharing'];
    };
    expect($check()['status'])->toBe('warning')->and($check()['detail'])->toContain('mô tả cửa hàng và ảnh chia sẻ link');

    app(Settings::class)->set('core', StoreShare::DESCRIPTION_SETTING, 'Thời trang nữ thiết kế.');
    expect($check()['detail'])->toContain('ảnh chia sẻ link')->not->toContain('mô tả cửa hàng');
});

it('chặn production khi backup chỉ có disk cục bộ hoặc bucket ngoài VPS chưa được cấu hình', function (array $disks, string $bucket) {
    config([
        'backup.backup.destination.disks' => $disks,
        'filesystems.disks.s3_backup.bucket' => $bucket,
    ]);

    expect(Artisan::call('vani:production:check', ['--json' => true]))->toBe(1);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($report['checks']['backup_destination']['status'])->toBe('fail')
        ->and($report['checks']['backup_destination']['detail'])->toContain('VANI_BACKUP_S3_BUCKET');
})->with([
    'chỉ lưu cục bộ' => [['local'], 'shop-backup-fixture'],
    'chưa có tên bucket' => [['local', 's3_backup'], ''],
]);

it('chặn release thiếu asset, bật debug hoặc có plugin chưa nâng', function () {
    File::delete(public_path('build/assets/entry.js'));
    config(['app.debug' => true]);
    PluginRecord::query()->whereKey('vani.cod')->update(['version' => '0.0.1']);

    expect(Artisan::call('vani:production:check', ['--json' => true]))->toBe(1);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($report['status'])->toBe('fail')
        ->and($report['checks']['assets']['detail'])->toContain('Artifact thiếu file')
        ->and($report['checks']['security']['status'])->toBe('fail')
        ->and($report['checks']['plugins']['detail'])->toContain('vani.cod/upgrade_pending');
});

it('chặn release có bản build dựng khi thiếu mã plugin (ADR-063)', function () {
    $manifest = json_decode(File::get(public_path('build/manifest.json')), true);
    File::put(public_path('build/manifest.json'), json_encode(array_filter($manifest, fn (string $entry): bool => ! str_starts_with($entry, 'custom/plugin-base/Cms/'), ARRAY_FILTER_USE_KEY)));

    expect(Artisan::call('vani:production:check', ['--json' => true]))->toBe(1);
    $assets = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks']['assets'];
    expect($assets['status'])->toBe('fail')->and($assets['detail'])->toContain('thiếu trang của plugin: vani.cms.');
});

it('chặn release còn dùng file hot của Vite', function () {
    File::put(public_path('hot'), 'http://localhost:5173');

    expect(Artisan::call('vani:production:check', ['--json' => true]))->toBe(1)
        ->and(Artisan::output())->toContain('Release có file hot của Vite.');
});

it('runtime (Redis) yêu cầu scheduler và Horizon đang hoạt động', function () {
    config(['queue.default' => 'redis']);
    $connection = Mockery::mock();
    $connection->shouldReceive('command')->with('info', ['memory'])->andReturn(['maxmemory_policy' => 'noeviction']);
    Redis::shouldReceive('connection')->with('default')->andReturn($connection);

    $repository = Mockery::mock(MasterSupervisorRepository::class);
    $repository->shouldReceive('all')->andReturn([], [(object) ['status' => 'running']]);
    app()->instance(MasterSupervisorRepository::class, $repository);
    $run = function (int $exitCode): array {
        expect(Artisan::call('vani:production:check', ['--runtime' => true, '--json' => true]))->toBe($exitCode);

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    };

    $offline = $run(1);
    expect($offline['checks']['scheduler']['status'])->toBe('fail')
        ->and($offline['checks']['queue_worker']['status'])->toBe('fail');

    Cache::put(HealthCheck::HEARTBEAT_KEY, time(), 60);
    $online = $run(0);
    expect($online['checks']['scheduler']['status'])->toBe('ok')
        ->and($online['checks']['queue_worker']['status'])->toBe('ok');
});

it('runtime một web node (ADR-052): queue database không cần Horizon; job sẵn sàng chờ quá ngưỡng → worker chưa chạy; sync bị chặn', function () {
    config(['queue.default' => 'database']);
    Cache::put(HealthCheck::HEARTBEAT_KEY, time(), 60);
    $worker = function (int $exitCode): array {
        expect(Artisan::call('vani:production:check', ['--runtime' => true, '--json' => true]))->toBe($exitCode);

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks']['queue_worker'];
    };
    $job = fn (string $queue, int $availableAt, ?int $reservedAt = null) => DB::table('jobs')->insert([
        'queue' => $queue, 'payload' => '{}', 'attempts' => 0, 'reserved_at' => $reservedAt, 'available_at' => $availableAt, 'created_at' => $availableAt,
    ]);

    $job('default', now()->subSeconds(30)->getTimestamp());
    $job('notifications', now()->subMinutes(10)->getTimestamp(), reservedAt: now()->getTimestamp());
    $job('fulfillment', now()->addMinutes(10)->getTimestamp());
    expect($worker(0)['status'])->toBe('ok');

    $job('notifications', now()->subMinutes(5)->getTimestamp());
    expect($worker(1))->status->toBe('fail')->detail->toContain('notifications')->detail->toContain('queue:work');

    config(['queue.default' => 'sync']);
    expect($worker(1)['detail'])->toContain('QUEUE_CONNECTION=database');
});

it('cảnh báo cache trang dùng store file khi nhiều web node (mỗi server một bản, lô xoá chỉ chạy một server); một node thì file được', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app', 'cache.default' => 'file', 'vanishop.deployment.web_nodes' => 1]);
    Artisan::call('vani:production:check', ['--json' => true]);
    expect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks']['page_cache']['status'])->toBe('ok');

    config(['vanishop.deployment.web_nodes' => 2]);
    Artisan::call('vani:production:check', ['--json' => true]);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($report['checks']['page_cache']['status'])->toBe('warning')
        ->and($report['checks']['page_cache']['detail'])->toContain('CACHE_STORE=redis');
});

it('cảnh báo Pulse ghi thẳng DB ở mỗi request; ingest qua Redis thì scheduler đưa số liệu vào DB', function () {
    config(['pulse.enabled' => true, 'pulse.ingest.driver' => 'storage']);
    Artisan::call('vani:production:check', ['--json' => true]);
    expect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks']['pulse'])
        ->status->toBe('warning')->detail->toContain('PULSE_INGEST_DRIVER=redis');

    config(['pulse.ingest.driver' => 'redis']);
    Artisan::call('vani:production:check', ['--json' => true]);
    $commands = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);
    expect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['checks']['pulse']['status'])->toBe('ok')
        ->and($commands->filter(fn (string $command): bool => str_contains($command, 'vani:pulse:digest'))->count())->toBe(2);
});
