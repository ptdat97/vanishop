<?php

declare(strict_types=1);

namespace Modules\Shared;

use Illuminate\Cache\CacheManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RedisStore;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Factory as ValidationFactory;
use Modules\Shared\Application\DatabaseSettings;
use Modules\Shared\Application\EloquentLegalEntityDirectory;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Application\PageCache\RequestPageTags;
use Modules\Shared\Application\SettingDefinitions;
use Modules\Shared\Application\StoreTimezone;
use Modules\Shared\Console\InvalidatePageCacheCommand;
use Modules\Shared\Console\PruneIdempotencyKeysCommand;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\LegalEntityDirectory;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Http\LocalizedValidator;
use Modules\Shared\Http\Middleware\FirstPartySession;
use Modules\Shared\Http\Middleware\ResolveStorefrontContext;
use Modules\Shared\Http\RateLimits;
use Modules\Shared\Support\CompiledPhpFiles;
use Modules\Shared\Support\DatabaseSessionHandler;
use Modules\Shared\Support\ExternalCalls;
use Modules\Shared\Support\ModuleServiceProvider;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\ResilientRedisStore;
use Modules\Shared\Support\StorefrontOrigin;
use Psr\Http\Message\RequestInterface;
use Throwable;

final class SharedServiceProvider extends ModuleServiceProvider
{
    /** Lệnh deploy/bảo trì làm cache trang hết hiệu lực (ADR-051). */
    public const array PAGE_CACHE_FLUSHING_COMMANDS = ['optimize', 'optimize:clear', 'view:cache', 'view:clear', 'config:cache', 'config:clear', 'cache:clear'];

    protected function moduleName(): string
    {
        return 'Shared';
    }

    public function register(): void
    {
        $this->app->scoped(CurrentContext::class);
        $this->app->scoped(ReadOnlyRequest::class);
        // Cache trang (ADR-051): bộ gom tag theo request, hàng đợi xoá dùng chung.
        $this->app->scoped(RequestPageTags::class);
        $this->app->alias(RequestPageTags::class, PageCacheTags::class);
        $this->app->singleton(BatchedPageCacheInvalidator::class);
        $this->app->alias(BatchedPageCacheInvalidator::class, PageCacheInvalidator::class);
        $this->app->singleton(MoneyFormatter::class, fn (): MoneyFormatter => MoneyFormatter::fromConfig());
        $this->app->bind(LegalEntityDirectory::class, EloquentLegalEntityDirectory::class);
        // Định nghĩa cài đặt sống suốt tiến trình; giá trị nạp một lần mỗi request/job (scoped).
        $this->app->singleton(SettingDefinitions::class);
        $this->app->scoped(Settings::class, DatabaseSettings::class);
        $this->app->scoped(StorefrontOrigin::class, fn (): StorefrontOrigin => new StorefrontOrigin(
            fn (string $key, mixed $default): mixed => $this->app->make(Settings::class)->explicit('core')[$key] ?? $default,
        ));
        $this->app->extend('cache', fn (CacheManager $cache): CacheManager => self::registerResilientRedis($cache));
    }

    /**
     * Driver `redis` của cache có dự phòng (ADR-053): `cache.stores.<store>.fallback` là tên store dùng khi Redis lỗi; trống
     * hoặc trỏ vào một store Redis khác thì giữ store Redis gốc của Laravel.
     */
    private static function registerResilientRedis(CacheManager $cache): CacheManager
    {
        return $cache->extend('redis', function (Application $app, array $config) use ($cache): Repository {
            $connection = (string) ($config['connection'] ?? 'default');
            $prefix = (string) ($config['prefix'] ?? $app['config']['cache.prefix']);
            $serializable = $app['config']['cache.serializable_classes'] ?? null;
            $fallback = (string) ($config['fallback'] ?? '');

            $store = $fallback === '' || $app['config']["cache.stores.{$fallback}.driver"] === 'redis'
                ? new RedisStore($app['redis'], $prefix, $connection, $serializable)
                : new ResilientRedisStore(
                    $app['redis'], $prefix, $connection, $serializable,
                    fn () => $cache->store($fallback)->getStore(),
                    max(1, (int) ($config['retry_after'] ?? 30)),
                );

            return $cache->repository($store->setLockConnection($config['lock_connection'] ?? $connection), $config);
        });
    }

    public function boot(Router $router): void
    {
        Session::extend('database', function (Application $app): DatabaseSessionHandler {
            $config = $app->make('config');

            return new DatabaseSessionHandler(
                $app->make(DatabaseManager::class)->connection($config->get('session.connection')),
                $config->get('session.table'),
                (int) $config->get('session.lifetime'),
                $app,
            );
        });

        $router->aliasMiddleware('vani.storefront-context', ResolveStorefrontContext::class);
        // URL tuyệt đối của route `storefront.*` dùng origin storefront đã cấu hình (G36).
        StorefrontOrigin::register($this->app->make(UrlGenerator::class));
        $router->aliasMiddleware('vani.first-party-session', FirstPartySession::class);
        // Tên trường dễ đọc cho khoá lồng nhau (translations.vi.name, cells.0.sku) trong thông báo validation.
        $this->app->make(ValidationFactory::class)->resolver(
            fn (Translator $translator, array $data, array $rules, array $messages, array $attributes): LocalizedValidator => new LocalizedValidator($translator, $data, $rules, $messages, $attributes),
        );
        // Mọi request HTTP ra ngoài (plugin, connector, cổng…) đi qua ranh giới transaction: gọi mạng trong transaction chưa
        // commit (listener hook `transaction: true`, calculator, validator) bị chặn ở dev/test, cảnh báo ở production.
        Http::globalRequestMiddleware(function (RequestInterface $request): RequestInterface {
            ExternalCalls::guard('http:'.$request->getUri()->getHost());

            return $request;
        });
        RateLimiter::for('storefront-api', fn (Request $request): Limit => RateLimits::storefront($request, (int) config('vanishop.rate_limits.storefront_api', 240), (int) config('vanishop.rate_limits.storefront_trusted', 3000)));

        // Tag cache trang đã gom trong bộ nhớ → hàng đợi, một lần khi request/lệnh/job kết thúc (ADR-051).
        $flushPageCacheTags = fn () => $this->app->make(BatchedPageCacheInvalidator::class)->flushBuffer();
        // Request web xong (trước khi gửi response): thao tác nhỏ của nhân viên xoá ngay, còn lại vào hàng đợi.
        Event::listen(RequestHandled::class, function (): void {
            $context = $this->app->make(CurrentContext::class);
            $this->app->make(BatchedPageCacheInvalidator::class)->finishRequest($context->has() && $context->actor()->type === ActorType::Staff);
        });
        $this->app->terminating($flushPageCacheTags);
        Queue::after($flushPageCacheTags);
        Queue::failing($flushPageCacheTags);

        // Deploy (`optimize`, `view:cache`…) có thể đổi view/cấu hình mà không đổi version hay asset: xoá ngay cache trang và
        // báo CDN. Bảng cache chưa có (cài mới, chạy optimize trước migrate) thì bỏ qua, không làm hỏng lệnh deploy.
        Event::listen(CommandFinished::class, function (CommandFinished $event): void {
            // `route:cache` chạy tay từ CLI: báo PHP-FPM đọc lại route cache dù opcache không kiểm thời gian sửa file.
            if ($event->exitCode === 0 && $event->command === 'route:cache') {
                CompiledPhpFiles::changed($this->app->getCachedRoutesPath());
            }
            if ($event->exitCode !== 0 || ! in_array($event->command, self::PAGE_CACHE_FLUSHING_COMMANDS, true)) {
                return;
            }
            try {
                $this->app->make(PageCacheInvalidator::class)->flush();
            } catch (Throwable) {
                // Chưa có store/bảng cache: không có gì để xoá.
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:idempotency:prune')->hourly()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:page-cache:invalidate')->everyMinute()->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('page-cache.invalidate', 'vani:page-cache:invalidate', 'shared::texts.operations.page_cache.label', 'shared::texts.operations.page_cache.description', OperationTask::CATALOG, manualCommand: 'vani:page-cache:invalidate --all', run: OperationTask::RUN_NOW));
            $tasks->define(new OperationTask('idempotency.prune', 'vani:idempotency:prune', 'shared::texts.operations.idempotency.label', 'shared::texts.operations.idempotency.description', OperationTask::CLEANUP, run: OperationTask::RUN_NOW));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([PruneIdempotencyKeysCommand::class, InvalidatePageCacheCommand::class]);
        }

        $this->bootModuleResources();
        // Migration có thể sửa thẳng bảng `settings` — bỏ cache cài đặt.
        Event::listen(MigrationsEnded::class, fn () => DatabaseSettings::invalidate($this->app->make(Repository::class)));
        StoreTimezone::register($this->app, $this->app->make(Settings::class));
    }
}
