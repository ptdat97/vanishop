<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Ordering\Contracts\Data\OrderData;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Returns\Contracts\ReturnStatistics;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;

/**
 * Bù điểm khi listener không chạy (tiến trình chết sau commit, plugin tạm tắt): so đơn mua thêm hàng, đổi mẫu, đã huỷ, huỷ một phần, trả hàng, hoàn
 * tất với sổ điểm rồi chạy lại đúng thao tác của listener. Khoá chống trùng của sổ (`type, order_id, reference`) giữ cho việc
 * đã ghi không bị ghi lần nữa.
 *
 * Chỉ xét đơn đã có dòng tích hoặc dùng điểm: dòng tích ghi cùng transaction đặt hàng, nên đơn không có là đơn đặt khi plugin
 * tắt (hoặc không đủ một điểm) — không tặng điểm.
 */
final class MissedEvents
{
    /** Listener của việc vừa commit có thể còn đang chạy. */
    private const int GRACE_MINUTES = 10;

    /** Trả hàng có thể đến lâu sau khi đặt: hạn trả tối đa 90 ngày, cộng thời gian giao và xử lý. */
    private const int RETURN_LOOKBACK_DAYS = 180;

    private const int CHUNK = 200;

    /** @var array<int, true> đơn vừa được bù */
    private array $repaired = [];

    public function __construct(
        private readonly OrderReader $orders,
        private readonly ReturnStatistics $returns,
        private readonly OrderPoints $points,
    ) {}

    /** Rà đơn đổi trong `$days` ngày qua; trả số đơn phải bù. */
    public function replay(int $days): int
    {
        $this->repaired = [];
        $settled = CarbonImmutable::now()->subMinutes(self::GRACE_MINUTES);

        // Trả hàng trước khi hoàn tất: điểm bị thu hồi khi còn chờ, đúng thứ tự của luồng thật.
        $this->replayReturns(CarbonImmutable::now()->subDays(max($days, self::RETURN_LOOKBACK_DAYS)), $settled);
        $this->replayOrders(CarbonImmutable::now()->subDays($days), $settled);

        if ($this->repaired !== []) {
            Log::warning('Đã bù điểm cho đơn bị mất sự kiện.', ['orders' => count($this->repaired), 'sample' => array_slice(array_keys($this->repaired), 0, 20)]);
        }

        return count($this->repaired);
    }

    private function replayReturns(CarbonImmutable $from, CarbonImmutable $settled): void
    {
        Entry::query()->whereIn('type', [Entry::EARN, Entry::REDEEM])->where('order_id', '>', 0)->where('created_at', '>=', $from)
            ->chunkById(self::CHUNK, function (Collection $entries) use ($settled): void {
                foreach ($this->returns->resolvedByOrders($entries->pluck('order_id')->unique()->values()->all()) as $orderId => $returns) {
                    foreach ($returns as $return) {
                        if ($return['resolved_at'] !== null && CarbonImmutable::parse($return['resolved_at'])->lte($settled)) {
                            $this->mark($orderId, $this->points->takeBackReturn($orderId, $return['return_id'], $return['refunded_amount'], $return['lines']));
                        }
                    }
                }
            });
    }

    private function replayOrders(CarbonImmutable $since, CarbonImmutable $settled): void
    {
        $afterId = null;
        do {
            $page = $this->orders->changedSince($since, $afterId, self::CHUNK);
            $known = Entry::query()->whereIn('type', [Entry::EARN, Entry::REDEEM])->whereIn('order_id', array_map(fn (OrderData $order): int => $order->id, $page))
                ->distinct()->pluck('order_id')->flip();
            foreach ($page as $order) {
                $since = CarbonImmutable::parse((string) $order->updatedAt)->setTimezone((string) config('app.timezone')); // cột lưu theo giờ ứng dụng
                $afterId = $order->id;
                if ($since->gt($settled)) {
                    return; // theo thứ tự thời gian: các đơn sau còn mới hơn
                }
                if ($known->has($order->id)) {
                    $this->mark($order->id, $this->replayOrder($order));
                }
            }
        } while (count($page) === self::CHUNK);
    }

    private function replayOrder(OrderData $order): bool
    {
        // Hàng mua thêm trước: thu hồi của lần huỷ sau tính theo cơ sở đã gồm phần mua thêm.
        $changed = $this->points->earnMore($order->id);
        foreach ($this->orders->replacements($order->id) as $replacement) {
            $changed = $this->points->takeBackReplacement($order->id, $replacement) || $changed;
        }
        foreach ($this->orders->cancellations($order->id) as $cancellation) {
            // Tiền hàng của phần huỷ, như Σ `OrderLinesCancelled::$lines[].amount` (số ròng cộng lại khuyến mãi thu hồi).
            $changed = $this->points->takeBackLines($order->id, $cancellation['cancellation_id'], $cancellation['amount'] + $cancellation['promotion_clawback'], $cancellation['lines']) || $changed;
        }

        return match ($order->status) {
            OrderStatus::Cancelled => $this->points->cancel($order->id),
            OrderStatus::Completed => $this->points->complete($order->id),
            default => false,
        } || $changed;
    }

    private function mark(int $orderId, bool $changed): void
    {
        if ($changed) {
            $this->repaired[$orderId] = true;
        }
    }
}
