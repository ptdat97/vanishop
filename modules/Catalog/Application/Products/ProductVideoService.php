<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Video;
use Modules\Identity\Contracts\AuditLogger;

/**
 * Video của sản phẩm — phỏng theo Video của Vanilo (MIT, xem modules/Catalog/NOTICE). Một video (driver + reference)
 * dùng lại được cho nhiều sản phẩm; gỡ khỏi sản phẩm cuối cùng thì xoá video.
 */
final class ProductVideoService
{
    public const int MAX_VIDEOS_PER_PRODUCT = 10;

    public function __construct(
        private readonly VideoDrivers $drivers,
        private readonly AuditLogger $audit,
    ) {}

    public function add(Product $product, string $driverCode, string $input, ?string $title = null): Video
    {
        $driver = $this->drivers->find($driverCode);
        if ($driver === null) {
            throw ValidationException::withMessages(['driver' => __('catalog::messages.video_driver_unavailable')]);
        }
        $reference = $driver->reference(trim($input));
        if ($reference === null) {
            throw ValidationException::withMessages(['url' => __('catalog::messages.video_reference_invalid', ['hint' => $driver->inputHint()])]);
        }
        if ($product->videos()->count() >= self::MAX_VIDEOS_PER_PRODUCT) {
            throw ValidationException::withMessages(['url' => __('catalog::messages.too_many_videos', ['max' => self::MAX_VIDEOS_PER_PRODUCT])]);
        }

        return DB::transaction(function () use ($product, $driver, $reference, $title): Video {
            $video = Video::query()->firstOrCreate(['driver' => $driver->code(), 'reference' => $reference]);
            if ($product->videos()->whereKey($video->id)->exists()) {
                throw ValidationException::withMessages(['url' => __('catalog::messages.video_already_added')]);
            }
            if (filled($title)) {
                $video->update(['title' => $title]);
            }
            $product->videos()->attach($video->id, ['position' => (int) DB::table('product_video')->where('product_id', $product->id)->max('position') + 1]);
            $this->audit->record('catalog.product.video_added', 'product', $product->id, ['driver' => $video->driver, 'reference' => $video->reference]);

            return $video;
        });
    }

    public function remove(Product $product, Video $video): void
    {
        DB::transaction(function () use ($product, $video): void {
            $product->videos()->detach($video->id);
            if ($video->products()->doesntExist()) {
                $video->delete();
            }
            $this->audit->record('catalog.product.video_removed', 'product', $product->id, ['video_id' => $video->id]);
        });
    }

    /**
     * @param  list<int>  $videoIds  thứ tự mới
     */
    public function reorder(Product $product, array $videoIds): void
    {
        DB::transaction(function () use ($product, $videoIds): void {
            $current = DB::table('product_video')->where('product_id', $product->id)->pluck('video_id')->map(fn (mixed $id): int => (int) $id)->all();
            if (array_diff($videoIds, $current) !== [] || count(array_unique($videoIds)) !== count($current)) {
                throw ValidationException::withMessages(['business' => __('catalog::messages.video_order_invalid')]);
            }
            foreach ($videoIds as $position => $videoId) {
                $product->videos()->updateExistingPivot($videoId, ['position' => $position]);
            }
            $this->audit->record('catalog.product.videos_reordered', 'product', $product->id, []);
        });
    }
}
