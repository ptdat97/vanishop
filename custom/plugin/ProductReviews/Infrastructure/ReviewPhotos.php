<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUploads;
use Plugin\ProductReviews\Persistence\Photo;
use Plugin\ProductReviews\Persistence\Review;
use Plugin\ProductReviews\ProductReviewsServiceProvider;
use Throwable;

/**
 * Ảnh của đánh giá: file nằm trong đường ảnh của Core (MediaUploads), plugin giữ thứ tự và khai nơi đang dùng.
 * `store`, `discard` đụng file nên gọi ngoài giao dịch DB; `attach`, `detach` gọi trong giao dịch.
 */
final class ReviewPhotos
{
    public const string OWNER = 'vani.product-reviews.review';

    public function __construct(private readonly MediaUploads $uploads, private readonly MediaDirectory $directory) {}

    /**
     * @param  list<UploadedFile>  $files
     * @return list<int> media id; ảnh trùng nhau chỉ tính một
     */
    public function store(array $files): array
    {
        $ids = [];
        try {
            foreach ($files as $file) {
                $ids[] = $this->uploads->store($file, ProductReviewsServiceProvider::ID)->id;
            }
        } catch (Throwable $e) {
            $this->discard($ids);
            throw $e instanceof ValidationException ? ValidationException::withMessages(['photos' => $e->validator->errors()->first()]) : $e;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Đặt lại danh sách ảnh của đánh giá.
     *
     * @param  list<int>  $mediaIds
     * @return list<int> media id vừa bỏ, đưa vào `discard()` sau khi giao dịch xong
     */
    public function attach(Review $review, array $mediaIds): array
    {
        $before = $this->idsOf($review);
        Photo::query()->where('review_id', $review->id)->delete();
        foreach ($mediaIds as $position => $mediaId) {
            Photo::query()->create(['review_id' => $review->id, 'media_id' => $mediaId, 'position' => $position]);
        }
        $this->directory->syncUsages(self::OWNER, $review->id, 'photos', $mediaIds);

        return array_values(array_diff($before, $mediaIds));
    }

    /**
     * @return list<int>
     */
    public function idsOf(Review $review): array
    {
        return array_values(Photo::query()->where('review_id', $review->id)->orderBy('position')->pluck('media_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /**
     * @param  list<int>  $mediaIds
     */
    public function discard(array $mediaIds): void
    {
        foreach ($mediaIds as $mediaId) {
            $this->uploads->discard($mediaId);
        }
    }
}
