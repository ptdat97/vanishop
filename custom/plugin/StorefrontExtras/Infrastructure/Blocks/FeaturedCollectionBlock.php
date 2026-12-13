<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure\Blocks;

use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Catalog\Contracts\ContentImages;
use Modules\Catalog\Contracts\MediaUrls;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Shared\Contracts\RichText;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Storefront\Contracts\PrefetchesProductCards;
use Modules\Storefront\Contracts\StorefrontBlock;
use Modules\Storefront\Contracts\StorefrontBlockConfig;
use Plugin\StorefrontExtras\Infrastructure\ExtrasImageSizes;
use Plugin\StorefrontExtras\Infrastructure\Products;
use Plugin\StorefrontExtras\Infrastructure\RichTextImages;

final class FeaturedCollectionBlock implements PrefetchesProductCards, StorefrontBlock, StorefrontBlockConfig
{
    use MobileImageConfig;

    private const string IMAGE_FIELD = 'image';

    private const ?string IMAGE_ROWS = null;

    private const int PRODUCTS = 2;

    public function __construct(
        private readonly CatalogLookup $catalog,
        private readonly MediaUrls $media,
        private readonly ContentImages $contentImages,
        private readonly Products $products,
        private readonly RichTextImages $richTextImages,
    ) {}

    public function type(): string
    {
        return 'extras_featured_collection';
    }

    public function label(): string
    {
        return __('vani-storefront-extras::storefront.featured_collection');
    }

    public function fields(): array
    {
        $choices = array_column($this->catalog->search('collection', '', app()->getLocale(), 200), 'name', 'id');

        return [
            FieldDefinition::select('collection', __('vani-storefront-extras::storefront.collection'), $choices, required: true),
            FieldDefinition::richText('description', __('vani-storefront-extras::storefront.collection_description'), max: 300),
            FieldDefinition::media('image', __('vani-storefront-extras::storefront.collection_image')),
            FieldDefinition::media('image_mobile', 'vani-storefront-extras::texts.repeater.mobile_image'),
            FieldDefinition::string('image_alt', __('vani-storefront-extras::storefront.collection_image_alt'), max: 160),
        ];
    }

    public function productIds(array $config, string $locale): array
    {
        $collection = $this->collection($config, $locale);

        return $collection === null ? [] : $this->products->ids('collection', $collection['slug'], self::PRODUCTS, $locale);
    }

    public function resolve(array $config, string $locale): array
    {
        $collection = $this->collection($config, $locale);
        $imageId = (int) ($config['image'] ?? 0);
        $image = $collection !== null && $imageId > 0 ? ($this->media->resized([$imageId], ExtrasImageSizes::COLLECTION)[0] ?? null) : null;
        $description = RichText::description(trim((string) ($config['description'] ?? '')));
        if (isset($description['description_html'])) {
            $description['description_html'] = $this->richTextImages->resize($description['description_html']);
        }

        return [
            'title' => $collection['name'] ?? '',
            'url' => $collection === null ? null : LocalizedUrls::route('storefront.collection', $collection['slug'], $locale),
            ...$description,
            'image' => $image,
            'responsive_image' => $image === null ? null : ($this->contentImages->resolve([['desktop' => $imageId, 'mobile' => (int) ($config['image_mobile'] ?? 0)]], ExtrasImageSizes::COLLECTION)[0] ?? null),
            'alt' => trim((string) ($config['image_alt'] ?? '')),
            'products' => $collection === null ? [] : $this->products->from('collection', $collection['slug'], self::PRODUCTS, $locale),
        ];
    }

    public function view(): string
    {
        return 'vani-storefront-extras::blocks.featured-collection';
    }

    /**
     * Bộ sưu tập đang hiển thị (khai báo và `resolve()` cùng gọi; mỗi lần một truy vấn nhỏ theo id).
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>|null
     */
    private function collection(array $config, string $locale): ?array
    {
        $id = (int) ($config['collection'] ?? 0);

        return $id > 0 ? ($this->catalog->visible('collection', [$id], $locale)[$id] ?? null) : null;
    }
}
