<?php

declare(strict_types=1);

namespace Plugin\ProductReviews\Infrastructure;

use Illuminate\Support\Facades\DB;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Contracts\Notifier;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StoreLocale;
use Plugin\ProductReviews\Persistence\Purchase;

/**
 * Mời đánh giá sau khi giao (đặc tả §3.1): mỗi đơn nhiều nhất một tin.
 */
final class ReviewInvitations
{
    public const string TYPE = 'review_request';

    /** Chỉ mời đơn vừa tới hạn; đơn giao từ lâu (nạp lại khi cài plugin, tắt rồi bật lại việc mời) không bị gửi dồn. */
    private const int GRACE_DAYS = 7;

    public function __construct(
        private readonly ReviewSettings $settings,
        private readonly OrderReader $orders,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @return int số đơn đã gửi tin
     */
    public function sendDue(): int
    {
        $days = $this->settings->inviteAfterDays();
        if ($days === 0) {
            return 0;
        }
        $orderIds = Purchase::query()->whereNull('invited_at')->whereNotNull('invite_token')->whereDoesntHave('review')
            ->where('delivered_at', '<=', now()->subDays($days))->where('delivered_at', '>', now()->subDays($days + self::GRACE_DAYS))
            ->distinct()->orderBy('order_id')->pluck('order_id')->all();

        return count(array_filter($orderIds, fn (mixed $orderId): bool => $this->send((int) $orderId)));
    }

    /** Ghi tin và đánh dấu đã mời trong một giao dịch, nên chạy lại hay chạy chồng không gửi hai lần. */
    private function send(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId): bool {
            $purchases = Purchase::query()->where('order_id', $orderId)->whereNull('invited_at')->whereDoesntHave('review')->lockForUpdate()->get();
            $order = $this->orders->find($orderId);
            if ($purchases->isEmpty() || $order === null) {
                return false;
            }
            Purchase::query()->where('order_id', $orderId)->update(['invited_at' => now()]);
            $locale = $order->locale ?? StoreLocale::default();
            $name = $order->recipient['full_name'];

            return $this->notifier->notify(new NotificationRequest(
                type: self::TYPE,
                key: self::TYPE.':'.$orderId,
                recipient: new Recipient(phone: $order->recipient['phone'] ?: null, email: ($order->recipient['email'] ?? null) ?: null, name: $name, customerId: $order->customerId, locale: $locale),
                variables: [
                    'customer_name' => $name,
                    'order_number' => $order->number,
                    'items' => $purchases->map(fn (Purchase $purchase): string => $purchase->product_name.($purchase->variant_label === null ? '' : " ({$purchase->variant_label})"))->implode(', '),
                    'review_url' => LocalizedUrls::route('storefront.p.vani-product-reviews.write', ['token' => $purchases->firstOrFail()->invite_token], $locale),
                ],
            )) !== [];
        });
    }
}
