<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Media;

use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\Mediable;

/**
 * Model ảnh đã đọc trong request (scoped), dùng chung cho `MediaUrls`, `MediaDirectory` và gallery của thẻ/trang sản phẩm:
 * cùng một ảnh hiện ở nhiều khối (Builder, CMS, thẻ sản phẩm) chỉ tra một lần, theo id hay theo checksum. Lưu/xoá ảnh thì
 * `forget()` (CatalogServiceProvider).
 */
final class MediaModels
{
    /** Quá số này thì bỏ hết rồi nhớ lại: tiến trình dài (sitemap, queue) duyệt cả catalog không giữ mọi ảnh trong bộ nhớ. */
    private const int MAX_LOADED = 2000;

    /** @var array<int, Media|null> null = đã tra, không có */
    private array $loaded = [];

    /** @var array<string, Media> */
    private array $byChecksum = [];

    /**
     * @param  list<int>  $ids
     * @return array<int, Media> theo id, bỏ id không có
     */
    public function get(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $missing = array_values(array_filter($ids, fn (int $id): bool => ! array_key_exists($id, $this->loaded)));
        if ($missing !== []) {
            if (count($this->loaded) + count($missing) > self::MAX_LOADED) {
                $this->forget();
                $missing = $ids;
            }
            $this->loaded += array_fill_keys($missing, null);
            foreach (Media::query()->whereKey($missing)->get() as $media) {
                $this->remember($media);
            }
        }

        return array_filter(array_intersect_key($this->loaded, array_flip($ids)));
    }

    /**
     * @param  list<string>  $checksums
     * @return array<string, Media> theo checksum, bỏ checksum không có
     */
    public function byChecksum(array $checksums): array
    {
        $checksums = array_values(array_unique($checksums));
        $missing = array_values(array_filter($checksums, fn (string $checksum): bool => ! isset($this->byChecksum[$checksum])));
        if ($missing !== []) {
            if (count($this->loaded) + count($missing) > self::MAX_LOADED) {
                $this->forget();
                $missing = $checksums;
            }
            foreach (Media::query()->whereIn('checksum', $missing)->get() as $media) {
                $this->remember($media);
            }
        }

        return array_intersect_key($this->byChecksum, array_flip($checksums));
    }

    /**
     * Gắn `media` (kèm `poster` của video) cho các mục gallery đã nạp — thay cho eager load `media.poster`.
     *
     * @param  iterable<Mediable>  $gallery
     */
    public function attach(iterable $gallery): void
    {
        $mediaIds = [];
        foreach ($gallery as $item) {
            $mediaIds[] = $item->media_id;
        }
        $media = $this->get($mediaIds);
        $posterIds = array_filter(array_map(fn (Media $item): ?int => $item->poster_media_id, $media));
        $posters = $posterIds === [] ? [] : $this->get(array_values($posterIds));

        foreach ($media as $item) {
            $item->setRelation('poster', $posters[$item->poster_media_id ?? 0] ?? null);
        }
        foreach ($gallery as $attachment) {
            $attachment->setRelation('media', $media[$attachment->media_id] ?? null);
        }
    }

    public function forget(): void
    {
        $this->loaded = [];
        $this->byChecksum = [];
    }

    private function remember(Media $media): void
    {
        // Đã nhớ theo id thì giữ instance cũ (có thể đã gắn `poster`).
        $media = $this->loaded[$media->id] ?? $media;
        $this->loaded[$media->id] = $media;
        $this->byChecksum[$media->checksum] = $media;
    }
}
