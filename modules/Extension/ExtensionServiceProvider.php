<?php

declare(strict_types=1);

namespace Modules\Extension;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Events\DatabaseRefreshed;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Extension\Application\ActiveOtpSenders;
use Modules\Extension\Application\Admin\AdminExtensions;
use Modules\Extension\Application\Admin\AdminMenuRegistry;
use Modules\Extension\Application\Admin\Reports;
use Modules\Extension\Application\Checkout\CheckoutFieldRegistry;
use Modules\Extension\Application\Flows\FlowRegistry;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Extension\Application\Hooks\HookRegistry;
use Modules\Extension\Application\Operations\OperationRunRecorder;
use Modules\Extension\Application\Operations\OperationSchedules;
use Modules\Extension\Application\Operations\OperationTaskRegistry;
use Modules\Extension\Application\PendingMigrations;
use Modules\Extension\Application\PluginMigrator;
use Modules\Extension\Application\Plugins\DeprecationScanner;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginBreaker;
use Modules\Extension\Application\Plugins\PluginCapabilities;
use Modules\Extension\Application\Plugins\PluginDirectoryService;
use Modules\Extension\Application\Plugins\PluginDoctor;
use Modules\Extension\Application\Plugins\PluginEventListeners;
use Modules\Extension\Application\Plugins\PluginHealth;
use Modules\Extension\Application\Plugins\PluginLoader;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Application\Plugins\PluginOverview;
use Modules\Extension\Application\Plugins\PluginSeeders;
use Modules\Extension\Application\Plugins\PluginStateCache;
use Modules\Extension\Application\Plugins\RequiredExtensions;
use Modules\Extension\Application\Plugins\ScopedExtensions;
use Modules\Extension\Application\Settings\CacheGroupRegistry;
use Modules\Extension\Application\Settings\SettingActionRegistry;
use Modules\Extension\Application\Settings\SettingsAdmin;
use Modules\Extension\Application\Storefront\AccountPageRegistry;
use Modules\Extension\Application\Storefront\ContentSourceRegistry;
use Modules\Extension\Application\Storefront\PluginViewRegistry;
use Modules\Extension\Application\Storefront\StorefrontFeatureNames;
use Modules\Extension\Application\Storefront\StorefrontFeatureRegistry;
use Modules\Extension\Application\Storefront\StorefrontPrefixes;
use Modules\Extension\Application\Storefront\StorefrontToastRegistry;
use Modules\Extension\Console\ApiSpecCommand;
use Modules\Extension\Console\FlowsCommand;
use Modules\Extension\Console\InstallCommand;
use Modules\Extension\Console\PluginCacheCommand;
use Modules\Extension\Console\PluginDisableCommand;
use Modules\Extension\Console\PluginDoctorCommand;
use Modules\Extension\Console\PluginEnableCommand;
use Modules\Extension\Console\PluginFinishDrainingCommand;
use Modules\Extension\Console\PluginHealthCommand;
use Modules\Extension\Console\PluginHooksCommand;
use Modules\Extension\Console\PluginInstallCommand;
use Modules\Extension\Console\PluginListCommand;
use Modules\Extension\Console\PluginSeedCommand;
use Modules\Extension\Console\PluginUninstallCommand;
use Modules\Extension\Console\PluginUpgradeCommand;
use Modules\Extension\Console\RefreshMigrationsCommand;
use Modules\Extension\Console\SetupCommand;
use Modules\Extension\Contracts\AccountPages;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\ContentSources;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Flows;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Extension\Contracts\PluginViews;
use Modules\Extension\Contracts\SettingActions;
use Modules\Extension\Contracts\SettingPermissions;
use Modules\Extension\Contracts\StorefrontToasts;
use Modules\Extension\Domain\Plugin\DependencyResolver;
use Modules\Extension\Facades\Hook;
use Modules\Extension\Http\Controllers\Admin\OperationTaskController;
use Modules\Extension\Http\Middleware\EnsurePluginActive;
use Modules\Extension\Persistence\Models\OperationTaskRun;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\AuditLogger;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Shared\Contracts\CacheGroups;
use Modules\Shared\Contracts\Data\CacheGroup;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\OtpSenders;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Modules\Shared\Support\CompiledPhpFiles;
use Modules\Shared\Support\ModuleServiceProvider;
use Modules\Shared\Support\RouteCache;
use Throwable;
use TorMorten\Eventy\Events;

final class ExtensionServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Extension';
    }

    public function register(): void
    {
        $this->app->singleton(HookRegistry::class, function (): HookRegistry {
            $registry = new HookRegistry;

            /** @var list<string> $modules */
            $modules = config('modules', []);
            foreach ($modules as $module) {
                $file = base_path("modules/{$module}/hooks.php");
                if (is_file($file)) {
                    $registry->declareMany(require $file);
                }
            }

            return $registry;
        });

        $this->app->singleton(HookManager::class, fn (Application $app): HookManager => new HookManager(
            $app->make(Events::class),
            $app->make(HookRegistry::class),
            fn (): PluginActivation => $app->make(PluginActivation::class),
            (bool) config('vanishop.hooks.strict'),
            (float) config('vanishop.hooks.slow_ms', 50),
            (bool) config('vanishop.hooks.trace', false),
            $app->make(PluginBreaker::class),
        ));
        $this->app->singleton(PluginBreaker::class, fn (Application $app): PluginBreaker => new PluginBreaker((int) config('vanishop.plugins.breaker.threshold', 5), (int) config('vanishop.plugins.breaker.cooldown', 300), fn (): array => $app->make(PluginActivation::class)->ids()));
        $this->app->alias('eventy', Events::class);

        $this->app->scoped(PluginActivation::class);
        $this->app->singleton(ScopedExtensions::class, fn (Application $app): ScopedExtensions => new ScopedExtensions($app, fn (): PluginActivation => $app->make(PluginActivation::class)));
        $this->app->alias(ScopedExtensions::class, Extensions::class);
        $this->app->singleton(PluginViews::class, PluginViewRegistry::class);
        $this->app->singleton(StorefrontPrefixes::class);
        $this->app->singleton(SettingActions::class, SettingActionRegistry::class);
        $this->app->singleton(Flows::class, FlowRegistry::class);
        $this->app->singleton(PluginEventListeners::class);
        $this->app->singleton(StorefrontFeatureRegistry::class);
        $this->app->bind(StorefrontFeatureNames::class, fn (Application $app): StorefrontFeatureNames => new StorefrontFeatureNames($app->make(ManifestRepository::class), fn (): PluginActivation => $app->make(PluginActivation::class)));
        $this->app->singleton(CheckoutFieldRegistry::class);
        $this->app->singleton(AccountPages::class, fn (Application $app): AccountPages => new AccountPageRegistry(fn (): PluginActivation => $app->make(PluginActivation::class)));
        $this->app->singleton(ContentSources::class, fn (Application $app): ContentSources => new ContentSourceRegistry(fn (): PluginActivation => $app->make(PluginActivation::class)));
        $this->app->singleton(StorefrontToasts::class, fn (Application $app): StorefrontToasts => new StorefrontToastRegistry(fn (): PluginActivation => $app->make(PluginActivation::class)));
        $this->app->singleton(AdminExtensions::class, fn (Application $app): AdminExtensions => new AdminExtensions(fn (): PluginActivation => $app->make(PluginActivation::class), $app->make(PluginBreaker::class)));
        $this->app->alias(AdminExtensions::class, AdminScreen::class);
        $this->app->singleton(AdminNavigation::class, fn (Application $app): AdminNavigation => new AdminMenuRegistry(fn (): PluginActivation => $app->make(PluginActivation::class)));
        $this->app->singleton(DependencyResolver::class, fn (): DependencyResolver => new DependencyResolver((string) config('vanishop.extension_api')));
        $this->app->bind(PluginDoctor::class, fn (Application $app): PluginDoctor => new PluginDoctor(
            $app->make(ManifestRepository::class), $app->make(DependencyResolver::class), $app->make(PluginLoader::class), $app->make(RequiredExtensions::class), $app->make(Extensions::class), $app->make(PluginHealth::class), (string) config('vanishop.version'), $app->make(PluginCapabilities::class), $app->make(PluginSeeders::class), $app->make(DeprecationScanner::class), $app->make(PluginBreaker::class),
        ));
        $this->app->singleton(ManifestRepository::class, fn (): ManifestRepository => new ManifestRepository(...(array) config('vanishop.plugins.paths')));
        $this->app->extend('migrator', function (Migrator $native, Application $app): PluginMigrator {
            $migrator = new PluginMigrator(
                $native->getRepository(),
                $app['db'],
                $app['files'],
                $app['events'],
                fn (): array => $app->make(ManifestRepository::class)->migrationPaths(),
                $app->databasePath('migrations'),
            );
            foreach ($native->paths() as $path) {
                $migrator->path($path);
            }

            return $migrator;
        });
        $this->app->alias('migrator', PluginMigrator::class);
        $this->app->extend(RefreshCommand::class, fn (): RefreshMigrationsCommand => new RefreshMigrationsCommand);
        $this->app->singleton(PluginStateCache::class, fn (Application $app): PluginStateCache => new PluginStateCache($app->make(Filesystem::class), (string) config('vanishop.plugins.cache')));
        $this->app->singleton(PluginLoader::class, fn (Application $app): PluginLoader => new PluginLoader($app, $app->make(PluginStateCache::class), (bool) config('vanishop.plugins.safe_mode')));
        $this->app->when(PluginOverview::class)->needs('$coreVersion')->give(fn (): string => (string) config('vanishop.version'));
        $this->app->bind(PluginManager::class, fn (Application $app): PluginManager => new PluginManager(
            $app->make(ManifestRepository::class),
            $app->make(DependencyResolver::class),
            $app->make(PluginStateCache::class),
            $app->make(PluginActivation::class),
            $app->make(AuditLogger::class),
            $app->make(ConsoleKernel::class),
            $app->make(RequiredExtensions::class),
            $app->make(PluginCapabilities::class),
            $app->make(PluginSeeders::class),
            (string) config('vanishop.version'),
            assets: $app->make(PluginAssets::class),
        ));
        $this->app->singleton(PluginAssets::class, fn (): PluginAssets => new PluginAssets(
            (string) config('vanishop.plugins.assets.path'),
            config('vanishop.plugins.assets.url') === null ? null : (string) config('vanishop.plugins.assets.url'),
        ));
        $this->app->bind(PluginDirectory::class, PluginDirectoryService::class);
        $this->app->bind(OtpSenders::class, ActiveOtpSenders::class);

        // Tác vụ vận hành (Admin → Hệ thống → Tác vụ vận hành): danh mục do module/plugin khai, lịch đọc từ scheduler.
        $this->app->singleton(OperationTaskRegistry::class);
        $this->app->alias(OperationTaskRegistry::class, OperationTasks::class);
        $this->app->singleton(OperationSchedules::class);
        // Phần cache xoá riêng được (Admin → Cài đặt → Bộ nhớ đệm), module tự khai.
        $this->app->singleton(CacheGroupRegistry::class);
        $this->app->alias(CacheGroupRegistry::class, CacheGroups::class);
        $this->app->singleton(OperationRunRecorder::class);

        // Nạp plugin đã cài: đặt ở register() để provider của plugin được boot cùng vòng với Core.
        // Cache plugin/route do lệnh CLI ghi lại từ lần trước: PHP-FPM bỏ bản biên dịch cũ trước khi `require`.
        CompiledPhpFiles::refresh();
        $this->app->make(PluginLoader::class)->load();
    }

    public function boot(Router $router, PermissionRegistry $permissions): void
    {
        $router->aliasMiddleware('vani.plugin-active', EnsurePluginActive::class);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:plugin:health')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:plugin:finish-draining')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
        });
        $this->bootOperationTasks($permissions);

        $permissions->register('extension.plugins.view', 'extension::texts.extension_service_provider.view_plugin_list');
        $permissions->register('extension.plugins.manage', 'extension::texts.extension_service_provider.install_enable_disable_plugins');
        $permissions->register(SettingPermissions::ALL, 'extension::texts.extension_service_provider.edit_scoped_settings_core_plugins');
        $permissions->register(SettingPermissions::MARKETS, 'extension::texts.permissions.settings_markets');
        $permissions->register(SettingPermissions::CACHE, 'extension::texts.permissions.settings_cache');
        // Từng nhóm của Cài đặt hệ thống: SEO và Giao diện thuộc vai trò mẫu Nội dung.
        foreach (SettingGroup::cases() as $group) {
            $permissions->register(SettingPermissions::forGroup($group), "extension::texts.permissions.settings_{$group->value}",
                in_array($group, [SettingGroup::Seo, SettingGroup::Appearance], true) ? [PermissionRegistry::PRESET_CONTENT] : []);
        }

        // Tổng quan → Việc cần làm: DB chưa chạy hết migration (người quản trị cài đặt thấy; chạy `php artisan migrate`).
        Hook::onSlot('vani.admin.dashboard.tasks', function (): array {
            $pending = Gate::allows(SettingPermissions::ALL) ? count($this->app->make(PendingMigrations::class)->names()) : 0;

            return $pending === 0 ? [] : [[
                'key' => 'system.pending_migrations', 'label' => __('extension::texts.pending_migrations.label'), 'count' => $pending,
                'url' => route('admin.dashboard'), 'tone' => 'danger', 'hint' => __('extension::texts.pending_migrations.hint'), 'order' => 1,
            ]];
        });

        $navigation = $this->app->make(AdminNavigation::class);
        $navigation->group('system', 'extension::texts.extension_service_provider.system', 815);
        $navigation->add('dashboard', 'extension::texts.extension_service_provider.overview', 'admin.dashboard', 'admin.access', 0);
        $navigation->add('reports', 'extension::texts.extension_service_provider.reports', 'admin.reports.index', 'admin.access', 500, when: fn (): bool => $this->app->make(Reports::class)->visible() !== []);
        // Hiện khi xem được danh sách plugin, hoặc chỉ có quyền cấu hình một vài plugin (thấy riêng các plugin đó).
        $navigation->add('plugins', 'Plugin', 'admin.plugins.index', 'admin.access', 810, when: fn (): bool => Gate::allows('extension.plugins.view') || $this->app->make(SettingsAdmin::class)->configurablePlugins() !== []);
        // Hiện khi có quyền sửa ít nhất một nhóm Cài đặt hệ thống.
        $navigation->add('operations', 'extension::texts.operations.nav', 'admin.operations.index', 'system.monitor', 825, group: 'system');
        $navigation->tab('operations', 'tasks', 'extension::texts.operations.tab_tasks', 'admin.operations.index', 'system.monitor', 10, routes: ['admin.operations.*']);
        $navigation->tab('operations', 'failed-jobs', 'extension::texts.operations.tab_failed_jobs', 'admin.operations.failed-jobs.index', 'system.monitor', 20);
        $navigation->add('settings', 'extension::texts.extension_service_provider.settings', 'admin.settings.index', 'admin.access', 840, when: fn (): bool => $this->app->make(SettingsAdmin::class)->canOpenAny(), group: 'system');

        $navigation->add('guide', 'extension::texts.extension_service_provider.guide', 'admin.guide.index', 'admin.access', 950);

        $this->loadAdminRoutes($this->modulePath('Http/routes/admin.php'));
        if (! $this->app->routesAreCached()) {
            Route::group([], $this->modulePath('Http/routes/install.php'));
        }
        $this->bootModuleResources();
        $this->persistLoaderFailures();

        if ($this->needsCommands()) {
            Event::listen(DatabaseRefreshed::class, fn (DatabaseRefreshed $event) => $this->clearRemovedPluginCache($event->database));
            Event::listen(CommandFinished::class, function (CommandFinished $event): void {
                if ($event->exitCode === 0 && in_array($event->command, ['migrate:rollback', 'migrate:reset'], true) && ! $event->input->getOption('pretend')) {
                    $this->clearRemovedPluginCache($event->input->getOption('database'));
                }
            });
            // Không gắn vào optimize:clear: xoá file cache = tắt mọi plugin ở lần boot sau.
            $this->optimizes(optimize: 'vani:plugin:cache', key: 'vanishop-plugins');
            // `optimize` dựng config/events/routes TRƯỚC bước vanishop-plugins (Laravel xếp tác vụ của gói sau cùng). Release
            // mới chưa có file cache plugin thì các cache đó dựng thiếu plugin: route plugin không có (trang chủ 500), config
            // plugin không gộp. Dựng cache plugin ngay khi optimize bắt đầu; DB chưa sẵn sàng thì để bước vanishop-plugins báo.
            Event::listen(CommandStarting::class, function (CommandStarting $event): void {
                if ($event->command === 'optimize') {
                    rescue(fn (): int => Artisan::call('vani:plugin:cache'), report: false);
                }
            });
            $this->commands([
                ApiSpecCommand::class,
                InstallCommand::class,
                SetupCommand::class,
                PluginCacheCommand::class,
                PluginHealthCommand::class,
                PluginListCommand::class,
                PluginInstallCommand::class,
                PluginSeedCommand::class,
                PluginEnableCommand::class,
                PluginDisableCommand::class,
                PluginFinishDrainingCommand::class,
                PluginUninstallCommand::class,
                PluginHooksCommand::class,
                FlowsCommand::class,
                PluginUpgradeCommand::class,
                PluginDoctorCommand::class,
            ]);
        }
    }

    /**
     * Ghi nhận lượt chạy tác vụ vận hành (lệnh theo lịch, dòng lệnh, `Artisan::call`) và tác vụ của chính Extension.
     */
    private function bootOperationTasks(PermissionRegistry $permissions): void
    {
        $this->prunableModels([OperationTaskRun::class]);
        $permissions->register(OperationTaskController::RUN_PERMISSION, 'extension::texts.operations.run_permission');
        $this->callAfterResolving(CacheGroups::class, fn (CacheGroups $groups) => $groups->define(new CacheGroup(
            'plugins', 'extension::texts.cache_groups.plugins.label', 'extension::texts.cache_groups.plugins.description', CacheGroup::DATA,
            function (): void {
                PluginActivation::forgetCache();
                $this->app->make(PageCacheInvalidator::class)->flush();
            },
        )));
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('plugins.health', 'vani:plugin:health', 'extension::texts.operations.plugin_health.label', 'extension::texts.operations.plugin_health.description', OperationTask::MONITORING));
            $tasks->define(new OperationTask('plugins.doctor', 'vani:plugin:doctor', 'extension::texts.operations.plugin_doctor.label', 'extension::texts.operations.plugin_doctor.description', OperationTask::MONITORING));
            $tasks->define(new OperationTask('plugins.finish-draining', 'vani:plugin:finish-draining', 'extension::texts.operations.finish_draining.label', 'extension::texts.operations.finish_draining.description', OperationTask::MONITORING, run: OperationTask::RUN_NOW));
        });
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => $this->app->make(OperationRunRecorder::class)->commandStarting($event));
        Event::listen(CommandFinished::class, fn (CommandFinished $event) => $this->app->make(OperationRunRecorder::class)->commandFinished($event));
        if ($this->app->runningInConsole()) {
            $this->app->terminating(fn () => $this->app->make(OperationRunRecorder::class)->terminating());
            // Lỗi do Kernel báo (`report()` ghi log kèm exception) — không phụ thuộc ExceptionHandler nào đang bọc (Collision ở dev).
            Event::listen(MessageLogged::class, function (MessageLogged $event): void {
                if (($event->context['exception'] ?? null) instanceof Throwable) {
                    $this->app->make(OperationRunRecorder::class)->exceptionReported($event->context['exception']);
                }
            });
        }
    }

    private function clearRemovedPluginCache(?string $database): void
    {
        if ($database !== null && $database !== config('database.default')) {
            return;
        }
        $cache = $this->app->make(PluginStateCache::class);
        if ($cache->read() === [] || (Schema::hasTable('plugins') && PluginRecord::query()->exists())) {
            return;
        }

        $cache->forget();
        PluginActivation::forgetCache();
        $this->app->make(PluginActivation::class)->flush();
        RouteCache::rebuildIfCached();
    }

    /**
     * Plugin nạp lỗi được đánh dấu failed để lần sau không nạp lại (tự cô lập).
     */
    private function persistLoaderFailures(): void
    {
        $failures = $this->app->make(PluginLoader::class)->failures();
        if ($failures === []) {
            return;
        }

        try {
            if (Schema::hasTable('plugins')) {
                $manager = $this->app->make(PluginManager::class);
                foreach ($failures as $pluginId => $error) {
                    $manager->markFailed($pluginId, $error);
                }
            }
        } catch (Throwable $exception) {
            Log::error('Không ghi được trạng thái failed của plugin.', ['exception' => $exception]);
        }
    }
}
