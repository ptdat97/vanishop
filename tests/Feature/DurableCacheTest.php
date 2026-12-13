<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Support\DurableCache;

/*
| Store `durable` (bảng cache_durable): token và bản xem trước nhập file không mất khi xoá cache ứng dụng; dòng hết hạn
| được dọn theo lịch.
*/

beforeEach(function () {
    config(['cache.durable_store' => 'durable']);
});

it('cache:clear xoá cache ứng dụng nhưng giữ dữ liệu của store durable', function () {
    DurableCache::store()->put('vani:test-token', ['customer_id' => 7], now()->addHour());
    Cache::put('vani:test-counts', 1);

    $this->artisan('cache:clear')->assertSuccessful();

    expect(Cache::get('vani:test-counts'))->toBeNull()
        ->and(DurableCache::store()->pull('vani:test-token'))->toBe(['customer_id' => 7])
        ->and(DurableCache::store()->get('vani:test-token'))->toBeNull();
});

it('vani:cache:prune-durable xoá dòng hết hạn, giữ dòng còn hạn', function () {
    DurableCache::store()->put('vani:expired', 'cũ', now()->addMinute());
    DurableCache::store()->put('vani:fresh', 'mới', now()->addHour());
    $this->travel(2)->minutes();

    $this->artisan('vani:cache:prune-durable')->assertSuccessful();

    expect(DB::table('cache_durable')->count())->toBe(1)
        ->and(DurableCache::store()->get('vani:fresh'))->toBe('mới');
});

it('vani:cache:prune-durable giữ giá trị được gia hạn ngay trước khi xoá', function () {
    $this->freezeTime();
    $store = DurableCache::store();
    $store->put('vani:renewed', 'cũ', now()->addMinute());
    $store->put('vani:expired', 'quá hạn', now()->addMinute());
    $this->travel(2)->minutes();

    $renewed = false;
    DB::connection()->beforeExecuting(function (string $sql) use ($store, &$renewed): void {
        if (! $renewed && str_starts_with(strtolower($sql), 'delete') && str_contains($sql, 'cache_durable')) {
            $renewed = true;
            $store->put('vani:renewed', 'mới', now()->addHour());
        }
    });

    $this->artisan('vani:cache:prune-durable')->assertSuccessful();

    expect($store->get('vani:renewed'))->toBe('mới')
        ->and(DB::table('cache_durable')->count())->toBe(1);
});

it('vani:cache:prune-durable dọn cả store mặc định khi dùng bảng database (bản cache trang)', function () {
    config(['cache.default' => 'database']);
    Cache::put('vani:page:cu', 'html', now()->addMinute());
    Cache::put('vani:page:moi', 'html', now()->addHour());
    $this->travel(2)->minutes();

    $this->artisan('vani:cache:prune-durable')->assertSuccessful();

    expect(DB::table('cache')->pluck('key')->all())->toBe([config('cache.prefix').'vani:page:moi']);
});

it('vani:cache:prune-durable bỏ qua khi không store nào dùng database', function () {
    config(['cache.durable_store' => 'array']);

    $this->artisan('vani:cache:prune-durable')->expectsOutputToContain('bỏ qua')->assertSuccessful();
});
