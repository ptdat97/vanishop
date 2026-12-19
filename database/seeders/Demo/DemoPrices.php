<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Closure;
use Illuminate\Support\Facades\DB;

/** Dòng giá cho bảng giá demo, tính từ giá niêm yết của sản phẩm `VS-*` trừ set (giá set đi theo giá món; làm tròn 10.000 ₫). */
final class DemoPrices
{
    /**
     * @param  Closure(string): bool  $accepts  nhận mã sản phẩm
     * @return list<array{variant_id: int, amount: int, compare_at_amount: null}>
     */
    public static function discounted(float $ratio, Closure $accepts): array
    {
        return DB::table('prices')->join('price_lists', 'price_lists.id', '=', 'prices.price_list_id')
            ->join('variants', 'variants.id', '=', 'prices.variant_id')->join('products', 'products.id', '=', 'variants.product_id')
            ->where('price_lists.code', 'base')->where('products.product_code', 'like', 'VS-%')->where('products.product_code', 'not like', 'VS-S%')->orderBy('variants.id')
            ->get(['variants.id', 'prices.amount', 'products.product_code'])
            ->filter(fn (object $row): bool => $accepts((string) $row->product_code))
            ->map(fn (object $row): array => ['variant_id' => (int) $row->id, 'amount' => (int) (round((int) $row->amount * $ratio / 10_000) * 10_000), 'compare_at_amount' => null])
            ->values()->all();
    }
}
