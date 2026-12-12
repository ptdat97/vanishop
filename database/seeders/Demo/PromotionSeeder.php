<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;
use Modules\Promotion\Application\PromotionService;
use Modules\Promotion\Persistence\Models\Promotion;

/**
 * Mã giảm giá để thử checkout: CHAO10 (giảm 10%), GIAM50K (giảm 50.000 ₫). Khuyến mãi tự động "Miễn phí giao đơn từ
 * 500.000 ₫" (cần `vani.promotion-rules`; thay ngưỡng `free_over` cũ của phí giao cố định — Core 0.5.193).
 */
final class PromotionSeeder extends Seeder
{
    public function run(PromotionService $promotions): void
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
        if (ContentSeeder::enabled('vani.promotion-rules') && ! Promotion::query()->where('name', $freeShipping)->exists()) {
            $promotions->save(['name' => $freeShipping, 'status' => 'active', 'starts_at' => null, 'ends_at' => null, 'priority' => 0,
                'stacking' => 'combinable', 'requires_voucher' => false, 'action_type' => 'free_shipping', 'action_config' => [], 'usage_limit' => null, 'budget_amount' => null,
                'rules' => [['type' => 'min_order_subtotal', 'config' => ['min_subtotal' => 500_000]]]]);
        }
    }
}
