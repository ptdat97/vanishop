<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\App;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Support\StoreClock;
use Modules\Storefront\Contracts\ProductCards;
use Plugin\ProductReviews\Persistence\Purchase;
use Plugin\ProductReviews\Persistence\Review;

/**
 * Dữ liệu đánh giá cho storefront: Blade và Storefront API nhận cùng một dạng.
 *
 * @phpstan-type PhotoView array{id: int, url: string, thumb_url: string, width: int|null, height: int|null}
 * @phpstan-type ReviewView array{id: int, author: string, rating: int, title: string|null, body: string, fit: string|null, variant_label: string|null, photos: list<PhotoView>, reply: array{body: string, replied_at: string|null}|null, published_at: string|null}
 */
final class ReviewReader
{
    public const int PER_PAGE = 3;

    public const array SORTS = ['newest', 'highest', 'lowest'];

    /** Số dòng tối đa trong tài khoản khách. */
    private const int ACCOUNT_LIMIT = 100;

    public function __construct(
        private readonly MediaDirectory $media,
        private readonly ProductCards $cards,
        private readonly ReviewWriter $writer,
        private readonly ReviewSettings $settings,
    ) {}

    public function purchase(int $id): ?Purchase
    {
        return Purchase::query()->find($id);
    }

    public function find(int $id): ?Review
    {
        return Review::query()->with('purchase')->find($id);
    }

    /**
     * Đánh giá công khai của một sản phẩm.
     *
     * @return LengthAwarePaginator<int, Review>
     */
    public function published(int $productId, ?int $rating = null, bool $withPhotos = false, string $sort = 'newest', int $page = 1, int $perPage = self::PER_PAGE): LengthAwarePaginator
    {
        $query = Review::query()->with(['purchase', 'photos'])->where('product_id', $productId)->where('status', Review::PUBLISHED)
            ->when($rating !== null, fn (Builder $inner) => $inner->where('rating', $rating))
            ->when($withPhotos, fn (Builder $inner) => $inner->whereHas('photos'));
        if ($sort !== 'newest') {
            $query->orderBy('rating', $sort === 'highest' ? 'desc' : 'asc');
        }

        return $query->orderByDesc('published_at')->orderByDesc('id')->paginate($perPage, page: max(1, $page));
    }

    /**
     * @param  iterable<Review>  $reviews
     * @return list<ReviewView>
     */
    public function present(iterable $reviews): array
    {
        $reviews = Collection::make($reviews);
        $media = $this->media->find(array_values($reviews->flatMap(fn (Review $review): array => $review->photos->pluck('media_id')->all())->unique()->all()));

        return array_values($reviews->map(function (Review $review) use ($media): array {
            $photos = [];
            foreach ($review->photos as $photo) {
                $data = $media[$photo->media_id] ?? null;
                if ($data !== null) {
                    $photos[] = ['id' => $data->id, 'url' => $data->urlFor(1600), 'thumb_url' => $data->urlFor(160), 'width' => $data->width, 'height' => $data->height];
                }
            }

            return [
                'id' => $review->id,
                'author' => self::author($review),
                'rating' => $review->rating,
                'title' => $review->title,
                'body' => $review->body,
                'fit' => $review->fit,
                'variant_label' => $review->purchase->variant_label,
                'photos' => $photos,
                'reply' => $review->reply === null ? null : ['body' => $review->reply, 'replied_at' => StoreClock::iso($review->replied_at)],
                'published_at' => StoreClock::iso($review->published_at),
            ];
        })->all());
    }

    /**
     * Dòng đơn khách đã nhận, còn đánh giá được mà chưa đánh giá.
     *
     * @return list<array<string, mixed>>
     */
    public function pending(int $customerId): array
    {
        return $this->items(Purchase::query()->where('customer_id', $customerId)->whereDoesntHave('review')
            ->where('delivered_at', '>', now()->subDays($this->settings->reviewWindowDays()))
            ->orderByDesc('delivered_at')->orderByDesc('id')->limit(self::ACCOUNT_LIMIT)->get());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function mine(int $customerId): array
    {
        return $this->items(Purchase::query()->where('customer_id', $customerId)->whereHas('review')
            ->orderByDesc('delivered_at')->orderByDesc('id')->limit(self::ACCOUNT_LIMIT)->get());
    }

    /**
     * Các dòng của đơn theo token trong tin mời, kèm đánh giá đã viết.
     *
     * @return list<array<string, mixed>>
     */
    public function invitation(string $token): array
    {
        return $token === '' ? [] : $this->items(Purchase::query()->where('invite_token', $token)->orderBy('id')->get());
    }

    /**
     * Đánh giá của chính khách: thêm trạng thái, hạn sửa.
     *
     * @return array<string, mixed>
     */
    public function own(Review $review): array
    {
        return [
            ...$this->present([$review->loadMissing(['purchase', 'photos'])])[0],
            'purchase_id' => $review->purchase_id,
            'anonymous' => $review->anonymous,
            'status' => $review->status,
            'can_edit' => $this->writer->canEdit($review),
            'created_at' => StoreClock::iso($review->created_at),
        ];
    }

    public static function author(Review $review): string
    {
        return match (true) {
            $review->anonymous => __('vani-product-reviews::storefront.anonymous'),
            default => $review->display_name ?? __('vani-product-reviews::storefront.customer'),
        };
    }

    /**
     * @param  Collection<int, Purchase>  $purchases
     * @return list<array<string, mixed>>
     */
    private function items(Collection $purchases): array
    {
        $purchases->load(['review.photos']);
        $cards = [];
        foreach (array_chunk(array_values(array_unique($purchases->pluck('product_id')->all())), ProductCards::MAX_IDS) as $productIds) {
            foreach ($this->cards->forIds($productIds, App::getLocale()) as $card) {
                $cards[(int) $card['id']] = $card;
            }
        }

        return array_values($purchases->map(fn (Purchase $purchase): array => [
            'purchase_id' => $purchase->id,
            'order_number' => $purchase->order_number,
            'product_name' => $cards[$purchase->product_id]['name'] ?? $purchase->product_name,
            'product' => $cards[$purchase->product_id] ?? null,
            'variant_label' => $purchase->variant_label,
            'delivered_at' => StoreClock::iso($purchase->delivered_at),
            'can_review' => $purchase->review === null && $this->writer->canReview($purchase),
            'review' => $purchase->review === null ? null : $this->own($purchase->review->setRelation('purchase', $purchase->withoutRelations())),
        ])->all());
    }
}
