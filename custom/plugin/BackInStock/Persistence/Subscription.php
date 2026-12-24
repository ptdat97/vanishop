<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $variant_id
 * @property int $product_id
 * @property int|null $customer_id
 * @property string|null $variant_label nhãn size/màu theo ngôn ngữ lúc đăng ký
 * @property string|null $email
 * @property string|null $phone E.164
 * @property string $locale
 * @property string $currency_code
 * @property string $token
 * @property string|null $waiting_key
 * @property string $status
 * @property string $source
 * @property Carbon|null $notified_at
 * @property Carbon|null $closed_at
 * @property int|null $converted_order_id
 * @property Carbon $created_at
 */
final class Subscription extends Model
{
    public const string WAITING = 'waiting';

    public const string NOTIFIED = 'notified';

    public const string CANCELLED = 'cancelled';

    public const string EXPIRED = 'expired';

    public const string DISCONTINUED = 'discontinued';

    protected $table = 'plg_back_in_stock_subscriptions';

    protected $fillable = [
        'variant_id', 'product_id', 'customer_id', 'variant_label', 'email', 'phone', 'locale', 'currency_code', 'token', 'waiting_key',
        'status', 'source', 'notified_at', 'closed_at', 'converted_order_id',
    ];

    protected $hidden = ['token', 'waiting_key'];

    protected function casts(): array
    {
        return [
            'variant_id' => 'integer', 'product_id' => 'integer', 'customer_id' => 'integer', 'converted_order_id' => 'integer',
            'notified_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    /**
     * Cột phải đổi cùng nhau khi đóng một đăng ký đang chờ.
     *
     * @return array{status: string, waiting_key: null, closed_at: Carbon}
     */
    public static function closing(string $status): array
    {
        return ['status' => $status, 'waiting_key' => null, 'closed_at' => now()];
    }
}
