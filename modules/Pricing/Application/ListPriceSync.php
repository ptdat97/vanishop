<?php

declare(strict_types=1);

namespace Modules\Pricing\Application;

use Illuminate\Support\Collection;
use Modules\Catalog\Contracts\Data\VariantData;
use Modules\Catalog\Contracts\ListPrices;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Pricing\Domain\PriceListType;
use Modules\Pricing\Persistence\Models\Price;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Support\StoreCurrency;

/**
 * Ghi giá của sản phẩm sang Catalog (`ListPrices`):
 * - giá niêm yết thấp nhất (lọc/sắp xếp trang danh sách) = bảng giá `base`, mức mua từ 1 sản phẩm, thấp nhất trong các
 *   biến thể (kể cả biến thể ngừng bán; lệnh chạy hằng ngày tự sửa lệch);
 * - giá bán thấp nhất (điều kiện khoảng giá của bộ sưu tập) = giá `PriceResolver` cho khách vãng lai lúc này — gồm
 *   bảng giá sale/chiến dịch đang chạy và còn suất — thấp nhất trong các SKU đang bán, tính riêng từng tiền tệ (ADR-061).
 * Giá bán đổi theo thời gian không kèm sự kiện nên còn tính lại tại mốc lịch bảng giá (`vani:pricing:sync-sale-prices`)
 * và khi suất giá hết/mở lại (PriceQuotaService).
 */
final class ListPriceSync
{
    public const string BASE_CODE = 'base';

    private const int CHUNK = 500;

    /** Mã bảng giá niêm yết của một tiền tệ: `base` cho tiền tệ cửa hàng, `base-usd`… cho tiền tệ khác (ADR-061 §3). */
    public static function baseCode(?string $currencyCode = null): string
    {
        return $currencyCode === null || $currencyCode === StoreCurrency::code() ? self::BASE_CODE : self::BASE_CODE.'-'.strtolower($currencyCode);
    }

    public function __construct(
        private readonly VariantDirectory $variants,
        private readonly ListPrices $listPrices,
        private readonly PriceResolver $prices,
        private readonly Markets $markets,
    ) {}

    /**
     * Tính lại cho các sản phẩm chứa những biến thể này.
     *
     * @param  list<int>  $variantIds
     */
    public function forVariants(array $variantIds): void
    {
        foreach (array_chunk(array_values(array_unique($variantIds)), self::CHUNK) as $chunk) {
            $productIds = array_values(array_unique(array_map(fn (mixed $variant): int => $variant->productId, $this->variants->find($chunk))));
            $this->forProducts($productIds);
        }
    }

    /**
     * Tính lại cho mọi sản phẩm có giá niêm yết.
     *
     * @return int số biến thể có giá niêm yết đã xét
     */
    public function all(): int
    {
        $baseIds = PriceList::query()->where('type', PriceListType::Base->value)->pluck('id')->all();
        if ($baseIds === []) {
            return 0;
        }

        $count = 0;
        Price::query()->whereIn('price_list_id', $baseIds)->where('min_qty', 1)->select(['id', 'variant_id'])->chunkById(self::CHUNK, function (Collection $prices) use (&$count): void {
            $count += $prices->count();
            $this->forVariants($prices->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all());
        });

        return $count;
    }

    /**
     * Tính lại cho các sản phẩm này.
     *
     * @param  list<int>  $productIds
     */
    public function forProducts(array $productIds): void
    {
        if ($productIds === []) {
            return;
        }

        $byProduct = $this->variants->ofProducts($productIds);
        $variantIds = array_merge([], ...array_map(fn (array $variants): array => array_map(fn (mixed $variant): int => $variant->id, $variants), array_values($byProduct)));
        $baseId = $this->baseListId();
        $amounts = $baseId === null || $variantIds === [] ? collect()
            : Price::query()->where('price_list_id', $baseId)->where('min_qty', 1)->whereIn('variant_id', $variantIds)->pluck('amount', 'variant_id');

        $minimums = array_fill_keys($productIds, null);
        foreach ($byProduct as $productId => $variants) {
            $found = array_values(array_filter(array_map(fn (mixed $variant): ?int => $amounts->has($variant->id) ? (int) $amounts->get($variant->id) : null, $variants), fn (?int $amount): bool => $amount !== null));
            $minimums[$productId] = $found === [] ? null : min($found);
        }

        $this->listPrices->setMinimums($minimums);
        foreach ($this->markets->currencies() as $currency) {
            $this->listPrices->setSaleMinimums($this->saleMinimums($byProduct, $productIds, $currency), $currency);
        }
    }

    /**
     * @param  array<int, list<VariantData>>  $byProduct
     * @param  list<int>  $productIds
     * @return array<int, int|null>
     */
    private function saleMinimums(array $byProduct, array $productIds, string $currency): array
    {
        $selling = [];
        foreach ($byProduct as $productId => $variants) {
            foreach ($variants as $variant) {
                if ($variant->status === 'active') {
                    $selling[$variant->id] = (int) $productId;
                }
            }
        }
        $resolved = $selling === [] ? [] : $this->prices->forVariants(array_keys($selling), new PricingContext(now()->getTimestamp(), currencyCode: $currency));

        $minimums = array_fill_keys($productIds, null);
        foreach ($resolved as $variantId => $price) {
            $productId = $selling[$variantId] ?? null;
            if ($productId !== null) {
                $amount = $price->amount->amount;
                $minimums[$productId] = $minimums[$productId] === null ? $amount : min($minimums[$productId], $amount);
            }
        }

        return $minimums;
    }

    private function baseListId(): ?int
    {
        $id = PriceList::query()->where('code', self::BASE_CODE)->value('id');

        return $id === null ? null : (int) $id;
    }
}
