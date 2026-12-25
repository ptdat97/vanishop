<?php

declare(strict_types=1);

namespace Plugin\PricingCampaign\Infrastructure;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use Plugin\PricingCampaign\Persistence\PricingCampaign;
use Plugin\PricingCampaign\PricingCampaignServiceProvider;

/** Block Builder "Chiến dịch giá": một chiến dịch, hoặc tự động chọn chiến dịch đang chạy ưu tiên cao nhất. */
final class CampaignBlock implements PrefetchesProductCards, StorefrontBlock
{
    public const string TYPE = 'pricing_campaign';

    private const int MAX_CHOICES = 200;

    public function __construct(
        private readonly CampaignPresenter $presenter,
        private readonly PluginDirectory $plugins,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('vani-pricing-campaign::texts.block.label');
    }

    public function fields(): array
    {
        $choices = ['0' => __('vani-pricing-campaign::texts.block.auto')] + PricingCampaign::query()->where('status', '!=', 'stopped')->orderByDesc('id')
            ->limit(self::MAX_CHOICES)->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id): array => [(string) $id => $name])->all();

        return [
            FieldDefinition::string('title', __('vani-pricing-campaign::texts.block.title'), max: 120),
            FieldDefinition::select('campaign', __('vani-pricing-campaign::texts.block.campaign'), $choices, required: true),
            FieldDefinition::int('limit', __('vani-pricing-campaign::texts.block.limit'), help: __('vani-pricing-campaign::texts.block.limit_help')),
        ];
    }

    public function productIds(array $config, string $locale): array
    {
        return $this->presenter->productIds((int) ($config['campaign'] ?? 0), now()->getTimestamp(), self::limit($config));
    }

    public function resolve(array $config, string $locale): array
    {
        $limit = self::limit($config);
        $campaign = $this->presenter->find((int) ($config['campaign'] ?? 0), $locale, now()->getTimestamp(), $limit);

        return [
            'title' => (string) ($config['title'] ?? ''),
            'campaign' => $campaign,
            'band_color' => self::bandColor((string) ($campaign['accent_color'] ?? '')),
            'scriptSrc' => $this->plugins->asset(PricingCampaignServiceProvider::ID, 'campaigns.js') ?? '',
        ];
    }

    public function view(): string
    {
        return 'vani-pricing-campaign::blocks.campaign';
    }

    /** Màu nhấn làm nền khối khi đủ đậm cho chữ trắng (tương phản ≥ 4,5:1, WCAG AA); không đủ thì khối dùng nền tối của theme. */
    private static function bandColor(string $hex): ?string
    {
        if (preg_match('/\A#[0-9a-f]{6}\z/i', $hex) !== 1) {
            return null;
        }
        [$red, $green, $blue] = array_map(function (string $channel): float {
            $value = hexdec($channel) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 1.05 / (0.2126 * $red + 0.7152 * $green + 0.0722 * $blue + 0.05) >= 4.5 ? $hex : null;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function limit(array $config): int
    {
        return max(1, min(24, (int) ($config['limit'] ?? 8) ?: 8));
    }
}
