<?php

declare(strict_types=1);

namespace Plugin\BackInStock;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Gate;
use Modules\Customer\Contracts\PersonalDataProvider;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Notification\Contracts\Data\NotificationType;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Shared\Contracts\Settings;
use Modules\Storefront\Contracts\Data\SlotView;
use Plugin\BackInStock\Console\PruneCommand;
use Plugin\BackInStock\Console\SweepCommand;
use Plugin\BackInStock\Http\Requests\SubscriptionRequest;
use Plugin\BackInStock\Infrastructure\BackInStockPersonalData;
use Plugin\BackInStock\Infrastructure\RecordConversion;
use Plugin\BackInStock\Infrastructure\RestockNotifier;
use Plugin\BackInStock\Infrastructure\Subscriptions;
use Plugin\BackInStock\Infrastructure\VariantLabels;
use Plugin\BackInStock\Infrastructure\WaitingDemand;

/**
 * Báo khi có hàng lại (docs/05-plugin/specs/back-in-stock.md): khách đăng ký theo SKU đang hết hàng, nhận đúng một tin khi có
 * hàng; Admin thấy SKU nào nhiều khách chờ.
 */
final class BackInStockServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.back-in-stock';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-back-in-stock');
        $this->permissions([
            'back_in_stock.view' => 'vani-back-in-stock::texts.permission_view',
            'back_in_stock.manage' => 'vani-back-in-stock::texts.permission_manage',
        ], [PermissionRegistry::PRESET_MARKETING]);
        $this->settings([
            ['key' => 'enabled_channels', 'label' => 'vani-back-in-stock::texts.settings.enabled_channels', 'type' => 'select', 'default' => SubscriptionRequest::EMAIL, 'options' => [
                SubscriptionRequest::EMAIL => 'vani-back-in-stock::texts.settings.channel_email',
                SubscriptionRequest::PHONE => 'vani-back-in-stock::texts.settings.channel_phone',
                SubscriptionRequest::BOTH => 'vani-back-in-stock::texts.settings.channel_both',
            ], 'help' => 'vani-back-in-stock::texts.settings.enabled_channels_help'],
            ['key' => 'min_available', 'label' => 'vani-back-in-stock::texts.settings.min_available', 'type' => 'int', 'default' => 1, 'help' => 'vani-back-in-stock::texts.settings.min_available_help', 'rules' => ['min:1', 'max:1000']],
            ['key' => 'notify_ratio', 'label' => 'vani-back-in-stock::texts.settings.notify_ratio', 'type' => 'int', 'default' => 3, 'help' => 'vani-back-in-stock::texts.settings.notify_ratio_help', 'rules' => ['min:0', 'max:100']],
            ['key' => 'batch_interval_hours', 'label' => 'vani-back-in-stock::texts.settings.batch_interval_hours', 'type' => 'int', 'default' => 6, 'help' => 'vani-back-in-stock::texts.settings.batch_interval_hours_help', 'rules' => ['min:1', 'max:168']],
            ['key' => 'expire_days', 'label' => 'vani-back-in-stock::texts.settings.expire_days', 'type' => 'int', 'default' => 90, 'help' => 'vani-back-in-stock::texts.settings.expire_days_help', 'rules' => ['min:1', 'max:365']],
        ], [PermissionRegistry::PRESET_MARKETING]);
        $this->storefrontSettings(['enabled_channels']);

        $this->app->make(NotificationCatalog::class)->define(new NotificationType(
            RestockNotifier::TYPE, 'vani-back-in-stock::texts.mail.type',
            ['customer_name', 'item_name', 'product_name', 'variant_label', 'product_url', 'image_url', 'price', 'unsubscribe_url'],
            ['mail' => ['subject' => 'vani-back-in-stock::texts.mail.subject', 'body' => 'vani-back-in-stock::texts.mail.body']],
        ));

        $this->onEvent(AvailabilityChanged::class, fn (AvailabilityChanged $event) => $this->app->make(RestockNotifier::class)->stockChanged($event->variantIds));
        $this->onEvent(OrderPlaced::class, fn (OrderPlaced $event) => RecordConversion::dispatch($event->orderId));
        $this->onEvent(CustomerMerged::class, fn (CustomerMerged $event) => $this->app->make(Subscriptions::class)->move($event->sourceId, $event->targetId));
        $this->contribute(PersonalDataProvider::TAG, BackInStockPersonalData::class);
        $this->onEvent(CustomerAnonymized::class, fn (CustomerAnonymized $event) => $this->app->make(Subscriptions::class)->forget($event->customerId));

        if ($this->app->runningInConsole()) {
            $this->commands([SweepCommand::class, PruneCommand::class]);
        }
        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:back-in-stock:sweep')->hourly()->withoutOverlapping()->onOneServer();
            $schedule->command('vani:back-in-stock:prune')->dailyAt('03:40')->withoutOverlapping()->onOneServer();
        });
        $this->operationTasks([
            new OperationTask('back-in-stock.sweep', 'vani:back-in-stock:sweep', 'vani-back-in-stock::texts.operations.sweep.label', 'vani-back-in-stock::texts.operations.sweep.description', OperationTask::INVENTORY),
            new OperationTask('back-in-stock.prune', 'vani:back-in-stock:prune', 'vani-back-in-stock::texts.operations.prune.label', 'vani-back-in-stock::texts.operations.prune.description', OperationTask::INVENTORY),
        ]);

        $this->storefront();
        $this->admin();
    }

    private function storefront(): void
    {
        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-back-in-stock');
        $this->storefrontRoutes($this->pluginPath('Http/routes/storefront-api.php'));
        $this->storefrontPages($this->pluginPath('Http/routes/pages.php'), ['vi' => 'huy-bao-co-hang', 'en' => 'back-in-stock-unsubscribe']);
        $this->accountRoutes($this->pluginPath('Http/routes/account.php'), ['vi' => 'bao-co-hang', 'en' => 'back-in-stock']);
        $this->accountPage('back-in-stock', 'vani-back-in-stock::storefront.menu', 'storefront.p.vani-back-in-stock.account.index', 310);
        $this->storefrontToast('cancelled', 'vani-back-in-stock::storefront.cancelled');

        // HTML giống nhau với mọi khách (trang cache CDN): JS hiện form theo SKU đang chọn và điền liên hệ của khách đăng nhập.
        $this->onSlot('vani.storefront.pdp.after_add_to_cart', function (array $product): ?SlotView {
            $soldOut = array_filter((array) ($product['variants'] ?? []), fn (array $variant): bool => ($variant['availability'] ?? null) === 'out_of_stock');
            if ($soldOut === []) {
                return null;
            }
            $labels = VariantLabels::of($product);
            $channels = (string) $this->app->make(Settings::class)->get(self::ID, 'enabled_channels', SubscriptionRequest::EMAIL);

            return new SlotView('vani-back-in-stock::pdp', [
                'variants' => array_intersect_key($labels, array_flip(array_column($soldOut, 'id'))),
                'email' => $channels !== SubscriptionRequest::PHONE,
                'phone' => $channels !== SubscriptionRequest::EMAIL,
                'storeUrl' => route('api.storefront.x.vani-back-in-stock.subscriptions.store'),
                'profileUrl' => route('api.storefront.v1.me.show'),
                'scriptSrc' => $this->asset('back-in-stock.js'),
            ]);
        });
    }

    private function admin(): void
    {
        $this->adminMenu('back-in-stock', 'vani-back-in-stock::texts.menu', 'admin.plugins.vani-back-in-stock.index', 'back_in_stock.view', 240, group: 'catalog');
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('BackInStock', $this->pluginPath('Resources/js/Pages'));
        $this->adminColumn('stock', 'waiting', 'vani-back-in-stock::texts.waiting', resolve: fn (array $variantIds): array => $this->app->make(WaitingDemand::class)->waiting($variantIds), permission: 'back_in_stock.view');
        $this->onSlot('vani.admin.dashboard.tasks', fn (): array => Gate::allows('back_in_stock.view') ? [[
            'key' => 'back_in_stock.urgent', 'label' => __('vani-back-in-stock::texts.urgent', ['count' => WaitingDemand::TASK_THRESHOLD]),
            'count' => $this->app->make(WaitingDemand::class)->urgent(), 'url' => route('admin.plugins.vani-back-in-stock.index'), 'tone' => 'warning', 'order' => 36,
        ]] : []);
    }
}
