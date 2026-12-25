<?php

declare(strict_types=1);

namespace Modules\Ordering\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Contracts\Data\VariantData;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Ordering\Application\OrderAdditions;
use Modules\Ordering\Persistence\Models\Order;

/**
 * Thêm hàng vào đơn trước khi hàng rời kho (L117): tìm SKU, xem giá và tổng mới, lưu.
 */
final class OrderAdditionController
{
    /** Tìm SKU đang bán theo mã hoặc tên. */
    public function variants(Request $request, VariantDirectory $variants): JsonResponse
    {
        Gate::authorize('orders.manage');
        $text = trim((string) $request->validate(['q' => ['required', 'string', 'max:100']])['q']);
        $active = array_values(array_filter($variants->search($text, 40), fn (VariantData $variant): bool => $variant->status === 'active'));

        return response()->json(['data' => array_map(fn (VariantData $variant): array => [
            'variant_id' => $variant->id, 'sku' => $variant->sku, 'name' => trim($variant->productName.' '.VariantOptionsText::label($variant->options)),
        ], $active)]);
    }

    public function preview(Order $order, Request $request, OrderAdditions $additions): JsonResponse
    {
        Gate::authorize('orders.manage');

        return response()->json($additions->preview($order, $this->quantities($request->validate($this->lineRules()))));
    }

    public function store(Order $order, Request $request, OrderAdditions $additions): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $data = $request->validate([
            ...$this->lineRules(),
            'reason' => ['required', 'string', 'max:255'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'customer_agreed' => ['sometimes', 'boolean'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        $additions->add($order->id, $this->quantities($data), $data['reason'], (int) $data['lock_version'], (int) $data['expected_total'], $request->boolean('customer_agreed'));

        return back()->with('success', __('ordering::messages.lines_added'));
    }

    /**
     * @return array<string, list<string>>
     */
    private function lineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'lines.*.variant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, int>
     */
    private function quantities(array $data): array
    {
        $quantities = [];
        foreach ((array) $data['lines'] as $line) {
            $quantities[(int) $line['variant_id']] = (int) $line['quantity'];
        }

        return $quantities;
    }
}
