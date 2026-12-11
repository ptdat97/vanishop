<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Media;

use Modules\Catalog\Contracts\Data\ImageSize;
use Modules\Catalog\Contracts\ImageSizeProvider;

/**
 * Kích thước ảnh có tên của Core Catalog — nhân viên chỉnh rộng/cao/cắt khung ở Admin → Thư viện ảnh → Kích thước ảnh.
 * `catalog.option_image`: nhãn ảnh của loại tuỳ chọn kiểu ảnh ở bộ chọn biến thể (ô 48×64 → ảnh 2× cắt khung 96×128).
 */
final class CatalogImageSizes implements ImageSizeProvider
{
    public const string OPTION_IMAGE = 'catalog.option_image';

    public function sizes(): array
    {
        return [new ImageSize(self::OPTION_IMAGE, __('catalog::texts.image_sizes.option_image'), 96, 128, crop: true)];
    }
}
