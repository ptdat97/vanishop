<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use Modules\Customer\Contracts\Customers;
use Modules\Ordering\Contracts\OrderReader;
use Plugin\ProductReviews\Persistence\Purchase;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\Persistence\ReviewEvent;
use Throwable;

/**
 * Khách viết và sửa đánh giá (đặc tả §3.2). Quyền trên dòng đơn đã được kiểm trước khi gọi.
 *
 * @phpstan-type ReviewInput array{rating?: int, title?: string|null, body?: string, fit?: string|null, anonymous?: bool}
 */
final class ReviewWriter
{
    public function __construct(
        private readonly ProductSummaries $summaries,
        private readonly ReviewPhotos $photos,
        private readonly ReviewSettings $settings,
        private readonly Customers $customers,
        private readonly OrderReader $orders,
    ) {}

    /**
     * @param  ReviewInput  $input
     * @param  list<UploadedFile>  $files
     *
     * @throws ReviewRejected|ValidationException
     */
    public function submit(Purchase $purchase, array $input, array $files): Review
    {
        if ($purchase->review()->exists()) {
            throw new ReviewRejected(ReviewRejected::ALREADY_REVIEWED);
        }
        if (! $this->canReview($purchase)) {
            throw new ReviewRejected(ReviewRejected::REVIEW_CLOSED);
        }
        $this->assertPhotoCount(count($files));
        $locale = App::getLocale();
        $name = $this->displayName($purchase, $locale);
        $mediaIds = $this->photos->store($files);

        try {
            return $this->summaries->change($purchase->product_id, function () use ($purchase, $input, $locale, $name, $mediaIds): Review {
                $review = new Review([
                    ...$input, 'purchase_id' => $purchase->id, 'product_id' => $purchase->product_id, 'variant_id' => $purchase->variant_id,
                    'customer_id' => $purchase->customer_id, 'display_name' => $name, 'locale' => $locale,
                ]);
                $this->moderate($review);
                $review->save();
                $this->photos->attach($review, $mediaIds);

                return $review;
            });
        } catch (Throwable $e) {
            $this->photos->discard($mediaIds);
            // Bấm gửi hai lần cùng lúc: lần sau vướng khoá duy nhất của dòng đơn.
            throw $e instanceof UniqueConstraintViolationException ? new ReviewRejected(ReviewRejected::ALREADY_REVIEWED) : $e;
        }
    }

    /**
     * @param  ReviewInput  $input
     * @param  list<UploadedFile>  $files  ảnh thêm
     * @param  list<int>  $removePhotos  media id ảnh bỏ
     *
     * @throws ReviewRejected|ValidationException
     */
    public function edit(Review $review, array $input, array $files, array $removePhotos): Review
    {
        if (! $this->canEdit($review)) {
            throw new ReviewRejected(ReviewRejected::EDIT_CLOSED);
        }
        $this->assertPhotoCount(count(array_diff($this->photos->idsOf($review), $removePhotos)) + count($files));
        $mediaIds = $this->photos->store($files);

        try {
            [$review, $dropped] = $this->summaries->change($review->product_id, function () use ($review, $input, $mediaIds, $removePhotos): array {
                $current = Review::query()->lockForUpdate()->findOrFail($review->id);
                $current->fill([...$input, 'edited_at' => now()]);
                $this->moderate($current);
                $current->save();
                ReviewEvent::query()->create(['review_id' => $current->id, 'action' => 'edited']);

                return [$current, $this->photos->attach($current, array_values(array_unique([...array_diff($this->photos->idsOf($current), $removePhotos), ...$mediaIds])))];
            });
        } catch (Throwable $e) {
            $this->photos->discard($mediaIds);
            throw $e;
        }
        $this->photos->discard($dropped);

        return $review;
    }

    public function canReview(Purchase $purchase): bool
    {
        return $purchase->delivered_at->copy()->addDays($this->settings->reviewWindowDays())->isFuture();
    }

    public function canEdit(Review $review): bool
    {
        return $review->created_at->copy()->addDays($this->settings->editDays())->isFuture();
    }

    /**
     * Trạng thái sau khi khách gửi hoặc sửa. Đánh giá nhân viên đã từ chối hoặc ẩn luôn phải duyệt lại.
     */
    private function moderate(Review $review): void
    {
        $stopped = in_array($review->status, [Review::REJECTED, Review::HIDDEN], true);
        if ($this->settings->manual() || $stopped || $this->settings->blocks($review->title."\n".$review->body)) {
            $review->fill(['status' => Review::PENDING, 'reject_reason' => null]);

            return;
        }
        $review->fill(['status' => Review::PUBLISHED, 'published_at' => $review->published_at ?? now()]);
    }

    private function displayName(Purchase $purchase, string $locale): ?string
    {
        $name = $purchase->customer_id === null ? null : $this->customers->find($purchase->customer_id)?->fullName;

        return DisplayName::of($name ?? $this->orders->find($purchase->order_id)?->recipient['full_name'] ?? null, $locale);
    }

    private function assertPhotoCount(int $count): void
    {
        $max = $this->settings->maxPhotos();
        if ($count > $max) {
            throw ValidationException::withMessages(['photos' => __('vani-product-reviews::storefront.too_many_photos', ['max' => $max])]);
        }
    }
}
