<?php

declare(strict_types=1);

namespace Modules\Ordering\Persistence\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Ordering\Contracts\Data\OrderLineComponent;

/**
 * Món của dòng đơn bán theo set (ADR-059) — snapshot lúc đặt.
 *
 * @property int $id
 * @property int $order_line_id
 * @property int $variant_id
 * @property int $product_id
 * @property string $sku
 * @property string $product_name
 * @property list<array{type: string, name: string, code: string, value: string}>|null $variant_options
 * @property int $quantity số lượng trong một set
 * @property int|null $list_amount
 */
final class OrderLineComponentRecord extends Model
{
    protected $table = 'order_line_components';

    protected $fillable = ['order_line_id', 'variant_id', 'product_id', 'sku', 'product_name', 'variant_options', 'quantity', 'list_amount'];

    protected function casts(): array
    {
        return ['variant_id' => 'integer', 'product_id' => 'integer', 'variant_options' => 'array', 'quantity' => 'integer', 'list_amount' => 'integer'];
    }

    public function toData(): OrderLineComponent
    {
        return new OrderLineComponent($this->variant_id, $this->product_id, $this->sku, $this->product_name, $this->quantity, (array) ($this->variant_options ?? []), $this->list_amount);
    }
}
