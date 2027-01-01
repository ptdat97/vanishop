<?php

declare(strict_types=1);

namespace Modules\Extension\Application\Operations;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Application\PageCache\PagePathTag;
use Modules\Shared\Contracts\Data\CacheGroup;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Http\StorefrontRouteMiddleware;
use Modules\Shared\Support\RedisCacheDatabase;
use Modules\Shared\Support\StoreClock;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Admin → Hệ thống → Tác vụ vận hành → Bộ nhớ đệm: trạng thái cache và các cách làm mới, từ một trang tới toàn bộ. Mọi lần
 * xoá đều ghi nhật ký thao tác.
 */
final class CacheMaintenance
{
    public function __construct(
        private readonly CacheGroupRegistry $groups,
        private readonly BatchedPageCacheInvalidator $batch,
        private readonly PageCacheInvalidator $pages,
        private readonly StorefrontRouteMiddleware $middleware,
        private readonly Router $router,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{healthy: bool, store: string, mode: string, ttl_minutes: int, cdn_minutes: int|null, pending: int, processed_at: string|null, late: bool}
     */
    public function status(): array
    {
        $config = (array) config('vanishop.storefront.page_cache');
        $mode = (string) ($config['mode'] ?? 'app');
        $healthy = $this->healthy();
        $processedAt = $healthy ? Cache::get(BatchedPageCacheInvalidator::PROCESSED_AT_KEY) : null;
        $processedAt = is_numeric($processedAt) ? (int) $processedAt : null;

        return [
            'healthy' => $healthy,
            'store' => (string) config('cache.default'),
            'mode' => in_array($mode, ['app', 'cdn', 'off'], true) ? $mode : 'app',
            'ttl_minutes' => intdiv((int) ($config['ttl'] ?? 3600), 60),
            'cdn_minutes' => $mode === 'cdn' ? (int) ceil(((int) ($config['s_maxage'] ?? 300) + (int) ($config['stale_while_revalidate'] ?? 600)) / 60) : null,
            'pending' => rescue(fn (): int => count($this->batch->pending()), 0),
            'processed_at' => $processedAt === null ? null : StoreClock::format(Carbon::createFromTimestamp($processedAt)),
            'late' => $healthy && ($processedAt === null || now()->getTimestamp() - $processedAt > BatchedPageCacheInvalidator::STALE_AFTER_SECONDS),
        ];
    }

    /**
     * @return list<array{key: string, section: string, label: string, description: string}>
     */
    public function rows(): array
    {
        return array_values(array_map(fn (CacheGroup $group): array => [
            'key' => $group->key, 'section' => $group->section, 'label' => __($group->label), 'description' => __($group->description),
        ], $this->groups->all()));
    }

    /**
     * Một phần lỗi không chặn phần còn lại.
     *
     * @param  list<string>  $keys
     * @return array{cleared: list<string>, failed: list<string>} tên hiển thị
     */
    public function clear(array $keys): array
    {
        $groups = array_intersect_key($this->groups->all(), array_flip($keys));
        if (count($groups) !== count($keys)) {
            throw ValidationException::withMessages(['keys' => __('extension::messages.cache_group_unknown')]);
        }
        $this->ensureHealthy();

        $result = ['cleared' => [], 'failed' => []];
        $cleared = [];
        foreach ($groups as $group) {
            try {
                ($group->clear)();
                $result['cleared'][] = __($group->label);
                $cleared[] = $group->key;
            } catch (Throwable $exception) {
                report($exception);
                $result['failed'][] = __($group->label);
            }
        }
        if ($cleared !== []) {
            $this->audit->record('operations.cache_cleared', 'cache', null, ['cache_groups' => $cleared]);
        }

        return $result;
    }

    /**
     * Làm mới một trang theo địa chỉ nhân viên chép từ trình duyệt (hoặc chỉ đường dẫn). Trả đường dẫn đã làm mới.
     */
    public function clearPage(string $url): string
    {
        $path = $this->publicPath(trim($url));
        $this->ensureHealthy();
        $this->pages->invalidateNow(PagePathTag::for($path));
        $this->audit->record('operations.cache_page_cleared', 'cache', null, ['path' => $path]);

        return $path;
    }

    /** Áp dụng ngay các thay đổi đang chờ lô mỗi phút. Trả số thay đổi đã áp dụng. */
    public function applyPending(): int
    {
        $this->ensureHealthy();
        try {
            $count = $this->batch->process();
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['business' => __('extension::messages.cache_pending_failed')]);
        }
        $this->audit->record('operations.cache_pending_applied', 'cache', null, ['count' => $count]);

        return $count;
    }

    /**
     * Xoá store cache mặc định như `php artisan cache:clear` rồi phát event xoá toàn bộ cache trang cho CDN (ADR-051). Không
     * đụng store `durable` (token, bản xem trước nhập file, hàng đợi xoá cache trang) và ảnh thu nhỏ.
     */
    public function clearAll(): void
    {
        $blocked = $this->clearAllBlocked();
        if ($blocked !== null) {
            throw ValidationException::withMessages(['business' => $blocked]);
        }
        Cache::store()->flush();
        $this->pages->flush();
        $this->audit->record('settings.cache_cleared', 'settings', 'cache', ['store' => (string) config('cache.default')]);
    }

    /** Lý do không xoá được toàn bộ; null = xoá được. */
    public function clearAllBlocked(): ?string
    {
        // Redis dùng chung database: FLUSHDB xoá cả phiên đăng nhập và job.
        $store = (array) config('cache.stores.'.config('cache.default'), []);
        if (($store['driver'] ?? null) === 'redis' && RedisCacheDatabase::sharesWithDefault((string) ($store['connection'] ?? 'default'))) {
            return __('extension::messages.cache_shares_redis_database');
        }
        // Store durable trùng store mặc định: xoá cache là mất token, bản xem trước nhập file.
        if ((string) config('cache.durable_store', 'durable') === (string) config('cache.default')) {
            return __('extension::messages.cache_shares_durable_store');
        }

        return null;
    }

    private function publicPath(string $url): string
    {
        $invalid = fn (string $message): ValidationException => ValidationException::withMessages(['url' => __('extension::messages.'.$message)]);
        $parts = parse_url($url);
        if ($parts === false || ($parts['path'] ?? $parts['host'] ?? '') === '') {
            throw $invalid('cache_page_invalid');
        }
        $host = strtolower($parts['host'] ?? '');
        if ($host !== '' && ! in_array($host, [strtolower(request()->getHost()), strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))], true)) {
            throw $invalid('cache_page_other_site');
        }
        $path = '/'.trim($parts['path'] ?? '', '/');
        try {
            $route = $this->router->getRoutes()->match(Request::create($path));
        } catch (HttpExceptionInterface) {
            throw $invalid('cache_page_not_public');
        }
        if (array_intersect($this->middleware->cacheable, $route->gatherMiddleware()) === []) {
            throw $invalid('cache_page_not_public');
        }

        return rawurldecode($path);
    }

    /** Store hỏng thì mọi cách xoá đều không có tác dụng: báo rõ thay vì báo đã xoá. */
    private function ensureHealthy(): void
    {
        if (! $this->healthy()) {
            throw ValidationException::withMessages(['business' => __('extension::messages.cache_store_down')]);
        }
    }

    private function healthy(): bool
    {
        $key = 'vani:cache:probe:'.Str::random(8);
        try {
            Cache::put($key, 1, 10);

            return (int) Cache::pull($key) === 1;
        } catch (Throwable) {
            return false;
        }
    }
}
