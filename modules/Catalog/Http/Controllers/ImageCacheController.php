<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Application\AdminQueries;
use Modules\Catalog\Application\Media\ImageCache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Chỉ chạy khi file cache chưa có (có rồi thì web server trả file tĩnh): tạo bản thu nhỏ rồi trả về.
 * Kích thước/đuôi file không đúng hoặc ảnh không tồn tại → 404. Lỗi xử lý ảnh chuyển về file tải lên, trừ URL chỉ phục vụ bản thu nhỏ.
 */
final class ImageCacheController
{
    public function __construct(private readonly AdminQueries $queries) {}

    public function __invoke(string $shard, string $checksum, string $size, string $extension, ImageCache $cache, Request $request): BinaryFileResponse|RedirectResponse
    {
        abort_unless(str_starts_with($checksum, $shard), 404);
        $media = $this->queries->mediaByChecksum($checksum);
        abort_if($media === null, 404);

        try {
            $path = $cache->render($media, $size, $extension);
        } catch (Throwable $exception) {
            report($exception);
            abort_if($request->query('resized') === '1', 404);

            return redirect()->away($cache->sourceUrl($media));
        }
        abort_if($path === null, 404);

        return response()->file($path, [
            'Content-Type' => 'image/'.($extension === 'jpg' ? 'jpeg' : $extension),
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
