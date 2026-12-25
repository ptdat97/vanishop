<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Http\Controllers;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Plugin\ProductReviews\Http\Requests\ReviewRequest;
use Plugin\ProductReviews\Infrastructure\ReviewReader;
use Plugin\ProductReviews\Infrastructure\ReviewRejected;
use Plugin\ProductReviews\Infrastructure\ReviewWriter;
use Plugin\ProductReviews\Persistence\Purchase;
use Plugin\ProductReviews\Persistence\Review;

/**
 * Storefront API của đánh giá (đặc tả §4): theme (product-reviews.js) và client ngoài dùng chung.
 */
final class ReviewApiController
{
    public function __construct(private readonly ReviewReader $reader, private readonly ReviewWriter $writer) {}

    public function index(Request $request, int $product): JsonResponse
    {
        $filters = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'with_photos' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(ReviewReader::SORTS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $page = $this->reader->published(
            $product, isset($filters['rating']) ? (int) $filters['rating'] : null, (bool) ($filters['with_photos'] ?? false),
            $filters['sort'] ?? 'newest', (int) ($filters['page'] ?? 1),
        );

        return response()->json([
            'data' => $this->reader->present($page->items()),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function pending(Request $request): JsonResponse
    {
        return self::privately(['data' => $this->reader->pending((int) self::customerId($request))]);
    }

    public function mine(Request $request): JsonResponse
    {
        return self::privately(['data' => $this->reader->mine((int) self::customerId($request))]);
    }

    public function invitation(string $token): JsonResponse
    {
        $items = $this->reader->invitation($token);

        return $items === [] ? self::notFound() : self::privately(['data' => $items]);
    }

    public function store(ReviewRequest $request): JsonResponse
    {
        $purchase = Purchase::query()->find((int) $request->validated('purchase_id'));
        if ($purchase === null || ! self::owns($request, $purchase)) {
            return self::notFound();
        }

        return $this->written(fn (): Review => $this->writer->submit($purchase, $request->review(), $request->photos()), 201);
    }

    public function update(ReviewRequest $request, int $review): JsonResponse
    {
        $current = Review::query()->with('purchase')->find($review);
        if ($current === null || ! self::owns($request, $current->purchase)) {
            return self::notFound();
        }

        return $this->written(fn (): Review => $this->writer->edit($current, $request->review(), $request->photos(), $request->removedPhotos()), 200);
    }

    /**
     * @param  Closure(): Review  $write
     */
    private function written(Closure $write, int $status): JsonResponse
    {
        try {
            return self::privately(['data' => $this->reader->own($write())], $status);
        } catch (ReviewRejected $e) {
            return response()->json(['error' => ['code' => $e->reason, 'message' => __('vani-product-reviews::storefront.rejected.'.$e->reason)]], 422);
        }
    }

    /** Người gửi có link của đơn, hoặc đang đăng nhập đúng tài khoản đã mua. */
    private static function owns(ReviewRequest $request, Purchase $purchase): bool
    {
        $token = (string) $request->validated('token');
        $customerId = self::customerId($request);

        return ($token !== '' && $purchase->invite_token !== null && hash_equals($purchase->invite_token, $token))
            || ($customerId !== null && $purchase->customer_id === $customerId);
    }

    private static function customerId(Request $request): ?int
    {
        $customer = $request->attributes->get('customer');

        return $customer === null ? null : (int) $customer->id;
    }

    private static function notFound(): JsonResponse
    {
        return response()->json(['error' => ['code' => 'not_found', 'message' => __('vani-product-reviews::storefront.not_found')]], 404);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function privately(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
