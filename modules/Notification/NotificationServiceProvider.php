<?php

declare(strict_types=1);

namespace Modules\Notification;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Event;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Extension\Contracts\Extensions;
use Modules\Extension\Contracts\Requirement;
use Modules\Extension\Contracts\SettingActions;
use Modules\Extension\Facades\Hook;
use Modules\Fulfillment\Events\ShipmentStatusChanged;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Inventory\Events\StockRanLow;
use Modules\Notification\Application\Channels\MailChannel;
use Modules\Notification\Application\InMemoryNotificationCatalog;
use Modules\Notification\Application\Listeners\AlertStaffOfNewOrder;
use Modules\Notification\Application\Listeners\AlertStaffOfPendingWork;
use Modules\Notification\Application\Listeners\ForgetAnonymizedMessages;
use Modules\Notification\Application\Listeners\MoveMergedMessages;
use Modules\Notification\Application\Listeners\NotificationDashboardTasks;
use Modules\Notification\Application\Listeners\OrderMessagePanel;
use Modules\Notification\Application\Listeners\SendOrderNotifications;
use Modules\Notification\Application\Mail\MailSettings;
use Modules\Notification\Application\Mail\SettingsMailTransport;
use Modules\Notification\Application\MessagesPersonalData;
use Modules\Notification\Application\NotificationService;
use Modules\Notification\Application\StaffAlertSettings;
use Modules\Notification\Console\ReleaseMarketingCommand;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Notification\Contracts\NotificationChannel;
use Modules\Notification\Contracts\Notifier;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Events\OrderLineVariantChanged;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Ordering\Events\UndeliveredLinesSettled;
use Modules\Payment\Events\PaymentCaptured;
use Modules\Payment\Events\PaymentInstructed;
use Modules\Payment\Events\RefundAwaitingPayout;
use Modules\Payment\Events\RefundCompleted;
use Modules\Returns\Events\ReturnRequested;
use Modules\Returns\Events\ReturnStatusChanged;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Data\SettingDefinition;
use Modules\Shared\Contracts\Data\SettingGroup;
use Modules\Shared\Contracts\OperationTasks;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\ModuleServiceProvider;

/**
 * Gửi tin giao dịch/marketing theo template (loại × kênh), nhật ký gửi. Kênh ngoài email là plugin.
 *
 * @see docs/03-domains/notification.md
 */
final class NotificationServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Notification';
    }

    public function register(): void
    {
        $this->app->bind(Notifier::class, NotificationService::class);
        $this->app->singleton(NotificationCatalog::class, InMemoryNotificationCatalog::class);
        $this->app->make(Extensions::class)->tag([MailChannel::class], NotificationChannel::TAG);
        $this->app->make(Extensions::class)->tag([MessagesPersonalData::class], PersonalDataProvider::TAG);
        $this->app->make(Extensions::class)->requires(NotificationChannel::TAG, Requirement::AtLeastOne, 'notification::texts.notification_service_provider.notification_channels');
        $this->app->make(Extensions::class)->kindContract('notification_channel', NotificationChannel::TAG);
        // Mailer `vani` (mặc định, config/mail.php): theo Admin → Cài đặt → Email gửi đi, đọc lúc gửi.
        $this->app->afterResolving(MailManager::class, function (MailManager $mail): void {
            $mail->extend('vani', fn (array $config): SettingsMailTransport => new SettingsMailTransport($this->app, (string) ($config['fallback'] ?? 'log')));
        });
    }

    public function boot(PermissionRegistry $permissions, AdminNavigation $navigation): void
    {
        // Lưu giữ nhật ký gửi tin (db-refactor G3).
        $this->app->make(Settings::class)->define(new SettingDefinition(
            'core', NotificationLog::RETENTION_SETTING, 'notification::texts.notification_service_provider.retention_months', 'int', 6,
            help: 'notification::texts.notification_service_provider.retention_months_help', rules: ['min:1', 'max:120'], group: SettingGroup::Other,
        ));
        $this->prunableModels([NotificationLog::class]);

        $catalog = $this->app->make(NotificationCatalog::class);
        $order = ['store_name', 'customer_name', 'order_number', 'total', 'order_url'];
        $shipment = ['carrier', 'tracking_number', 'shipment_items'];
        $catalog->define(new NotificationType('order_placed', 'notification::texts.notification_service_provider.order_placed', [...$order, 'items', 'import_duties_note', 'payment_note']));
        $catalog->define(new NotificationType('exchange_placed', 'notification::texts.notification_service_provider.exchange_placed', [...$order, 'items', 'original_order_number']));
        $catalog->define(new NotificationType('order_updated', 'notification::texts.notification_service_provider.order_updated', [...$order, 'change', 'items', 'total_note', 'payment_note']));
        $catalog->define(new NotificationType('order_cancelled', 'notification::texts.notification_service_provider.order_cancelled', [...$order, 'cancel_reason']));
        $catalog->define(new NotificationType('shipment_shipped', 'notification::texts.notification_service_provider.order_out_delivery', [...$order, ...$shipment, 'package_note', 'import_duties_note']));
        $catalog->define(new NotificationType('shipment_delivered', 'notification::texts.notification_service_provider.order_delivered', [...$order, ...$shipment]));
        $catalog->define(new NotificationType('shipment_part_delivered', 'notification::texts.notification_service_provider.order_part_delivered', [...$order, ...$shipment, 'remaining_note']));
        $catalog->define(new NotificationType('order_settled', 'notification::texts.notification_service_provider.order_settled', [...$order, 'items', 'total_note', 'payment_note']));
        $catalog->define(new NotificationType('payment_request', 'notification::texts.notification_service_provider.payment_request', [...$order, 'amount_due', 'payment_instructions', 'payment_deadline']));
        $catalog->define(new NotificationType('payment_received', 'notification::texts.notification_service_provider.payment_received', [...$order, 'paid_amount']));
        $catalog->define(new NotificationType('refund_completed', 'notification::texts.notification_service_provider.refund_completed', [...$order, 'refund_amount']));
        $catalog->define(new NotificationType('return_requested', 'notification::texts.notification_service_provider.return_requested', [...$order, 'return_number', 'return_items']));
        $catalog->define(new NotificationType('return_approved', 'notification::texts.notification_service_provider.return_approved', [...$order, 'return_number', 'return_items', 'return_address']));
        $catalog->define(new NotificationType('return_received', 'notification::texts.notification_service_provider.return_received', [...$order, 'return_number', 'return_items']));
        $catalog->define(new NotificationType('return_resolved', 'notification::texts.notification_service_provider.return_resolved', [...$order, 'return_number', 'return_items']));
        $catalog->define(new NotificationType('return_rejected', 'notification::texts.notification_service_provider.return_rejected', [...$order, 'return_number', 'return_items', 'reject_reason']));
        $catalog->define(new NotificationType(AlertStaffOfNewOrder::TYPE, 'notification::texts.notification_service_provider.staff_order_placed', [...$order, 'items', 'payment_note']));
        $catalog->define(new NotificationType(AlertStaffOfPendingWork::RETURN_REQUESTED, 'notification::texts.notification_service_provider.staff_return_requested', ['store_name', 'order_number', 'return_number', 'return_reason', 'return_items', 'return_url']));
        $catalog->define(new NotificationType(AlertStaffOfPendingWork::REFUND_WAITING, 'notification::texts.notification_service_provider.staff_refund_waiting', ['store_name', 'order_number', 'refund_amount', 'order_url', 'refunds_url']));
        $catalog->define(new NotificationType(AlertStaffOfPendingWork::LOW_STOCK, 'notification::texts.notification_service_provider.staff_low_stock', ['store_name', 'stock_count', 'stock_items', 'stock_url']));

        $permissions->register('notifications.view', 'notification::texts.notification_service_provider.view_message_templates_send_log', [PermissionRegistry::PRESET_ORDER_OPS, PermissionRegistry::PRESET_MARKETING]);
        $permissions->register('notifications.manage', 'notification::texts.notification_service_provider.edit_message_templates', [PermissionRegistry::PRESET_MARKETING]);

        $navigation->add('notifications', 'notification::texts.notification_service_provider.notifications', 'admin.notifications.templates.index', 'notifications.view', 815, group: 'system');
        $navigation->tab('notifications', 'templates', 'notification::texts.tabs.notifications_templates', 'admin.notifications.templates.index', 'notifications.view', 10);
        $navigation->tab('notifications', 'logs', 'notification::texts.tabs.notifications_logs', 'admin.notifications.logs', 'notifications.view', 20);
        $navigation->tab('notifications', 'channels', 'notification::texts.tabs.notifications_channels', 'admin.notifications.channels.index', 'notifications.view', 5);

        Event::listen(OrderPlaced::class, [SendOrderNotifications::class, 'orderPlaced']);
        Event::listen(OrderPlaced::class, AlertStaffOfNewOrder::class);
        Event::listen(OrderCancelled::class, [SendOrderNotifications::class, 'orderCancelled']);
        Event::listen(OrderAmountChanged::class, [SendOrderNotifications::class, 'orderAmountChanged']);
        Event::listen(OrderLinesCancelled::class, [SendOrderNotifications::class, 'orderLinesCancelled']);
        Event::listen(UndeliveredLinesSettled::class, [SendOrderNotifications::class, 'undeliveredSettled']);
        Event::listen(OrderLineVariantChanged::class, [SendOrderNotifications::class, 'orderLineVariantChanged']);
        Event::listen(ShipmentStatusChanged::class, [SendOrderNotifications::class, 'shipmentStatusChanged']);
        Event::listen(PaymentInstructed::class, [SendOrderNotifications::class, 'paymentInstructed']);
        Event::listen(PaymentCaptured::class, [SendOrderNotifications::class, 'paymentCaptured']);
        Event::listen(RefundCompleted::class, [SendOrderNotifications::class, 'refundCompleted']);
        Event::listen(ReturnRequested::class, [SendOrderNotifications::class, 'returnRequested']);
        Event::listen(ReturnStatusChanged::class, [SendOrderNotifications::class, 'returnStatusChanged']);

        Event::listen(ReturnRequested::class, [AlertStaffOfPendingWork::class, 'returnRequested']);
        Event::listen(RefundAwaitingPayout::class, [AlertStaffOfPendingWork::class, 'refundAwaitingPayout']);
        Event::listen(StockRanLow::class, [AlertStaffOfPendingWork::class, 'stockRanLow']);

        // Dữ liệu cá nhân trong nhật ký gửi tin (L157).
        Event::listen(CustomerAnonymized::class, ForgetAnonymizedMessages::class);
        Event::listen(CustomerMerged::class, MoveMergedMessages::class);

        Hook::onSlot('vani.admin.dashboard.tasks', fn (): array => $this->app->make(NotificationDashboardTasks::class)());
        Hook::onSlot('vani.admin.order.sidebar', fn (OrderDetail $order) => $this->app->make(OrderMessagePanel::class)($order), priority: 115);

        StaffAlertSettings::define($this->app->make(Settings::class));
        MailSettings::define($this->app->make(Settings::class));
        $this->app->make(SettingActions::class)->add(SettingGroup::Mail, 'notification::texts.mail_settings.send_test', 'admin.notifications.mail.test');

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('vani:notifications:release-marketing')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
        });
        $this->callAfterResolving(OperationTasks::class, function (OperationTasks $tasks): void {
            $tasks->define(new OperationTask('notifications.release-marketing', 'vani:notifications:release-marketing', 'notification::texts.operations.release_marketing.label', 'notification::texts.operations.release_marketing.description', OperationTask::CUSTOMERS, run: OperationTask::RUN_NOW));
        });
        if ($this->app->runningInConsole()) {
            $this->commands([ReleaseMarketingCommand::class]);
        }

        $this->loadAdminRoutes($this->modulePath('Http/routes/admin.php'));
        $this->bootModuleResources();
    }
}
