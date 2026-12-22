<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Database\Eloquent\Collection;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Pricing\Contracts\ListPriceReader;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;

/**
 * Giá tự tính của set (ADR-059): giá niêm yết = tổng giá niêm yết các món trừ phần trăm giảm, làm tròn tới 1.000 ₫; giá gạch
 * ngang = tổng giá các món khi set rẻ hơn. Giá ghi vào bảng giá `base` như giá nhập tay nên lọc, sắp xếp, chiến dịch và đơn
 * hàng dùng như SKU thường. Còn món chưa có giá → giữ nguyên giá đang có.
 */
final class SetPrices
{
    private const int ROUND = 1000;

    private const int CHUNK = 500;

    public function __construct(
        private readonly VariantComponents $components,
        private readonly ListPriceReader $listPrices,
        private readonly PriceListService $lists,
        private readonly BulkBasePrice $base,
    ) {}

    /**
     * Tính lại các set trong danh sách này và các set chứa SKU trong danh sách. Gọi lại với giá không đổi thì không ghi gì.
     *
     * @param  list<int>  $variantIds
     * @return int số set đổi giá
     */
    public function refresh(array $variantIds): int
    {
        $changed = 0;
        foreach (array_chunk(array_values(array_unique($variantIds)), self::CHUNK) as $chunk) {
            $discounts = $this->components->discounts([...$chunk, ...$this->components->setsContaining($chunk)]);
            if ($discounts !== []) {
                $changed += $this->write($discounts);
            }
        }

        return $changed;
    }

    /**
     * Tính lại mọi set tự tính giá: sự kiện đổi giá món chạy sau commit nên có thể mất (R40).
     *
     * @return int số set đổi giá
     */
    public function refreshAll(): int
    {
        $changed = 0;
        $baseId = PriceList::query()->where('code', ListPriceSync::BASE_CODE)->value('id');
        Price::query()->where('price_list_id', $baseId)->where('min_qty', 1)->select(['id', 'variant_id'])
            ->chunkById(self::CHUNK, function (Collection $prices) use (&$changed): void {
                $changed += $this->refresh($prices->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all());
            });

        return $changed;
    }

    /**
     * SKU có giá tự tính trong danh sách này.
     *
     * @param  list<int>  $variantIds
     * @return list<int>
     */
    public function automatic(array $variantIds): array
    {
        return array_keys($this->components->discounts($variantIds));
    }

    public function isBaseList(int $priceListId): bool
    {
        return PriceList::query()->whereKey($priceListId)->where('code', ListPriceSync::BASE_CODE)->exists();
    }

    /**
     * @param  array<int, int>  $discounts  SKU set => phần trăm giảm
     * @return int số set đổi giá
     */
    private function write(array $discounts): int
    {
        $sets = $this->components->of(array_keys($discounts));
        $prices = $this->listPrices->forVariants(array_column(array_merge([], ...array_values($sets)), 'variantId'));
        $rows = [];
        foreach ($sets as $setId => $components) {
            $total = 0;
            foreach ($components as $component) {
                if (! isset($prices[$component->variantId])) {
                    continue 2;
                }
                $total += $prices[$component->variantId] * $component->quantity;
            }
            $amount = intdiv($total * (100 - $discounts[$setId]) + 50 * self::ROUND, 100 * self::ROUND) * self::ROUND;
            if ($amount > 0) {
                $rows[] = ['variant_id' => $setId, 'amount' => $amount, 'compare_at_amount' => $total > $amount ? $total : null];
            }
        }

        return $rows === [] ? 0 : $this->lists->setPrices($this->base->baseList(), $rows);
    }
}
