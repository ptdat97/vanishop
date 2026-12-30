<?php

declare(strict_types=1);

namespace Modules\Cart\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Modules\Shared\Contracts\PluginApi;

/**
 * Giỏ của khách (có `customerId`) còn hàng nhưng không hoạt động quá `core.cart.abandoned_after_minutes` (CartSettings).
 * Phát một lần cho mỗi đợt không hoạt động; khách quay lại sửa giỏ rồi bỏ tiếp thì phát lại.
 * Tin nhắc có thể chờ rồi mới gửi: plugin hỏi lại `AbandonedCarts::isStillAbandoned()` với `cartPublicId` và `lastActivityAt`.
 */
#[PluginApi]
final readonly class CartAbandoned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $cartPublicId,
        public int $customerId,
        public int $itemCount,
        public int $subtotal,
        public string $currency,
        /** ISO-8601 */
        public string $lastActivityAt,
    ) {}
}
