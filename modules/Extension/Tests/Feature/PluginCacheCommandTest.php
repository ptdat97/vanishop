<?php

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;
use Modules\Extension\Application\Plugins\PluginStateCache;
use Modules\Extension\Persistence\Models\PluginRecord;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

it('bản release mới chưa có file cache: vani:plugin:cache dựng lại từ DB các plugin đang bật; chạy trong optimize, không trong optimize:clear', function () {
    // File cache riêng: test song song (--parallel) dùng chung file mặc định của môi trường testing.
    $path = storage_path('framework/testing/plugins-cache-'.bin2hex(random_bytes(4)).'.php');
    app()->instance(PluginStateCache::class, new PluginStateCache(new Filesystem, $path));
    $cache = app(PluginStateCache::class);
    $enabled = PluginRecord::query()->get()->filter(fn (PluginRecord $record): bool => $record->status->loadsProvider())->pluck('id')->sort()->values()->all();
    expect($enabled)->toContain('vani.cod');

    $cache->forget();
    expect($cache->read())->toBe([]);

    $this->artisan('vani:plugin:cache')->assertSuccessful();
    expect(collect($cache->read())->pluck('id')->sort()->values()->all())->toBe($enabled)
        ->and(ServiceProvider::$optimizeCommands)->toContain('vani:plugin:cache')
        ->and(ServiceProvider::$optimizeClearCommands)->not->toContain('vani:plugin:cache');

    @unlink($path);
});

it('optimize bắt đầu → dựng cache plugin trước khi Laravel cache config/route (release mới không thiếu plugin)', function () {
    $path = storage_path('framework/testing/plugins-cache-'.bin2hex(random_bytes(4)).'.php');
    app()->instance(PluginStateCache::class, new PluginStateCache(new Filesystem, $path));
    $cache = app(PluginStateCache::class);
    $cache->forget();

    event(new CommandStarting('optimize:clear', new ArrayInput([]), new NullOutput));
    expect($cache->read())->toBe([]);

    event(new CommandStarting('optimize', new ArrayInput([]), new NullOutput));
    expect(collect($cache->read())->pluck('id')->all())->toContain('vani.cod');

    @unlink($path);
});
