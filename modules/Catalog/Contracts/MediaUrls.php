<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

use Modules\Shared\Contracts\PluginApi;

/**
 * Service contract (0.3.69, ADR-037 — `vani_image()`): URL ảnh của Thư viện ảnh theo id, chọn bản thu nhỏ rộng ≥ $width
 * (không có thì ảnh gốc). Lưu id, tra URL lúc hiển thị — URL bản thu nhỏ đổi khi đổi định dạng/disk/kích thước.
 *
 * 0.5.144: "ảnh gốc" là bản đã xử lý trong cache (thu vừa khung `vanishop.media.cache.original`, mặc định 4160 × 6240,
 * nén, bỏ EXIF) — không bao giờ là file tải lên trên disk. Video vẫn là file gốc (không thu nhỏ được).
 *
 * 0.3.87: `$size` nhận thêm **tên** kích thước (plugin khai báo qua `ImageSizeProvider`, vd. `lookbook.cover`); `$group`
 * `product` = cắt theo tỉ lệ ảnh sản phẩm (Admin → Thư viện ảnh → Kích thước ảnh, mặc định 2:3).
 */
#[PluginApi]
interface MediaUrls
{
    /**
     * null khi id không tồn tại.
     */
    public function url(int $mediaId, int|string|null $size = null, ?string $group = null): ?string;

    /**
     * Batch cho danh sách (một truy vấn).
     *
     * @param  list<int>  $mediaIds
     * @return array<int, string> id => URL (id không tồn tại thì không có mặt)
     */
    public function urls(array $mediaIds, int|string|null $size = null, ?string $group = null): array;

    /**
     * Ảnh theo id; id null hoặc không tồn tại → ảnh thay thế cấu hình ở `core`/`storefront.placeholder_image`;
     * null khi chưa cấu hình ảnh thay thế (theme tự vẽ khung trống).
     */
    public function image(?int $mediaId, int|string|null $size = null, ?string $group = null): ?string;

    /**
     * Giá trị `srcset` (0.3.87) cho thẻ `<img>`; rỗng khi id không tồn tại hoặc ảnh không có bản thu nhỏ.
     */
    public function srcset(?int $mediaId, ?string $group = null): string;

    /**
     * Lấy các preset thu nhỏ có tên cho ID hoặc URL cache của thư viện, dùng bản lớn nhất cho URL mặc định.
     * Giữ khoá đầu vào và bỏ ảnh không có preset phù hợp.
     *
     * @param  array<int|string, int|string>  $images
     * @param  list<string>  $presets
     * @return array<int|string, array{url: string, srcset: string, width: int, height: int}>
     */
    public function resized(array $images, array $presets): array;

    /**
     * Tỉ lệ khung ảnh sản phẩm [rộng, cao] (0.3.87, mặc định [2, 3]) cho theme dựng khung không nhảy; null = giữ tỉ lệ gốc.
     *
     * @return array{int, int}|null
     */
    public function productRatio(): ?array;

    /**
     * Ảnh poster của video theo id (0.5.98, L24 — trình duyệt chụp khung hình khi tải video lên); null khi id không phải
     * video hoặc video chưa có poster.
     */
    public function poster(int $videoMediaId, int|string|null $size = null, ?string $group = null): ?string;
}
