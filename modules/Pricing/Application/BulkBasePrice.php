<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;

/**
 * Đổi giá niêm yết (bảng giá `base`) cho mọi biến thể của nhiều sản phẩm một lần (0.3.103, danh sách sản phẩm Admin):
 * đặt giá mới, tăng/giảm %, giảm số tiền, bỏ giá gạch. Làm tròn tới 1.000 ₫. `strike`: khi giảm giá, hiện giá cũ gạch
 * ngang (compare_at = giá cũ, nếu chưa có giá gạch cao hơn). Ghi qua PriceListService (audit, lịch sử giá, event PriceChanged).
 */
final class BulkBasePrice
{
    public const array MODES = ['set', 'percent_down', 'percent_up', 'amount_down', 'clear_compare'];

    private const int ROUND = 1000;

    public function __construct(
        private readonly PriceListService $lists,
        private readonly VariantDirectory $variants,
        private readonly PluginPriceWarnings $pluginWarnings,
        private readonly VariantComponents $components,
    ) {}

    public function baseList(): PriceList
    {
        return PriceList::query()->where('code', 'base')->first()
            ?? $this->lists->save(['code' => 'base', 'name' => __('pricing::texts.bulk_base_price.list_price'), 'type' => 'base', 'priority' => 0, 'starts_at' => null, 'ends_at' => null, 'status' => 'active']);
    }

    /**
     * @param  list<int>  $productIds
     * @return array{products: int, variants: int, skipped: int} skipped: biến thể chưa có giá (giảm/tăng % cần giá cũ) hoặc set có giá tự tính
     */
    public function apply(array $productIds, string $mode, int $value, bool $strike): array
    {
        $plan = $this->plan($productIds, $mode, $value, $strike);
        $this->lists->setPrices($this->baseList(), array_map(fn (array $row): array => array_intersect_key($row, ['variant_id' => true, 'amount' => true, 'compare_at_amount' => true]), $plan['rows']));

        return ['products' => $plan['products'], 'variants' => count($plan['rows']), 'skipped' => $plan['skipped']];
    }

    /**
     * Xem trước (A5): chưa ghi gì — số SKU đổi, khoảng giá cũ/mới, cảnh báo (giá vốn… qua hook `vani.pricing.bulk.warnings_batch`),
     * vài dòng mẫu. Cùng phép tính với `apply`.
     *
     * @param  list<int>  $productIds
     * @return array{products: int, variants: int, skipped: int, old: array{min: int|null, max: int|null}, new: array{min: int|null, max: int|null}, warnings: array<string, int>, samples: list<array{sku: string, old: int|null, new: int}>}
     */
    public function preview(array $productIds, string $mode, int $value, bool $strike): array
    {
        $plan = $this->plan($productIds, $mode, $value, $strike);
        $found = $this->variants->find(array_column($plan['rows'], 'variant_id'));
        $warnings = [];
        $rows = array_map(fn (array $row): array => ['variant_id' => $row['variant_id'], 'list_amount' => $row['old'], 'amount' => $row['amount'], 'price_list' => 'base'], $plan['rows']);
        foreach ($this->pluginWarnings->for($rows) as $labels) {
            foreach ($labels as $label) {
                $warnings[$label] = ($warnings[$label] ?? 0) + 1;
            }
        }
        $old = array_values(array_filter(array_column($plan['rows'], 'old'), fn (?int $amount): bool => $amount !== null));
        $new = array_column($plan['rows'], 'amount');

        return [
            'products' => $plan['products'], 'variants' => count($plan['rows']), 'skipped' => $plan['skipped'],
            'old' => ['min' => $old === [] ? null : min($old), 'max' => $old === [] ? null : max($old)],
            'new' => ['min' => $new === [] ? null : min($new), 'max' => $new === [] ? null : max($new)],
            'warnings' => $warnings,
            'samples' => array_map(fn (array $row): array => ['sku' => (string) ($found[$row['variant_id']]->sku ?? $row['variant_id']), 'old' => $row['old'], 'new' => $row['amount']], array_slice($plan['rows'], 0, 5)),
        ];
    }

    /**
     * @param  list<int>  $productIds
     * @return array{products: int, skipped: int, rows: list<array{variant_id: int, amount: int, compare_at_amount: int|null, old: int|null}>}
     */
    private function plan(array $productIds, string $mode, int $value, bool $strike): array
    {
        if (! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['mode' => __('pricing::messages.bulk_mode_invalid')]);
        }
        if ($mode !== 'clear_compare' && ($value <= 0 || ($mode === 'percent_down' && $value >= 100))) {
            throw ValidationException::withMessages(['value' => __('pricing::messages.bulk_value_invalid')]);
        }

        $list = $this->baseList();
        $variantIds = [];
        $products = 0;
        foreach ($this->variants->ofProducts($productIds) as $variants) {
            $products++;
            foreach ($variants as $variant) {
                $variantIds[] = $variant->id;
            }
        }
        $current = Price::query()->where('price_list_id', $list->id)->where('min_qty', 1)->whereIn('variant_id', $variantIds)->get()->keyBy('variant_id');

        $automatic = $this->components->discounts($variantIds);
        $rows = [];
        $skipped = 0;
        foreach ($variantIds as $variantId) {
            $old = $current->get($variantId);
            $oldAmount = $old?->amount;
            $oldCompare = $old?->compare_at_amount;
            if (isset($automatic[$variantId]) || ($mode !== 'set' && $oldAmount === null)) {
                $skipped++;

                continue;
            }
            $amount = match ($mode) {
                'set' => $value,
                'percent_down' => self::percentOf($oldAmount, 100 - $value),
                'percent_up' => self::percentOf($oldAmount, 100 + $value),
                'amount_down' => $oldAmount - $value,
                'clear_compare' => $oldAmount,
            };
            if ($amount <= 0) {
                throw ValidationException::withMessages(['value' => __('pricing::messages.bulk_value_too_high')]);
            }
            $compare = match (true) {
                $mode === 'clear_compare' => null,
                $strike && $oldAmount !== null && $oldAmount > $amount => max($oldAmount, (int) $oldCompare),
                default => $oldCompare !== null && $oldCompare > $amount ? $oldCompare : null,
            };
            $rows[] = ['variant_id' => $variantId, 'amount' => $amount, 'compare_at_amount' => $compare, 'old' => $oldAmount];
        }

        return ['products' => $products, 'skipped' => $skipped, 'rows' => $rows];
    }

    /** Phần trăm của giá, làm tròn nửa lên tới bội của ROUND trong một phép chia nguyên (R16). */
    private static function percentOf(int $amount, int $percent): int
    {
        return intdiv($amount * $percent + 50 * self::ROUND, 100 * self::ROUND) * self::ROUND;
    }
}
