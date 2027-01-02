<?php

declare(strict_types=1);

namespace Modules\Storefront\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Catalog\Contracts\Data\VariantData;
use Modules\Catalog\Contracts\Data\VariantOptionsText;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Storefront\Application\CartLink;

/**
 * Admin → Khách hàng → Link giỏ hàng: chọn món và mã giảm giá, chép link gửi khách. Không tạo đơn và không lưu gì.
 */
final class CartLinkController
{
    public const string PERMISSION = 'storefront.cart_links';

    public function index(): Response
    {
        Gate::authorize(self::PERMISSION);

        return Inertia::render('Storefront::CartLinks/Index', [
            'searchUrl' => route('admin.storefront.cart-links.variants'),
            'previewUrl' => route('admin.storefront.cart-links.preview'),
            'maxItems' => CartLink::MAX_ITEMS,
        ]);
    }

    /** Tìm SKU đang bán theo mã hoặc tên. */
    public function variants(Request $request, VariantDirectory $variants): JsonResponse
    {
        Gate::authorize(self::PERMISSION);
        $text = trim((string) $request->validate(['q' => ['required', 'string', 'max:100']])['q']);
        $selling = array_values(array_filter($variants->search($text, 40), fn (VariantData $variant): bool => $variant->status === 'active' && $variant->productStatus === 'active'));

        return response()->json(['data' => array_map(fn (VariantData $variant): array => [
            'variant_id' => $variant->id, 'sku' => $variant->sku, 'name' => trim($variant->productName.' '.VariantOptionsText::label($variant->options)),
        ], $selling)]);
    }

    /** Link cùng giá, tình trạng hàng và mã như khách sẽ thấy. */
    public function preview(Request $request, CartLink $link): JsonResponse
    {
        Gate::authorize(self::PERMISSION);
        $data = $request->validate([
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.CartLink::MAX_ITEMS],
            'items.*.variant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'voucher' => ['nullable', 'string', 'max:64'],
        ]);
        $quantities = [];
        foreach ($data['items'] as $item) {
            $quantities[(int) $item['variant_id']] = (int) $item['quantity'];
        }
        $voucher = trim((string) ($data['voucher'] ?? '')) ?: null;
        $preview = $link->preview($quantities, $voucher);

        return response()->json([
            'url' => $link->url($quantities, $voucher),
            'items' => array_map(fn (array $item): array => [
                'variant_id' => $item['variant_id'],
                'quantity' => $item['quantity'],
                'line_total' => $item['line_total']['formatted'] ?? null,
                'issue' => $item['issue'] === null ? null : __('storefront::messages.issue_'.$item['issue']),
            ], $preview['items']),
            'subtotal' => $preview['subtotal']['formatted'],
            'voucher_problem' => $voucher === null ? null : $link->voucherProblem($quantities, $voucher),
        ]);
    }
}
