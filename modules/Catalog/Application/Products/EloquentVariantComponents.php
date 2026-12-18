<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\Data\VariantComponent;
use Modules\Catalog\Contracts\VariantComponents;
use Modules\Catalog\Contracts\VariantUsage;
use Modules\Catalog\Domain\VariantStatus;

/**
 * Đọc thành phần của set. SKU đang là thành phần được coi là "đã phát sinh" (`VariantUsage`): chỉ ngừng bán, không xoá.
 */
final class EloquentVariantComponents implements VariantComponents, VariantUsage
{
    public function of(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $result = [];
        $rows = DB::table('variant_components as vc')->join('variants as v', 'v.id', '=', 'vc.component_variant_id')
            ->whereIn('vc.variant_id', array_values(array_unique($variantIds)))->orderBy('vc.variant_id')->orderBy('vc.position')->orderBy('vc.id')
            ->get(['vc.variant_id', 'vc.component_variant_id', 'vc.quantity', 'v.status']);
        foreach ($rows as $row) {
            $result[(int) $row->variant_id][] = new VariantComponent((int) $row->component_variant_id, (int) $row->quantity, $row->status === VariantStatus::Active->value);
        }

        return $result;
    }

    public function setsContaining(array $componentVariantIds): array
    {
        return $componentVariantIds === [] ? [] : DB::table('variant_components')->whereIn('component_variant_id', array_values(array_unique($componentVariantIds)))
            ->distinct()->orderBy('variant_id')->pluck('variant_id')->map(fn (mixed $id): int => (int) $id)->all();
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
