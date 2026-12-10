<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Http\Controllers\Storefront;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugin\Loyalty\Application\AccountSummary;

/**
 * Storefront API (spec §7.2): điểm, hạng của khách đang đăng nhập và lịch sử điểm. Không cache (dữ liệu riêng của khách).
 */
final class LoyaltyApiController
{
    public function __construct(private readonly AccountSummary $summary) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->summary->of($this->customerId($request))])->header('Cache-Control', 'private, no-store');
    }

    public function ledger(Request $request): JsonResponse
    {
        $page = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']])['page'] ?? 1;

        return response()->json($this->summary->ledger($this->customerId($request), (int) $page))->header('Cache-Control', 'private, no-store');
    }

    private function customerId(Request $request): int
    {
        return (int) $request->attributes->get('customer')->id;
    }
}
