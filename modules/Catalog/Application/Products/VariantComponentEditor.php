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
     * @param  int|null  $discountPercent  giá set tự tính = tổng giá món trừ số phần trăm này; null = giá nhập tay
     *
     * @throws ValidationException
     */
    public function replace(int $variantId, array $components, ?int $discountPercent = null): void
    {
        DB::transaction(function () use ($variantId, $components, $discountPercent): void {
            $productId = Variant::query()->whereKey($variantId)->value('product_id') ?? $this->reject('set_component_missing');
            $this->replaceAll((int) $productId, [$variantId => $components], $discountPercent);
        });
    }

    /**
     * Thẻ "Set gồm các món" của Admin: thay thành phần của nhiều SKU trong một sản phẩm, lưu tất cả hoặc không gì cả.
     *
     * @param  array<int, array<int, int>>  $sets  SKU của sản phẩm => (SKU thành phần => số lượng); rỗng = bán thường
     *
     * @throws ValidationException
     */
    public function replaceAll(int $productId, array $sets, ?int $discountPercent): void
    {
        if ($sets === []) {
            return;
        }
        $componentIds = array_values(array_unique(array_merge(...array_map(array_keys(...), array_values($sets)))));

        DB::transaction(function () use ($productId, $sets, $componentIds, $discountPercent): void {
            // Khoá mọi SKU liên quan theo id: hai người cùng sửa không thể tạo set lồng set (A chứa B trong lúc B thành set).
            $variants = Variant::query()->with('product')->whereKey([...array_keys($sets), ...$componentIds])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $current = $this->components->of([...array_keys($sets), ...$componentIds]);
            // SKU bán thường vẫn bán thường: không ghi gì.
            $sets = array_filter($sets, fn (array $components, int $id): bool => $components !== [] || isset($current[$id]), ARRAY_FILTER_USE_BOTH);
            if ($sets === []) {
                return;
            }
            $setIds = array_keys(array_filter($sets));
            $nested = $setIds === [] ? [] : $this->components->used($setIds);
            $newSetIds = array_values(array_diff($setIds, array_keys($current)));
            // Set không có tồn riêng: SKU đã có tồn, biến động hay hàng giữ không chuyển thành set được.
            $stocked = $newSetIds === [] ? [] : $this->usages->usedBy($newSetIds)['inventory'] ?? [];

            foreach ($sets as $variantId => $components) {
                $set = $variants->get($variantId);
                if ($set === null || $set->product_id !== $productId) {
                    $this->reject('set_component_missing');
                }
                if (count($components) > self::MAX_COMPONENTS) {
                    $this->reject('set_too_many', ['max' => self::MAX_COMPONENTS]);
                }
                foreach ($components as $componentId => $quantity) {
                    $component = $variants->get($componentId) ?? $this->reject('set_component_missing');
                    if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                        $this->reject('set_component_quantity', ['sku' => $component->sku, 'max' => self::MAX_QUANTITY]);
                    }
                    if ($component->product_id === $productId) {
                        $this->reject('set_component_same_product', ['sku' => $component->sku]);
                    }
                    if (isset($current[$componentId])) {
                        $this->reject('set_component_is_set', ['sku' => $component->sku]);
                    }
                }
                if (in_array($variantId, $nested, true)) {
                    $this->reject('set_is_component', ['sku' => $set->sku]);
                }
                if (in_array($variantId, $stocked, true)) {
                    $this->reject('set_has_stock', ['sku' => $set->sku]);
                }
            }

            foreach ($sets as $variantId => $components) {
                $set = $variants->get($variantId);
                $this->write($set, $components, $components === [] ? null : $discountPercent);
                $this->audit->record('catalog.variant.components_changed', 'product', $productId, [
                    'sku' => $set->sku, 'discount_percent' => $components === [] ? null : $discountPercent,
                    'components' => array_map(fn (int $id, int $quantity): string => "{$variants->get($id)->sku} × {$quantity}", array_keys($components), $components),
                ]);
            }
            $this->listing->project($productId);
            event(new ProductUpdated($productId, $variants->get(array_key_first($sets))->product->product_code));
        });
    }

    /**
     * Chép thành phần và cách tính giá sang SKU của sản phẩm nhân bản. Chạy trong transaction của bên gọi.
     *
     * @param  array<int, int>  $variantIds  SKU nguồn => SKU bản sao
     */
    public function copy(array $variantIds): void
    {
        $discounts = $this->components->discounts(array_keys($variantIds));
        foreach ($this->components->of(array_keys($variantIds)) as $sourceId => $components) {
            $this->write(Variant::query()->findOrFail($variantIds[$sourceId]), array_column($components, 'quantity', 'variantId'), $discounts[$sourceId] ?? null);
        }
    }

    /**
     * @param  array<int, int>  $components
     */
    private function write(Variant $set, array $components, ?int $discountPercent): void
    {
        DB::table('variants')->where('id', $set->id)->update(['set_discount_percent' => $discountPercent]);
        $this->components->forget();
        DB::table('variant_components')->where('variant_id', $set->id)->delete();
        $position = 0;
        foreach ($components as $componentId => $quantity) {
            DB::table('variant_components')->insert([
                'variant_id' => $set->id, 'component_variant_id' => $componentId, 'quantity' => $quantity, 'position' => $position++,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private function reject(string $key, array $replace = []): never
    {
        throw ValidationException::withMessages(['components' => __("catalog::messages.{$key}", $replace)]);
    }
}
