<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Modules\Customer\Contracts\Data\PersonalDataEntry;
use Modules\Customer\Contracts\PersonalDataProvider;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\ProductReviewsServiceProvider;

/**
 * Đánh giá của khách trong bản sao dữ liệu cá nhân, kể cả đánh giá chưa đăng; lý do từ chối là ghi chú nội bộ nên không có.
 */
final class ReviewsPersonalData implements PersonalDataProvider
{
    public function code(): string
    {
        return ProductReviewsServiceProvider::ID;
    }

    public function label(): string
    {
        return __('vani-product-reviews::storefront.title');
    }

    public function entries(int $customerId): array
    {
        return array_values(Review::query()->with('purchase')->withCount('photos')->where('customer_id', $customerId)->orderBy('id')->get()
            ->map(fn (Review $review): PersonalDataEntry => PersonalDataEntry::of(
                trim($review->purchase->product_name.' '.$review->purchase->variant_label),
                [
                    __('vani-product-reviews::storefront.stars', ['count' => $review->rating]), $review->title, $review->body,
                    $review->fit === null ? null : __("vani-product-reviews::storefront.fit.{$review->fit}"),
                    $review->anonymous ? __('vani-product-reviews::storefront.anonymous') : $review->display_name,
                    $review->photos_count === 0 ? null : __('vani-product-reviews::storefront.photos').": {$review->photos_count}",
                    __("vani-product-reviews::storefront.status.{$review->status}"),
                    $review->reply === null ? null : __('vani-product-reviews::storefront.store_reply').": {$review->reply}",
                ],
                $review->created_at,
            ))->all());
    }
}
