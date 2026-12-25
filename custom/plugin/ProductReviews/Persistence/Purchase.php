<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Một dòng đơn khách đã nhận.
 *
 * @property int $id
 * @property int $order_id
 * @property string $order_number
 * @property int $order_line_id
 * @property int|null $customer_id
 * @property int $variant_id
 * @property int $product_id
 * @property string $product_name tên lúc đặt, dùng khi sản phẩm không còn bán
 * @property string|null $variant_label
 * @property string|null $invite_token chung cho mọi dòng của đơn
 * @property Carbon $delivered_at
 * @property Carbon|null $invited_at đã xét gửi tin mời (kể cả khi khách không có kênh nhận tin)
 * @property-read Review|null $review
 */
final class Purchase extends Model
{
    protected $table = 'plg_product_reviews_purchases';

    protected $fillable = [
        'order_id', 'order_number', 'order_line_id', 'customer_id', 'variant_id', 'product_id', 'product_name', 'variant_label',
        'invite_token', 'delivered_at', 'invited_at',
    ];

    protected $hidden = ['invite_token'];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer', 'order_line_id' => 'integer', 'customer_id' => 'integer', 'variant_id' => 'integer', 'product_id' => 'integer',
            'delivered_at' => 'datetime', 'invited_at' => 'datetime',
        ];
    }

    /**
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
