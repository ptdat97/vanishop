<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Infrastructure;

use Modules\Catalog\Contracts\Data\ImageSize;
use Modules\Catalog\Contracts\ImageSizeProvider;

final class StoreContentImageSizes implements ImageSizeProvider
{
    public const string BANNER_DESKTOP = 'store_contents.banner_desktop';

    public const string BANNER_MOBILE = 'store_contents.banner_mobile';

    public function sizes(): array
    {
        return [
            new ImageSize(self::BANNER_DESKTOP, __('vani-store-contents::texts.image_sizes.banner_desktop'), 1600),
            new ImageSize(self::BANNER_MOBILE, __('vani-store-contents::texts.image_sizes.banner_mobile'), 800),
        ];
    }
}
