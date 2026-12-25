<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\Data\MediaData;
use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract: plugin lưu ảnh do khách gửi (vd. ảnh trong đánh giá) bằng đường ảnh của Core — chống trùng, thu nhỏ, bỏ
 * EXIF/GPS khi phục vụ. Ảnh nằm ở thư mục hệ thống theo plugin, không hiện trong Thư viện ảnh của Admin.
 *
 * Plugin lưu `id`, khai nơi đang dùng bằng `MediaDirectory::syncUsages()`. Không gọi trong transaction DB: file không quay
 * lui được theo transaction.
 */
#[PluginApi]
interface MediaUploads
{
    /**
     * Nhận JPEG, PNG, WebP trong giới hạn dung lượng ảnh của Core. Trùng nội dung với ảnh đã có → trả ảnh đó.
     *
     * @param  string  $source  id plugin, vd. `vani.product-reviews`
     *
     * @throws ValidationException loại file hoặc dung lượng không hợp lệ (khoá lỗi `file`)
     */
    public function store(UploadedFile $file, string $source): MediaData;

    /**
     * Xoá ảnh đã lưu qua `store()` khi không còn nơi dùng (gỡ ghi nhận dùng trước). Ảnh còn dùng, ảnh của thư viện, id không
     * tồn tại: bỏ qua.
     */
    public function discard(int $mediaId): void;
}
