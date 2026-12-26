<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Persistence;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $purchase_id
 * @property int $product_id
 * @property int $variant_id
 * @property int|null $customer_id
 * @property string|null $display_name tên viết tắt ("Lan N."); null = không có tên để hiện
 * @property bool $anonymous
 * @property int $rating 1–5
 * @property string|null $title
 * @property string $body chữ thuần
 * @property string|null $fit
 * @property string $locale
 * @property string $status
 * @property string|null $reject_reason nội bộ, không trả cho khách
 * @property string|null $reply
 * @property Carbon|null $replied_at
 * @property int|null $replied_by
 * @property Carbon|null $published_at lần công khai đầu tiên
 * @property Carbon|null $edited_at
 * @property Carbon $created_at
 * @property-read Purchase $purchase
 * @property-read int|null $photos_count
 * @property-read Collection<int, Photo> $photos
 */
final class Review extends Model
{
    public const string PENDING = 'pending';

    public const string PUBLISHED = 'published';

    public const string REJECTED = 'rejected';

    public const string HIDDEN = 'hidden';

    public const array STATUSES = [self::PENDING, self::PUBLISHED, self::REJECTED, self::HIDDEN];

    /** Size so với mong đợi: chật, vừa, rộng. */
    public const array FITS = ['small', 'true', 'large'];

    protected $table = 'plg_product_reviews_reviews';

    protected $fillable = [
        'purchase_id', 'product_id', 'variant_id', 'customer_id', 'display_name', 'anonymous', 'rating', 'title', 'body', 'fit', 'locale',
        'status', 'reject_reason', 'reply', 'replied_at', 'replied_by', 'published_at', 'edited_at',
    ];

    protected $attributes = ['anonymous' => false];

    protected function casts(): array
    {
        return [
            'purchase_id' => 'integer', 'product_id' => 'integer', 'variant_id' => 'integer', 'customer_id' => 'integer', 'anonymous' => 'boolean',
            'rating' => 'integer', 'replied_by' => 'integer', 'replied_at' => 'datetime', 'published_at' => 'datetime', 'edited_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /**
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class)->orderBy('position');
    }

    /**
     * @return HasMany<ReviewEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ReviewEvent::class);
    }
}
