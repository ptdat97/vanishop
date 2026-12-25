<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Catalog\Contracts\VariantDirectory;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\OrderReader;
use Plugin\ProductReviews\Persistence\Purchase;

/**
 * Sổ "đã nhận hàng" (đặc tả §2): mỗi dòng đơn đã giao một dòng. Ghi lại nhiều lần không tạo trùng.
 */
final class PurchaseLedger
{
    private const int BATCH = 200;

    public function __construct(private readonly OrderReader $orders, private readonly VariantDirectory $variants) {}

    public function delivered(int $orderId): void
    {
        $order = $this->orders->find($orderId);
        if ($order !== null) {
            $this->record([$order]);
        }
    }

    /**
     * Nạp đơn đã giao từ mốc `$since`: đơn giao trước khi cài plugin và lần giao bị mất event.
     *
     * @return int số dòng đơn mới vào sổ
     */
    public function backfill(DateTimeInterface $since): int
    {
        $added = 0;
        $cursor = $since;
        $afterId = null;
        do {
            $orders = $this->orders->changedSince($cursor, $afterId, self::BATCH);
            $added += $this->record($orders);
            $last = end($orders);
            if ($last !== false) {
                [$cursor, $afterId] = [Carbon::parse((string) $last->updatedAt), $last->id];
            }
        } while (count($orders) === self::BATCH);

        return $added;
    }

    /** Khách gộp hồ sơ: sổ và đánh giá theo hồ sơ đích. */
    public function move(int $fromCustomerId, int $toCustomerId): void
    {
        Purchase::query()->where('customer_id', $fromCustomerId)->update(['customer_id' => $toCustomerId]);
    }

    /** Khách ẩn danh hoá: bỏ dòng chưa đánh giá; dòng đã đánh giá không còn nối với khách, link mời hết dùng được. */
    public function forget(int $customerId): void
    {
        Purchase::query()->where('customer_id', $customerId)->whereDoesntHave('review')->delete();
        Purchase::query()->where('customer_id', $customerId)->update(['customer_id' => null, 'invite_token' => null]);
    }

    /**
     * @param  list<OrderData>  $orders
     */
    private function record(array $orders): int
    {
        $orders = array_column(array_filter($orders, fn (OrderData $order): bool => $order->fulfillmentStatus === 'delivered'), null, 'id');
        if ($orders === []) {
            return 0;
        }
        $orderIds = array_keys($orders);
        $lines = $this->orders->linesOf($orderIds);
        $milestones = $this->orders->milestones($orderIds);
        $productIds = $this->variants->productIdsOf(array_values(array_unique(array_merge([], ...array_map(fn (array $of): array => array_column($of, 'variantId'), array_values($lines))))));
        $tokens = Purchase::query()->whereIn('order_id', $orderIds)->whereNotNull('invite_token')->pluck('invite_token', 'order_id')->all();

        $rows = [];
        foreach ($lines as $orderId => $orderLines) {
            $token = $tokens[$orderId] ?? Str::random(48);
            foreach ($orderLines as $line) {
                $productId = $productIds[$line->variantId] ?? null;
                if ($productId === null || $line->quantity < 1) {
                    continue;
                }
                $rows[] = [
                    'order_id' => $orderId, 'order_number' => $orders[$orderId]->number, 'order_line_id' => $line->id,
                    'customer_id' => $orders[$orderId]->customerId, 'variant_id' => $line->variantId, 'product_id' => $productId,
                    'product_name' => mb_substr($line->productName, 0, 255),
                    'variant_label' => mb_substr(implode(' / ', array_column($line->variantOptions, 'value')), 0, 190) ?: null,
                    'invite_token' => $token, 'delivered_at' => Carbon::parse($milestones[$orderId]['delivered']['at'] ?? now())->utc(),
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }

        return $rows === [] ? 0 : Purchase::query()->insertOrIgnore($rows);
    }
}
