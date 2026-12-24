<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shared\Support\StoreClock;
use Plugin\BackInStock\Http\Requests\SubscriptionRequest;
use Plugin\BackInStock\Infrastructure\SubscriptionRejected;
use Plugin\BackInStock\Infrastructure\Subscriptions;
use Plugin\BackInStock\Persistence\Subscription;

/**
 * Storefront API của khách chờ hàng (đặc tả §3.1): theme (back-in-stock.js) và client ngoài dùng chung.
 */
final class SubscriptionApiController
{
    public function __construct(private readonly Subscriptions $subscriptions) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => array_map(
            fn (array $item): array => [...self::present($item['subscription']), 'product' => $item['product']],
            $this->subscriptions->ofCustomer(self::customerId($request)),
        )])->header('Cache-Control', 'private, no-store');
    }

    public function store(SubscriptionRequest $request): JsonResponse
    {
        try {
            $subscription = $this->subscriptions->subscribe(
                (int) $request->validated('variant_id'), $request->email(), $request->phone(), $request->customerId(), $request->bearerToken() === null ? 'web' : 'app',
            );
        } catch (SubscriptionRejected $e) {
            return response()->json(['error' => ['code' => $e->reason, 'message' => __('vani-back-in-stock::storefront.rejected.'.$e->reason, ['max' => Subscriptions::MAX_WAITING])]], 422);
        }

        return response()->json(['data' => self::present($subscription)], 201);
    }

    public function destroy(Request $request, int $subscription): JsonResponse
    {
        return $this->cancelled($this->subscriptions->cancelOwn(self::customerId($request), $subscription));
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:64']]);

        return $this->cancelled($this->subscriptions->cancelByToken((string) $data['token']));
    }

    private function cancelled(?Subscription $subscription): JsonResponse
    {
        return $subscription === null
            ? response()->json(['error' => ['code' => 'not_found', 'message' => __('vani-back-in-stock::storefront.not_found')]], 404)
            : response()->json(['data' => self::present($subscription)]);
    }

    /**
     * @return array{id: int, variant_id: int, variant_label: string|null, status: string, created_at: string|null, notified_at: string|null}
     */
    private static function present(Subscription $subscription): array
    {
        return [
            'id' => $subscription->id,
            'variant_id' => $subscription->variant_id,
            'variant_label' => $subscription->variant_label,
            'status' => $subscription->status,
            'created_at' => StoreClock::iso($subscription->created_at),
            'notified_at' => StoreClock::iso($subscription->notified_at),
        ];
    }

    private static function customerId(Request $request): int
    {
        return (int) $request->attributes->get('customer')->id;
    }
}
