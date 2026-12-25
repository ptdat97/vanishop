<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Extension\Contracts\Data\FieldDefinition;

/** Nút cạnh tiêu đề khối (tối đa MAX); nút thiếu nhãn hoặc link không an toàn bị bỏ. */
final class Links
{
    public const int MAX = 2;

    public static function field(): FieldDefinition
    {
        return FieldDefinition::repeater('links', 'vani-storefront-extras::texts.repeater.links', [
            FieldDefinition::string('label', 'vani-storefront-extras::texts.repeater.button', max: 40),
            FieldDefinition::string('link', 'vani-storefront-extras::texts.repeater.link', max: 300),
        ], max: self::MAX);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return list<array{label: string, url: string}>
     */
    public static function of(array $config): array
    {
        $links = array_map(
            fn (array $row): array => ['label' => trim((string) ($row['label'] ?? '')), 'url' => Products::safeUrl($row['link'] ?? '')],
            array_slice((array) ($config['links'] ?? []), 0, self::MAX),
        );

        return array_values(array_filter($links, fn (array $link): bool => $link['label'] !== '' && $link['url'] !== ''));
    }
}
