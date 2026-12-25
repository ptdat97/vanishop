<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * Tóm tắt đánh giá đang công khai của một sản phẩm.
 *
 * @property int $product_id
 * @property int $count
 * @property int $rating_sum
 * @property array<int|string, int>|null $distribution số sao => số đánh giá
 * @property int $fit_small
 * @property int $fit_true
 * @property int $fit_large
 * @property int $photos_count
 */
final class Summary extends Model
{
    public const null CREATED_AT = null;

    public $incrementing = false;

    protected $table = 'plg_product_reviews_summaries';

    protected $primaryKey = 'product_id';

    protected $fillable = ['product_id', 'count', 'rating_sum', 'distribution', 'fit_small', 'fit_true', 'fit_large', 'photos_count'];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer', 'count' => 'integer', 'rating_sum' => 'integer', 'distribution' => 'array',
            'fit_small' => 'integer', 'fit_true' => 'integer', 'fit_large' => 'integer', 'photos_count' => 'integer',
        ];
    }

    public function average(): float
    {
        return $this->count === 0 ? 0.0 : round($this->rating_sum / $this->count, 1);
    }
}
