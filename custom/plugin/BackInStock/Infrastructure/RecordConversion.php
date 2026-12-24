<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Ordering\Contracts\Data\OrderLineData;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Contracts\PhoneNumberPolicy;
use Plugin\BackInStock\Persistence\Subscription;

/**
 * Đơn vừa đặt có SKU mà khách này được báo trong 7 ngày qua → ghi vào đăng ký (đặc tả §2.4, chỉ cho thống kê).
 */
final class RecordConversion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const int WINDOW_DAYS = 7;

    public int $tries = 3;

    public function __construct(public readonly int $orderId)
    {
        $this->onQueue('bulk');
    }

    public function handle(OrderReader $orders, PhoneNumberPolicy $phones): void
    {
        $order = $orders->find($this->orderId);
        if ($order === null) {
            return;
        }
        $variantIds = array_values(array_unique(array_map(fn (OrderLineData $line): int => $line->variantId, $orders->lines($order->id))));
        $email = mb_strtolower(trim((string) ($order->recipient['email'] ?? '')));
        $phone = $phones->normalize((string) $order->recipient['phone']);
        if ($variantIds === [] || ($order->customerId === null && $email === '' && $phone === null)) {
            return;
        }

        Subscription::query()->whereIn('variant_id', $variantIds)->whereNull('converted_order_id')
            ->where('status', Subscription::NOTIFIED)->where('notified_at', '>=', now()->subDays(self::WINDOW_DAYS))
            ->where(fn (Builder $query) => $query
                ->when($order->customerId !== null, fn (Builder $inner) => $inner->orWhere('customer_id', $order->customerId))
                ->when($email !== '', fn (Builder $inner) => $inner->orWhere('email', $email))
                ->when($phone !== null, fn (Builder $inner) => $inner->orWhere('phone', $phone)))
            ->update(['converted_order_id' => $order->id]);
    }
}
