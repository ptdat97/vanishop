<?php

declare(strict_types=1);

namespace Modules\Ordering\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\Contracts\HeldReservations;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Persistence\Models\Order;

/**
 * Tìm hàng còn giữ cho đơn không cần nữa: đơn đã huỷ, đã hoàn tất, mọi kiện đã rời kho, hoặc không có đơn. Nhả hay chốt hàng
 * vốn đi cùng việc đổi trạng thái, nên dòng ở đây là lỗi cần người xem: chỉ báo, vì nhả nhầm là bán quá tồn.
 */
final class OrphanedHolds
{
    /** Khoá do đặt hàng và đơn đổi hàng tạo: "order:{public_id}". Khoá dạng khác không thuộc Ordering. */
    private const string KEY_PREFIX = 'order:';

    /** Mọi kiện đã rời kho thì hàng phải được chốt (trừ tồn), không còn giữ. */
    private const array LEFT_WAREHOUSE = ['shipped', 'delivered', 'returned_to_sender'];

    private const int CHUNK = 500;

    public function __construct(private readonly HeldReservations $holds) {}

    /**
     * @param  int  $graceMinutes  bỏ qua đơn vừa đổi trong N phút: việc chốt hàng có thể đang chạy
     * @return array{checked: int, issues: int}
     */
    public function report(int $graceMinutes): array
    {
        $settledBefore = CarbonImmutable::now()->subMinutes($graceMinutes);
        $checked = 0;
        $orphans = [];
        $after = '';
        while (($active = $this->holds->active($after, self::CHUNK)) !== []) {
            $after = (string) array_key_last($active);
            $active = array_filter($active, fn (string $key): bool => str_starts_with($key, self::KEY_PREFIX), ARRAY_FILTER_USE_KEY);
            $checked += count($active);
            $orders = Order::query()->whereIn('public_id', array_map(fn (string $key): string => substr($key, strlen(self::KEY_PREFIX)), array_keys($active)))
                ->get(['id', 'number', 'reservation_key', 'order_status', 'fulfillment_status', 'updated_at'])->keyBy('reservation_key');

            foreach ($active as $key => $withoutExpiry) {
                $order = $orders->get($key);
                if ($order === null) {
                    // Hàng giữ có hạn thì `vani:inventory:release-expired` tự nhả.
                    if ($withoutExpiry) {
                        $orphans[$key] = $key;
                    }
                } elseif ($this->closed($order) && ($order->updated_at === null || $order->updated_at <= $settledBefore)) {
                    $orphans[$key] = $order->number;
                }
            }
        }

        $issues = $this->holds->reportOrphans($checked, $orphans);
        if ($issues > 0) {
            Log::warning('Còn giữ hàng cho đơn đã đóng — xem "Đối soát tồn kho".', ['issues' => $issues, 'orders' => array_slice(array_values($orphans), 0, 20)]);
        }

        return ['checked' => $checked, 'issues' => $issues];
    }

    private function closed(Order $order): bool
    {
        return in_array($order->order_status, [OrderStatus::Cancelled, OrderStatus::Completed], true)
            || in_array($order->fulfillment_status, self::LEFT_WAREHOUSE, true);
    }
}
