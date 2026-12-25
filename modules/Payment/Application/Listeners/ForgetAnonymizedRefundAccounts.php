<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Listeners;

use Modules\Customer\Events\CustomerAnonymized;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Payment\Application\RefundAccountBook;

/**
 * Khách bị ẩn danh hoá → xoá tài khoản nhận tiền hoàn của mọi đơn của khách.
 */
final class ForgetAnonymizedRefundAccounts
{
    public function __construct(
        private readonly OrderReader $orders,
        private readonly RefundAccountBook $accounts,
    ) {}

    public function handle(CustomerAnonymized $event): void
    {
        $this->accounts->forget($this->orders->customerOrderIds($event->customerId));
    }
}
