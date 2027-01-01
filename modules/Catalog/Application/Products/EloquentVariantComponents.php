<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\Data\VariantComponent;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantUsage;
use Modules\Catalog\Domain\VariantStatus;
use Modules\Shared\Context\ReadOnlyRequest;

/**
 * Đọc thành phần của set. SKU đang là thành phần được coi là "đã phát sinh" (`VariantUsage`): chỉ ngừng bán, không xoá.
 */
final class EloquentVariantComponents implements VariantComponents, VariantUsage
{
    /** Khoá nhớ theo SKU trong `ReadOnlyRequest`. */
    private const string MEMO = 'catalog.set_components:';

    public function __construct(private readonly ReadOnlyRequest $readOnly) {}

    public function of(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        // Trang sản phẩm vừa tính tồn vừa in "Set gồm": đọc một lần trong request chỉ đọc.
        $ids = array_values(array_unique($variantIds));
        $components = $this->readOnly->rememberMany(self::MEMO, $ids, $this->load(...));
        $this->readOnly->carry(self::MEMO, $components + array_fill_keys($ids, null));

        return array_filter($components);
    }

    /**
     * @param  list<int>  $variantIds
     * @return array<int, list<VariantComponent>>
     */
    private function load(array $variantIds): array
    {
        $result = [];
        $rows = DB::table('variant_components as vc')->join('variants as v', 'v.id', '=', 'vc.component_variant_id')
            ->whereIn('vc.variant_id', $variantIds)->orderBy('vc.variant_id')->orderBy('vc.position')->orderBy('vc.id')
            ->get(['vc.variant_id', 'vc.component_variant_id', 'vc.quantity', 'v.status']);
        foreach ($rows as $row) {
            $result[(int) $row->variant_id][] = new VariantComponent((int) $row->component_variant_id, (int) $row->quantity, $row->status === VariantStatus::Active->value);
        }

        return $result;
    }

    /** Thành phần set vừa đổi trong request: lần đọc sau phải đọc mới. */
    public function forget(): void
    {
        $this->readOnly->forget(self::MEMO);
    }

    public function setsContaining(array $componentVariantIds): array
    {
        return $componentVariantIds === [] ? [] : DB::table('variant_components')->whereIn('component_variant_id', array_values(array_unique($componentVariantIds)))
            ->distinct()->orderBy('variant_id')->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function discounts(array $variantIds): array
    {
        return $variantIds === [] ? [] : DB::table('variants')->whereIn('id', array_values(array_unique($variantIds)))->whereNotNull('set_discount_percent')
            ->pluck('set_discount_percent', 'id')->map(fn (mixed $percent): int => (int) $percent)->all();
    }

    /**
     * Khối lượng một set = tổng khối lượng các món; món chưa nhập khối lượng tính `$defaultWeight`.
     *
     * @param  list<int>  $variantIds
     * @return array<int, int> SKU set => gram (SKU không phải set thì không có mặt)
     */
    public function weights(array $variantIds, int $defaultWeight): array
    {
        $weights = [];
        $rows = $variantIds === [] ? [] : DB::table('variant_components as vc')->join('variants as v', 'v.id', '=', 'vc.component_variant_id')
            ->whereIn('vc.variant_id', $variantIds)->get(['vc.variant_id', 'vc.quantity', 'v.weight_gram']);
        foreach ($rows as $row) {
            $weight = $row->weight_gram > 0 ? (int) $row->weight_gram : $defaultWeight;
            $weights[(int) $row->variant_id] = ($weights[(int) $row->variant_id] ?? 0) + $weight * (int) $row->quantity;
        }

        return $weights;
    }

    public function code(): string
    {
        return 'set_component';
    }

    public function used(array $variantIds): array
    {
        return DB::table('variant_components')->whereIn('component_variant_id', $variantIds)->distinct()->pluck('component_variant_id')
            ->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function release(array $variantIds): void {}
}
