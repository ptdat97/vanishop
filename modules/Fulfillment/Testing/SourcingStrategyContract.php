<?php

declare(strict_types=1);

namespace Modules\Fulfillment\Testing;

use Closure;
use Modules\Fulfillment\Contracts\Data\AllocationProposal;
use Modules\Fulfillment\Contracts\Data\SourcingRequest;
use Modules\Fulfillment\Contracts\SourcingStrategy;
use Modules\Inventory\Contracts\Data\ReservedLine;
use Modules\Ordering\Contracts\Data\OrderLineComponent;
use Modules\Ordering\Contracts\Data\OrderLineData;

/**
 * Contract test cho SourcingStrategy. Kiểm tra: mã ổn định; mỗi dòng đơn được phân bổ ĐÚNG số lượng đặt; chỉ dùng
 * location đang giữ hàng và không vượt số đang giữ theo (location, variant); set chỉ giao từ location giữ đủ món của nó;
 * số lượng dương; xác định.
 * (Core cũng từ chối đề xuất lệch hàng đang giữ khi tạo vận đơn.)
 */
final class SourcingStrategyContract
{
    /**
     * @param  Closure(): SourcingStrategy  $strategy
     * @param  (Closure(): SourcingRequest)|null  $request
     */
    public static function define(string $label, Closure $strategy, ?Closure $request = null): void
    {
        $request ??= fn (): SourcingRequest => new SourcingRequest(
            1,
            [
                new OrderLineData(10, 101, 'SKU-1', 'Áo', 3), new OrderLineData(11, 102, 'SKU-2', 'Quần', 1),
                // Set 200 = 1 áo (SKU 101, cũng bán lẻ ở dòng 10) + 2 tất; mỗi kho giữ trọn một set.
                new OrderLineData(12, 200, 'SET-1', 'Set', 2, components: [new OrderLineComponent(101, 1, 'SKU-1', 'Áo', 1), new OrderLineComponent(103, 3, 'SKU-3', 'Tất', 2)]),
            ],
            [
                new ReservedLine(101, 1, 2), new ReservedLine(101, 2, 1), new ReservedLine(102, 2, 1),
                new ReservedLine(101, 1, 1, 200), new ReservedLine(103, 1, 2, 200), new ReservedLine(101, 2, 1, 200), new ReservedLine(103, 2, 2, 200),
            ],
            ['province_code' => '79'],
        );

        describe("SourcingStrategy contract: {$label}", function () use ($strategy, $request): void {
            it('có mã ổn định', fn () => expect($strategy()->code())->toMatch('/^[a-z][a-z0-9_]*$/'));

            it('phân bổ đủ và đúng hàng đang giữ, xác định', function () use ($strategy, $request): void {
                $input = $request();
                $proposals = $strategy()->allocate($input);
                $lineOf = [];
                foreach ($input->lines as $line) {
                    $lineOf[$line->id] = $line;
                }
                $held = [];
                foreach ($input->reserved as $reserved) {
                    $key = "{$reserved->locationId}:".($reserved->setVariantId ?? 0).":{$reserved->variantId}";
                    $held[$key] = ($held[$key] ?? 0) + $reserved->quantity;
                }

                $allocated = [];
                $used = [];
                foreach ($proposals as $proposal) {
                    expect($proposal)->toBeInstanceOf(AllocationProposal::class);
                    foreach ($proposal->lines as $lineId => $quantity) {
                        expect($quantity)->toBeGreaterThan(0)->and(isset($lineOf[$lineId]))->toBeTrue();
                        $allocated[$lineId] = ($allocated[$lineId] ?? 0) + $quantity;
                        $set = $lineOf[$lineId]->components === [] ? 0 : $lineOf[$lineId]->variantId;
                        foreach ($lineOf[$lineId]->stockQuantities($quantity) as $variantId => $count) {
                            $key = "{$proposal->locationId}:{$set}:{$variantId}";
                            $used[$key] = ($used[$key] ?? 0) + $count;
                        }
                    }
                }

                foreach ($input->lines as $line) {
                    expect($allocated[$line->id] ?? 0)->toBe($line->quantity);
                }
                foreach ($used as $key => $quantity) {
                    expect($quantity)->toBeLessThanOrEqual($held[$key] ?? 0);
                }
                expect($strategy()->allocate($request()))->toEqual($proposals);
            });
        });
    }
}
