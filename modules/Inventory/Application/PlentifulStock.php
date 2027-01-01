<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Contracts\LowStockThresholds;
use Modules\Inventory\Persistence\Models\StockLevelRecord;
use Modules\Shared\Contracts\Settings;

/**
 * SKU "còn nhiều" cả trước lẫn sau một lượt giữ/xuất/nhả: còn trên ngưỡng sắp hết của cửa hàng ở ngay một kho giao online, nên
 * nhãn còn hàng khách thấy không đổi và cache trang không cần xoá (`AvailabilityChanged::$plentiful`).
 *
 * Chỉ dựa vào dòng tồn **đang khoá** trong transaction: tổng bán được ≥ số ở kho đó, nên kết luận vẫn đúng khi kho khác đổi
 * cùng lúc. Không chắc (cách tính tồn của plugin, kho ngoại tuyến) thì coi như có đổi.
 */
final class PlentifulStock
{
    public function __construct(
        private readonly LowStockThresholds $thresholds,
        private readonly OnlineLocations $locations,
        private readonly VariantDirectory $variants,
        private readonly Settings $settings,
    ) {}

    /**
     * Số bán được của các dòng vừa khoá, chụp trước khi ghi.
     *
     * @param  array<string, StockLevelRecord>  $records
     * @return array<string, int>
     */
    public function levels(array $records): array
    {
        return array_map(fn (StockLevelRecord $record): int => $record->toDomain()->available(), $records);
    }

    /**
     * @param  array<string, int>  $before  {@see self::levels()} trước khi ghi
     * @param  array<string, StockLevelRecord>  $records  cùng các dòng đó sau khi ghi
     * @param  list<int>  $variantIds
     * @return list<int>
     */
    public function among(array $variantIds, array $before, array $records): array
    {
        if ($this->settings->get('core', 'inventory.strategy', StandardInventoryStrategy::CODE) !== StandardInventoryStrategy::CODE) {
            return [];
        }
        $threshold = $this->thresholds->storeDefault();
        $online = $this->locations->ids();
        $plentiful = [];
        foreach ($this->levels($records) as $key => $after) {
            $record = $records[$key];
            if (min($before[$key] ?? 0, $after) > $threshold && in_array((int) $record->location_id, $online, true)) {
                $plentiful[(int) $record->variant_id] = true;
            }
        }
        $unsure = array_values(array_filter($variantIds, fn (int $id): bool => ! isset($plentiful[$id])));
        // Sản phẩm không theo dõi tồn luôn bán được khi có kho bù tồn (StockAvailability).
        if ($unsure !== [] && $this->locations->topUpLocation() !== null) {
            $plentiful += array_fill_keys($this->variants->untrackedInventory($unsure), true);
        }

        return array_values(array_filter($variantIds, fn (int $id): bool => isset($plentiful[$id])));
    }
}
