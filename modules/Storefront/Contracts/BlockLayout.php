<?php

declare(strict_types=1);

namespace Modules\Storefront\Contracts;

use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Shared\Contracts\PluginApi;

/**
 * Trường "Bố cục" chung của khối nhiều mục ({@see StorefrontBlock}): dải trượt ngang, lưới đều, hoặc một ô lớn kèm các ô nhỏ.
 * Khối trả giá trị này ở khoá `layout` của `resolve()`; theme vẽ bằng partial `product-set` (sản phẩm) hoặc `image-tiles` (ô ảnh).
 */
#[PluginApi]
final class BlockLayout
{
    public const string RAIL = 'rail';

    public const string GRID = 'grid';

    public const string MOSAIC = 'mosaic';

    /** Số ô ảnh tối đa của `mosaic`. Nhóm sản phẩm không giới hạn riêng. */
    public const int MOSAIC_MAX = 7;

    public const array ALL = [self::RAIL, self::GRID, self::MOSAIC];

    public static function field(): FieldDefinition
    {
        return FieldDefinition::select('layout', 'storefront::texts.block_layout.label', [
            self::RAIL => 'storefront::texts.block_layout.rail',
            self::GRID => 'storefront::texts.block_layout.grid',
            self::MOSAIC => 'storefront::texts.block_layout.mosaic',
        ]);
    }

    /**
     * Bố cục đã chọn; chưa chọn hoặc giá trị lạ thì dùng mặc định của khối.
     *
     * @param  array<string, mixed>  $config
     */
    public static function of(array $config, string $default): string
    {
        $layout = $config['layout'] ?? null;

        return in_array($layout, self::ALL, true) ? $layout : $default;
    }
}
