<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\File;
use InvalidArgumentException;
use Modules\Catalog\Contracts\Data\MediaData;
use Modules\Catalog\Contracts\MediaDirectory;
use Modules\Catalog\Contracts\MediaUploads;
use Modules\Catalog\Persistence\Models\Media;

final class LibraryMediaUploads implements MediaUploads
{
    private const array TYPES = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(private readonly MediaLibrary $library, private readonly MediaDirectory $directory) {}

    public function store(UploadedFile $file, string $source): MediaData
    {
        if (preg_match('/^[a-z0-9]+([.-][a-z0-9]+)*$/', $source) !== 1) {
            throw new InvalidArgumentException("Nguồn ảnh không hợp lệ: {$source}");
        }
        Validator::make(['file' => $file], [
            'file' => ['required', File::image()->types(self::TYPES)->max((int) config('vanishop.media.max_upload_kb', 10 * 1024))],
        ])->validate();

        $media = $this->library->store($file, MediaLibrary::UPLOADS_FOLDER.$source);

        return $this->directory->find([$media->id])[$media->id];
    }

    public function discard(int $mediaId): void
    {
        $media = Media::query()->whereKey($mediaId)->whereDoesntHave('usages')->first();
        if ($media !== null && str_starts_with($media->folder, MediaLibrary::UPLOADS_FOLDER)) {
            $this->library->delete($media);
        }
    }
}
