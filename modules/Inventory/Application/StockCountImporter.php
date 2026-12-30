<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Persistence\Models\Location;

/**
 * Đặt tồn tuyệt đối theo SKU tại một kho do VaniShop quản lý (`stock_authority = vanishop`) cho dữ liệu demo. Đi qua sổ biến
 * động (movement `sync` + audit) như kiểm kê trong Admin. Kho có authority ngoài dùng InventorySync (Integration API).
 */
final class StockCountImporter
{
    public function __construct(
        private readonly StockAdjustmentService $stock,
        private readonly VariantDirectory $variants,
        private readonly SetStockGuard $sets,
    ) {}

    /**
     * @param  array<string, int>  $quantities  sku => on_hand
     * @param  string|null  $locationCode  null = kho giao online ưu tiên cao nhất do VaniShop quản lý
     * @return array{location: string|null, updated: int, unknown: list<string>} location null = chưa có kho phù hợp (không ghi gì)
     */
    public function setOnHand(array $quantities, ?string $locationCode, string $reason): array
    {
        $location = $locationCode !== null
            ? Location::query()->where('code', $locationCode)->first()
            : Location::query()->where('status', 'active')->where('ships_online_orders', true)->where('stock_authority', Location::AUTHORITY_VANISHOP)
                ->orderByDesc('priority')->orderBy('id')->first();
        if ($location === null) {
            return ['location' => null, 'updated' => 0, 'unknown' => []];
        }

        $variants = $this->variants->findBySkus(array_map('strval', array_keys($quantities)));
        $sets = array_fill_keys($this->sets->sets(array_values(array_map(fn (mixed $variant): int => $variant->id, $variants))), true);
        $updated = 0;
        $unknown = [];
        foreach ($quantities as $sku => $onHand) {
            $variant = $variants[(string) $sku] ?? null;
            if ($variant === null) {
                $unknown[] = (string) $sku;

                continue;
            }
            if (isset($sets[$variant->id])) {
                continue; // set không có tồn riêng — tồn nhập theo từng món
            }
            $this->stock->count($location, $variant->id, max(0, $onHand), $reason); // chặn kho authority ngoài
            $updated++;
        }

        return ['location' => $location->code, 'updated' => $updated, 'unknown' => $unknown];
    }
}
