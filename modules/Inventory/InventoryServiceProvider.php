<?php

declare(strict_types=1);

namespace Modules\Inventory;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Catalog\Contracts\VariantFieldProvider;
use Modules\Catalog\Contracts\VariantUsage;
use Modules\Catalog\Events\ProductListingProjected;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Requirement;
use Modules\Extension\Facades\Hook;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\AuditSubjects;
use Modules\Identity\Contracts\Data\AuditSubject;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Inventory\Application\AuthoritySyncService;
use Modules\Inventory\Application\AvailabilitySnapshot;
use Modules\Inventory\Application\BackorderService;
use Modules\Inventory\Application\EloquentLocationRegistry;
use Modules\Inventory\Application\HeldReservationAudit;
use Modules\Inventory\Application\IncomingStockService;
use Modules\Inventory\Application\InventoryReconciler;
use Modules\Inventory\Application\Listeners\ProductListStock;
use Modules\Inventory\Application\Listeners\SpreadAvailabilityToSets;
use Modules\Inventory\Application\Listeners\StockDashboardTasks;
use Modules\Inventory\Application\Listeners\SyncListingAvailability;
use Modules\Inventory\Application\Listeners\SyncStockGridIndex;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Inventory\Application\OnlineLocations;
use Modules\Inventory\Application\ReservationService;
use Modules\Inventory\Application\ReturnService;
use Modules\Inventory\Application\StandardInventoryStrategy;
use Modules\Inventory\Application\StockAvailability;
use Modules\Inventory\Application\StockCountImporter;
use Modules\Inventory\Application\StockedVariants;
use Modules\Inventory\Application\StockGridOverview;
use Modules\Inventory\Application\StockLedger;
use Modules\Inventory\Application\StockMovementService;
use Modules\Inventory\Application\StockQueries;
use Modules\Inventory\Application\VariantStockFields;
use Modules\Inventory\Console\EnsureDefaultLocationCommand;
use Modules\Inventory\Console\NoticeLowStockCommand;
use Modules\Inventory\Console\ReleaseExpiredReservationsCommand;
use Modules\Inventory\Console\SyncStockGridCommand;
use Modules\Inventory\Console\VerifyStockCommand;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\Backorders;
use Modules\Inventory\Contracts\HeldReservations;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Inventory\Contracts\InventoryReconciliation;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Inventory\Contracts\InventoryReturns;
use Modules\Inventory\Contracts\InventoryStrategy;
use Modules\Inventory\Contracts\InventorySync;
use Modules\Inventory\Contracts\LocationRegistry;
use Modules\Inventory\Contracts\LowStockThresholds;
use Modules\Inventory\Contracts\StockImporter;
use Modules\Inventory\Contracts\StockJournal;
use Modules\Inventory\Contracts\StockMovements;
use Modules\Inventory\Contracts\StockOverview;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Persistence\Models\StockCount;
use Modules\Inventory\Persistence\Models\StockReceipt;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\ModuleServiceProvider;

final class InventoryServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Inventory';
    }

    public function register(): void
    {
        // Màn hình Admin của module mở cho plugin thêm cột/lọc/thao tác/công cụ (EP v3 X1).
        $this->app->make(AdminScreen::class)->declareResource('stock');
        $this->app->bind(InventoryReservation::class, ReservationService::class);
        $this->app->bind(HeldReservations::class, HeldReservationAudit::class);
        $this->app->bind(InventoryReturns::class, ReturnService::class);
        $this->app->bind(InventorySync::class, AuthoritySyncService::class);
        $this->app->bind(StockImporter::class, StockCountImporter::class);
        // Contract cho vận hành kho (plugin vani.warehouse, ADR-042): kho, biến động chuyển kho, đối soát nguồn ngoài.
        $this->app->bind(LocationRegistry::class, EloquentLocationRegistry::class);
        $this->app->bind(StockMovements::class, StockMovementService::class);
        $this->app->bind(StockJournal::class, StockQueries::class);
        $this->app->bind(StockOverview::class, StockGridOverview::class);
        $this->app->bind(InventoryReconciliation::class, InventoryReconciler::class);
        $this->app->singleton(StandardInventoryStrategy::class);
        $this->app->make(Extensions::class)->tag([StandardInventoryStrategy::class], InventoryStrategy::TAG);
        // Ma trận biến thể (variant-matrix §3.3): cột tồn (cửa hàng một kho) + SKU đã có tồn/biến động là đã phát sinh.
        $this->app->make(Extensions::class)->tag([VariantStockFields::class], VariantFieldProvider::TAG);
        $this->app->make(Extensions::class)->tag([StockedVariants::class], VariantUsage::TAG);
        $this->app->make(Extensions::class)->requires(InventoryStrategy::TAG, Requirement::ExactlyOne, 'inventory::texts.inventory_service_provider.sellable_stock_strategy');
        $this->app->scoped(OnlineLocations::class);
        $this->app->scoped(AvailabilitySnapshot::class);
        $this->app->bind(AvailabilityReader::class, fn (Application $app): StockAvailability => new StockAvailability(
            $app->make(Extensions::class),
            $app->make(Settings::class),
            StandardInventoryStrategy::CODE,
            $app->make(VariantDirectory::class),
            $app->make(OnlineLocations::class),
            $app->make(BackorderService::class),
            $app->make(AvailabilitySnapshot::class),
            $app->make(VariantComponents::class),
        ));
        // Đặt trước có giới hạn và hàng đang về (ADR-047, EP v3 X7).
        $this->app->bind(Backorders::class, BackorderService::class);
        $this->app->bind(IncomingStock::class, IncomingStockService::class);
        $this->app->bind(LowStockThresholds::class, LowStockThreshold::class);
    }

    public function boot(PermissionRegistry $permissions, AdminNavigation $navigation): void
    {
        // Nhật ký thao tác: mã và link của đối tượng.
        $auditSubjects = $this->app->make(AuditSubjects::class);
        $auditSubjects->define(new AuditSubject('stock_count', 'admin.inventory.counts.show', 'inventory.view', fn () => StockCount::query(), 'number'));
        $auditSubjects->define(new AuditSubject('stock_receipt', 'admin.inventory.receipts.show', 'inventory.view', fn () => StockReceipt::query(), 'number'));
        // Danh sách kho giao online nhớ trong request (OnlineLocations, scoped) — kho đổi thì tra lại.
        $forgetLocations = fn () => $this->app->resolved(OnlineLocations::class) ? $this->app->make(OnlineLocations::class)->forget() : null;
        Location::saved($forgetLocations);
        Location::deleted($forgetLocations);
        // Tồn của một món đổi → mọi set chứa món đó cũng đổi (ADR-059).
        Event::listen([AvailabilityChanged::class, ProductListingProjected::class], SpreadAvailabilityToSets::class);
        // Read model trang danh sách của Catalog: "còn hàng" (db-refactor §4.3).
        Event::listen([AvailabilityChanged::class, ProductListingProjected::class], SyncListingAvailability::class);
        Event::listen([AvailabilityChanged::class, ProductListingProjected::class], SyncStockGridIndex::class);
        Hook::onSlot('vani.admin.dashboard.tasks', fn (): array => $this->app->make(StockDashboardTasks::class)());
        $this->app->make(AdminScreen::class)->moduleColumn('product', 'inventory', fn (array $productIds): ?array => $this->app->make(ProductListStock::class)->column($productIds), order: 110);
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', 'inventory.strategy', 'inventory::texts.inventory_service_provider.sellable_quantity_calculation_ats', 'select', StandardInventoryStrategy::CODE,
            optionsFromTag: InventoryStrategy::TAG, help: 'inventory::texts.inventory_service_provider.strategy_only_reduce_ats_compared',
            group: SettingGroup::Inventory,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', LowStockThreshold::SETTING, 'inventory::texts.inventory_service_provider.low_stock_threshold', 'int', LowStockThreshold::DEFAULT,
            help: 'inventory::texts.inventory_service_provider.below_sellable_quantity_admin_highlights',
            rules: ['min:0', 'max:1000'],
            group: SettingGroup::Inventory,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', StockLedger::DEFAULT_SAFETY_STOCK, 'inventory::texts.inventory_service_provider.default_safety_stock', 'int', 0,
            help: 'inventory::texts.inventory_service_provider.default_safety_stock_help',
            rules: ['min:0', 'max:1000'],
            group: SettingGroup::Inventory,
        ));
        $permissions->register('inventory.view', 'inventory::texts.inventory_service_provider.view_inventory', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_ANALYST]);
        $permissions->register('inventory.adjust', 'inventory::texts.inventory_service_provider.adjust_count_inventory', [PermissionRegistry::PRESET_ORDER_OPS]);
        $permissions->register('inventory.locations.manage', 'inventory::texts.inventory_service_provider.edit_main_warehouse_details_create');

        $navigation->add('inventory', 'inventory::texts.inventory_service_provider.inventory', 'admin.inventory.home', 'inventory.view', 140, group: 'catalog');
        $navigation->tab('inventory', 'stock', 'inventory::texts.tabs.inventory_stock', 'admin.inventory.stock.index', 'inventory.view', 10, routes: ['admin.inventory.stock.*', 'admin.inventory.movements.*']);
        $navigation->tab('inventory', 'receipts', 'inventory::texts.tabs.inventory_receipts', 'admin.inventory.receipts.index', 'inventory.view', 20);
        $navigation->tab('inventory', 'counts', 'inventory::texts.tabs.inventory_counts', 'admin.inventory.counts.index', 'inventory.view', 30);
        $navigation->tab('inventory', 'reconciliations', 'inventory::texts.tabs.inventory_reconciliations', 'admin.inventory.reconciliations.index', 'inventory.view', 80);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:inventory:release-expired')->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:inventory:notice-low-stock')->hourly()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:inventory:verify')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('inventory.release-expired', 'vani:inventory:release-expired', 'inventory::texts.operations.release_expired.label', 'inventory::texts.operations.release_expired.description', OperationTask::INVENTORY, run: OperationTask::RUN_NOW));
            $tasks->define(new OperationTask('inventory.notice-low-stock', 'vani:inventory:notice-low-stock', 'inventory::texts.operations.notice_low_stock.label', 'inventory::texts.operations.notice_low_stock.description', OperationTask::INVENTORY, run: OperationTask::RUN_NOW));
            $tasks->define(new OperationTask('inventory.verify', 'vani:inventory:verify', 'inventory::texts.operations.verify.label', 'inventory::texts.operations.verify.description', OperationTask::INVENTORY));
            $tasks->define(new OperationTask('inventory.repair-reserved', 'vani:inventory:verify --repair-reserved', 'inventory::texts.operations.repair_reserved.label', 'inventory::texts.operations.repair_reserved.description', OperationTask::INVENTORY));
            $tasks->define(new OperationTask('inventory.sync-stock-grid', 'vani:inventory:sync-stock-grid', 'inventory::texts.operations.sync_grid.label', 'inventory::texts.operations.sync_grid.description', OperationTask::INVENTORY));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([EnsureDefaultLocationCommand::class, ReleaseExpiredReservationsCommand::class, NoticeLowStockCommand::class, VerifyStockCommand::class, SyncStockGridCommand::class]);
        }

        $this->loadAdminRoutes($this->modulePath('Http/routes/admin-owner.php'));
        $this->loadAdminSectionRoutes('inventory', $this->modulePath('Http/routes/admin-workspace.php'));
        $this->bootModuleResources();
    }
}
