<?php

declare(strict_types=1);

namespace Plugin\Warehouse;

use Modules\Catalog\Contracts\VariantUsage;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Inventory\Contracts\StockPageLink;
use Plugin\Warehouse\Application\TransferGuard;
use Plugin\Warehouse\Console\ReconcileCommand;
use Plugin\Warehouse\Console\StockCardCommand;
use Plugin\Warehouse\Database\WarehouseDemoContent;
use Plugin\Warehouse\Infrastructure\LocationsLink;
use Plugin\Warehouse\Infrastructure\TransferredVariants;

/**
 * Vận hành kho (ADR-042): nhiều kho/cửa hàng, chuyển kho, đối soát tồn với nguồn ngoài (ERP/POS). Tồn kho, giữ hàng và
 * sổ biến động ở Core (Inventory); plugin chỉ gọi contract LocationRegistry, StockMovements, InventoryReconciliation.
 * Cửa hàng một kho không cần plugin này.
 */
final class WarehouseServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.warehouse';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-warehouse');
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, WarehouseDemoContent::class);
        }
        $this->permissions([
            'warehouse.locations.manage' => 'vani-warehouse::texts.warehouse_service_provider.manage_warehouses_stores_add_warehouses',
        ]);
        $this->permissions(['warehouse.transfer' => 'vani-warehouse::texts.warehouse_service_provider.create_coordinate_stock_transfers'], [PermissionRegistry::PRESET_ORDER_OPS]);

        // Trang của plugin là tab dưới menu "Kho" của Core (chuẩn ecommerce: kho, chuyển kho, địa điểm cùng một chỗ).
        $this->adminMenuTab('inventory', 'transfers', 'vani-warehouse::texts.warehouse_service_provider.stock_transfers', 'admin.plugins.vani-warehouse.transfers.index', 'inventory.view', 40);
        $this->adminMenuTab('inventory', 'locations', 'vani-warehouse::texts.warehouse_service_provider.warehouses_stores', 'admin.plugins.vani-warehouse.locations.index', 'warehouse.locations.manage', 70);
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('Warehouse', $this->pluginPath('Resources/js/Pages'));
        // Nút trên trang Tồn kho của Core — tự ẩn khi plugin tắt.
        $this->contribute(StockPageLink::TAG, LocationsLink::class);

        // Còn phiếu đang đi đường → không cho tắt plugin (hàng đã trừ kho đi, chưa nhận được ở kho đến).
        $this->contribute(TransferGuard::TAG, TransferGuard::class);
        $this->contribute(VariantUsage::TAG, TransferredVariants::class);
        $this->app->make(Extensions::class)->guardDisable(TransferGuard::TAG, fn (object $guard): ?string => $guard instanceof TransferGuard ? $guard->blocker() : null);

        if ($this->app->runningInConsole()) {
            $this->commands([ReconcileCommand::class, StockCardCommand::class]);
        }
    }
}
