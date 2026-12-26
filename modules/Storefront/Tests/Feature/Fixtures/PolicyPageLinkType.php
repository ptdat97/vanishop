<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature\Fixtures;

use Modules\Storefront\Contracts\LinkContent;
use Modules\Storefront\Contracts\LinkType;

/** Trang nội dung giả của plugin: giá trị link là khoá của `$pages`. */
final class PolicyPageLinkType implements LinkContent, LinkType
{
    /** @var array<string, string> khoá => HTML */
    public static array $pages = [];

    public function type(): string
    {
        return 'policy_page';
    }

    public function label(): string
    {
        return 'Trang chính sách';
    }

    public function searchable(): bool
    {
        return false;
    }

    public function options(): array
    {
        return [];
    }

    public function search(string $query, string $locale, int $limit = 20): array
    {
        return [];
    }

    public function accepts(string $value): bool
    {
        return $value !== '';
    }

    public function resolve(array $values, string $locale): array
    {
        return array_map(fn (string $html): array => ['url' => '/p/chinh-sach', 'label' => 'Chính sách'], $this->contents($values, $locale));
    }

    public function contents(array $values, string $locale): array
    {
        return array_intersect_key(self::$pages, array_flip($values));
    }
}
