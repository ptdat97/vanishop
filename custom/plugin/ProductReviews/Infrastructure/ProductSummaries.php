<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\PageCacheInvalidator;
use Plugin\ProductReviews\Persistence\Photo;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\Persistence\Summary;

/**
 * Tóm tắt theo sản phẩm. Mọi thay đổi đánh giá đi qua `change()`: khoá dòng tóm tắt, đổi, tính lại trong cùng giao dịch, nên
 * hai người duyệt cùng lúc không làm lệch số; xong thì xoá cache trang của sản phẩm.
 */
final class ProductSummaries
{
    public function __construct(private readonly PageCacheInvalidator $pageCache) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function change(int $productId, Closure $change): mixed
    {
        [$result, $visible] = DB::transaction(function () use ($productId, $change): array {
            Summary::query()->insertOrIgnore(['product_id' => $productId, 'updated_at' => now()]);
            $summary = Summary::query()->lockForUpdate()->findOrFail($productId);
            $before = $summary->count;
            $result = $change();
            $this->recalculate($summary);

            return [$result, $before > 0 || $summary->count > 0];
        }, 3);
        if ($visible) {
            $this->pageCache->invalidate("product:{$productId}");
        }

        return $result;
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, Summary> chỉ sản phẩm có đánh giá công khai
     */
    public function of(array $productIds): array
    {
        return $productIds === [] ? [] : Summary::query()->whereKey($productIds)->where('count', '>', 0)->get()->keyBy('product_id')->all();
    }

    /** Đọc có khoá (sharedLock) để thấy dữ liệu mới nhất, không phải ảnh chụp đầu giao dịch. */
    private function recalculate(Summary $summary): void
    {
        $published = Review::query()->where('product_id', $summary->product_id)->where('status', Review::PUBLISHED);
        $distribution = array_fill_keys([5, 4, 3, 2, 1], 0);
        $fits = array_fill_keys(Review::FITS, 0);
        $groups = (clone $published)->toBase()->selectRaw('rating, fit, count(*) as total')->groupBy('rating', 'fit')->sharedLock()->get();
        foreach ($groups as $group) {
            $distribution[(int) $group->rating] += (int) $group->total;
            if (isset($fits[$group->fit])) {
                $fits[$group->fit] += (int) $group->total;
            }
        }
        $summary->fill([
            'count' => array_sum($distribution),
            'rating_sum' => array_sum(array_map(fn (int $rating, int $count): int => $rating * $count, array_keys($distribution), $distribution)),
            'distribution' => $distribution,
            'fit_small' => $fits['small'], 'fit_true' => $fits['true'], 'fit_large' => $fits['large'],
            'photos_count' => Photo::query()->whereIn('review_id', fn (Builder|\Illuminate\Database\Query\Builder $query) => $query->select('id')->from('plg_product_reviews_reviews')
                ->where('product_id', $summary->product_id)->where('status', Review::PUBLISHED))->sharedLock()->count(),
        ])->save();
    }
}
