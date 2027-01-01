<?php

namespace App\Providers;

use App\Livewire\Pulse\CommerceMetricsCard;
use App\Observability\OpenAlertsWidget;
use App\Observability\PulseMetrics;
use App\Observability\QueueWait;
use App\Observability\RecordCommerceMetrics;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;
use Livewire\Livewire;
use Modules\Extension\Contracts\DashboardWidget;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Requirement;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Shared\Application\Addresses;
use Modules\Shared\Application\MarketSettingDefaults;
use Modules\Shared\Application\Phone\InternationalPhonePolicy;
use Modules\Shared\Contracts\AddressDirectory;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Metrics;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\PhoneNumberPolicy;
use Modules\Shared\Contracts\SettingDefaults;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Support\Countries;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Metrics::class, PulseMetrics::class);
        // Danh mục địa giới (vòng 0, cùng mẫu PhoneNumberPolicy): AddressDirectory đầu tiên đang bật; không có → địa chỉ tự do.
        $this->app->bind(ShippingAddresses::class, fn (Application $app): ShippingAddresses => new Addresses(fn (): iterable => $app->make(Extensions::class)->tagged(AddressDirectory::TAG)));
        // Mặc định của cài đặt Core theo nước của cửa hàng, do plugin cung cấp (ADR-062).
        $this->app->bind(MarketSettingDefaults::class, fn (Application $app): MarketSettingDefaults => new MarketSettingDefaults(fn (): iterable => $app->make(Extensions::class)->tagged(SettingDefaults::TAG)));
        $this->app->bind(PhoneNumberPolicy::class, function (Application $app, array $parameters): PhoneNumberPolicy {
            $extensions = $app->make(Extensions::class);
            // Giao tới nước khác (ADR-061 §6): policy mang mã nước đó, không có thì chỉ nhận số dạng quốc tế.
            if (! in_array($parameters['country'] ?? null, [null, Countries::store()], true)) {
                return $extensions->select(PhoneNumberPolicy::TAG, strtolower((string) $parameters['country'])) ?? new InternationalPhonePolicy;
            }
            // Luật số điện thoại của cửa hàng theo cấu hình; plugin của luật đó không bật → số trong nước ghép mã gọi nước.
            $configured = (string) config('vanishop.locale.phone_policy', InternationalPhonePolicy::CODE);

            // Không ghi log ở đây (chạy mỗi request): `vani:plugin:doctor` báo `phone_policy_inactive`.
            return $extensions->select(PhoneNumberPolicy::TAG, $configured)
                ?? new InternationalPhonePolicy((string) config('vanishop.locale.calling_code') ?: null);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(PermissionRegistry $permissions): void
    {
        self::trustProxies((string) config('vanishop.trusted_proxies'));
        self::useAppUrlOrigin((string) config('app.url'), (string) $this->app->environment());
        if ($this->app->runningInConsole()) {
            $queueWait = $this->app->make(QueueWait::class);
            $queues = implode(',', $queueWait->names());
            if ($queueWait->driver() !== 'redis') {
                DevCommands::except('horizon');
                DevCommands::artisan("queue:listen --queue={$queues} --tries=1 --timeout=620", 'queue');
            }
        }
        // Dashboard vận hành (Horizon, Pulse — ADR-032): chỉ nhân viên có quyền system.monitor.
        $permissions->register('system.monitor', 'shared::texts.app_service_provider.view_operations_dashboard_queues_performance');
        Gate::define('viewPulse', fn (?Authenticatable $user = null): bool => $user !== null && Gate::forUser($user)->allows('system.monitor'));
        // Backup DB + file dữ liệu hằng đêm, dọn bản cũ, kiểm tra sức khoẻ backup (go-live gate).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('backup:clean')->dailyAt('01:30')->onOneServer();
            $schedule->command('backup:run')->dailyAt('02:00')->withoutOverlapping()->onOneServer();
            $schedule->command('backup:monitor')->dailyAt('09:00')->onOneServer();
            // Queue Redis (Horizon): số liệu Horizon. Queue `database` (một web node) không cần Redis — không chạy lệnh nào của Horizon.
            if ($this->app->make(QueueWait::class)->driver() === 'redis') {
                $schedule->command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
            }
            $schedule->command('vani:metrics:snapshot')->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:alerts:check')->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:cache:prune-durable')->hourly()->withoutOverlapping()->onOneServer();
            if (config('pulse.enabled') && config('pulse.ingest.driver') === 'redis') {
                $schedule->command('vani:pulse:digest')->everyMinute()->withoutOverlapping()->onOneServer();
                $schedule->command('vani:pulse:digest --trim')->hourlyAt(50)->withoutOverlapping()->onOneServer();
            }
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('alerts.check', 'vani:alerts:check', 'shared::texts.operations.alerts.label', 'shared::texts.operations.alerts.description', OperationTask::MONITORING, run: OperationTask::RUN_NOW));
            $tasks->define(new OperationTask('metrics.snapshot', 'vani:metrics:snapshot', 'shared::texts.operations.metrics.label', 'shared::texts.operations.metrics.description', OperationTask::MONITORING, run: OperationTask::RUN_NOW));
            $tasks->define(new OperationTask('cache.prune-durable', 'vani:cache:prune-durable', 'shared::texts.operations.durable_cache.label', 'shared::texts.operations.durable_cache.description', OperationTask::CLEANUP, run: OperationTask::RUN_NOW));
            $tasks->define(new OperationTask('backup.run', 'backup:run', 'shared::texts.operations.backup.label', 'shared::texts.operations.backup.description', OperationTask::MONITORING));
            $tasks->define(new OperationTask('backup.monitor', 'backup:monitor', 'shared::texts.operations.backup_monitor.label', 'shared::texts.operations.backup_monitor.description', OperationTask::MONITORING));
            $tasks->define(new OperationTask('backup.clean', 'backup:clean', 'shared::texts.operations.backup_clean.label', 'shared::texts.operations.backup_clean.description', OperationTask::MONITORING));
            $tasks->define(new OperationTask('backup.drill', 'vani:backup:drill --fresh --with-files', 'shared::texts.operations.backup_drill.label', 'shared::texts.operations.backup_drill.description', OperationTask::MONITORING, unlimited: true));
        });
        $this->app->make(Extensions::class)->tag([OpenAlertsWidget::class], DashboardWidget::TAG);
        $this->app->make(Extensions::class)->tag([InternationalPhonePolicy::class], PhoneNumberPolicy::TAG);
        $this->app->make(Extensions::class)->requires(PhoneNumberPolicy::TAG, Requirement::ExactlyOne, 'shared::texts.app_service_provider.phone_number_format');
        $this->app->make(Extensions::class)->doctorCheck('phone_policy_inactive', function (): ?string {
            $configured = (string) config('vanishop.locale.phone_policy', InternationalPhonePolicy::CODE);

            return $this->app->make(Extensions::class)->select(PhoneNumberPolicy::TAG, $configured) !== null
                ? null
                : __('shared::texts.app_service_provider.phone_policy_inactive', ['code' => $configured]);
        });
        // Counter thương mại từ domain event (sau commit) — Phase 6 observability.
        foreach (RecordCommerceMetrics::listeners() as $event => $method) {
            Event::listen($event, [RecordCommerceMetrics::class, $method]);
        }
        Livewire::component('vani.commerce-metrics', CommerceMetricsCard::class);
        Horizon::auth(fn (Request $request): bool => ($user = $request->user('staff')) !== null && Gate::forUser($user)->allows('system.monitor'));
    }

    /**
     * Sau LB/CDN: IP khách (allowlist Admin, giới hạn OTP) và HTTPS lấy từ X-Forwarded-* của proxy tin cậy
     * (`VANI_TRUSTED_PROXIES`: IP/CIDR phân tách dấu phẩy, hoặc '*'). Trống = không tin header nào.
     */
    public static function trustProxies(string $setting): void
    {
        $setting = trim($setting);
        if ($setting !== '') {
            TrustProxies::at($setting === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $setting)))));
        }
    }

    /**
     * Host an toàn (reference-parity §3.1-4): URL tuyệt đối (email, sitemap/robots, return URL gửi cổng thanh toán,
     * link ký, canonical/JSON-LD, HTML cache) chỉ sinh từ `APP_URL` — không từ header `Host`/`X-Forwarded-Host` của
     * request, tránh host header injection và đầu độc cache. Bỏ qua ở `local` để dev truy cập bằng host khác
     * `APP_URL` (artisan serve, Herd, laragon) không vỡ asset; `APP_URL` không phải http(s) thì giữ mặc định.
     */
    public static function useAppUrlOrigin(string $appUrl, string $environment): void
    {
        $appUrl = rtrim(trim($appUrl), '/');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME);
        if ($environment === 'local' || ! in_array($scheme, ['http', 'https'], true)) {
            return;
        }

        URL::useOrigin($appUrl);
        URL::forceScheme($scheme);
    }
}
