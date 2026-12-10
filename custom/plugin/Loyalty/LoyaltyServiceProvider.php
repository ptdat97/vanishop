<?php

declare(strict_types=1);

namespace Plugin\Loyalty;

use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Checkout\Contracts\Data\CheckoutFieldContext;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Notification\Contracts\NotificationCatalog;
use Modules\Ordering\Contracts\Data\OrderDetail;
use Modules\Ordering\Events\OrderCancelled;
use Modules\Ordering\Events\OrderCompleted;
use Modules\Ordering\Events\OrderLinesCancelled;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Returns\Events\ReturnResolved;
use Modules\Storefront\Contracts\Data\SlotView;
use Plugin\Loyalty\Application\AdminPanels;
use Plugin\Loyalty\Application\CheckoutPoints;
use Plugin\Loyalty\Application\Ledger;
use Plugin\Loyalty\Application\LoyaltyAlerts;
use Plugin\Loyalty\Application\LoyaltySettings;
use Plugin\Loyalty\Application\OrderPoints;
use Plugin\Loyalty\Application\Tiers;
use Plugin\Loyalty\Console\ExpirePointsCommand;
use Plugin\Loyalty\Console\ReviewTiersCommand;
use Plugin\Loyalty\Console\VerifyLedgerCommand;
use Plugin\Loyalty\Domain\Points;

/**
 * Tích điểm (docs/05-plugin/specs/loyalty.md): tích theo đơn hoàn tất, đổi điểm trừ tiền ở checkout, hạng theo chi tiêu
 * 12 tháng (gán nhóm khách của Core), hết hạn điểm, sổ điểm append-only.
 */
final class LoyaltyServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.loyalty';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-loyalty');
        $this->permissions([
            'loyalty.view' => 'vani-loyalty::admin.permissions.view',
            'loyalty.manage' => 'vani-loyalty::admin.permissions.manage',
            'loyalty.adjust' => 'vani-loyalty::admin.permissions.adjust',
        ], [PermissionRegistry::PRESET_MARKETING]);
        $this->settings(array_map(fn (string $key): array => [
            'key' => $key, 'label' => "vani-loyalty::admin.settings.{$key}", 'type' => 'int', 'default' => LoyaltySettings::DEFAULTS[$key],
            'help' => "vani-loyalty::admin.settings.{$key}_help", 'rules' => LoyaltySettings::RULES[$key],
        ], array_keys(LoyaltySettings::DEFAULTS)), [PermissionRegistry::PRESET_MARKETING]);

        $this->adminMenu('loyalty', 'vani-loyalty::admin.menu', 'admin.plugins.vani-loyalty.index', 'loyalty.view', 270, group: 'marketing');
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('Loyalty', $this->pluginPath('Resources/js/Pages'));
        $this->adminTab('customer', 'loyalty', 'vani-loyalty::admin.tab', fn (int $id): array => $this->app->make(AdminPanels::class)->customerRows($id), 300, 'loyalty.view');
        $this->adminAction('customer', 'adjust', 'vani-loyalty::admin.adjust.action', 'loyalty.adjust',
            fn (int $id, array $values): string => $this->app->make(AdminPanels::class)->adjust($id, $values), order: 300, fields: [
                ['key' => 'points', 'label' => 'vani-loyalty::admin.adjust.points', 'required' => true, 'placeholder' => 'vani-loyalty::admin.adjust.points_placeholder', 'max' => 9],
                ['key' => 'reason', 'label' => 'vani-loyalty::admin.adjust.reason', 'required' => true, 'max' => 255],
            ]);
        $this->onSlot('vani.admin.order.sidebar', fn (OrderDetail $order): ?array => $this->app->make(AdminPanels::class)->orderPanel($order));

        // Checkout (spec §4): ô "Dùng điểm" theo khách (K2) → ngữ cảnh → giảm tiền → khoá + kiểm số dư → ghi meta → trừ điểm.
        $this->checkoutFields(fn (CheckoutFieldContext $context): array => $this->app->make(CheckoutPoints::class)->fields($context));
        $checkout = fn (string $method): Closure => fn (mixed ...$args): mixed => $this->app->make(CheckoutPoints::class)->{$method}(...$args);
        $this->onFilter('vani.checkout.context', $checkout('context'));
        $this->onFilter('vani.service.checkout.totals', $checkout('totals'));
        $this->onValidate('vani.checkout.after_validate', $checkout('validate'));
        $this->onFilter('vani.order.before_create', $checkout('meta'));
        $this->onAction('vani.order.after_create', $checkout('created'));

        $this->onEvent(OrderPlaced::class, [OrderPoints::class, 'placed']);
        $this->onEvent(OrderCompleted::class, [OrderPoints::class, 'completed']);
        $this->onEvent(OrderCancelled::class, [OrderPoints::class, 'cancelled']);
        $this->onEvent(OrderLinesCancelled::class, [OrderPoints::class, 'linesCancelled']);
        $this->onEvent(ReturnResolved::class, [OrderPoints::class, 'returnResolved']);
        $this->onEvent(CustomerMerged::class, fn (CustomerMerged $event) => $this->app->make(Ledger::class)->merge($event->sourceId, $event->targetId));
        $this->onEvent(CustomerAnonymized::class, fn (CustomerAnonymized $event) => $this->app->make(Ledger::class)->forfeit($event->customerId));

        LoyaltyAlerts::define($this->app->make(NotificationCatalog::class));

        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-loyalty');
        $this->storefrontRoutes($this->pluginPath('Http/routes/storefront-api.php'));
        $this->accountRoutes($this->pluginPath('Http/routes/account.php'), ['vi' => 'diem-thuong', 'en' => 'rewards']);
        $this->accountPage('loyalty', 'vani-loyalty::storefront.menu', 'storefront.p.vani-loyalty.account.index', 250);
        // Trang sản phẩm cache chung cho mọi khách → điểm dự kiến theo hạng thấp nhất (ghi rõ "từ").
        $this->onSlot('vani.storefront.pdp.after_price', function (array $product): ?SlotView {
            $amount = (int) ($product['price']['min']['amount'] ?? 0);
            $tier = $this->app->make(Tiers::class)->all()->first();
            $points = $amount <= 0 ? 0 : Points::earn($amount, $this->app->make(LoyaltySettings::class)->earnUnit(), $tier->earn_multiplier_bp ?? 10_000);

            return $points <= 0 ? null : new SlotView('vani-loyalty::pdp', ['points' => $points]);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ExpirePointsCommand::class, ReviewTiersCommand::class, VerifyLedgerCommand::class]);
        }
        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:loyalty:expire')->dailyAt('03:30')->onOneServer();
            $schedule->command('vani:loyalty:tiers')->dailyAt('03:40')->onOneServer();
        });
    }
}
