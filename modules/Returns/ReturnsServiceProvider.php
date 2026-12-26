<?php

declare(strict_types=1);

namespace Modules\Returns;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Contracts\VariantUsage;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Flows;
use Modules\Extension\Contracts\Requirement;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\AuditSubjects;
use Modules\Identity\Contracts\Data\AuditSubject;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Contracts\Data\OrderSettings;
use Modules\Returns\Application\DaysWindowPolicy;
use Modules\Returns\Application\EloquentReturnStatistics;
use Modules\Returns\Application\Listeners\OrderReturnsPanel;
use Modules\Returns\Application\Listeners\ReturnDashboardTasks;
use Modules\Returns\Application\ReturnedVariants;
use Modules\Returns\Application\ReturnService;
use Modules\Returns\Application\ReturnsFlows;
use Modules\Returns\Application\ReturnsPersonalData;
use Modules\Returns\Console\PurgeReturnAttachmentsCommand;
use Modules\Returns\Contracts\ReturnPolicy;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Contracts\ReturnStatistics;
use Modules\Returns\Listeners\PurgeAnonymizedCustomerAttachments;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\ModuleServiceProvider;

final class ReturnsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Returns';
    }

    public function register(): void
    {
        // Màn hình Admin của module mở cho plugin thêm cột/lọc/thao tác/công cụ (EP v3 X1).
        $this->app->make(AdminScreen::class)->declareResource('return');
        $this->app->bind(Returns::class, ReturnService::class);
        $this->app->bind(ReturnStatistics::class, EloquentReturnStatistics::class);
        $this->app->bind(DaysWindowPolicy::class, fn (Application $app): DaysWindowPolicy => new DaysWindowPolicy((int) $app->make(Settings::class)->get('core', OrderSettings::RETURN_WINDOW_DAYS)));
        $this->app->make(Extensions::class)->tag([DaysWindowPolicy::class], ReturnPolicy::TAG);
        $this->app->make(Extensions::class)->tag([ReturnedVariants::class], VariantUsage::TAG);
        $this->app->make(Extensions::class)->tag([ReturnsPersonalData::class], PersonalDataProvider::TAG);
        $this->app->make(Extensions::class)->requires(ReturnPolicy::TAG, Requirement::ExactlyOne, 'returns::texts.returns_service_provider.return_policy');
    }

    public function boot(PermissionRegistry $permissions, AdminNavigation $navigation): void
    {
        // Nhật ký thao tác: mã và link của đối tượng.
        $this->app->make(AuditSubjects::class)->define(new AuditSubject('return_request', 'admin.returns.returns.show', 'returns.view', fn () => ReturnRequest::query(), 'number'));
        // `vani:flows`: chốt vận hành (ADR-046), bước dựng lúc xem (plugin đang bật).
        $this->app->make(Flows::class)->describe(ReturnsFlows::APPROVE, 'returns::texts.flows.approve', fn (): array => $this->app->make(ReturnsFlows::class)->approve());
        Hook::onSlot('vani.admin.dashboard.tasks', fn (): array => $this->app->make(ReturnDashboardTasks::class)());
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', 'returns.policy', 'returns::texts.returns_service_provider.return_policy', 'select', DaysWindowPolicy::CODE,
            optionsFromTag: ReturnPolicy::TAG, help: 'returns::texts.returns_service_provider.returnpolicy_applied_store_s_orders',
            group: SettingGroup::Orders,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', ReturnService::ATTACHMENTS_RETENTION_DAYS, 'returns::texts.settings.attachments_retention_days', 'int', 90,
            help: 'returns::texts.settings.attachments_retention_days_help', rules: ['min:7', 'max:3650'], group: SettingGroup::Orders,
        ));
        $permissions->register('returns.view', 'returns::texts.returns_service_provider.view_return_exchange_requests', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_ANALYST]);
        $permissions->register('returns.manage', 'returns::texts.returns_service_provider.approve_reject_receive_returns', [PermissionRegistry::PRESET_ORDER_OPS]);
        $permissions->register('returns.refund', 'returns::texts.returns_service_provider.complete_returns_exchanges_refund');

        $navigation->add('returns', 'returns::texts.returns_service_provider.return_exchange', 'admin.returns.home', 'returns.view', 70, group: 'sales');
        $navigation->tab('returns', 'returns', 'returns::texts.tabs.returns_returns', 'admin.returns.returns.index', 'returns.view', 10);
        $navigation->tab('returns', 'reasons', 'returns::texts.tabs.returns_reasons', 'admin.returns.reasons.index', 'returns.view', 20);
        Hook::onSlot('vani.admin.order.sidebar', fn (OrderDetail $order) => $this->app->make(OrderReturnsPanel::class)($order), priority: 110);

        // Ảnh đổi trả là dữ liệu cá nhân (L16): xoá khi yêu cầu đóng quá hạn lưu, và ngay khi khách bị ẩn danh hoá.
        Event::listen(CustomerAnonymized::class, PurgeAnonymizedCustomerAttachments::class);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:returns:purge-attachments')->dailyAt('03:45')->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('returns.purge-attachments', 'vani:returns:purge-attachments', 'returns::texts.operations.purge_attachments.label', 'returns::texts.operations.purge_attachments.description', OperationTask::CLEANUP));
        });
        if ($this->app->runningInConsole()) {
            $this->commands([PurgeReturnAttachmentsCommand::class]);
        }

        $this->loadWebRoutes($this->modulePath('Http/routes/attachments.php'));
        $this->loadAdminRoutes($this->modulePath('Http/routes/admin-home.php'));
        $this->loadAdminSectionRoutes('returns', $this->modulePath('Http/routes/admin-workspace.php'));
        $this->bootModuleResources();
    }
}
