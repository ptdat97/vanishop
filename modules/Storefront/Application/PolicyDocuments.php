<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Application\Menus\MenuPresenter;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Contracts\Data\LinkTarget;
use Modules\Storefront\Contracts\LinkResolver;

/**
 * Điều khoản và chính sách của cửa hàng: các trang trong menu vị trí `checkout` đã xuất bản, đúng danh sách khách thấy ở ô đồng ý.
 */
final class PolicyDocuments
{
    public const string LOCATION = 'checkout';

    public function __construct(
        private readonly MenuRepository $menus,
        private readonly LinkResolver $links,
    ) {}

    /**
     * Nội dung đang hiển thị, theo từng ngôn ngữ cửa hàng bật. `html` null = loại link không có nội dung chữ (link ngoài).
     *
     * @return array<string, list<array{label: string, url: string, html: ?string}>>
     */
    public function current(): array
    {
        $targets = $this->targets($this->menus->published(self::LOCATION) ?? []);
        $documents = [];
        foreach (StoreLocale::supported() as $locale) {
            $resolved = $this->links->resolveMany($targets, $locale);
            $contents = $this->links->contents($targets, $locale);
            $documents[$locale] = [];
            foreach ($resolved as $index => $link) {
                if ($link->exists) {
                    $documents[$locale][] = ['label' => $link->label, 'url' => $link->url, 'html' => $contents[$index] ?? null];
                }
            }
        }

        return $documents;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<LinkTarget>
     */
    private function targets(array $items): array
    {
        $targets = [];
        foreach ($items as $item) {
            if (! MenuPresenter::isShown($item)) {
                continue;
            }
            $target = is_array($item['link'] ?? null) ? LinkTarget::fromArray($item['link']) : null;
            if ($target !== null) {
                // Nhãn nhập ở mục menu thắng tên của trang, như `MenuPresenter`.
                $targets[] = new LinkTarget($target->type, $target->value, [...$target->label, ...array_filter((array) ($item['label'] ?? []), is_string(...))]);
            }
            array_push($targets, ...$this->targets((array) ($item['children'] ?? [])));
        }

        return $targets;
    }
}
