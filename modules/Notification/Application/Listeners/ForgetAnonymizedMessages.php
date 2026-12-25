<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Modules\Customer\Events\CustomerAnonymized;
use Modules\Notification\Application\CustomerMessages;
use Modules\Ordering\Contracts\OrderReader;

/**
 * Khách bị ẩn danh hoá → xoá người nhận và nội dung trong nhật ký gửi tin của khách (L157).
 */
final class ForgetAnonymizedMessages
{
    public function __construct(private readonly CustomerMessages $messages, private readonly OrderReader $orders) {}

    public function handle(CustomerAnonymized $event): void
    {
        $this->messages->forget($event->customerId, $this->orders->customerOrderIds($event->customerId));
    }
}
