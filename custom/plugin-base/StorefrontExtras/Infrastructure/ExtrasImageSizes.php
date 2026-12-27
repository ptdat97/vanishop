<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Catalog\Contracts\Data\ImageSize;
use Modules\Catalog\Contracts\ImageSizeProvider;

final class ExtrasImageSizes implements ImageSizeProvider
{
    public const array HERO = ['storefront-extras.hero.small', 'storefront-extras.hero.medium', 'storefront-extras.hero.large'];

    /** Ảnh hết chiều ngang màn hình: thêm một cỡ lớn cho màn hình rộng. */
    public const array COVER = [...self::HERO, 'storefront-extras.cover.large'];

    public const array BANNER = ['storefront-extras.banner.small', 'storefront-extras.banner.large'];

    public const array CATEGORY = ['storefront-extras.category.small', 'storefront-extras.category.large'];

    public const array COLLECTION = ['storefront-extras.collection.small', 'storefront-extras.collection.large'];

    public const array CARD = ['storefront-extras.card.small', 'storefront-extras.card.medium', 'storefront-extras.card.large'];

    public const array CONTENT = ['storefront-extras.content.small', 'storefront-extras.content.large'];

    public function sizes(): array
    {
        $groups = [
            ['hero', self::HERO, [[480, null], [768, null], [1536, null]]],
            ['cover', array_slice(self::COVER, -1), [[2400, null]]],
            ['banner', self::BANNER, [[640, null], [1280, null]]],
            ['category', self::CATEGORY, [[320, 240], [640, 480]]],
            ['collection', self::COLLECTION, [[480, 600], [960, 1200]]],
            ['card', self::CARD, [[240, null], [480, null], [768, null]]],
            ['content', self::CONTENT, [[480, null], [960, null]]],
        ];

        $sizes = [];
        foreach ($groups as [$label, $names, $dimensions]) {
            foreach ($names as $index => $name) {
                [$width, $height] = $dimensions[$index];
                $sizes[] = new ImageSize($name, __("vani-storefront-extras::texts.image_sizes.{$label}", ['width' => $width]), $width, $height, crop: $height !== null);
            }
        }

        return $sizes;
    }
}
