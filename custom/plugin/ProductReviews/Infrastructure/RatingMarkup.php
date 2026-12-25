<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

/**
 * `aggregateRating` và vài đánh giá mới nhất trong JSON-LD `Product` (đặc tả §3.3).
 */
final class RatingMarkup
{
    private const int REVIEWS = 5;

    public function __construct(private readonly ProductSummaries $summaries, private readonly ReviewReader $reader) {}

    /**
     * @param  array<string, mixed>  $data  schema.org Product
     * @return array<string, mixed>
     */
    public function add(array $data, int $productId): array
    {
        $summary = $this->summaries->of([$productId])[$productId] ?? null;
        if ($summary === null) {
            return $data;
        }

        return [
            ...$data,
            'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => $summary->average(), 'reviewCount' => $summary->count],
            'review' => array_map(fn (array $review): array => array_filter([
                '@type' => 'Review',
                'author' => ['@type' => 'Person', 'name' => $review['author']],
                'datePublished' => $review['published_at'] === null ? null : substr($review['published_at'], 0, 10),
                'name' => $review['title'],
                'reviewBody' => $review['body'],
                'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $review['rating']],
            ], fn (mixed $value): bool => $value !== null), $this->reader->present($this->reader->published($productId, perPage: self::REVIEWS)->items())),
        ];
    }
}
