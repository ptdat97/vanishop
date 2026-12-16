<?php

declare(strict_types=1);

namespace Plugin\Wishlist\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Plugin\Wishlist\Http\Requests\WishlistItemRequest;
use Plugin\Wishlist\Infrastructure\Wishlists;

/**
 * Storefront API (Bearer) cho app: danh sách (thẻ sản phẩm; mẫu không còn bán có `product: null`), thêm, bỏ.
 */
final class WishlistApiController
{
    public function __construct(private readonly Wishlists $wishlists) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => array_map(
            fn (array $item): array => ['product_id' => $item['product_id'], 'product' => $item['card']],
            $this->wishlists->cards($this->customerId($request)),
        )]);
    }

    /** Id mẫu trong danh sách — JS tô nút tim (nhẹ hơn `items`, không dựng thẻ sản phẩm). Không cache. */
    public function ids(Request $request): JsonResponse
    {
        return response()->json(['data' => ['ids' => $this->wishlists->ids($this->customerId($request))]])->header('Cache-Control', 'private, no-store');
    }

    /** Gộp danh sách của trình duyệt (khách vãng lai lưu ở localStorage) khi đăng nhập: bỏ trùng, bỏ mẫu không bán, giữ giới hạn. */
    public function merge(Request $request): JsonResponse
    {
        $data = $request->validate(['product_ids' => ['present', 'array', 'max:'.Wishlists::MAX], 'product_ids.*' => ['integer', 'min:1']]);
        $added = $this->wishlists->add($this->customerId($request), array_values(array_map('intval', $data['product_ids'])));

        return response()->json(['data' => ['added' => $added, 'ids' => $this->wishlists->ids($this->customerId($request))]]);
    }

    public function store(WishlistItemRequest $request): JsonResponse
    {
        $data = $request->validated();
        $customerId = $this->customerId($request);
        $productId = (int) $data['product_id'];
        $added = in_array($productId, $this->wishlists->ids($customerId), true) || $this->wishlists->add($customerId, [$productId]) > 0
            // Request song song (bấm tim hai lần) vừa thêm mẫu này: coi như đã thêm.
            || in_array($productId, $this->wishlists->ids($customerId), true);
        if (! $added) {
            return response()->json(['error' => ['code' => 'wishlist.unavailable', 'message' => __('vani-wishlist::storefront.add_failed', ['max' => Wishlists::MAX])]], 422);
        }

        return response()->json(['data' => ['ids' => $this->wishlists->ids($customerId)]], 201);
    }

    public function destroy(Request $request, int $product): JsonResponse
    {
        $this->wishlists->remove($this->customerId($request), $product);

        return response()->json(['data' => ['ids' => $this->wishlists->ids($this->customerId($request))]]);
    }

    private function customerId(Request $request): int
    {
        return (int) $request->attributes->get('customer')->id;
    }
}
