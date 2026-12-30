<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Menus;

use Modules\Shared\Support\StoreClock;
use Modules\Storefront\Contracts\Data\LinkTarget;
use Modules\Storefront\Contracts\MenuLinks;

final class MenuLinkReader implements MenuLinks
{
    public function __construct(private readonly MenuRepository $menus) {}

    public function shownAt(string $location): array
    {
        return $this->collect($this->menus->published($location) ?? [], StoreClock::now()->format('Y-m-d\TH:i'));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<LinkTarget>
     */
    private function collect(array $items, string $now): array
    {
        $links = [];
        foreach ($items as $item) {
            if (! MenuRepository::isShown($item, $now)) {
                continue;
            }
            $links[] = is_array($item['link'] ?? null) ? LinkTarget::fromArray($item['link']) : null;
            array_push($links, ...$this->collect((array) ($item['children'] ?? []), $now));
        }

        return array_values(array_filter($links));
    }
}
