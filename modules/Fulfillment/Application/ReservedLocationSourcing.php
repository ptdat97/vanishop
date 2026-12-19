<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Application;

use Modules\Fulfillment\Contracts\Data\AllocationProposal;
use Modules\Fulfillment\Contracts\Data\SourcingRequest;
use Modules\Fulfillment\Contracts\SourcingStrategy;

/**
 * Giao từ đúng location đã giữ hàng lúc đặt (Inventory đã chọn theo priority). Một shipment mỗi location; set không chia
 * món ra nhiều shipment.
 */
final class ReservedLocationSourcing implements SourcingStrategy
{
    public const string CODE = 'reserved_locations';

    public function code(): string
    {
        return self::CODE;
    }

    public function allocate(SourcingRequest $request): array
    {
        // Hàng đang giữ theo kho: món giữ cho set tách khỏi cùng SKU bán lẻ (ADR-059).
        $held = [];
        foreach ($request->reserved as $reserved) {
            $owner = $reserved->setVariantId ?? 0;
            $held[$reserved->locationId][$owner][$reserved->variantId] = ($held[$reserved->locationId][$owner][$reserved->variantId] ?? 0) + $reserved->quantity;
        }

        $byLocation = [];
        foreach ($request->lines as $line) {
            $owner = $line->components === [] ? 0 : $line->variantId;
            $perUnit = $line->stockQuantities(1);
            $remaining = $line->quantity;
            foreach (array_keys($held) as $locationId) {
                // Set đi trọn trong một kiện: số set giao từ một kho = số bộ đủ món đang giữ ở kho đó.
                $take = $remaining;
                foreach ($perUnit as $variantId => $count) {
                    $take = min($take, intdiv($held[$locationId][$owner][$variantId] ?? 0, $count));
                }
                if ($take === 0) {
                    continue;
                }
                foreach ($perUnit as $variantId => $count) {
                    $held[$locationId][$owner][$variantId] -= $take * $count;
                }
                $byLocation[$locationId][$line->id] = $take;
                $remaining -= $take;
            }
        }

        ksort($byLocation);

        return array_map(fn (int $locationId, array $lines): AllocationProposal => new AllocationProposal($locationId, $lines), array_keys($byLocation), array_values($byLocation));
    }
}
