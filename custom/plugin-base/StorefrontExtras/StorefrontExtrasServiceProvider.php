<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras;

use Illuminate\Support\Facades\View;
use Illuminate\View\View as ViewInstance;
use Modules\Catalog\Contracts\ImageSizeProvider;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\StorefrontExtras\Database\StorefrontExtrasDemoContent;
use Plugin\StorefrontExtras\Infrastructure\BestsellerBadgeEnricher;
use Plugin\StorefrontExtras\Infrastructure\BestsellerProductEnricher;
use Plugin\StorefrontExtras\Infrastructure\Bestsellers;
use Plugin\StorefrontExtras\Infrastructure\Blocks\BannerGridBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\BestsellersBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\CategoryGridBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\CategoryTilesBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\CollectionRailBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\FeaturedCollectionBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\FeaturesBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\HeroBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\MarkdownBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\ProductRailBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\ProductTabsBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\RichTextBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\SlideshowBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\StoryGridBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\VideoHeroBlock;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;

/**
 * Khối page builder bổ sung (docs/05-plugin/specs/storefront-extras.md, reference-parity §3.16-4). Plugin hệ thống từ 1.10.0
 * (bundled): kèm khối `hero`, `rich_text` chuyển từ Core ở 0.5.184 (core-plugin-extraction T3).
 */
final class StorefrontExtrasServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.storefront-extras';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function register(): void
    {
        parent::register();
        $this->app->scoped(Bestsellers::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole() && ! $this->app->isProduction()) {
            $this->contribute(DemoContent::TAG, StorefrontExtrasDemoContent::class);
        }
        $this->translations($this->pluginPath('Resources/lang'), 'vani-storefront-extras');
        $this->contribute(ImageSizeProvider::TAG, ExtrasImageSizes::class);

        foreach ([HeroBlock::class, RichTextBlock::class, BestsellersBlock::class, VideoHeroBlock::class, SlideshowBlock::class, BannerGridBlock::class, CategoryGridBlock::class, FeaturedCollectionBlock::class, ProductTabsBlock::class, FeaturesBlock::class, MarkdownBlock::class, ProductRailBlock::class, CategoryTilesBlock::class, CollectionRailBlock::class, StoryGridBlock::class] as $block) {
            $this->contribute(StorefrontBlock::TAG, $block);
        }
        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-storefront-extras');
        // Khối nào cần CSS riêng thì tự nhúng partial này, nên trang không có khối đó không phải tải.
        View::composer('vani-storefront-extras::styles', fn (ViewInstance $view): ViewInstance => $view->with('href', $this->asset('blocks.css')));

        $this->settings([
            ['key' => BestsellerBadgeEnricher::SETTING, 'label' => 'vani-storefront-extras::texts.settings.bestseller_badge_count', 'type' => 'int', 'default' => BestsellerBadgeEnricher::DEFAULT, 'rules' => ['min:0', 'max:50'], 'help' => 'vani-storefront-extras::texts.settings.bestseller_badge_count_help'],
        ], [PermissionRegistry::PRESET_MARKETING]);
        $this->contribute(StorefrontEnricher::TAG, BestsellerBadgeEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, BestsellerProductEnricher::class);
        $badge = fn (array $product): ?SlotView => ($product['extensions'][self::ID]['bestseller'] ?? false) === true ? new SlotView('vani-storefront-extras::card-badge') : null;
        $this->onSlot('vani.storefront.plp.card_badges', $badge);
        $this->onSlot('vani.storefront.pdp.badges', $badge);
        $this->onSlot('vani.storefront.layout.body_end', fn (): SlotView => new SlotView('vani-storefront-extras::script', ['src' => $this->asset('extras.js')]));
    }
}
