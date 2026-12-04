<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Media;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\Data\MediaData;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\Mediable;

/**
 * Nơi dùng ảnh của plugin ghi vào `mediables` như ảnh của Core, nên Thư viện ảnh đếm và chặn xoá giống nhau.
 */
final class EloquentMediaDirectory implements MediaDirectory
{
    public function __construct(private readonly ImageCache $cache, private readonly MediaModels $models) {}

    public function find(array $ids): array
    {
        $result = [];
        foreach ($this->models->get($ids) as $media) {
            $variants = [];
            foreach ($this->cache->variantsFor($media) as $size) {
                $variants[$size->width] = $media->url($size->width);
            }
            // Rộng × cao là của ảnh tại `url` (ảnh gốc đã thu vừa khung), để srcset mô tả đúng.
            [$width, $height] = $this->cache->originalDimensions($media) ?? [$media->width, $media->height];
            $result[$media->id] = new MediaData($media->id, $media->original_name, $width, $height, $this->cache->original($media), $variants, $media->mime_type);
        }

        return $result;
    }

    public function syncUsages(string $ownerType, int $ownerId, string $role, array $mediaIds): void
    {
        $existing = Media::query()->whereKey($mediaIds)->pluck('id')->all();
        $ordered = array_values(array_unique(array_filter($mediaIds, fn (int $id): bool => in_array($id, $existing, true))));

        DB::transaction(function () use ($ownerType, $ownerId, $role, $ordered): void {
            Mediable::query()->where(['mediable_type' => $ownerType, 'mediable_id' => $ownerId, 'role' => $role])->delete();
            foreach ($ordered as $position => $mediaId) {
                Mediable::query()->create(['media_id' => $mediaId, 'mediable_type' => $ownerType, 'mediable_id' => $ownerId, 'role' => $role, 'position' => $position]);
            }
        });
    }

    public function releaseUsages(string $ownerType, ?int $ownerId = null): void
    {
        Mediable::query()->where('mediable_type', $ownerType)->when($ownerId !== null, fn (Builder $query) => $query->where('mediable_id', $ownerId))->delete();
    }
}
