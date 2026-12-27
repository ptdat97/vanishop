<?php

declare(strict_types=1);

namespace Plugin\Lookbook\Infrastructure;

use Modules\Catalog\Contracts\Data\ImageSize;
use Modules\Catalog\Contracts\ImageSizeProvider;

/**
 * Kích thước ảnh riêng của lookbook (tham chiếu cho `ImageSizeProvider`, Core 0.3.87): ảnh bìa ở lưới lookbook cắt
 * khung dọc 2:3 cho đều nhau. Nhân viên chỉnh được ở Admin → Thư viện ảnh → Kích thước ảnh.
 */
final class LookbookImageSizes implements ImageSizeProvider
{
    public const string COVER = 'lookbook.cover';

    /** Ô ảnh có chữ phủ ở khối trang chủ: giữ tỉ lệ gốc, CSS cắt theo khung. */
    public const array TILE = ['lookbook.tile.small', 'lookbook.tile.medium', 'lookbook.tile.large'];

    public function sizes(): array
    {
        return [
            new ImageSize(self::COVER, __('vani-lookbook::texts.lookbook_image_sizes.lookbook_cover_image_grid'), 600, 900, crop: true),
            new ImageSize(self::TILE[0], __('vani-lookbook::texts.lookbook_image_sizes.tile', ['width' => 640]), 640),
            new ImageSize(self::TILE[1], __('vani-lookbook::texts.lookbook_image_sizes.tile', ['width' => 960]), 960),
            new ImageSize(self::TILE[2], __('vani-lookbook::texts.lookbook_image_sizes.tile', ['width' => 1280]), 1280),
        ];
    }
}
