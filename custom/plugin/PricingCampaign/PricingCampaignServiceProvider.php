<?php

declare(strict_types=1);

namespace Plugin\PricingCampaign;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\App;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Pricing\Contracts\ListPriceReader;
use Modules\Pricing\Events\PriceChanged;
use Modules\Shared\Contracts\Data\OperationTask;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\PricingCampaign\Application\PricingCampaigns;
use Plugin\PricingCampaign\Console\SyncCampaignPricesCommand;
use Plugin\PricingCampaign\Database\PricingCampaignDemoContent;
use Plugin\PricingCampaign\Infrastructure\CampaignBlock;
use Plugin\PricingCampaign\Infrastructure\CampaignPresenter;
use Plugin\PricingCampaign\Persistence\PricingCampaign;
use Plugin\PricingCampaign\Persistence\PricingCampaignItem;

final class PricingCampaignServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.pricing-campaign';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, PricingCampaignDemoContent::class);
        }
        // Một presenter mỗi request: chiến dịch đang bật nạp một lần cho mọi thẻ sản phẩm.
        $this->app->scoped(CampaignPresenter::class);
        // Trang Ưu đãi / block / badge cache được: lưu chiến dịch → cache trang hết hiệu lực (ADR-051); giá đổi qua PriceChanged.
        $this->pageCacheModels([PricingCampaign::class, PricingCampaignItem::class]);
        $this->translations($this->pluginPath('Resources/lang'), 'vani-pricing-campaign');
        $this->permissions([
            'pricing_campaign.view' => 'vani-pricing-campaign::texts.permission_view',
            'pricing_campaign.manage' => 'vani-pricing-campaign::texts.permission_manage',
        ], [PermissionRegistry::PRESET_MARKETING]);

        $this->adminMenu('pricing-campaigns', 'vani-pricing-campaign::texts.menu', 'admin.plugins.vani-pricing-campaign.index', 'pricing_campaign.view', 220, group: 'marketing');
        $this->adminRoutes($this->pluginPath('Http/routes/admin.php'));
        $this->adminPages('PricingCampaign', $this->pluginPath('Resources/js/Pages'));

        // Giá niêm yết đổi → tính lại giá chiến dịch có sản phẩm đó.
        $this->onEvent(PriceChanged::class, function (PriceChanged $event): void {
            if ($event->priceListId === $this->app->make(ListPriceReader::class)->listId()) {
                $this->app->make(PricingCampaigns::class)->listPricesChanged($event->variantIds);
            }
        });

        // Sự kiện trên chạy sau commit nên có thể mất: rà lại mỗi đêm, sau khi Core tính lại giá set (03:10).
        if ($this->app->runningInConsole()) {
            $this->commands([SyncCampaignPricesCommand::class]);
        }
        $this->schedule(function (Schedule $schedule): void {
            $schedule->command('vani:pricing-campaign:sync')->dailyAt('03:15')->withoutOverlapping()->onOneServer();
        });
        $this->operationTasks([
            new OperationTask('pricing-campaign.sync', 'vani:pricing-campaign:sync', 'vani-pricing-campaign::texts.operations.sync.label', 'vani-pricing-campaign::texts.operations.sync.description', OperationTask::CATALOG),
        ]);

        $this->contribute(StorefrontBlock::TAG, CampaignBlock::class);
        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-pricing-campaign');
        $this->storefrontPages($this->pluginPath('Http/routes/pages.php'), prefix: ['vi' => 'uu-dai', 'en' => 'deals'], cacheable: true);
        $this->storefrontRoutes($this->pluginPath('Http/routes/storefront-api.php'));

        $offer = fn (array $product, bool $includeUpcoming): ?array => $this->app->make(CampaignPresenter::class)->forProduct(
            (int) ($product['id'] ?? 0),
            App::getLocale(),
            now()->getTimestamp(),
            is_array($product['price']['price_list_codes'] ?? null) ? $product['price']['price_list_codes'] : null,
            includeUpcoming: $includeUpcoming,
        );
        $badge = function (array $product) use ($offer): ?SlotView {
            $deal = $offer($product, false);
            if ($deal === null || ! $deal['running'] || $deal['remaining'] === 0) {
                return null;
            }

            $text = $deal['badge'];
            if ($deal['show_stock'] && $deal['remaining'] !== null) {
                $text .= ' · '.__('vani-pricing-campaign::texts.storefront.remaining_short', ['count' => $deal['remaining']]);
            }

            return new SlotView('vani-pricing-campaign::badge', ['offer' => $deal, 'text' => $text]);
        };
        $this->onSlot('vani.storefront.plp.card_badges', $badge);
        $this->onSlot('vani.storefront.pdp.badges', $badge);
        $this->onSlot('vani.storefront.pdp.after_price', function (array $product) use ($offer): ?SlotView {
            $deal = $offer($product, true);

            return $deal === null ? null : new SlotView('vani-pricing-campaign::pdp', [
                'offer' => $deal, 'productId' => (int) $product['id'], 'scriptSrc' => $this->asset('campaigns.js'),
                'liveUrl' => route('api.storefront.x.vani-pricing-campaign.product', ['product' => (int) $product['id'], 'campaign_id' => $deal['campaign_id']]),
            ]);
        });
    }
}
