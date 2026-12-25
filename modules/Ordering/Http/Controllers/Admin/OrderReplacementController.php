<?php

declare(strict_types=1);

namespace Modules\Ordering\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Ordering\Application\OrderReplacements;
use Modules\Ordering\Persistence\Models\Order;

/**
 * Đổi hàng đã đặt sang mẫu khác trước khi hàng rời kho (L117): xem giá và tổng mới, lưu. Tìm SKU dùng chung với thêm hàng.
 */
final class OrderReplacementController
{
    private const array TARGET = [
        'variant_id' => ['required', 'integer', 'min:1'],
        'quantity' => ['required', 'integer', 'min:1', 'max:1000'],
    ];

    public function preview(Order $order, int $line, Request $request, OrderReplacements $replacements): JsonResponse
    {
        Gate::authorize('orders.manage');
        $data = $request->validate(self::TARGET);

        return response()->json($replacements->preview($order, $line, (int) $data['variant_id'], (int) $data['quantity']));
    }

    public function store(Order $order, int $line, Request $request, OrderReplacements $replacements): RedirectResponse
    {
        Gate::authorize('orders.manage');
        $data = $request->validate([
            ...self::TARGET,
            'reason' => ['required', 'string', 'max:255'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'customer_agreed' => ['sometimes', 'boolean'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);
        $replacements->replace($order->id, $line, (int) $data['variant_id'], (int) $data['quantity'], $data['reason'], (int) $data['lock_version'], (int) $data['expected_total'], $request->boolean('customer_agreed'));

        return back()->with('success', __('ordering::messages.line_replaced'));
    }
}
