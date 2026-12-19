<?php

declare(strict_types=1);

namespace Plugin\Loyalty\Database;

use Modules\Extension\Contracts\DemoContent;
use Modules\Extension\Contracts\DemoStore;
use Plugin\Loyalty\Application\Ledger;
use Plugin\Loyalty\Persistence\LoyaltyLedgerEntry;

/** Cộng điểm tặng cho khách demo `lan.nguyen@example.com` để thử đổi điểm ở checkout; điểm tích theo đơn do đơn demo tự ghi. */
final class LoyaltyDemoContent implements DemoContent
{
    public function __construct(private readonly Ledger $ledger) {}

    public function seed(DemoStore $store): void
    {
        $customerId = $store->customerId('lan.nguyen@example.com');
        if ($customerId !== null && ! LoyaltyLedgerEntry::query()->where('customer_id', $customerId)->where('type', LoyaltyLedgerEntry::ADJUST)->exists()) {
            $this->ledger->adjust($customerId, 500, 'Tặng điểm khách thân thiết (demo)', 'demo');
        }
    }

    public function links(): array
    {
        return [];
    }

    public function homeBlocks(DemoStore $store): array
    {
        return [];
    }
}
