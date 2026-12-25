<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Extension\Contracts\Data\FieldDefinition;

/** Tông nền của khối: `plain` không có khung, còn lại in ra `data-tone` của lớp `vani-panel` (theme quyết định màu). */
final class Tone
{
    private const array OPTIONS = [
        'plain' => 'vani-storefront-extras::texts.tone.plain',
        'light' => 'vani-storefront-extras::texts.tone.light',
        'warm' => 'vani-storefront-extras::texts.tone.warm',
        'accent' => 'vani-storefront-extras::texts.tone.accent',
        'dark' => 'vani-storefront-extras::texts.tone.dark',
    ];

    public static function field(): FieldDefinition
    {
        return FieldDefinition::select('tone', 'vani-storefront-extras::texts.tone.label', self::OPTIONS);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function of(array $config, string $default = 'plain'): string
    {
        $tone = (string) ($config['tone'] ?? '');

        return isset(self::OPTIONS[$tone]) ? $tone : $default;
    }
}
