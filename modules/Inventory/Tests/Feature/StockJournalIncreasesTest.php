<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Inventory\Application\ReservationService;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Application\StockReceiptService;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Inventory\Contracts\StockJournal;
use Modules\Inventory\Events\StockAdjusted;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Sổ biến động đọc theo mã (§6b L129): plugin so với `StockAdjusted::$movementId` để bù sự kiện bị mất.
*/
beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m, 'location' => $this->location] = C::store(stock: 0);
    $this->system = fn (Closure $call) => app(CurrentContext::class)->runAs(ContextScope::system('test'), $call);
});

it('mỗi biến động tăng tồn trong sổ khớp đúng một StockAdjusted; giảm tồn và phần bù không theo dõi tồn không có mặt', function () {
    $events = [];
    Event::listen(StockAdjusted::class, function (StockAdjusted $event) use (&$events): void {
        $events[] = ['id' => $event->movementId, 'variant_id' => $event->variantId, 'type' => $event->type, 'on_hand_delta' => $event->onHandDelta];
    });
    ($this->system)(function (): void {
        $stock = app(StockAdjustmentService::class);
        $stock->adjust($this->location, $this->s->id, 5, 'nhập');
        $stock->adjust($this->location, $this->s->id, -2, 'hỏng');
        $stock->count($this->location, $this->m->id, 7, 'kiểm kê');
        $receipts = app(StockReceiptService::class);
        $receipts->receive($receipts->saveDraft(null, $this->location, null, null, [$this->s->id => 3]));
    });
    $row = (array) DB::table('stock_movements')->where('on_hand_delta', 5)->sole();
    DB::table('stock_movements')->insert([...array_diff_key($row, ['id' => 1]), 'reason' => ReservationService::UNTRACKED_TOP_UP]);

    $increases = app(StockJournal::class)->increases(0);
    expect($increases)->toBe(array_values(array_filter($events, fn (array $event): bool => $event['on_hand_delta'] > 0)))
        ->and(array_column($increases, 'type'))->toBe(['adjust', 'sync', 'receive'])
        ->and(app(StockJournal::class)->increases($increases[0]['id'], 1))->toBe([$increases[1]]);
});

it('phiếu nhập trừ hàng đang về cùng transaction; nhập thừa thì hết hàng đang về, SKU không có hàng đang về thì bỏ qua', function () {
    ($this->system)(function (): void {
        app(IncomingStock::class)->set($this->s->id, 10, '2026-11-30', 'staff');
        $receipts = app(StockReceiptService::class);
        $receipts->receive($receipts->saveDraft(null, $this->location, null, null, [$this->s->id => 4, $this->m->id => 1]));
        expect(app(IncomingStock::class)->forVariants([$this->s->id])[$this->s->id])->quantity->toBe(6)->expectedOn->toBe('2026-11-30')->source->toBe('staff');
        $receipts->receive($receipts->saveDraft(null, $this->location, null, null, [$this->s->id => 9]));
    });

    expect(app(IncomingStock::class)->forVariants([$this->s->id, $this->m->id]))->toBe([]);
});
