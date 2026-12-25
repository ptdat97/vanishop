<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Persistence;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $review_id
 * @property int $media_id
 * @property int $position
 */
final class Photo extends Model
{
    public $timestamps = false;

    protected $table = 'plg_product_reviews_photos';

    protected $fillable = ['review_id', 'media_id', 'position'];

    protected function casts(): array
    {
        return ['review_id' => 'integer', 'media_id' => 'integer', 'position' => 'integer'];
    }
}
