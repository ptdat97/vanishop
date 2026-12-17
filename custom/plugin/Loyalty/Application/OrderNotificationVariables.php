<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Application;

use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Support\MoneyFormatter;
use Plugin\Loyalty\LoyaltyServiceProvider;
use Plugin\Loyalty\Persistence\LoyaltyAccount;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry as Entry;

/**
 * Biến điểm cho mẫu tin về đơn (spec §7.2, filter `vani.service.notification.request`): tin có `order_number` của đơn gắn
 * khách nhận thêm `loyalty_points_earned` (điểm đơn được tích — đã ghi sổ, hoặc ước tính nếu listener tích điểm chưa
 * chạy), `loyalty_points_used` (điểm đã đổi cho đơn), `loyalty_points_available` (số dư khả dụng).
 */
final class OrderNotificationVariables
{
    public function __construct(private readonly OrderReader $orders, private readonly OrderPoints $points, private readonly MoneyFormatter $money) {}

    public function __invoke(NotificationRequest $request): NotificationRequest
    {
        $number = $request->variables['order_number'] ?? null;
        $order = is_string($number) && $number !== '' ? $this->orders->findByNumber($number) : null;
        if ($order === null || $order->customerId === null) {
            return $request;
        }
        $earned = Entry::query()->where('type', Entry::EARN)->where('order_id', $order->id)->value('points');
        $used = (int) ($order->meta[LoyaltyServiceProvider::ID]['redeem_points'] ?? 0);
        $format = $this->money->number(...);

        return new NotificationRequest($request->type, $request->key, $request->recipient, [
            ...$request->variables,
            'loyalty_points_earned' => $format($earned === null ? $this->points->estimate($order) : (int) $earned),
            'loyalty_points_used' => $format($used),
            'loyalty_points_available' => $format((int) (LoyaltyAccount::query()->whereKey($order->customerId)->value('available') ?? 0)),
        ], $request->category);
    }
}
