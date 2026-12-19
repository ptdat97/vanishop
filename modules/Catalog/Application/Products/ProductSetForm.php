<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Application\AdminQueries;
use Modules\Catalog\Contracts\Data\VariantComponent;
use Modules\Catalog\Domain\VariantStatus;
use Modules\Catalog\Persistence\Models\OptionValue;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Persistence\Models\Variant;

/**
 * Thẻ "Set gồm các món" ở trang sửa sản phẩm (ADR-059): mỗi dòng là một SKU của set, mỗi cột là một món (sản phẩm + số lượng),
 * ô là SKU của món đi cùng cỡ/màu đó. Trang gợi ý SKU theo giá trị tuỳ chọn chung (`setMatching.ts`); ở đây chỉ dựng dữ liệu
 * và đổi bảng thành thành phần theo từng SKU.
 *
 * @phpstan-type VariantCell array{id: int, sku: string, label: string, active: bool, options: object}
 * @phpstan-type Candidate array{product_id: int, code: string, name: string, variants: list<VariantCell>}
 */
final class ProductSetForm
{
    private const int MAX_CANDIDATES = 20;

    public function __construct(
        private readonly AdminQueries $queries,
        private readonly EloquentVariantComponents $components,
        private readonly VariantComponentEditor $editor,
    ) {}

    /**
     * @return array{rows: list<VariantCell>, items: list<array{product_id: int, code: string, name: string, variants: list<VariantCell>, quantity: int, picks: object}>, discount_percent: int|null}
     */
    public function present(Product $product): array
    {
        $variants = $product->variants->sortBy(fn (Variant $variant): string => VariantOptions::sortKey($variant))->values();
        $ids = $variants->modelKeys();
        $sets = $this->components->of($ids);

        return [
            'rows' => $variants->map(fn (Variant $variant): array => self::cell($variant))->all(),
            'items' => $sets === [] ? [] : $this->items($variants, $sets),
            'discount_percent' => array_values($this->components->discounts($ids))[0] ?? null,
        ];
    }

    /** Phần trăm giảm đang dùng; null = giá nhập tay. Thẻ đặt chung một mức cho mọi SKU của sản phẩm. */
    public function discountPercent(Product $product): ?int
    {
        return array_values($this->components->discounts($product->variants()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()))[0] ?? null;
    }

    /**
     * @return list<Candidate>
     */
    public function candidates(Product $product, string $search): array
    {
        return $this->queries->setCandidates($product, $search, self::MAX_CANDIDATES)->map(fn (Product $item): array => self::candidate($item))->values()->all();
    }

    /**
     * @param  list<array{quantity: int, picks: array<int, int|null>}>  $items  mỗi món: số lượng trong set, SKU của set => SKU của món
     *
     * @throws ValidationException
     */
    public function save(Product $product, array $items, ?int $discountPercent): void
    {
        $sets = [];
        foreach ($product->variants()->orderBy('id')->get() as $variant) {
            $sets[$variant->id] = $this->row($variant, $items);
        }
        $this->editor->replaceAll($product->id, $sets, $items === [] ? null : $discountPercent);
    }

    /**
     * SKU đang bán phải đủ mọi món; SKU ngừng bán được để trống cả dòng.
     *
     * @param  list<array{quantity: int, picks: array<int, int|null>}>  $items
     * @return array<int, int>
     */
    private function row(Variant $variant, array $items): array
    {
        $components = [];
        $missing = 0;
        foreach ($items as $item) {
            $componentId = $item['picks'][$variant->id] ?? null;
            if ($componentId === null) {
                $missing++;
            } elseif (isset($components[$componentId])) {
                throw ValidationException::withMessages(['components' => __('catalog::messages.set_component_duplicate', ['sku' => $variant->sku])]);
            } else {
                $components[$componentId] = $item['quantity'];
            }
        }
        if ($missing > 0 && ($components !== [] || $variant->status === VariantStatus::Active)) {
            throw ValidationException::withMessages(['components' => __('catalog::messages.set_incomplete', ['sku' => $variant->sku])]);
        }

        return $components;
    }

    /**
     * Cột của bảng từ thành phần đã lưu: cùng sản phẩm và số lượng là một cột; một set có hai SKU của cùng sản phẩm (hai màu áo)
     * thì thành hai cột.
     *
     * @param  Collection<int, Variant>  $variants
     * @param  array<int, list<VariantComponent>>  $sets
     * @return list<array{product_id: int, code: string, name: string, variants: list<VariantCell>, quantity: int, picks: object}>
     */
    private function items(Collection $variants, array $sets): array
    {
        $componentIds = array_column(array_merge(...array_values($sets)), 'variantId');
        $productIds = $this->queries->productIdsOfVariants($componentIds);
        $products = $this->queries->productsWithVariants(array_values(array_unique($productIds)));

        $columns = [];
        foreach ($variants as $variant) {
            $seen = [];
            foreach ($sets[$variant->id] ?? [] as $component) {
                $key = $productIds[$component->variantId].':'.$component->quantity;
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                $column = $key.':'.$seen[$key];
                $columns[$column] ??= ['product_id' => $productIds[$component->variantId], 'quantity' => $component->quantity, 'picks' => []];
                $columns[$column]['picks'][$variant->id] = $component->variantId;
            }
        }

        return array_values(array_filter(array_map(function (array $column) use ($products): ?array {
            $product = $products->get($column['product_id']);

            return $product === null ? null : [...self::candidate($product), 'quantity' => $column['quantity'], 'picks' => (object) $column['picks']];
        }, $columns)));
    }

    /**
     * @return Candidate
     */
    private static function candidate(Product $product): array
    {
        return [
            'product_id' => $product->id, 'code' => $product->product_code, 'name' => (string) ($product->translate('name') ?? $product->product_code),
            'variants' => $product->variants->sortBy(fn (Variant $variant): string => VariantOptions::sortKey($variant))->map(fn (Variant $variant): array => self::cell($variant))->values()->all(),
        ];
    }

    /**
     * @return VariantCell
     */
    private static function cell(Variant $variant): array
    {
        $values = VariantOptions::ordered($variant);

        return [
            'id' => $variant->id, 'sku' => $variant->sku, 'active' => $variant->status === VariantStatus::Active,
            'label' => implode(' / ', array_map(fn (OptionValue $value): string => $value->label(), $values)),
            // id loại tuỳ chọn => id giá trị (dùng chung toàn cửa hàng nên so khớp được giữa hai sản phẩm).
            'options' => (object) array_column(array_map(fn (OptionValue $value): array => ['type' => $value->option_type_id, 'value' => $value->id], $values), 'value', 'type'),
        ];
    }
}
