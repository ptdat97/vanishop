<?php

declare(strict_types=1);

namespace Modules\Payment;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Extension\Contracts\AdminScreen;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Requirement;
use Modules\Extension\Facades\Hook;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Events\OrderAmountChangeRecorded;
use Modules\Ordering\Events\OrderCancellationRecorded;
use Modules\Payment\Application\GatewayRegistry;
use Modules\Payment\Application\Listeners\CaptureAuthorizedOnShipment;
use Modules\Payment\Application\Listeners\ForgetAnonymizedRefundAccounts;
use Modules\Payment\Application\Listeners\OrderPaymentPanel;
use Modules\Payment\Application\Listeners\PaymentDashboardTasks;
use Modules\Payment\Application\Listeners\SettleOrderAmountChange;
use Modules\Payment\Application\Listeners\SettleOrderCancellation;
use Modules\Payment\Application\PaymentService;
use Modules\Payment\Application\ReconciliationLedger;
use Modules\Payment\Application\RefundAccountBook;
use Modules\Payment\Application\RefundAccountsPersonalData;
use Modules\Payment\Application\RefundService;
use Modules\Payment\Console\ExpirePaymentsCommand;
use Modules\Payment\Console\ReconcilePaymentsCommand;
use Modules\Payment\Console\SyncAuthorizationsCommand;
use Modules\Payment\Console\SyncRefundsCommand;
use Modules\Payment\Console\VerifyPaymentsCommand;
use Modules\Payment\Contracts\PaymentGateway;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Contracts\Reconciliations;
use Modules\Payment\Contracts\RefundAccounts;
use Modules\Payment\Domain\PaymentStatus;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\ModuleServiceProvider;

final class PaymentServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Payment';
    }

    public function register(): void
    {
        // Màn hình Admin của module mở cho plugin thêm cột/lọc/thao tác/công cụ (EP v3 X1).
        $this->app->make(AdminScreen::class)->declareResource('payment');
        $this->app->bind(Payments::class, PaymentService::class);
        $this->app->bind(RefundAccounts::class, RefundAccountBook::class);
        // EP v3 X5: bảng đối soát chung cho plugin.
        $this->app->bind(Reconciliations::class, ReconciliationLedger::class);
        // Cổng thanh toán đều là plugin (COD, chuyển khoản: plugin hệ thống vani.cod, vani.bank-transfer — ADR-029).
        $this->app->make(Extensions::class)->requires(PaymentGateway::TAG, Requirement::AtLeastOne, 'payment::texts.payment_service_provider.payment_gateways');
        // Đơn đổi hàng thu phần chênh khi giao (Returns → ReplacementOrders): thiếu cổng thu khi giao thì đổi khác mẫu đắt hơn bị từ chối.
        $this->app->make(Extensions::class)->doctorCheck('collect_on_delivery_missing', fn (): ?string => $this->app->make(Payments::class)->collectOnDeliveryGateway() === null
            ? __('payment::texts.payment_service_provider.no_cash_delivery_gateway_collectsondelivery')
            : null);
        $this->app->make(Extensions::class)->kindContract('payment_gateway', PaymentGateway::TAG);
        $this->app->make(Extensions::class)->tag([RefundAccountsPersonalData::class], PersonalDataProvider::TAG);
    }

    public function boot(PermissionRegistry $permissions, AdminNavigation $navigation): void
    {
        Hook::onSlot('vani.admin.dashboard.tasks', fn (): array => $this->app->make(PaymentDashboardTasks::class)());
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', CaptureAuthorizedOnShipment::SETTING, 'payment::texts.settings.capture_on', 'select', 'shipped',
            options: ['shipped' => 'payment::texts.settings.capture_on_shipped', 'manual' => 'payment::texts.settings.capture_on_manual'],
            help: 'payment::texts.settings.capture_on_help', group: SettingGroup::Sales,
        ));
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', RefundService::APPROVAL_SETTING, 'payment::texts.settings.refund_approval', 'bool', false,
            help: 'payment::texts.settings.refund_approval_help', group: SettingGroup::Orders,
        ));
        $permissions->register('payments.view', 'payment::texts.payment_service_provider.view_payments', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_ANALYST]);
        $permissions->register('payments.confirm', 'payment::texts.payment_service_provider.confirm_money_received_manual_bank', [PermissionRegistry::PRESET_ORDER_OPS]);
        $permissions->register('payments.refund', 'payment::texts.payment_service_provider.refund');
        $permissions->register('payments.approve_refund', 'payment::texts.payment_service_provider.approve_refund');

        $navigation->add('payment', 'payment::texts.payment_service_provider.payment', 'admin.payment.home', 'payments.view', 90, group: 'sales');

        Event::listen(OrderCancellationRecorded::class, SettleOrderCancellation::class);
        Event::listen(OrderAmountChangeRecorded::class, SettleOrderAmountChange::class);
        Event::listen(ShipmentStatusChanged::class, CaptureAuthorizedOnShipment::class);
        Event::listen(CustomerAnonymized::class, ForgetAnonymizedRefundAccounts::class);
        Hook::onSlot('vani.admin.order.sidebar', fn (OrderDetail $order) => $this->app->make(OrderPaymentPanel::class)($order));
        Hook::onSlot('vani.admin.order.timeline', fn (OrderDetail $order) => $this->app->make(OrderPaymentPanel::class)->timeline($order));
        Hook::onSlot('vani.admin.order.payment_methods', fn (): array => array_map(fn (PaymentGateway $gateway): string => $gateway->label(), $this->app->make(GatewayRegistry::class)->all()));

        // Tắt cổng còn khoản chờ/giữ tiền → IPN 404, tiền khách đã trả không được ghi nhận.
        $this->app->make(Extensions::class)->guardDisable(PaymentGateway::TAG, function (object $gateway): ?string {
            if (! $gateway instanceof PaymentGateway) {
                return null;
            }
            $open = Payment::query()->where('gateway_code', $gateway->code())->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Authorized])->count();

            return $open === 0 ? null : __('payment::texts.payment_service_provider.open_payments_still_pending_authorised', ['open' => $open, 'code' => $gateway->code()]);
        });

        RateLimiter::for('payment-callbacks', fn (Request $request): Limit => Limit::perMinute((int) config('vanishop.rate_limits.payment_callbacks', 600))->by((string) $request->ip()));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:payment:expire')->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:payment:reconcile')->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:payment:refunds')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:payment:authorizations')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:payment:verify')->dailyAt('04:00')->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('payment.expire', 'vani:payment:expire', 'payment::texts.operations.expire.label', 'payment::texts.operations.expire.description', OperationTask::ORDERS, run: OperationTask::RUN_NOW));
            $tasks->define(new OperationTask('payment.reconcile', 'vani:payment:reconcile', 'payment::texts.operations.reconcile.label', 'payment::texts.operations.reconcile.description', OperationTask::ORDERS));
            $tasks->define(new OperationTask('payment.refunds', 'vani:payment:refunds', 'payment::texts.operations.refunds.label', 'payment::texts.operations.refunds.description', OperationTask::ORDERS));
            $tasks->define(new OperationTask('payment.authorizations', 'vani:payment:authorizations', 'payment::texts.operations.authorizations.label', 'payment::texts.operations.authorizations.description', OperationTask::ORDERS));
            $tasks->define(new OperationTask('payment.verify', 'vani:payment:verify', 'payment::texts.operations.verify.label', 'payment::texts.operations.verify.description', OperationTask::ORDERS));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ExpirePaymentsCommand::class, ReconcilePaymentsCommand::class, SyncAuthorizationsCommand::class, SyncRefundsCommand::class, VerifyPaymentsCommand::class]);
        }

        if (! $this->app->routesAreCached()) {
            Route::middleware(['api', 'throttle:payment-callbacks'])->prefix('api/payments')->name('api.payments.')->group($this->modulePath('Http/routes/callbacks.php'));
        }

        $this->loadAdminRoutes($this->modulePath('Http/routes/admin-home.php'));
        $this->loadAdminSectionRoutes('payment', $this->modulePath('Http/routes/admin-workspace.php'));
        $this->bootModuleResources();
    }
}
