<?php

declare(strict_types=1);

namespace Plugin\RecentlyViewed;

use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Tenancy\Contracts\Settings;

/**
 * Lịch sử sản phẩm đã xem trong trình duyệt và các mục gợi ý PDP/giỏ hàng.
 */
final class RecentlyViewedServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.recently-viewed';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-recently-viewed');
        $this->settings([
            ['key' => 'recent_on_cart', 'label' => 'vani-recently-viewed::texts.recently_viewed_service_provider.recently_viewed_bar_cart_page', 'type' => 'bool', 'default' => true],
            ['key' => 'recent_on_cart_limit', 'label' => 'vani-recently-viewed::texts.recently_viewed_service_provider.products_cart_recently_viewed_bar', 'type' => 'int', 'default' => 12, 'rules' => ['min:1', 'max:20']],
        ], [PermissionRegistry::PRESET_CONTENT]);
        // Storefront ngoài đọc qua GET /store → plugins["vani.recently-viewed"] (Core 0.5.156).
        $this->storefrontSettings(['recent_on_cart', 'recent_on_cart_limit']);

        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-recently-viewed');

        $this->onSlot('vani.storefront.pdp.after_related_products', fn (array $product): SlotView => new SlotView(
            'vani-recently-viewed::pdp.recently-viewed',
            ['productId' => (int) $product['id'], 'productUrl' => LocalizedUrls::route('storefront.product', '__slug__')],
        ));
        $this->onSlot('vani.storefront.cart.after', function (array $cart): ?SlotView {
            if (! (bool) $this->app->make(Settings::class)->get(self::ID, 'recent_on_cart', true)) {
                return null;
            }

            return new SlotView('vani-recently-viewed::cart.recently-viewed', [
                'title' => __('vani-recently-viewed::storefront.recently_viewed_title'),
                'productUrl' => LocalizedUrls::route('storefront.product', '__slug__'),
                'layout' => 'scroll',
                'limit' => max(1, min(20, (int) $this->app->make(Settings::class)->get(self::ID, 'recent_on_cart_limit', 12))),
                'exclude' => array_values(array_filter(array_map(
                    fn (array $line): ?string => $line['product']['slug'] ?? null,
                    (array) ($cart['lines'] ?? []),
                ))),
            ]);
        });
        $this->onSlot('vani.storefront.layout.body_end', fn (): SlotView => new SlotView(
            'vani-recently-viewed::script',
            ['src' => $this->asset('recently-viewed.js')],
        ));
    }
}
