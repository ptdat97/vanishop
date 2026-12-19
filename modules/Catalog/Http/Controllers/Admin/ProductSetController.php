<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Application\Products\ProductSetForm;
use Modules\Catalog\Application\Products\VariantComponentEditor;
use Modules\Catalog\Persistence\Models\Product;

/**
 * Thẻ "Set gồm các món" ở trang sửa sản phẩm: tìm món, lưu thành phần của mọi SKU một lần.
 */
final class ProductSetController
{
    public function __construct(private readonly ProductSetForm $sets) {}

    public function candidates(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('catalog.manage');
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $this->sets->candidates($product, trim((string) ($data['q'] ?? '')))]);
    }

    public function update(Product $product, Request $request): RedirectResponse
    {
        Gate::authorize('catalog.manage');
        $data = $request->validate([
            'items' => ['present', 'array', 'list', 'max:'.VariantComponentEditor::MAX_COMPONENTS],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.VariantComponentEditor::MAX_QUANTITY],
            'items.*.picks' => ['present', 'array'],
            'items.*.picks.*' => ['nullable', 'integer', 'min:1'],
            'discount_percent' => ['nullable', 'integer', 'min:0', 'max:99'],
        ]);
        $items = array_map(fn (array $item): array => [
            'quantity' => (int) $item['quantity'],
            'picks' => array_map(fn (mixed $id): ?int => $id === null ? null : (int) $id, $item['picks']),
        ], $data['items']);
        // Cách tính giá là quyền sửa giá; người chỉ sửa sản phẩm giữ nguyên cách tính đang dùng.
        $discount = Gate::allows('pricing.manage')
            ? (isset($data['discount_percent']) ? (int) $data['discount_percent'] : null)
            : $this->sets->discountPercent($product);

        $this->sets->save($product, $items, $discount);

        return back()->with('success', __('catalog::messages.saved'));
    }
}
