<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras;

use Modules\Catalog\Contracts\ImageSizeProvider;
use Modules\Extension\PluginServiceProvider;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\BannerGridBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\BestsellersBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\CategoryGridBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\FeaturedCollectionBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\FeaturesBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\MarkdownBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\ProductTabsBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\SlideshowBlock;
use Plugin\StorefrontExtras\Infrastructure\Blocks\VideoHeroBlock;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;

/**
 * Khối page builder bổ sung (docs/05-plugin/specs/storefront-extras.md, reference-parity §3.16-4).
 */
final class StorefrontExtrasServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.storefront-extras';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-storefront-extras');
        $this->contribute(ImageSizeProvider::TAG, ExtrasImageSizes::class);

        foreach ([BestsellersBlock::class, VideoHeroBlock::class, SlideshowBlock::class, BannerGridBlock::class, CategoryGridBlock::class, FeaturedCollectionBlock::class, ProductTabsBlock::class, FeaturesBlock::class, MarkdownBlock::class] as $block) {
            $this->contribute(StorefrontBlock::TAG, $block);
        }
        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-storefront-extras');

        $this->onSlot('vani.storefront.layout.body_end', fn (): SlotView => new SlotView('vani-storefront-extras::script', ['src' => vani_asset(self::ID, 'extras.js')]));
    }
}
