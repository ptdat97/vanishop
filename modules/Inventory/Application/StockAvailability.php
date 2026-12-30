<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Catalog\Contracts\Data\VariantComponent;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Extension\Contracts\Extensions;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\InventoryStrategy;
use Modules\Shared\Contracts\Settings;

/**
 * ATS = Σ ATS(location) của các location đang hoạt động và giao đơn online, sau đó áp InventoryStrategy
 * nhưng không bao giờ vượt con số chuẩn. SKU của sản phẩm không theo dõi tồn → `UNLIMITED`. SKU có hạn mức đặt trước
 * (`BackorderPolicy`, ADR-047): ATS của kho bù tồn = max(0, available + hạn mức).
 *
 * Set (ADR-059) không có tồn riêng: ATS = tổng số bộ đóng được trọn ở từng kho; món ngừng bán → 0.
 */
final class StockAvailability implements AvailabilityReader
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly Settings $settings,
        private readonly string $defaultCode,
        private readonly VariantDirectory $variants,
        private readonly OnlineLocations $locations,
        private readonly BackorderService $backorders,
        private readonly AvailabilitySnapshot $snapshot,
        private readonly VariantComponents $components,
    ) {}

    public function forVariants(array $variantIds): array
    {
        $variantIds = array_values(array_unique(array_map('intval', $variantIds)));
        if ($variantIds === []) {
            return [];
        }

        return $this->snapshot->read($variantIds, $this->load(...));
    }

    public function readOnly(Closure $read): mixed
    {
        return $this->snapshot->open($read);
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, int>
     */
    private function load(array $variantIds): array
    {
        $sets = $this->components->of($variantIds);
        if ($sets === []) {
            return $this->physical($variantIds)['total'];
        }

        $singles = array_values(array_diff($variantIds, array_keys($sets)));
        $componentIds = array_map(fn (VariantComponent $component): int => $component->variantId, array_merge(...array_values($sets)));
        ['total' => $total, 'locations' => $byLocation] = $this->physical(array_values(array_unique([...$singles, ...$componentIds])));

        $result = array_intersect_key($total, array_flip($singles));
        foreach ($sets as $setId => $components) {
            $result[$setId] = $this->completeSets($components, $total, $byLocation);
        }

        return $result;
    }

    /**
     * Số bộ bán được: mỗi bộ phải trọn ở một kho (ReservationService giữ hàng theo cùng luật) và không vượt ATS của từng món.
     *
     * @param  list<VariantComponent>  $components
     * @param  array<int, int>  $total
     * @param  array<int, array<int, int>>  $byLocation
     */
    private function completeSets(array $components, array $total, array $byLocation): int
    {
        $cap = self::UNLIMITED;
        $locations = [];
        foreach ($components as $component) {
            if (! $component->active) {
                return 0;
            }
            // Món không theo dõi tồn không giới hạn số bộ.
            $cap = min($cap, $total[$component->variantId] >= self::UNLIMITED ? self::UNLIMITED : intdiv($total[$component->variantId], $component->quantity));
            $locations += $byLocation[$component->variantId];
        }
        $sets = 0;
        foreach (array_keys($locations) as $locationId) {
            $sets += min(array_map(function (VariantComponent $component) use ($byLocation, $locationId): int {
                $available = $byLocation[$component->variantId][$locationId] ?? 0;

                return $available >= self::UNLIMITED ? self::UNLIMITED : intdiv($available, $component->quantity);
            }, $components));
        }

        return min($cap, $sets);
    }

    /**
     * ATS của SKU nằm trong kho: tổng và theo từng kho (chưa áp InventoryStrategy).
     *
     * @param  list<int>  $variantIds
     * @return array{total: array<int, int>, locations: array<int, array<int, int>>}
     */
    private function physical(array $variantIds): array
    {
        $rows = DB::table('stock_levels')
            ->join('locations', 'locations.id', '=', 'stock_levels.location_id')
            ->where('locations.status', 'active')
            ->where('locations.ships_online_orders', true)
            ->whereIn('stock_levels.variant_id', $variantIds)
            ->get(['stock_levels.variant_id', 'stock_levels.location_id', 'stock_levels.on_hand', 'stock_levels.reserved', 'stock_levels.safety_stock']);

        $topUpLocation = $this->locations->topUpLocation();
        $untracked = $topUpLocation === null ? [] : $this->variants->untrackedInventory($variantIds);
        $allowances = $topUpLocation === null ? [] : array_map(fn (mixed $allowance): int => $allowance->limit, $this->backorders->allowances($variantIds, $untracked));
        $standard = array_fill_keys($variantIds, 0);
        $byLocation = array_fill_keys($variantIds, []);
        $backorderCounted = [];
        foreach ($rows as $row) {
            $variantId = (int) $row->variant_id;
            $backorder = 0;
            if ((int) $row->location_id === $topUpLocation && isset($allowances[$variantId])) {
                $backorder = $allowances[$variantId];
                $backorderCounted[$variantId] = true;
            }
            $available = max(0, (int) $row->on_hand - (int) $row->reserved - (int) $row->safety_stock + $backorder);
            $byLocation[$variantId][(int) $row->location_id] = $available;
            $standard[$variantId] += $available;
        }
        // Chưa có dòng tồn ở kho bù tồn: hạn mức nguyên vẹn (dòng tồn tạo khi giữ hàng).
        foreach ($allowances as $variantId => $limit) {
            if (! isset($backorderCounted[$variantId])) {
                $byLocation[$variantId][(int) $topUpLocation] = max(0, $limit);
                $standard[$variantId] += $limit;
            }
        }

        $adjusted = $this->strategy()->adjust($standard);
        foreach ($standard as $variantId => $ats) {
            $standard[$variantId] = max(0, min($ats, (int) ($adjusted[$variantId] ?? $ats)));
        }
        // Không theo dõi tồn: luôn bán được khi có kho online do VaniShop quản lý tồn để bù (ReservationService); không có thì
        // tính như sản phẩm thường để giỏ/checkout không hứa bán được rồi giữ hàng thất bại.
        if ($topUpLocation !== null) {
            foreach ($untracked as $variantId) {
                $standard[$variantId] = self::UNLIMITED;
                $byLocation[$variantId][$topUpLocation] = self::UNLIMITED;
            }
        }

        return ['total' => $standard, 'locations' => $byLocation];
    }

    private function strategy(): InventoryStrategy
    {
        $code = (string) $this->settings->get('core', 'inventory.strategy', $this->defaultCode);
        $strategy = $this->extensions->select(InventoryStrategy::TAG, $code, $this->defaultCode);

        return $strategy instanceof InventoryStrategy ? $strategy : throw new InvalidArgumentException("InventoryStrategy [{$code}] chưa được đăng ký.");
    }
}
