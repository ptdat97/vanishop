<?php

declare(strict_types=1);

namespace Modules\Ordering;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Catalog\Contracts\VariantUsage;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\AdminSearchProvider;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Flows;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\AuditSubjects;
use Modules\Identity\Contracts\Data\AuditSubject;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Inventory\Contracts\ReservationOwner;
use Modules\Ordering\Application\CancellationReasons;
use Modules\Ordering\Application\CatalogLineComponents;
use Modules\Ordering\Application\CustomerDeletionGuard;
use Modules\Ordering\Application\CustomerOrderService;
use Modules\Ordering\Application\EloquentOrderReader;
use Modules\Ordering\Application\EloquentOrderStatistics;
use Modules\Ordering\Application\Listeners\OrderDashboardTasks;
use Modules\Ordering\Application\OrderAdminSearch;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Application\OrderedVariants;
use Modules\Ordering\Application\OrderFactory;
use Modules\Ordering\Application\OrderingFlows;
use Modules\Ordering\Application\OrderReceipt;
use Modules\Ordering\Application\OrderReservationOwner;
use Modules\Ordering\Application\OrderRiskService;
use Modules\Ordering\Application\OrderTransitionService;
use Modules\Ordering\Application\ProductSalesInsights;
use Modules\Ordering\Console\VerifyHoldsCommand;
use Modules\Ordering\Contracts\CustomerOrders;
use Modules\Ordering\Contracts\Data\OrderPermissions;
use Modules\Ordering\Contracts\Data\OrderSettings;
use Modules\Ordering\Contracts\LineComponents;
use Modules\Ordering\Contracts\OrderActions;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderRisks;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Contracts\OrderWriter;
use Modules\Ordering\Contracts\UndeliveredLines;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\ModuleServiceProvider;

/**
 * Slice 6: tạo đơn (snapshot, số đơn, order_events). Slice 7: state machine + OrderTransitions (Payment cần).
 * Slice 8: Admin đơn, tra cứu/huỷ cho khách (CustomerOrders), đổi địa chỉ, ghi chú.
 */
final class OrderingServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Ordering';
    }

    public function register(): void
    {
        // Ma trận biến thể: SKU đã có ở Ordering chỉ ngừng bán, không xoá (variant-matrix §3.2).
        $this->app->make(Extensions::class)->tag([OrderedVariants::class], VariantUsage::TAG);
        $this->app->bind(OrderWriter::class, OrderFactory::class);
        $this->app->bind(LineComponents::class, CatalogLineComponents::class);
        // Màn hình Admin của module mở cho plugin thêm form/cột/lọc/thao tác/tab (ADR-030).
        $this->app->make(AdminScreen::class)->declareResource('order');
        $this->app->bind(OrderReader::class, EloquentOrderReader::class);
        // Màn Đối soát tồn kho: hàng còn giữ của đơn đã đóng được nhả hay trừ kho (L124).
        $this->app->bind(ReservationOwner::class, OrderReservationOwner::class);
        $this->app->bind(OrderStatistics::class, EloquentOrderStatistics::class);
        $this->app->bind(OrderTransitions::class, OrderTransitionService::class);
        // EP v3 X2: lệnh của nhân viên cho plugin tự động hoá; tín hiệu rủi ro đã gộp.
        $this->app->bind(OrderActions::class, OrderCommands::class);
        $this->app->bind(UndeliveredLines::class, OrderCommands::class);
        $this->app->bind(OrderRisks::class, OrderRiskService::class);
        $this->app->bind(CustomerOrders::class, CustomerOrderService::class);
    }

    public function boot(PermissionRegistry $permissions, AdminNavigation $navigation): void
    {
        // Nhật ký thao tác: mã và link của đối tượng.
        $this->app->make(AuditSubjects::class)->define(new AuditSubject('order', 'admin.orders.orders.show', 'orders.view', fn () => Order::query(), 'number'));
        $this->app->make(Extensions::class)->tag([OrderAdminSearch::class], AdminSearchProvider::TAG);
        // Thẻ "Đã bán / Doanh thu 30 ngày" trên trang sửa sản phẩm (Catalog đứng trước Ordering).
        $this->app->make(AdminScreen::class)->moduleInsights('product', 'ordering', fn (int $productId): array => $this->app->make(ProductSalesInsights::class)($productId));
        // `vani:flows`: chốt vận hành (ADR-046), bước dựng lúc xem (plugin đang bật).
        $this->app->make(Flows::class)->describe(OrderingFlows::CONFIRM, 'ordering::texts.flows.confirm', fn (): array => $this->app->make(OrderingFlows::class)->confirm());
        Hook::onSlot('vani.admin.dashboard.tasks', fn (): array => $this->app->make(OrderDashboardTasks::class)());
        $permissions->register('orders.view', 'ordering::texts.ordering_service_provider.view_orders', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_MARKETING, PermissionRegistry::PRESET_ANALYST]);
        $permissions->register('orders.manage', 'ordering::texts.ordering_service_provider.confirm_orders_change_addresses_notes', [PermissionRegistry::PRESET_ORDER_OPS]);
        $permissions->register('orders.cancel', 'ordering::texts.ordering_service_provider.cancel_order', [PermissionRegistry::PRESET_ORDER_OPS]);
        $permissions->register('orders.override_status', 'ordering::texts.ordering_service_provider.change_order_status_out_sequence');
        $permissions->register(OrderPermissions::EXPORT, 'ordering::texts.ordering_service_provider.export_orders', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_ANALYST]);
        $permissions->register(OrderPermissions::CUSTOMER_CONTACTS, 'ordering::texts.ordering_service_provider.view_customer_contacts', [PermissionRegistry::PRESET_ORDER_OPS]);

        $navigation->group('sales', 'ordering::texts.ordering_service_provider.sales', 45);
        $navigation->add('orders', 'ordering::texts.ordering_service_provider.orders', 'admin.orders.home', 'orders.view', 50, group: 'sales');

        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', OrderReceipt::SETTING_COMPLETE, 'ordering::texts.ordering_service_provider.complete_order_when_customer_confirms', 'bool', false,
            help: 'ordering::texts.ordering_service_provider.customer_clicks_i_ve_received',
            group: SettingGroup::Orders,
        ));
        $text = fn (string $key): string => "ordering::texts.settings.{$key}";
        foreach ([
            new SettingDefinition('core', OrderSettings::NUMBER_PREFIX, $text('number_prefix'), 'string', (string) config('vanishop.orders.number_prefix', ''), help: $text('number_prefix_help'), rules: ['max:10', 'regex:/^[A-Za-z0-9-]*$/'], group: SettingGroup::Orders),
            new SettingDefinition('core', OrderSettings::RETURN_WINDOW_DAYS, $text('return_window_days'), 'int', 7, help: $text('return_window_days_help'), rules: ['min:0', 'max:90'], group: SettingGroup::Orders),
            new SettingDefinition('core', OrderSettings::CONFIRM_RECEIPT_AFTER_DAYS, $text('confirm_receipt_after_days'), 'int', 5, help: $text('confirm_receipt_after_days_help'), rules: ['min:1', 'max:60'], group: SettingGroup::Orders),
            new SettingDefinition('core', OrderSettings::AGED_HOURS, $text('aged_hours'), 'int', 24, help: $text('aged_hours_help'), rules: ['min:1', 'max:720'], group: SettingGroup::Orders),
            new SettingDefinition('core', OrderSettings::EXPORTER, $text('exporter'), 'text', '', help: $text('exporter_help'), rules: ['max:500'], group: SettingGroup::Orders),
            new SettingDefinition('core', CancellationReasons::SETTING, $text('cancellation_reasons'), 'text', '', help: $text('cancellation_reasons_help'), rules: [
                'max:8000', 'regex:/\A\s*(?:[a-z][a-z0-9_.-]{0,63}\h*\|(?=[^\r\n]*\S)[^\r\n]{1,120}(?:\R\h*|\z))*\z/u',
            ], group: SettingGroup::Orders),
        ] as $definition) {
            $this->app->make(Settings::class)->define($definition);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:orders:verify-holds')->dailyAt('03:50')->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('orders.verify-holds', 'vani:orders:verify-holds', 'ordering::texts.operations.verify_holds.label', 'ordering::texts.operations.verify_holds.description', OperationTask::INVENTORY));
        });
        if ($this->app->runningInConsole()) {
            $this->commands([VerifyHoldsCommand::class]);
        }

        $this->loadAdminRoutes($this->modulePath('Http/routes/admin-home.php'));
        $this->loadAdminSectionRoutes('orders', $this->modulePath('Http/routes/admin-workspace.php'));
        $this->bootModuleResources();

        Hook::onValidate('vani.customer.before_delete', fn (int $customerId): array => $this->app->make(CustomerDeletionGuard::class)($customerId));
    }
}
