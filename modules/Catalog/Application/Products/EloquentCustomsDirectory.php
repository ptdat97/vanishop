<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CustomsDirectory;
use Modules\Catalog\Contracts\Data\CustomsData;

final class EloquentCustomsDirectory implements CustomsDirectory
{
    public function forVariants(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $rows = DB::table('variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereIn('v.id', array_values(array_unique($variantIds)))
            ->whereNotNull('p.hs_code')->whereNotNull('p.origin_country')->whereNotNull('p.customs_description')
            ->get(['v.id', 'v.weight_gram', 'p.hs_code', 'p.origin_country', 'p.customs_description']);
        $setWeights = $this->setWeights($rows->filter(fn (object $row): bool => (int) $row->weight_gram <= 0)->pluck('id')->all());

        $found = [];
        foreach ($rows as $row) {
            $weight = (int) $row->weight_gram > 0 ? (int) $row->weight_gram : ($setWeights[(int) $row->id] ?? 0);
            if ($weight > 0) {
                $found[(int) $row->id] = new CustomsData((string) $row->hs_code, (string) $row->origin_country, (string) $row->customs_description, $weight);
            }
        }

        return $found;
    }

    /**
     * Set không nhập khối lượng riêng: cộng từ các món; một món chưa nhập khối lượng thì set cũng chưa có.
     *
     * @param  array<int, mixed>  $variantIds
     * @return array<int, int>
     */
    private function setWeights(array $variantIds): array
    {
        $weights = [];
        $rows = $variantIds === [] ? [] : DB::table('variant_components as vc')->join('variants as v', 'v.id', '=', 'vc.component_variant_id')
            ->whereIn('vc.variant_id', $variantIds)->get(['vc.variant_id', 'vc.quantity', 'v.weight_gram']);
        foreach ($rows as $row) {
            $weights[(int) $row->variant_id][] = (int) $row->weight_gram * (int) $row->quantity;
        }

        return array_map(fn (array $parts): int => in_array(0, $parts, true) ? 0 : array_sum($parts), $weights);
    }
}
