<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Contracts\CategoryDirectory;
use Modules\Catalog\Contracts\Data\VariantData;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Shared\Http\ListSort;
use Modules\Shared\Support\StoreLocale;
use Plugin\BackInStock\Persistence\Subscription;

/**
 * Nhu cầu theo SKU cho Admin (đặc tả §4): số khách chờ, đã báo, đã mua sau khi báo. Không trả email/SĐT.
 *
 * @phpstan-type DemandRow array{variant_id: int, sku: string, product: string, options: string, available: int|null, waiting: int, oldest_at: string|null, notified: int, converted: int}
 */
final class WaitingDemand
{
    /** Số khách chờ một SKU đang hết hàng để hiện ở "Việc cần làm" (D6). */
    public const int TASK_THRESHOLD = 5;

    private const int REPORT_DAYS = 30;

    public function __construct(
        private readonly VariantDirectory $variants,
        private readonly CategoryDirectory $categories,
        private readonly CatalogLookup $catalog,
        private readonly SellableStock $stock,
    ) {}

    /**
     * @param  array{q: string, brand: int|null, category: int|null}  $filters
     * @return LengthAwarePaginator<int, Subscription>
     */
    public function paginate(array $filters, ?ListSort $sort, int $perPage): LengthAwarePaginator
    {
        $query = $this->query($filters);

        return ($sort === null ? $query->orderByDesc('waiting')->orderBy('variant_id') : $sort->apply($query, 'variant_id'))->paginate($perPage)->withQueryString();
    }

    /**
     * Khách của một SKU: đang chờ trước.
     *
     * @return LengthAwarePaginator<int, Subscription>
     */
    public function subscriptions(int $variantId, int $perPage): LengthAwarePaginator
    {
        return Subscription::query()->where('variant_id', $variantId)
            ->orderByRaw('case when status = ? then 0 else 1 end', [Subscription::WAITING])->orderBy('id')
            ->paginate($perPage)->withQueryString();
    }

    /**
     * Mọi dòng khớp bộ lọc, nhiều khách chờ trước — cho file CSV.
     *
     * @param  array{q: string, brand: int|null, category: int|null}  $filters
     * @return iterable<int, DemandRow>
     */
    public function export(array $filters): iterable
    {
        foreach ($this->query($filters)->orderByDesc('waiting')->orderBy('variant_id')->get()->chunk(500) as $chunk) {
            yield from $this->rows(array_values($chunk->all()));
        }
    }

    /**
     * @param  list<Subscription>  $groups
     * @return list<DemandRow>
     */
    public function rows(array $groups): array
    {
        $ids = array_map(fn (Subscription $group): int => $group->variant_id, $groups);
        $variants = $this->variants->find($ids);
        $stock = $this->stock->of($ids);

        return array_map(function (Subscription $group) use ($variants, $stock): array {
            $variant = $variants[$group->variant_id] ?? null;
            $available = $stock[$group->variant_id] ?? 0;

            return [
                'variant_id' => $group->variant_id,
                'sku' => $variant->sku ?? '#'.$group->variant_id,
                'product' => $variant->productName ?? '',
                'options' => self::options($variant),
                'available' => $available >= AvailabilityReader::UNLIMITED ? null : $available,
                'waiting' => (int) $group->getAttribute('waiting'),
                'oldest_at' => $group->getAttribute('oldest_at'),
                'notified' => (int) $group->getAttribute('notified'),
                'converted' => (int) $group->getAttribute('converted'),
            ];
        }, $groups);
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, int> variant id => số khách đang chờ
     */
    public function waiting(array $variantIds): array
    {
        return Subscription::query()->whereIn('variant_id', $variantIds)->where('status', Subscription::WAITING)
            ->selectRaw('variant_id, count(*) as waiting')->groupBy('variant_id')->pluck('waiting', 'variant_id')->map(fn (mixed $count): int => (int) $count)->all();
    }

    /** Số SKU đang hết hàng có từ TASK_THRESHOLD khách chờ. */
    public function urgent(): int
    {
        $ids = Subscription::query()->where('status', Subscription::WAITING)->groupBy('variant_id')
            ->havingRaw('count(*) >= ?', [self::TASK_THRESHOLD])->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all();

        return count(array_filter($this->stock->of(array_values($ids)), fn (int $available): bool => $available === 0));
    }

    /**
     * Danh mục có sản phẩm trong danh sách, cho bộ lọc.
     *
     * @return list<array{value: string, label: string}>
     */
    public function categoryOptions(): array
    {
        $ids = array_values(array_unique(array_merge([], ...array_values($this->categories->idsForProducts($this->productIds())))));
        $options = array_map(fn (array $row): array => ['value' => (string) $row['id'], 'label' => $row['name']], array_values($this->catalog->adminCategories($ids, StoreLocale::default())));
        usort($options, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $options;
    }

    public static function options(?VariantData $variant): string
    {
        return $variant === null ? '' : implode(' / ', array_column($variant->options, 'value'));
    }

    /**
     * @param  array{q: string, brand: int|null, category: int|null}  $filters
     * @return Builder<Subscription>
     */
    private function query(array $filters): Builder
    {
        $since = now()->subDays(self::REPORT_DAYS);
        $query = Subscription::query()->select('variant_id')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as waiting', [Subscription::WAITING])
            ->selectRaw('min(case when status = ? then created_at end) as oldest_at', [Subscription::WAITING])
            ->selectRaw('sum(case when notified_at >= ? then 1 else 0 end) as notified', [$since])
            ->selectRaw('sum(case when notified_at >= ? and converted_order_id is not null then 1 else 0 end) as converted', [$since])
            ->where(fn (Builder $inner) => $inner->where('status', Subscription::WAITING)->orWhere('notified_at', '>=', $since))
            ->groupBy('variant_id');
        if ($filters['q'] !== '') {
            $query->whereIn('variant_id', array_map(fn (VariantData $variant): int => $variant->id, $this->variants->search($filters['q'])));
        }
        if ($filters['brand'] !== null) {
            $query->whereIn('product_id', array_keys(array_filter($this->variants->ofProducts($this->productIds()), fn (array $variants): bool => $variants[0]->brandId === $filters['brand'])));
        }
        if ($filters['category'] !== null) {
            $query->whereIn('product_id', array_keys(array_filter($this->categories->idsForProducts($this->productIds()), fn (array $ids): bool => in_array($filters['category'], $ids, true))));
        }

        return $query;
    }

    /**
     * @return list<int> sản phẩm đang có khách chờ hoặc vừa báo
     */
    private function productIds(): array
    {
        return array_values(Subscription::query()->where(fn (Builder $query) => $query->where('status', Subscription::WAITING)->orWhere('notified_at', '>=', now()->subDays(self::REPORT_DAYS)))
            ->distinct()->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
