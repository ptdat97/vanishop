<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\ProductReviews\Persistence\Summary;

/** Điểm trung bình và số đánh giá trên thẻ sản phẩm — một truy vấn cho cả danh sách. */
final class CardRatingEnricher implements StorefrontEnricher
{
    public function __construct(private readonly ProductSummaries $summaries) {}

    public function resource(): string
    {
        return 'product_card';
    }

    public function enrich(array $items, string $locale): array
    {
        return array_map(
            fn (Summary $summary): array => ['average' => $summary->average(), 'count' => $summary->count],
            $this->summaries->of(array_map(fn (array $item): int => (int) $item['id'], $items)),
        );
    }
}
