<?php

declare(strict_types=1);

namespace Plugin\BackInStock\Infrastructure;

use Modules\Inventory\Contracts\AvailabilityReader;
use Modules\Inventory\Contracts\Backorders;

/**
 * Số hàng có thật của SKU. ATS của Core cộng cả hạn mức đặt trước (ADR-047); mở đặt trước chưa phải là có hàng lại nên trừ ra.
 */
final class SellableStock
{
    public function __construct(private readonly AvailabilityReader $availability, private readonly Backorders $backorders) {}

    /**
     * @param  list<int>  $variantIds
     * @return array<int, int> variant id => số có thật; AvailabilityReader::UNLIMITED khi không theo dõi tồn
     */
    public function of(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $available = $this->availability->forVariants($variantIds);
        foreach ($this->backorders->status($variantIds) as $variantId => $backorder) {
            if (($available[$variantId] ?? 0) < AvailabilityReader::UNLIMITED) {
                $available[$variantId] = max(0, ($available[$variantId] ?? 0) - $backorder['limit']);
            }
        }

        return $available;
    }

    /** SKU mua được ngay, kể cả bằng đặt trước — khi đó không nhận đăng ký (đặc tả D4). */
    public function purchasable(int $variantId): bool
    {
        return ($this->availability->forVariants([$variantId])[$variantId] ?? 0) > 0;
    }
}
