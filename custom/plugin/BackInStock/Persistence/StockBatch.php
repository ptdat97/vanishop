<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Persistence;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Lô báo gần nhất của một SKU. Không có dòng = SKU chưa báo lô nào từ lần hết hàng gần nhất.
 *
 * @property int $variant_id
 * @property int $available số hàng có thật lúc báo
 * @property Carbon|null $notified_at
 */
final class StockBatch extends Model
{
    protected $table = 'plg_back_in_stock_batches';

    protected $primaryKey = 'variant_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['variant_id', 'available', 'notified_at'];

    protected function casts(): array
    {
        return ['variant_id' => 'integer', 'available' => 'integer', 'notified_at' => 'datetime'];
    }
}
