<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Media;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Persistence\Models\Media;
use Modules\Catalog\Persistence\Models\Mediable;

/**
 * Lưu file ảnh/video (khử trùng lặp theo checksum) và gắn vào đối tượng theo vai trò. Ảnh thu nhỏ không tạo lúc tải lên mà
 * khi có request đầu tiên (ImageCache, public/cache).
 */
final class MediaLibrary
{
    /** Thư mục hệ thống chứa ảnh khách gửi qua plugin (MediaUploads); nhân viên không tạo được tên có `_`. */
    public const string UPLOADS_FOLDER = '_uploads/';

    public function __construct(
        private readonly string $disk,
        private readonly ImageCache $cache,
    ) {}

    /**
     * Ảnh trùng nội dung với ảnh đã có → trả ảnh cũ (giữ thư mục/tên của ảnh cũ). Riêng ảnh khách gửi mà nhân viên tải lại
     * thì chuyển sang thư mục của nhân viên: từ đó là ảnh của thư viện, `MediaUploads::discard()` không xoá nữa.
     */
    public function store(UploadedFile $file, string $folder = ''): Media
    {
        $checksum = hash_file('sha256', (string) $file->getRealPath());

        $existing = Media::query()->where('checksum', $checksum)->first();
        if ($existing !== null) {
            // Bản ghi còn nhưng file đã mất trên disk (mất volume, dọn nhầm): ghi lại đúng đường dẫn cũ — cùng checksum nên
            // cùng nội dung; ảnh thu nhỏ cũ vẫn khớp.
            $storage = Storage::disk($existing->disk);
            if (! $storage->exists($existing->path)) {
                $storage->putFileAs(dirname($existing->path), $file, basename($existing->path));
            }

            if (str_starts_with($existing->folder, self::UPLOADS_FOLDER) && ! str_starts_with($folder, self::UPLOADS_FOLDER)) {
                $existing->update(['folder' => $folder, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 255)]);
            }

            if ($existing->isVideo() && ($existing->width === null || $existing->height === null)) {
                $dimensions = VideoProbe::dimensions((string) $file->getRealPath(), $existing->mime_type);
                if ($dimensions !== null) {
                    $existing->update(['width' => $dimensions[0], 'height' => $dimensions[1]]);
                }
            }

            return $existing;
        }

        $mime = Media::normalizeMime((string) $file->getMimeType());
        // Ảnh: kích thước từ getimagesize; video: đọc kích thước từ metadata nếu có.
        $dimensions = str_starts_with($mime, 'video/')
            ? (VideoProbe::dimensions((string) $file->getRealPath(), $mime) ?? [null, null])
            : (@getimagesize((string) $file->getRealPath()) ?: [null, null]);
        $path = $file->storeAs('media/'.substr($checksum, 0, 2), $checksum.'.'.$file->extension(), $this->disk);

        return Media::query()->create([
            'disk' => $this->disk,
            'path' => $path,
            'folder' => $folder,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $mime,
            'size_bytes' => (int) $file->getSize(),
            'width' => $dimensions[0],
            'height' => $dimensions[1],
            'checksum' => $checksum,
        ]);
    }

    /**
     * Gắn một media duy nhất cho vai trò (thay thế media cũ cùng vai trò).
     */
    public function attachSingle(Model $owner, string $role, Media $media, ?string $alt = null): Mediable
    {
        return DB::transaction(function () use ($owner, $role, $media, $alt): Mediable {
            $owner->morphMany(Mediable::class, 'mediable')->where('role', $role)->delete();

            return $owner->morphMany(Mediable::class, 'mediable')->create([
                'media_id' => $media->id,
                'role' => $role,
                'position' => 0,
                'alt' => $alt,
            ]);
        });
    }

    public function detach(Model $owner, string $role): void
    {
        $owner->morphMany(Mediable::class, 'mediable')->where('role', $role)->delete();
    }

    /**
     * Xoá hẳn ảnh: bản ghi, file gốc, bản thu nhỏ trong cache. FK mediables (restrict) chặn xoá ảnh đang được dùng.
     */
    public function delete(Media $media): void
    {
        $media->delete();
        Storage::disk($media->disk)->delete($media->path);
        $this->cache->forget($media);
    }
}
