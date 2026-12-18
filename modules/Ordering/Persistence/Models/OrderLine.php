<?php

declare(strict_types=1);

namespace Modules\Ordering\Persistence\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Ordering\Contracts\Data\OrderLineComponent;

/**
 * @property int $id
 * @property int $order_id
 * @property int $variant_id
 * @property int|null $product_id sản phẩm lúc đặt (snapshot, không FK)
 * @property string $sku
 * @property string $product_name
 * @property int|null $brand_id
 * @property string|null $brand_name
 * @property list<array{type: string, name: string, code: string, value: string}>|null $variant_options tổ hợp tuỳ chọn của SKU lúc đặt (ADR-045)
 * @property string|null $image_url
 * @property int $quantity
 * @property int $cancelled_quantity
 * @property string|null $price_list_code bảng giá của giá bán (0.3.37)
 * @property int $unit_amount
 * @property int|null $compare_at_amount
 * @property int $subtotal_amount
 * @property int $discount_amount
 * @property int $total_amount
 * @property int $tax_rate_bp
 * @property int $tax_amount
 * @property array<string, mixed>|null $meta
 * @property Collection<int, OrderLineComponentRecord> $components món của set (ADR-059), rỗng = dòng SKU thường
 */
final class OrderLine extends Model
{
    /**
     * Liệt kê cột thay vì `$guarded`: `$guarded` khiến Eloquent đọc danh sách cột từ CSDL ở lần gán đầu tiên của mỗi
     * tiến trình — mỗi request đặt hàng thêm một truy vấn information_schema (§6b L95).
     */
    protected $fillable = [
        'order_id', 'variant_id', 'product_id', 'sku', 'product_name', 'brand_id', 'brand_name', 'variant_options',
        'image_url', 'quantity', 'cancelled_quantity', 'unit_amount', 'compare_at_amount', 'price_list_code',
        'subtotal_amount', 'discount_amount', 'total_amount', 'tax_rate_bp', 'tax_amount', 'meta',
    ];

    /**
     * @return HasMany<OrderLineComponentRecord, $this>
     */
    public function components(): HasMany
    {
        return $this->hasMany(OrderLineComponentRecord::class)->orderBy('id');
    }

    /**
     * @return list<OrderLineComponent>
     */
    public function componentData(): array
    {
        return $this->components->map(fn (OrderLineComponentRecord $component): OrderLineComponent => $component->toData())->values()->all();
    }

    /**
     * @param  list<OrderLineComponent>  $components
     */
    public function replaceComponents(array $components): void
    {
        $this->components()->delete();
        foreach ($components as $component) {
            $this->components()->create([
                'variant_id' => $component->variantId, 'product_id' => $component->productId, 'sku' => $component->sku, 'product_name' => $component->productName,
                'variant_options' => $component->variantOptions === [] ? null : $component->variantOptions, 'quantity' => $component->quantity, 'list_amount' => $component->listAmount,
            ]);
        }
        $this->unsetRelation('components');
    }

    protected function casts(): array
    {
        return [
            'variant_id' => 'integer', 'product_id' => 'integer', 'quantity' => 'integer', 'cancelled_quantity' => 'integer', 'unit_amount' => 'integer', 'compare_at_amount' => 'integer', 'subtotal_amount' => 'integer',
            'discount_amount' => 'integer', 'total_amount' => 'integer', 'tax_rate_bp' => 'integer', 'tax_amount' => 'integer',
            'meta' => 'array', 'variant_options' => 'array',
        ];
    }
}
