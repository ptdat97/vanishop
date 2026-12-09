<?php

declare(strict_types=1);

namespace Modules\Ordering\Persistence\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Phí của đơn (snapshot từ Checkout FeeProvider). `amount` đã trừ phần huỷ cùng dòng (`cancelled_amount`), đã gồm thuế.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $order_line_id
 * @property string $source
 * @property string $code
 * @property string $label
 * @property int $amount
 * @property int $cancelled_amount
 * @property int $tax_rate_bp
 * @property int $tax_amount
 * @property bool $refundable
 * @property array<string, mixed>|null $meta
 */
final class OrderFee extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'cancelled_amount' => 'integer', 'tax_rate_bp' => 'integer', 'tax_amount' => 'integer', 'refundable' => 'boolean', 'meta' => 'array'];
    }
}
