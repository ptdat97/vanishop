<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\ProductReviews\Persistence\Summary;

/** Tóm tắt đánh giá trên trang sản phẩm; sản phẩm chưa có đánh giá công khai thì không có dữ liệu. */
final class ProductRatingEnricher implements StorefrontEnricher
{
    public function __construct(private readonly ProductSummaries $summaries) {}

    public function resource(): string
    {
        return 'product';
    }

    public function enrich(array $items, string $locale): array
    {
        return array_map(fn (Summary $summary): array => [
            'average' => $summary->average(),
            'count' => $summary->count,
            'distribution' => (object) array_replace(array_fill_keys(['5', '4', '3', '2', '1'], 0), (array) $summary->distribution),
            'fit' => ['small' => $summary->fit_small, 'true' => $summary->fit_true, 'large' => $summary->fit_large],
            'photos_count' => $summary->photos_count,
        ], $this->summaries->of(array_map(fn (array $item): int => (int) $item['id'], $items)));
    }
}
