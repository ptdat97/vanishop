<?php

declare(strict_types=1);

namespace Modules\Customer\Application;

use Modules\Customer\Persistence\Models\Customer;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/**
 * Thống kê mua của khách (số đơn, tổng chi tiêu, ngày mua đầu/cuối) — tính lại từ đơn hàng nên idempotent (R18).
 * Mua theo brand: báo cáo từ snapshot brand trên dòng đơn, không lưu ở đây.
 */
final class CustomerStats
{
    public function __construct(
        private readonly OrderReader $orders,
        private readonly CurrentContext $context,
    ) {}

    public function recompute(int $customerId): void
    {
        $stats = $this->context->runAs(ContextScope::system('customer stats'), fn (): array => $this->orders->customerStats($customerId));

        Customer::query()->whereKey($customerId)->update($stats);
    }
}
