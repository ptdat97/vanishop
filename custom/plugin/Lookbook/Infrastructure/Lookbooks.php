<?php

declare(strict_types=1);

namespace Plugin\Lookbook\Infrastructure;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\StoreLocale;
use Plugin\Lookbook\Persistence\Lookbook;
use Plugin\Lookbook\Persistence\LookbookImage;

/**
 * Lưu/xoá lookbook (đặc tả §3.2, §8): slug trống → sinh từ tên ngôn ngữ mặc định; ảnh từ Thư viện ảnh (khai báo đang
 * dùng để thư viện không cho xoá); xoá lookbook thì bỏ khai báo.
 */
final class Lookbooks
{
    public const string OWNER = 'plg.lookbook';

    public const int MAX_IMAGES = 60;

    public const int MAX_PRODUCTS_PER_IMAGE = 6;

    public function __construct(private readonly MediaDirectory $media) {}

    /**
     * @param  array{lock_version?: ?int, slug?: ?string, translations: array<string, array<string, ?string>>, cover_media_id?: ?int, cover_mobile_media_id?: ?int, category_id?: ?int, position?: ?int, active?: bool, images?: list<array{media_id: int, alt?: array<string, ?string>, product_ids?: list<int>}>}  $data
     */
    public function save(?Lookbook $lookbook, array $data): Lookbook
    {
        $default = StoreLocale::default();
        $translations = [];
        foreach (StoreLocale::supported() as $locale) {
            $values = array_map(fn (?string $value): ?string => $value === null || trim($value) === '' ? null : trim($value), (array) ($data['translations'][$locale] ?? []));
            if (isset($values['description']) && str_starts_with(ltrim($values['description']), '<')) {
                $values['description'] = RichText::sanitize($values['description']);
            }
            $translations[$locale] = array_intersect_key($values, array_flip(['name', 'description', 'meta_title', 'meta_description']));
        }
        if (($translations[$default]['name'] ?? null) === null) {
            throw ValidationException::withMessages(["translations.{$default}.name" => __('vani-lookbook::texts.lookbooks.name_default_language_required')]);
        }

        $slug = Str::slug((string) (($data['slug'] ?? '') ?: $translations[$default]['name']));
        if ($slug === '' || Lookbook::query()->where('slug', $slug)->when($lookbook !== null, fn (Builder $query) => $query->whereKeyNot($lookbook->id))->exists()) {
            throw ValidationException::withMessages(['slug' => __('vani-lookbook::texts.lookbooks.path_empty_already_used_another')]);
        }

        $images = array_values(array_filter($data['images'] ?? [], fn (array $image): bool => $image['media_id'] > 0));
        if (count($images) > self::MAX_IMAGES) {
            throw ValidationException::withMessages(['images' => __('vani-lookbook::texts.lookbooks.most').self::MAX_IMAGES.__('vani-lookbook::texts.lookbooks.photos')]);
        }
        $cover = isset($data['cover_media_id']) ? (int) $data['cover_media_id'] : null;
        $mobile = isset($data['cover_mobile_media_id']) ? (int) $data['cover_mobile_media_id'] : null;
        $mediaIds = array_values(array_unique([...array_map(fn (array $image): int => (int) $image['media_id'], $images), ...array_filter([$cover])]));
        $idsToFind = $mobile === null ? $mediaIds : array_values(array_unique([...$mediaIds, $mobile]));
        $found = $idsToFind === [] ? [] : $this->media->find($idsToFind);
        if ($mobile !== null && ! str_starts_with($found[$mobile]->mimeType ?? '', 'image/')) {
            throw ValidationException::withMessages(['cover_mobile_media_id' => __('storefront::texts.page_blocks.choose_image')]);
        }
        if ($mobile !== null && ! str_starts_with($found[$cover]->mimeType ?? '', 'image/')) {
            throw ValidationException::withMessages(['cover_media_id' => __('storefront::texts.page_blocks.choose_image')]);
        }
        if (array_diff($mediaIds, array_keys($found)) !== []) {
            throw ValidationException::withMessages(['images' => __('vani-lookbook::texts.lookbooks.some_images_no_longer_media')]);
        }

        return DB::transaction(function () use ($lookbook, $data, $translations, $slug, $images, $cover, $mobile): Lookbook {
            if ($lookbook !== null) {
                // Tăng phiên bản có điều kiện: hai người lưu cùng lúc → chỉ một người thành công.
                $updated = Lookbook::query()->whereKey($lookbook->id)->where('lock_version', (int) ($data['lock_version'] ?? -1))->increment('lock_version');
                if ($updated === 0) {
                    throw ValidationException::withMessages(['lock_version' => __('vani-lookbook::texts.lookbooks.lookbook_was_updated_someone_else')]);
                }
                $lookbook->lock_version = (int) $data['lock_version'] + 1;
                $lookbook->syncOriginalAttribute('lock_version');
            }
            $lookbook ??= new Lookbook;
            $lookbook->fill([
                'slug' => $slug, 'translations' => $translations, 'cover_media_id' => $cover, 'cover_mobile_media_id' => $mobile,
                'category_id' => isset($data['category_id']) && (int) $data['category_id'] > 0 ? (int) $data['category_id'] : null,
                'position' => (int) ($data['position'] ?? 0), 'active' => (bool) ($data['active'] ?? false),
            ])->save();

            $existingImages = $lookbook->images()->pluck('product_ids', 'media_id');
            $lookbook->images()->delete();
            foreach ($images as $position => $image) {
                $alt = array_filter(array_map(fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 200) : null, (array) ($image['alt'] ?? [])));
                $productIds = array_values(array_unique(array_map('intval', $image['product_ids'] ?? $existingImages->get($image['media_id']) ?? [])));
                LookbookImage::query()->create([
                    'lookbook_id' => $lookbook->id, 'media_id' => (int) $image['media_id'],
                    'alt' => $alt === [] ? null : $alt, 'position' => $position,
                    'product_ids' => $productIds === [] ? null : $productIds,
                ]);
            }

            $this->media->syncUsages(self::OWNER, $lookbook->id, 'gallery', array_map(fn (array $image): int => (int) $image['media_id'], $images));
            $this->media->syncUsages(self::OWNER, $lookbook->id, 'cover', array_values(array_filter([$cover, $mobile])));
            $ids = array_merge(...array_map(fn (array $fields): array => RichText::mediaIds($fields['description'] ?? ''), array_values($translations)));
            $this->media->syncUsages(self::OWNER, $lookbook->id, 'rich-text', $ids);

            return $lookbook->refresh();
        });
    }

    public function delete(Lookbook $lookbook): void
    {
        DB::transaction(function () use ($lookbook): void {
            $lookbook->delete();
            $this->media->releaseUsages(self::OWNER, $lookbook->id);
        });
    }
}
