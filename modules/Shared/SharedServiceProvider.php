<?php

declare(strict_types=1);

namespace Modules\Shared;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Database\Console\PruneCommand;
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
use Modules\Shared\Application\ContextStoreCurrencies;
use Modules\Shared\Application\DatabaseSettings;
use Modules\Shared\Application\MarketConfiguration;
use Modules\Shared\Application\MarketDirectory;
use Modules\Shared\Application\MarketStoreCountries;
use Modules\Shared\Application\Otp\OtpChallenges;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Application\PageCache\RequestPageTags;
use Modules\Shared\Application\SettingDefinitions;
use Modules\Shared\Application\StoreLanguages;
use Modules\Shared\Application\StoreTimezone;
use Modules\Shared\Console\InvalidatePageCacheCommand;
use Modules\Shared\Console\PruneModelsCommand;
use Modules\Shared\Context\ActorType;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Context\ReadOnlyRequest;
use Modules\Shared\Contracts\CacheGroups;
use Modules\Shared\Contracts\Data\CacheGroup;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\OtpAudience;
use Modules\Shared\Contracts\ExchangeRates;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Contracts\OneTimeCodes;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\OtpSenders;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Contracts\StoreCountries;
use Modules\Shared\Contracts\StoreCurrencies;
use Modules\Shared\Domain\Otp\OtpLimits;
use Modules\Shared\Http\LocalizedValidator;
use Modules\Shared\Http\Middleware\FirstPartySession;
use Modules\Shared\Http\Middleware\ResolveStorefrontContext;
use Modules\Shared\Http\RateLimits;
use Modules\Shared\Persistence\Models\IdempotencyKey;
use Modules\Shared\Persistence\Models\OtpChallenge;
use Modules\Shared\Support\CompiledPhpFiles;
use Modules\Shared\Support\DatabaseSessionHandler;
use Modules\Shared\Support\ExternalCalls;
use Modules\Shared\Support\ModuleServiceProvider;
use Modules\Shared\Support\MoneyFormatter;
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
        // `model:prune` dọn model module/plugin đã khai, không chỉ `app/Models`.
        $this->app->extend(PruneCommand::class, fn (PruneCommand $command, Application $app): PruneModelsCommand => $app->make(PruneModelsCommand::class));
        $this->prunableModels([IdempotencyKey::class, OtpChallenge::class]);
        // Mã một lần của khách và nhân viên; kênh gửi do module Extension cấp (`OtpSenders`).
        $this->app->bind(OneTimeCodes::class, fn (Application $app): OtpChallenges => new OtpChallenges($app->make(OtpSenders::class), (string) config('app.key'), [
            OtpAudience::Customer->value => OtpLimits::fromArray((array) config('vanishop.customer.otp')),
            OtpAudience::Staff->value => OtpLimits::fromArray((array) config('vanishop.admin.otp')),
        ]));
        $this->app->scoped(CurrentContext::class);
        $this->app->scoped(ReadOnlyRequest::class);
        // Cache trang (ADR-051): bộ gom tag theo request, hàng đợi xoá dùng chung.
        $this->app->scoped(RequestPageTags::class);
        $this->app->alias(RequestPageTags::class, PageCacheTags::class);
        $this->app->singleton(BatchedPageCacheInvalidator::class);
        $this->app->alias(BatchedPageCacheInvalidator::class, PageCacheInvalidator::class);
        $this->app->singleton(MoneyFormatter::class, fn (): MoneyFormatter => MoneyFormatter::fromConfig());
        // Thị trường và tỷ giá (ADR-061): nạp một lần mỗi request/job.
        $this->app->scoped(MarketDirectory::class);
        $this->app->alias(MarketDirectory::class, Markets::class);
        $this->app->bind(StoreCountries::class, MarketStoreCountries::class);
        $this->app->bind(StoreCurrencies::class, ContextStoreCurrencies::class);
        $this->app->bind(MarketSetup::class, MarketConfiguration::class);
        $this->app->bind(ExchangeRates::class, MarketConfiguration::class);
        // Định nghĩa cài đặt sống suốt tiến trình; giá trị nạp một lần mỗi request/job (scoped).
        $this->app->singleton(SettingDefinitions::class);
        $this->app->scoped(Settings::class, DatabaseSettings::class);
        $this->app->scoped(StorefrontOrigin::class, fn (): StorefrontOrigin => new StorefrontOrigin(
            fn (string $key, mixed $default): mixed => $this->app->make(Settings::class)->explicit('core')[$key] ?? $default,
        ));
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
            // Dọn dữ liệu cũ của mọi model đã khai `prunableModels()` (module và plugin đang bật).
            $schedule->command('model:prune')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
            $schedule->command('vani:page-cache:invalidate')->everyMinute()->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(CacheGroups::class, function (CacheGroups $groups): void {
            $groups->define(new CacheGroup('pages.all', 'shared::texts.cache_groups.pages_all.label', 'shared::texts.cache_groups.pages_all.description', CacheGroup::PAGES,
                fn () => $this->app->make(PageCacheInvalidator::class)->flush()));
            $groups->define(new CacheGroup('settings', 'shared::texts.cache_groups.settings.label', 'shared::texts.cache_groups.settings.description', CacheGroup::DATA,
                function (): void {
                    DatabaseSettings::invalidate($this->app->make(Repository::class));
                    MarketDirectory::invalidate($this->app->make(Repository::class));
                    $this->app->make(PageCacheInvalidator::class)->flush();
                }));
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('page-cache.invalidate', 'vani:page-cache:invalidate', 'shared::texts.operations.page_cache.label', 'shared::texts.operations.page_cache.description', OperationTask::CATALOG, manualCommand: 'vani:page-cache:invalidate --all', run: OperationTask::RUN_NOW));
            $tasks->define(new OperationTask('models.prune', 'model:prune', 'shared::texts.operations.prune_models.label', 'shared::texts.operations.prune_models.description', OperationTask::CLEANUP));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([InvalidatePageCacheCommand::class]);
        }

        $this->bootModuleResources();
        // Migration có thể sửa thẳng bảng `settings`, `markets` — bỏ cache của chúng.
        Event::listen(MigrationsEnded::class, function (): void {
            DatabaseSettings::invalidate($this->app->make(Repository::class));
            MarketDirectory::invalidate($this->app->make(Repository::class));
        });
        StoreTimezone::register($this->app, $this->app->make(Settings::class));
        StoreLanguages::register($this->app, $this->app->make(Settings::class));
    }
}
