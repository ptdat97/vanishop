<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Pricing\Application\PriceListService;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Promotion\Application\CampaignService;
use Modules\Promotion\Application\PromotionRegistry;
use Modules\Promotion\Application\PromotionService;
use Modules\Promotion\Persistence\Models\Campaign;
use Modules\Promotion\Persistence\Models\Promotion;

/**
 * Mã giảm giá để thử checkout: CHAO10 (giảm 10%), GIAM50K (giảm 50.000 ₫). Khuyến mãi tự động "Miễn phí giao đơn từ
 * 500.000 ₫" (khi có loại giảm `free_shipping` do plugin đăng ký; thay ngưỡng `free_over` cũ của phí giao cố định — Core 0.5.193).
 *
 * Thêm một lô mã dùng một lần có giới hạn ngân sách, một khuyến mãi đang tắt, và chiến dịch lên lịch "Sale Tết" gồm bảng giá
 * sale + khuyến mãi đơn hàng, tự chạy khi tới ngày (chiến dịch → Khuyến mãi trong Admin).
 */
final class PromotionSeeder extends Seeder
{
    private const CAMPAIGN = 'demo-sale-tet';

    private const DEFAULTS = ['status' => 'active', 'starts_at' => null, 'ends_at' => null, 'priority' => 0, 'stacking' => 'combinable',
        'requires_voucher' => false, 'usage_limit' => null, 'budget_amount' => null];

    public function run(PromotionService $promotions, CampaignService $campaigns, PriceListService $priceLists, PromotionRegistry $registry): void
    {
        foreach ([
            ['CHAO10', 'Chào bạn mới — giảm 10%', 'percent_off_product', ['basis_points' => 1000]],
            ['GIAM50K', 'Giảm 50.000 ₫', 'amount_off', ['amount' => 50_000]],
        ] as [$code, $name, $action, $config]) {
            if (Promotion::query()->where('name', $name)->exists()) {
                continue;
            }
            $promotion = $promotions->save(['name' => $name, 'status' => 'active', 'starts_at' => null, 'ends_at' => null, 'priority' => 0,
                'stacking' => 'combinable', 'requires_voucher' => true, 'action_type' => $action, 'action_config' => $config, 'usage_limit' => null, 'budget_amount' => null]);
            $promotions->createVouchers($promotion, $code, null, 1, null, null);
        }

        $freeShipping = 'Miễn phí giao đơn từ 500.000 ₫';
        if ($registry->action('free_shipping') !== null && ! Promotion::query()->where('name', $freeShipping)->exists()) {
            $promotions->save(['name' => $freeShipping, 'status' => 'active', 'starts_at' => null, 'ends_at' => null, 'priority' => 0,
                'stacking' => 'combinable', 'requires_voucher' => false, 'action_type' => 'free_shipping', 'action_config' => [], 'usage_limit' => null, 'budget_amount' => null,
                'rules' => [['type' => 'min_order_subtotal', 'config' => ['min_subtotal' => 500_000]]]]);
        }

        $this->seedVoucherBatch($promotions);
        $this->seedCampaign($promotions, $campaigns, $priceLists);
    }

    private function seedVoucherBatch(PromotionService $promotions): void
    {
        $name = 'Quà cảm ơn khách cũ — giảm 15%, tối đa 100.000 ₫';
        if (! Promotion::query()->where('name', $name)->exists()) {
            $promotion = $promotions->save([...self::DEFAULTS, 'name' => $name, 'requires_voucher' => true, 'usage_limit' => 20, 'budget_amount' => 2_000_000,
                'action_type' => 'percent_off_order', 'action_config' => ['basis_points' => 1500, 'max_amount' => 100_000]]);
            $promotions->createVouchers($promotion, null, 'CAMON', 20, 1, now()->addMonths(3)->toDateTimeString());
        }

        $paused = 'Giảm 5% toàn đơn (tạm dừng)';
        if (! Promotion::query()->where('name', $paused)->exists()) {
            $promotions->save([...self::DEFAULTS, 'name' => $paused, 'status' => 'inactive', 'action_type' => 'percent_off_order', 'action_config' => ['basis_points' => 500]]);
        }
    }

    private function seedCampaign(PromotionService $promotions, CampaignService $campaigns, PriceListService $priceLists): void
    {
        if (Campaign::query()->where('code', self::CAMPAIGN)->exists()) {
            return;
        }
        $startsAt = now()->addDays(30)->startOfDay()->toDateTimeString();
        $endsAt = now()->addDays(44)->startOfDay()->toDateTimeString();
        $list = PriceList::query()->where('code', 'demo-sale-tet')->first()
            ?? $priceLists->save(['code' => 'demo-sale-tet', 'name' => 'Sale Tết demo', 'type' => 'sale', 'priority' => 20, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => 'inactive']);
        $rows = DemoPrices::discounted(0.7, fn (string $productCode): bool => str_starts_with($productCode, 'VS-D') || str_starts_with($productCode, 'VS-V'));
        if ($rows !== []) {
            $priceLists->setPrices($list, $rows);
        }
        $promotion = $promotions->save([...self::DEFAULTS, 'name' => 'Sale Tết — giảm thêm 30.000 ₫', 'status' => 'inactive', 'action_type' => 'amount_off_order', 'action_config' => ['amount' => 30_000]]);
        $campaign = $campaigns->save(['code' => self::CAMPAIGN, 'name' => 'Sale Tết (demo)', 'description' => 'Giảm 30% đầm và chân váy, giảm thêm 30.000 ₫ mỗi đơn.', 'starts_at' => $startsAt, 'ends_at' => $endsAt],
            [$promotion->id], [$list->id]);
        $campaigns->activate($campaign);
    }
}
