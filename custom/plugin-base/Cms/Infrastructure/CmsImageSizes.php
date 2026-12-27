<?php

declare(strict_types=1);

namespace Plugin\Cms\Infrastructure;

use Modules\Catalog\Contracts\Data\ImageSize;
use Modules\Catalog\Contracts\ImageSizeProvider;

final class CmsImageSizes implements ImageSizeProvider
{
    public const string POST_COVER = 'cms.post_cover';

    public function sizes(): array
    {
        return [
            new ImageSize(self::POST_COVER, __('vani-cms::texts.image_sizes.post_cover'), 1600),
        ];
    }
}
