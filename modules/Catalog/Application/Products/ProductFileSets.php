<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Contracts\Data\VariantComponent;
use Modules\Catalog\Persistence\Models\Variant;

/**
 * Hai cột set của file sản phẩm (ADR-059): "Món trong set" dạng `SKU x 2 | SKU` và "Giảm giá set (%)". Ô trống = giữ nguyên;
 * `-` = bỏ (SKU trở lại bán thường / giá set nhập tay). Ghi sau khi mọi sản phẩm trong file đã có SKU nên món và set cùng
 * nằm trong một file, theo thứ tự nào cũng được.
 *
 * @phpstan-type SetCells array{components: array<string, int>|null, discount: int|false|null}
 */
final class ProductFileSets
{
    private const string CLEAR = '-';

    public function __construct(
        private readonly EloquentVariantComponents $components,
        private readonly VariantComponentEditor $editor,
    ) {}

    /**
     * @param  list<int>  $variantIds
     * @return array<int, array{0: string, 1: int|null}> SKU set => [các món, phần trăm giảm]; SKU thường không có mặt
     */
    public function export(array $variantIds): array
    {
        $sets = $this->components->of($variantIds);
        if ($sets === []) {
            return [];
        }
        $discounts = $this->components->discounts(array_keys($sets));
        $skus = Variant::query()->whereKey(array_unique(array_column(array_merge(...array_values($sets)), 'variantId')))->pluck('sku', 'id');

        $cells = [];
        foreach ($sets as $setId => $components) {
            $cells[$setId] = [
                implode(' | ', array_map(fn (VariantComponent $component): string => $skus[$component->variantId].' x '.$component->quantity, $components)),
                $discounts[$setId] ?? null,
            ];
        }

        return $cells;
    }

    /**
     * Đọc hai ô của một dòng.
     *
     * @param  list<string>  $errors  thêm lỗi của dòng
     * @return SetCells|null `components` null = giữ nguyên món; `discount` false = giữ nguyên, null = giá nhập tay; trả null khi cả hai ô trống
     */
    public function read(int $line, string $components, string $discount, array &$errors): ?array
    {
        if ($components === '' && $discount === '') {
            return null;
        }
        $percent = match (true) {
            $discount === '' => false,
            $discount === self::CLEAR => null,
            default => (int) rtrim($discount, ' %'),
        };
        if (is_int($percent) && (! preg_match('/^\d{1,2}\s*%?$/', $discount))) {
            $errors[] = (string) __('catalog::messages.import_set_discount_invalid', ['line' => $line]);
            $percent = false;
        }
        if ($components === '') {
            return ['components' => null, 'discount' => $percent];
        }
        $items = [];
        foreach ($components === self::CLEAR ? [] : self::split($components) as $item) {
            if (! preg_match('/^(\S+)(?:\s+[x×*]\s*(\d{1,4}))?$/iu', $item, $match) || isset($items[Str::upper($match[1])])) {
                $errors[] = (string) __('catalog::messages.import_set_invalid', ['line' => $line, 'value' => $item]);

                continue;
            }
            $sku = Str::upper($match[1]);
            $items[$sku] = (int) ($match[2] ?? 1);
            if ($items[$sku] < 1 || $items[$sku] > VariantComponentEditor::MAX_QUANTITY) {
                $errors[] = (string) __('catalog::messages.import_line', ['line' => $line, 'message' => __('catalog::messages.set_component_quantity', ['sku' => $sku, 'max' => VariantComponentEditor::MAX_QUANTITY])]);
            }
        }
        if (count($items) > VariantComponentEditor::MAX_COMPONENTS) {
            $errors[] = (string) __('catalog::messages.import_line', ['line' => $line, 'message' => __('catalog::messages.set_too_many', ['max' => VariantComponentEditor::MAX_COMPONENTS])]);
        }

        return ['components' => $items, 'discount' => $percent];
    }

    /**
     * SKU các món được nhắc tới trong một ô (để tra trước theo lô).
     *
     * @return list<string>
     */
    public static function skus(string $components): array
    {
        return array_map(fn (string $item): string => Str::upper((string) preg_replace('/\s.*$/u', '', $item)), $components === self::CLEAR ? [] : self::split($components));
    }

    /**
     * Ghi món cho các SKU của một sản phẩm, tất cả hoặc không gì cả. Dòng không đổi gì thì bỏ qua.
     *
     * @param  array<int, SetCells>  $cells  SKU của sản phẩm => hai ô đã đọc
     * @param  array<string, int>  $variantIds  SKU món => id
     * @return string|null lỗi
     */
    public function apply(int $productId, array $cells, array $variantIds): ?string
    {
        $current = array_map(fn (array $components): array => array_column($components, 'quantity', 'variantId'), $this->components->of(array_keys($cells)));
        $discounts = $this->components->discounts(array_keys($cells));
        $groups = [];
        foreach ($cells as $variantId => $cell) {
            $components = $current[$variantId] ?? [];
            if ($cell['components'] !== null) {
                $components = [];
                foreach ($cell['components'] as $sku => $quantity) {
                    $components[$variantIds[$sku]] = $quantity;
                }
            }
            $discount = $cell['discount'] === false ? $discounts[$variantId] ?? null : $cell['discount'];
            if ($components === [] && is_int($cell['discount'])) {
                return __('catalog::messages.import_set_discount_without_items');
            }
            if ($components !== ($current[$variantId] ?? []) || ($components !== [] && $discount !== ($discounts[$variantId] ?? null))) {
                $groups[$discount ?? self::CLEAR][$variantId] = $components;
            }
        }
        try {
            DB::transaction(function () use ($productId, $groups): void {
                foreach ($groups as $discount => $sets) {
                    $this->editor->replaceAll($productId, $sets, is_int($discount) ? $discount : null);
                }
            });
        } catch (ValidationException $exception) {
            return (string) collect($exception->errors())->flatten()->first();
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function split(string $components): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[|;,\n]/', $components) ?: []), fn (string $item): bool => $item !== ''));
    }
}
