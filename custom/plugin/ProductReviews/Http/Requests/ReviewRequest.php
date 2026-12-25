<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Plugin\ProductReviews\Infrastructure\ReviewSettings;
use Plugin\ProductReviews\Persistence\Review;

/**
 * Viết đánh giá (`POST x/vani-product-reviews/reviews`) hoặc sửa (`PATCH …/reviews/{id}`, chỉ gửi trường cần đổi). Kèm ảnh thì
 * gửi multipart; PHP chỉ đọc multipart của POST nên sửa kèm ảnh gửi POST với `_method=PATCH`.
 */
final class ReviewRequest extends FormRequest
{
    /** Dung lượng mỗi ảnh (KB). */
    public const int PHOTO_KB = 8 * 1024;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(ReviewSettings $settings): array
    {
        $creating = $this->isMethod('POST');
        $required = $creating ? ['required'] : ['sometimes', 'required'];

        return [
            ...($creating ? ['purchase_id' => ['required', 'integer', 'min:1']] : ['remove_photos' => ['nullable', 'array', 'max:20'], 'remove_photos.*' => ['integer']]),
            'token' => ['nullable', 'string', 'max:64'],
            'rating' => [...$required, 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => [...$required, 'string', 'min:10', 'max:2000'],
            ...($settings->asksFit() ? ['fit' => ['nullable', Rule::in(Review::FITS)]] : []),
            'anonymous' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:'.$settings->maxPhotos()],
            'photos.*' => [File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(min(self::PHOTO_KB, (int) config('vanishop.media.max_upload_kb', self::PHOTO_KB)))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required' => __('vani-product-reviews::storefront.rating_required'),
            'body.required' => __('vani-product-reviews::storefront.body_length'),
            'body.min' => __('vani-product-reviews::storefront.body_length'),
            'body.max' => __('vani-product-reviews::storefront.body_length'),
            'photos.max' => __('vani-product-reviews::storefront.too_many_photos', ['max' => app(ReviewSettings::class)->maxPhotos()]),
            'photos.*' => __('vani-product-reviews::storefront.photo_invalid'),
        ];
    }

    /**
     * Chỉ gồm trường khách gửi, để sửa một phần không xoá phần còn lại.
     *
     * @return array{rating?: int, title?: string|null, body?: string, fit?: string|null, anonymous?: bool}
     */
    public function review(): array
    {
        $input = [];
        foreach ($this->safe()->only(['rating', 'title', 'body', 'fit', 'anonymous']) as $key => $value) {
            $input[$key] = match ($key) {
                'rating' => (int) $value,
                'anonymous' => (bool) $value,
                'body' => (string) $value,
                default => $value === null || $value === '' ? null : (string) $value,
            };
        }

        return $input;
    }

    /**
     * @return list<UploadedFile>
     */
    public function photos(): array
    {
        return array_values((array) ($this->validated('photos') ?? []));
    }

    /**
     * @return list<int>
     */
    public function removedPhotos(): array
    {
        return array_values(array_map('intval', (array) ($this->validated('remove_photos') ?? [])));
    }
}
