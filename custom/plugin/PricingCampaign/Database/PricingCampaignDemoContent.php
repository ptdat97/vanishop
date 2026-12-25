<?php

declare(strict_types=1);

namespace Plugin\PricingCampaign\Database;

use Carbon\CarbonImmutable;
use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Modules\Shared\Support\StoreLocale;
use Plugin\PricingCampaign\Application\PricingCampaigns;
use Plugin\PricingCampaign\Infrastructure\CampaignBlock;
use Plugin\PricingCampaign\Persistence\PricingCampaign;

/**
 * Năm chiến dịch giá demo: flash sale có suất và ưu đãi 3 ngày cho khối trang chủ (đang chạy), hot deal sắp mở, sale cuối tuần lặp lại, giá thành viên cho nhóm
 * VIP. Chạy lại làm mới chiến dịch đã hết hạn để trang Ưu đãi luôn có chiến dịch đang chạy và sắp tới.
 */
final class PricingCampaignDemoContent implements DemoContent
{
    public const string VIP_GROUP = 'demo-vip';

    private const string HOME = '[demo] Ưu đãi 3 ngày';

    /** Không trùng sản phẩm của chiến dịch khác và của đơn minh hoạ giá. */
    private const array HOME_PRODUCTS = ['VS-A01', 'VS-A02', 'VS-A06', 'VS-Q01', 'VS-V01', 'VS-V03'];

    public function __construct(private readonly PricingCampaigns $campaigns) {}

    public function seed(DemoStore $store): void
    {
        $products = $store->productIds();
        if ($products === []) {
            return;
        }

        // Nhóm VIP do seed khách của cửa hàng tạo; chưa có thì bỏ chiến dịch giá thành viên.
        $vipGroup = $store->customerGroupId(self::VIP_GROUP);
        $now = now()->toImmutable()->utc();
        $defaults = [
            'status' => 'active',
            'starts_at' => $now->subHour(),
            'ends_at' => $now->addDays(30),
            'show_countdown' => true,
            'show_stock' => false,
            'badge_style' => 'dark',
        ];

        $flashProduct = $products[0];
        $hotDealProduct = $products[1] ?? $flashProduct;
        $weekendProduct = $products[2] ?? $hotDealProduct;
        $memberProduct = $products[3] ?? $flashProduct;

        foreach ([
            [
                'template' => 'flash_sale', 'name' => '[demo] Flash sale', 'label' => 'Flash sale Vani Studio',
                'badge' => 'Flash sale', 'badge_style' => 'danger', 'content' => 'Ưu đãi giới hạn **10 suất**.',
                'priority' => 100, 'ends_at' => $now->addDays(7), 'show_stock' => true,
                'quota_total' => 10, 'per_customer_total' => 2,
                'items' => [['product_id' => $flashProduct, 'strategy' => 'percent', 'value' => 25, 'quota' => 10]],
            ],
            [
                'template' => 'custom', 'name' => self::HOME, 'label' => 'Ưu đãi 3 ngày', 'badge' => 'Ưu đãi', 'badge_style' => 'danger',
                'priority' => 85, 'ends_at' => $now->addDays(3), 'content' => 'Giảm **15%** cho đồ mặc hằng ngày.',
                'items' => array_map(fn (int $id): array => ['product_id' => $id, 'strategy' => 'percent', 'value' => 15], array_values($store->activeProductIds(self::HOME_PRODUCTS))),
            ],
            [
                'template' => 'hot_deal', 'name' => '[demo] Hot deal', 'label' => 'Hot deal sắp mở',
                'badge' => 'Hot deal', 'badge_style' => 'warning', 'priority' => 90, 'starts_at' => $now->addDay(),
                'content' => 'Mở bán từ ngày mai — **giảm 50.000 ₫** cho mẫu đang hot.',
                'items' => [['product_id' => $hotDealProduct, 'strategy' => 'amount', 'value' => 50_000]],
            ],
            [
                'template' => 'weekend', 'name' => '[demo] Sale cuối tuần', 'label' => 'Sale cuối tuần',
                'badge' => 'Cuối tuần', 'badge_style' => 'success', 'priority' => 80,
                'content' => "Thứ Bảy, Chủ Nhật từ 10:00 đến 22:00:\n\n- Giảm **20%**\n- Áp dụng cả khi mua online",
                'recurrence' => [['days' => [6, 7], 'from' => '10:00', 'to' => '22:00']],
                'items' => [['product_id' => $weekendProduct, 'strategy' => 'percent', 'value' => 20]],
            ],
            [
                'template' => 'member', 'name' => '[demo] Giá thành viên', 'label' => 'Giá thành viên VIP',
                'badge' => 'VIP', 'priority' => 110, 'customer_group_id' => $vipGroup,
                'content' => 'Giá riêng cho khách nhóm **VIP**, đăng nhập để xem.',
                'items' => [['product_id' => $memberProduct, 'strategy' => 'percent', 'value' => 30]],
            ],
        ] as $campaign) {
            if ($campaign['items'] === [] || (array_key_exists('customer_group_id', $campaign) && $campaign['customer_group_id'] === null)) {
                continue;
            }
            $data = array_replace($defaults, $campaign);
            $existing = PricingCampaign::query()->where('name', $campaign['name'])->first();
            if ($existing === null || self::stale($existing, $data, $now)) {
                $this->campaigns->save($data, $existing, $existing?->lock_version);
            }
        }
    }

    /**
     * Chạy lại seed làm mới chiến dịch demo đã hết hạn, chiến dịch "sắp mở" đã mở, hoặc chưa có nội dung — để storefront
     * demo luôn có chiến dịch đang chạy (đếm ngược, suất, nội dung) và chiến dịch sắp tới.
     *
     * @param  array<string, mixed>  $data
     */
    private static function stale(PricingCampaign $campaign, array $data, CarbonImmutable $now): bool
    {
        return $campaign->ends_at->lessThanOrEqualTo($now)
            || ($data['starts_at'] > $now && $campaign->starts_at->lessThanOrEqualTo($now))
            || (($data['content'] ?? '') !== '' && (string) $campaign->text('content', StoreLocale::default()) === '');
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        $id = PricingCampaign::query()->where('name', self::HOME)->value('id');

        return $id === null ? [] : [['type' => CampaignBlock::TYPE, 'config' => ['title' => '', 'campaign' => (string) $id, 'limit' => 8], 'position' => 28]];
    }
}
