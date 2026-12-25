<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lịch sử của một đánh giá, chỉ ghi thêm. `staff_id` null = khách tự sửa.
 *
 * @property int $id
 * @property int $review_id
 * @property int|null $staff_id
 * @property string|null $staff_name
 * @property string $action
 * @property string|null $note
 * @property Carbon $created_at
 */
final class ReviewEvent extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'plg_product_reviews_events';

    protected $fillable = ['review_id', 'staff_id', 'staff_name', 'action', 'note'];

    protected function casts(): array
    {
        return ['review_id' => 'integer', 'staff_id' => 'integer'];
    }
}
