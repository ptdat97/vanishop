<?php

declare(strict_types=1);

namespace Modules\Catalog\Testing;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUploads;

/**
 * Contract test cho MediaUploads: nhận đúng loại ảnh, chống trùng, chỉ xoá ảnh không còn nơi dùng.
 */
final class MediaUploadsContract
{
    /**
     * @param  Closure(): MediaUploads  $uploads
     */
    public static function define(string $label, Closure $uploads): void
    {
        describe("MediaUploads contract: {$label}", function () use ($uploads): void {
            beforeEach(fn () => Storage::fake((string) config('vanishop.media.disk', 'public')));

            it('lưu ảnh hợp lệ, trùng nội dung thì trả ảnh đã có', function () use ($uploads): void {
                $file = UploadedFile::fake()->image('ao.jpg', 300, 400);
                $media = $uploads()->store($file, 'acme.reviews');

                expect([$media->width, $media->height, $media->isVideo()])->toBe([300, 400, false])
                    ->and($media->url)->not->toBe('')
                    ->and($uploads()->store($file, 'acme.reviews')->id)->toBe($media->id);
            });

            it('từ chối file không phải ảnh và ảnh quá dung lượng', function () use ($uploads): void {
                config(['vanishop.media.max_upload_kb' => 50]);

                expect(fn () => $uploads()->store(UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 'acme.reviews'))->toThrow(ValidationException::class)
                    ->and(fn () => $uploads()->store(UploadedFile::fake()->image('to.jpg')->size(51), 'acme.reviews'))->toThrow(ValidationException::class);
            });

            it('discard giữ ảnh đang dùng, xoá khi không còn nơi dùng, gọi lại không lỗi', function () use ($uploads): void {
                $directory = app(MediaDirectory::class);
                $id = $uploads()->store(UploadedFile::fake()->image('ao.jpg', 310, 410), 'acme.reviews')->id;
                $directory->syncUsages('acme.review', 1, 'photos', [$id]);
                $uploads()->discard($id);
                app()->forgetScopedInstances();
                expect(app(MediaDirectory::class)->find([$id]))->toHaveKey($id);

                $directory->releaseUsages('acme.review', 1);
                $uploads()->discard($id);
                $uploads()->discard($id);
                app()->forgetScopedInstances();
                expect(app(MediaDirectory::class)->find([$id]))->toBe([]);
            });
        });
    }
}
