<?php

declare(strict_types=1);

namespace Plugin\PromotionRules;

use Modules\Extension\PluginServiceProvider;
use Modules\Promotion\Contracts\PromotionAction;
use Modules\Promotion\Contracts\PromotionRule;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\Data\SlotView;
use Plugin\PromotionRules\Domain\Actions\BuyXGetYAction;
use Plugin\PromotionRules\Domain\Actions\FreeShippingAction;
use Plugin\PromotionRules\Domain\Rules\CustomerHasTagsRule;
use Plugin\PromotionRules\Domain\Rules\ExcludeOnSaleRule;
use Plugin\PromotionRules\Domain\Rules\FirstOrderOnlyRule;
use Plugin\PromotionRules\Domain\Rules\InBrandsRule;
use Plugin\PromotionRules\Domain\Rules\InCategoriesRule;
use Plugin\PromotionRules\Domain\Rules\InCollectionsRule;
use Plugin\PromotionRules\Domain\Rules\InCustomerGroupsRule;
use Plugin\PromotionRules\Domain\Rules\InProductsRule;
use Plugin\PromotionRules\Domain\Rules\MinOrderSubtotalRule;
use Plugin\PromotionRules\Domain\Rules\MinQuantityRule;
use Plugin\PromotionRules\Infrastructure\FreeShippingProgress;

final class PromotionRulesServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.promotion-rules';

    protected function pluginId(): string
    {
        return self::ID;
    }

    /**
     * Cài đặt thanh tiến độ miễn phí giao (0.5.5, chuyển từ `vani.shipping-flat-rate`).
     *
     * @return list<array<string, mixed>>
     */
    private function progressSettings(): array
    {
        $texts = 'vani-promotion-rules::texts.free_shipping_progress.';
        $definitions = [
            ['key' => 'progress_enabled', 'label' => $texts.'enabled', 'help' => $texts.'enabled_help', 'type' => 'bool', 'default' => true],
            ['key' => 'progress_on_cart', 'label' => $texts.'on_cart', 'type' => 'bool', 'default' => true],
            ['key' => 'progress_on_checkout', 'label' => $texts.'on_checkout', 'type' => 'bool', 'default' => true],
            ['key' => 'progress_color', 'label' => $texts.'color', 'help' => $texts.'color_help', 'rules' => ['regex:/^#[0-9a-fA-F]{6}$/']],
        ];
        foreach (StoreLocale::supported() as $locale) {
            $definitions[] = ['key' => "progress_message_pending.{$locale}", 'label' => $texts.'message_pending', 'help' => $texts.'message_pending_help', 'rules' => ['regex:/\{amount\}/']];
            $definitions[] = ['key' => "progress_message_achieved.{$locale}", 'label' => $texts.'message_achieved'];
        }

        return $definitions;
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-promotion-rules');
        $this->contribute(PromotionAction::TAG, BuyXGetYAction::class);
        $this->contribute(PromotionAction::TAG, FreeShippingAction::class);
        $this->contribute(PromotionRule::TAG, MinOrderSubtotalRule::class);
        $this->contribute(PromotionRule::TAG, MinQuantityRule::class);
        $this->contribute(PromotionRule::TAG, InCollectionsRule::class);
        $this->contribute(PromotionRule::TAG, FirstOrderOnlyRule::class);
        $this->contribute(PromotionRule::TAG, InBrandsRule::class);
        $this->contribute(PromotionRule::TAG, InCustomerGroupsRule::class);
        $this->contribute(PromotionRule::TAG, CustomerHasTagsRule::class);
        $this->contribute(PromotionRule::TAG, InProductsRule::class);
        $this->contribute(PromotionRule::TAG, InCategoriesRule::class);
        $this->contribute(PromotionRule::TAG, ExcludeOnSaleRule::class);

        // Thanh tiến độ miễn phí giao (0.5.5): đọc `promotion_hints` + `shipping_discount` của giỏ/báo giá (Core 0.5.193).
        $this->settings($this->progressSettings());
        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-promotion-rules');
        $progress = fn (): FreeShippingProgress => $this->app->make(FreeShippingProgress::class);
        $this->onSlot('vani.storefront.cart.before_lines', function (array $cart) use ($progress): ?SlotView {
            if (! $progress()->shownOn('cart') || ! isset($cart['subtotal'])) {
                return null;
            }
            $data = $progress()->forPresented($cart, (int) $cart['subtotal']['amount'], (string) $cart['subtotal']['currency']);

            return $data === null ? null : new SlotView('vani-promotion-rules::free-shipping-progress', ['progress' => $data]);
        });
        $this->onSlot('vani.storefront.checkout.contact_before', function (array $quote) use ($progress): ?SlotView {
            if (! $progress()->shownOn('checkout') || ($quote['lines'] ?? []) === []) {
                return null;
            }
            // Tiền hàng sau giảm giá, không gồm phí giao.
            $merchandise = array_sum(array_map(fn (array $line): int => (int) $line['total']['amount'], $quote['lines']));
            $data = $progress()->forPresented($quote, $merchandise, (string) $quote['currency']);

            return $data === null ? null : new SlotView('vani-promotion-rules::free-shipping-progress', ['progress' => $data]);
        });
    }
}
