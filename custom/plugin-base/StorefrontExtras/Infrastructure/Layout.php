<?php

declare(strict_types=1);

namespace Plugin\StorefrontExtras\Infrastructure;

use Modules\Extension\Contracts\Data\FieldDefinition;

/** Bố cục của khối nhiều mục: dải trượt ngang, lưới đều, hoặc một ô lớn kèm các ô nhỏ. */
final class Layout
{
    public const string RAIL = 'rail';

    public const string GRID = 'grid';

    public const string MOSAIC = 'mosaic';

    /** Lưới ghép của theme (`vani-mosaic`) xếp tối đa 7 ô. */
    public const int MOSAIC_MAX = 7;

    private const array OPTIONS = [
        self::RAIL => 'vani-storefront-extras::texts.layout.rail',
        self::GRID => 'vani-storefront-extras::texts.layout.grid',
        self::MOSAIC => 'vani-storefront-extras::texts.layout.mosaic',
    ];

    public static function field(): FieldDefinition
    {
        return FieldDefinition::select('layout', 'vani-storefront-extras::texts.layout.label', self::OPTIONS);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function of(array $config, string $default): string
    {
        $layout = (string) ($config['layout'] ?? '');

        return isset(self::OPTIONS[$layout]) ? $layout : $default;
    }
}
