<?php

declare(strict_types=1);

namespace Plugin\StoreContents\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * Nội dung thêm của một mẫu sản phẩm: điểm nổi bật theo ngôn ngữ (tối đa 8), ẩn hộp ưu đãi dùng chung.
 *
 * @property int $id
 * @property int $product_id
 * @property array<string, list<string>>|null $highlights
 * @property bool $hide_promo_box
 */
final class ProductExtra extends Model
{
    protected $table = 'plg_store_contents_product_extras';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'highlights' => 'array', 'hide_promo_box' => 'boolean'];
    }
}
