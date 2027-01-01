<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Links;

use Modules\Catalog\Contracts\CatalogLookup;
use Modules\Shared\Contracts\PageCacheTags;
use Modules\Storefront\Contracts\LinkType;

/**
 * Link tới đối tượng catalog theo id (giá trị = id, đổi slug link vẫn đúng). Mỗi lô một truy vấn qua `CatalogLookup`.
 */
abstract class CatalogLinkType implements LinkType
{
    public function __construct(protected readonly CatalogLookup $catalog, private readonly PageCacheTags $pageTags) {}

    /** @return 'category'|'collection'|'brand'|'product' */
    abstract protected function kind(): string;

    abstract protected function url(string $slug, string $locale): string;

    public function type(): string
    {
        return $this->kind();
    }

    public function searchable(): bool
    {
        return true;
    }

    public function options(): array
    {
        return [];
    }

    public function search(string $query, string $locale, int $limit = 20): array
    {
        return array_map(
            fn (array $row): array => ['value' => (string) $row['id'], 'label' => $row['visible'] ? $row['name'] : __('storefront::texts.catalog_link_type.name_hidden', ['name' => $row['name']])],
            $this->catalog->search($this->kind(), $query, $locale, $limit),
        );
    }

    public function accepts(string $value): bool
    {
        return ctype_digit($value) && (int) $value > 0;
    }

    public function resolve(array $values, string $locale): array
    {
        $ids = array_map('intval', array_filter($values, $this->accepts(...)));
        // Trang hiện link đổi theo tên, slug, trạng thái của đối tượng; đối tượng đang ẩn cũng ghi để link hiện lại khi mở.
        if ($this->kind() === 'product') {
            $this->pageTags->products($ids);
        } elseif ($ids !== []) {
            $this->pageTags->add(PageCacheTags::CATALOG_TAXONOMY);
        }
        $resolved = [];
        foreach ($this->catalog->visible($this->kind(), $ids, $locale) as $id => $item) {
            $resolved[(string) $id] = ['url' => $this->url($item['slug'], $locale), 'label' => $item['name']];
        }

        return $resolved;
    }
}
