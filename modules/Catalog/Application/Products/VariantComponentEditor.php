<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\Search\ProductListingProjector;
use Modules\Catalog\Events\ProductUpdated;
use Modules\Catalog\Persistence\Models\Variant;
use Modules\Identity\Contracts\AuditLogger;

/**
 * Khai báo SKU thành phần của một SKU bán theo set (ADR-059). Danh sách rỗng → SKU trở lại bán thường. Đơn đã đặt giữ
 * thành phần chụp lúc đặt nên không bị ảnh hưởng.
 */
final class VariantComponentEditor
{
    public const int MAX_COMPONENTS = 20;

    public const int MAX_QUANTITY = 99;

    public function __construct(
        private readonly EloquentVariantComponents $components,
        private readonly VariantUsages $usages,
        private readonly ProductListingProjector $listing,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<int, int>  $components  SKU thành phần => số lượng trong một set, theo thứ tự hiển thị
     *
     * @throws ValidationException
     */
    public function replace(int $variantId, array $components): void
    {
        if (count($components) > self::MAX_COMPONENTS) {
            $this->reject('set_too_many', ['max' => self::MAX_COMPONENTS]);
        }

        DB::transaction(function () use ($variantId, $components): void {
            // Khoá mọi SKU liên quan theo id: hai người cùng sửa không thể tạo set lồng set (A chứa B trong lúc B thành set).
            $variants = Variant::query()->with('product')->whereKey([$variantId, ...array_keys($components)])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $set = $variants->get($variantId) ?? $this->reject('set_component_missing');
            $current = $this->components->of([$variantId, ...array_keys($components)]);

            foreach ($components as $componentId => $quantity) {
                $component = $variants->get($componentId) ?? $this->reject('set_component_missing');
                if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                    $this->reject('set_component_quantity', ['sku' => $component->sku, 'max' => self::MAX_QUANTITY]);
                }
                if ($component->product_id === $set->product_id) {
                    $this->reject('set_component_same_product', ['sku' => $component->sku]);
                }
                if (isset($current[$componentId])) {
                    $this->reject('set_component_is_set', ['sku' => $component->sku]);
                }
            }
            if ($components !== []) {
                if ($this->components->setsContaining([$variantId]) !== []) {
                    $this->reject('set_is_component', ['sku' => $set->sku]);
                }
                // Set không có tồn riêng: SKU đã có tồn, biến động hay hàng giữ không chuyển thành set được.
                if (! isset($current[$variantId]) && isset($this->usages->usedBy([$variantId])['inventory'])) {
                    $this->reject('set_has_stock', ['sku' => $set->sku]);
                }
            }

            DB::table('variant_components')->where('variant_id', $variantId)->delete();
            $position = 0;
            foreach ($components as $componentId => $quantity) {
                DB::table('variant_components')->insert([
                    'variant_id' => $variantId, 'component_variant_id' => $componentId, 'quantity' => $quantity, 'position' => $position++,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->audit->record('catalog.variant.components_changed', 'product', $set->product_id, [
                'sku' => $set->sku,
                'components' => array_map(fn (int $id, int $quantity): string => "{$variants->get($id)->sku} × {$quantity}", array_keys($components), $components),
            ]);
            $this->listing->project($set->product_id);
            event(new ProductUpdated($set->product_id, $set->product->product_code));
        });
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private function reject(string $key, array $replace = []): never
    {
        throw ValidationException::withMessages(['components' => __("catalog::messages.{$key}", $replace)]);
    }
}
