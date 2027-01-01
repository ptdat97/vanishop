<?php

declare(strict_types=1);

namespace Modules\Fulfillment;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Flows;
use Modules\Extension\Contracts\Requirement;
use Modules\Extension\Facades\Hook;
use Modules\Fulfillment\Application\CarrierFees;
use Modules\Fulfillment\Application\CarrierRegistry;
use Modules\Fulfillment\Application\Carriers\ManualCarrier;
use Modules\Fulfillment\Application\EloquentDeliveryStatistics;
use Modules\Fulfillment\Application\EloquentShipmentReader;
use Modules\Fulfillment\Application\FulfillmentFlows;
use Modules\Fulfillment\Application\FulfillmentSettings;
use Modules\Fulfillment\Application\Listeners\ApplyOrderCancellation;
use Modules\Fulfillment\Application\Listeners\ClearCodOnLateTransfer;
use Modules\Fulfillment\Application\Listeners\CreateShipmentsOnConfirm;
use Modules\Fulfillment\Application\Listeners\OrderListShipments;
use Modules\Fulfillment\Application\Listeners\OrderShipmentPanel;
use Modules\Fulfillment\Application\Listeners\RebuildShipmentsOnAmountChange;
use Modules\Fulfillment\Application\Listeners\RebuildShipmentsOnLinesChanged;
use Modules\Fulfillment\Application\Listeners\RejectRecipientChangeOnBookedShipments;
use Modules\Fulfillment\Application\Listeners\SettleOrderOnStatusOverride;
use Modules\Fulfillment\Application\Listeners\ShipmentDashboardTasks;
use Modules\Fulfillment\Application\ReservedLocationSourcing;
use Modules\Fulfillment\Application\ReturnPickupService;
use Modules\Fulfillment\Console\CompleteDeliveredOrdersCommand;
use Modules\Fulfillment\Console\VerifyShipmentsCommand;
use Modules\Fulfillment\Contracts\DeliveryStatistics;
use Modules\Fulfillment\Contracts\ReturnPickups;
use Modules\Fulfillment\Contracts\ShipmentFees;
use Modules\Fulfillment\Contracts\ShipmentReader;
use Modules\Fulfillment\Contracts\ShippingCarrier;
use Modules\Fulfillment\Contracts\SourcingStrategy;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Events\OrderAmountChangeRecorded;
use Modules\Ordering\Events\OrderCancellationRecorded;
use Modules\Ordering\Events\OrderConfirmed;
use Modules\Ordering\Events\OrderLineVariantChanged;
use Modules\Ordering\Events\OrderRecipientChangeRecorded;
use Modules\Ordering\Events\OrderStatusOverridden;
use Modules\Payment\Events\LateTransferRecorded;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\ModuleServiceProvider;

final class FulfillmentServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Fulfillment';
    }

    public function register(): void
    {
        // Màn hình Admin của module mở cho plugin thêm cột/lọc/thao tác/công cụ (EP v3 X1).
        $this->app->make(AdminScreen::class)->declareResource('shipment');
        $this->app->bind(ShipmentReader::class, EloquentShipmentReader::class);
        $this->app->bind(ShipmentFees::class, CarrierFees::class);
        $this->app->bind(DeliveryStatistics::class, EloquentDeliveryStatistics::class);
        $this->app->bind(ReturnPickups::class, ReturnPickupService::class);
        $this->app->make(Extensions::class)->tag([ManualCarrier::class], CarrierRegistry::CARRIERS_TAG);
        $this->app->make(Extensions::class)->requires(ShippingCarrier::CARRIERS_TAG, Requirement::AtLeastOne, 'fulfillment::texts.fulfillment_service_provider.carrier');
        $this->app->make(Extensions::class)->kindContract('shipping_carrier', ShippingCarrier::CARRIERS_TAG);
        $this->app->make(Extensions::class)->tag([ReservedLocationSourcing::class], SourcingStrategy::TAG);
        $this->app->make(Extensions::class)->requires(SourcingStrategy::TAG, Requirement::ExactlyOne, 'fulfillment::texts.fulfillment_service_provider.choose_shipping_warehouse');
    }

    public function boot(PermissionRegistry $permissions, AdminNavigation $navigation): void
    {
        // `vani:flows`: chốt vận hành (ADR-046), bước dựng lúc xem (plugin đang bật).
        $this->app->make(Flows::class)->describe(FulfillmentFlows::PUSH, 'fulfillment::texts.flows.push', fn (): array => $this->app->make(FulfillmentFlows::class)->push());
        Hook::onSlot('vani.admin.dashboard.tasks', fn (): array => $this->app->make(ShipmentDashboardTasks::class)());
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', 'fulfillment.sourcing', 'fulfillment::texts.fulfillment_service_provider.choose_shipping_warehouse_sourcing', 'select', ReservedLocationSourcing::CODE,
            optionsFromTag: SourcingStrategy::TAG, help: 'fulfillment::texts.fulfillment_service_provider.sourcingstrategy_when_creating_shipments',
            group: SettingGroup::Inventory,
        ));
        FulfillmentSettings::define($this->app->make(Settings::class));
        $permissions->register('fulfillment.view', 'fulfillment::texts.fulfillment_service_provider.view_shipments', [PermissionRegistry::PRESET_ORDER_OPS]);
        $permissions->register('fulfillment.manage', 'fulfillment::texts.fulfillment_service_provider.create_update_cancel_shipments', [PermissionRegistry::PRESET_ORDER_OPS]);

        // Menu đầy đủ như mọi mục khác, chỉ theo quyền (ADR-043, sửa đổi 2026-12-16). Việc giao hằng ngày vẫn làm trên danh sách
        // đơn + trang đơn; trang vận đơn là nơi tra cứu, xử lý giao không thành công.
        $navigation->add('fulfillment', 'fulfillment::texts.fulfillment_service_provider.fulfilment', 'admin.fulfillment.home', 'fulfillment.view', 60, group: 'sales');
        $navigation->tab('fulfillment', 'shipments', 'fulfillment::admin.shipments_index.shipments', 'admin.fulfillment.shipments.index', 'fulfillment.view', 10);

        Event::listen(OrderConfirmed::class, CreateShipmentsOnConfirm::class);
        Event::listen(OrderCancellationRecorded::class, ApplyOrderCancellation::class);
        Event::listen(OrderAmountChangeRecorded::class, RebuildShipmentsOnAmountChange::class);
        Event::listen(OrderRecipientChangeRecorded::class, RejectRecipientChangeOnBookedShipments::class);
        Event::listen(LateTransferRecorded::class, ClearCodOnLateTransfer::class);
        Event::listen(OrderStatusOverridden::class, SettleOrderOnStatusOverride::class);
        Event::listen(OrderLineVariantChanged::class, RebuildShipmentsOnLinesChanged::class);
        Hook::onSlot('vani.admin.order.sidebar', fn (OrderDetail $order) => $this->app->make(OrderShipmentPanel::class)($order), priority: 95);
        Hook::onSlot('vani.admin.order.timeline', fn (OrderDetail $order) => $this->app->make(OrderShipmentPanel::class)->timeline($order));
        // Danh sách đơn Admin: cột "Vận đơn", thao tác hàng loạt giao hàng, công cụ nhập mã vận đơn từ file.
        $screen = $this->app->make(AdminScreen::class);
        $screen->moduleColumn('order', 'fulfillment', fn (array $orderIds): array => $this->app->make(OrderListShipments::class)->column($orderIds));
        $screen->moduleActions('order', 'fulfillment', fn (): array => $this->app->make(OrderListShipments::class)->bulkActions());
        $screen->moduleTools('order', 'fulfillment', fn (): array => $this->app->make(OrderListShipments::class)->tools());

        // Tắt hãng còn vận đơn chưa kết thúc → webhook 404, trạng thái giao/COD/hàng hoàn không được cập nhật.
        $this->app->make(Extensions::class)->guardDisable(ShippingCarrier::CARRIERS_TAG, function (object $carrier): ?string {
            if (! $carrier instanceof ShippingCarrier) {
                return null;
            }
            $open = Shipment::query()->where('carrier_code', $carrier->code())
                ->whereNotIn('status', [ShipmentStatus::Delivered, ShipmentStatus::Returned, ShipmentStatus::Cancelled])->count();

            return $open === 0 ? null : __('fulfillment::texts.fulfillment_service_provider.open_shipments_carrier_code_still', ['open' => $open, 'code' => $carrier->code()]);
        });

        RateLimiter::for('shipping-webhooks', fn (Request $request): Limit => Limit::perMinute((int) config('vanishop.rate_limits.shipping_webhooks', 600))->by((string) $request->ip()));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:orders:complete-delivered')->hourly()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:fulfillment:verify-shipments')->dailyAt('03:55')->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('orders.complete-delivered', 'vani:orders:complete-delivered', 'fulfillment::texts.operations.complete_delivered.label', 'fulfillment::texts.operations.complete_delivered.description', OperationTask::ORDERS));
            $tasks->define(new OperationTask('fulfillment.verify-shipments', 'vani:fulfillment:verify-shipments', 'fulfillment::texts.operations.verify_shipments.label', 'fulfillment::texts.operations.verify_shipments.description', OperationTask::ORDERS));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([CompleteDeliveredOrdersCommand::class, VerifyShipmentsCommand::class]);
        }

        if (! $this->app->routesAreCached()) {
            Route::middleware(['api', 'throttle:shipping-webhooks'])->prefix('api/shipping')->name('api.shipping.')->group($this->modulePath('Http/routes/webhooks.php'));
        }

        $this->loadAdminRoutes($this->modulePath('Http/routes/admin-home.php'));
        $this->loadAdminSectionRoutes('fulfillment', $this->modulePath('Http/routes/admin-workspace.php'));
        $this->bootModuleResources();
    }
}
