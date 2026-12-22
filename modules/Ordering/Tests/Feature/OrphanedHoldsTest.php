<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Inventory\Contracts\Data\ReservationLine;
use Modules\Inventory\Contracts\Data\ReservationRequest;
use Modules\Inventory\Contracts\InventoryReservation;
use Modules\Ordering\Application\OrderCommands;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| vani:orders:verify-holds (roadmap P1-2, §6b L124): hàng còn giữ cho đơn đã đóng làm giảm số bán được mà
| vani:inventory:verify không thấy, vì `reserved` vẫn khớp hàng giữ.
*/
beforeEach(function () {
    ['s' => $this->s, 'location' => $this->location] = C::store();
    $this->place = function (int $quantity = 1): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => $quantity], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => 300_000 * $quantity + 30_000]), [...$headers, 'Idempotency-Key' => "k-{$cart}"])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    };
    // Trạng thái đổi mà hàng giữ không đổi theo: đúng thứ lệnh này phải tìm.
    $this->force = fn (Order $order, array $columns) => DB::table('orders')->where('id', $order->id)->update([...$columns, 'updated_at' => now()->subHour()]);
    $this->hold = fn (string $key, ?int $ttl = null) => app(InventoryReservation::class)->reserve(new ReservationRequest($key, [new ReservationLine($this->s->id, 1)], $ttl));
    $this->lines = fn (): array => DB::table('inventory_reconciliation_lines')->where('classification', 'orphan_hold')->get()->all();
});

it('báo hàng còn giữ của đơn đã đóng và không tự nhả', function (array $columns) {
    $order = ($this->place)(2);
    ($this->force)($order, $columns);

    $this->artisan('vani:inventory:verify')->assertSuccessful();
    $this->artisan('vani:orders:verify-holds')->expectsOutputToContain('1 chênh lệch')->assertFailed();

    [$line] = ($this->lines)();
    expect([(int) $line->variant_id, (int) $line->expected, (int) $line->actual, $line->note, $line->resolved_at])->toBe([$this->s->id, 0, 2, $order->number, null])
        ->and((int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved'))->toBe(2);
})->with([
    'đã huỷ' => [['order_status' => 'cancelled']],
    'hoàn tất' => [['order_status' => 'completed']],
    'đã gửi hết' => [['order_status' => 'processing', 'fulfillment_status' => 'shipped']],
    'đã giao' => [['order_status' => 'processing', 'fulfillment_status' => 'delivered']],
]);

it('không báo đơn đang xử lý, đơn gửi một phần và đơn huỷ đúng cách', function () {
    ($this->place)();
    ($this->force)(($this->place)(), ['order_status' => 'processing', 'fulfillment_status' => 'partially_shipped']);
    $cancelled = ($this->place)();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderCommands::class)->cancel($cancelled->id, 'khách đổi ý', 'staff'));

    $this->artisan('vani:orders:verify-holds', ['--grace' => 0])->expectsOutputToContain('Đã rà 2 lượt giữ hàng, 0 chênh lệch')->assertSuccessful();
});

it('đơn vừa đổi trạng thái thì chờ lượt sau: việc chốt hàng có thể đang chạy', function () {
    $order = ($this->place)();
    DB::table('orders')->where('id', $order->id)->update(['order_status' => 'cancelled', 'updated_at' => now()]);

    $this->artisan('vani:orders:verify-holds')->assertSuccessful();
    $this->travel(11)->minutes();
    $this->artisan('vani:orders:verify-holds')->assertFailed();
});

it('khoá không có đơn: chỉ báo khoá dạng đơn và không có hạn tự nhả', function () {
    ($this->hold)('order:KHONGCODON');
    ($this->hold)('order:COHAN', 600);
    ($this->hold)('khac:1');

    $this->artisan('vani:orders:verify-holds')->expectsOutputToContain('Đã rà 2 lượt giữ hàng, 1 chênh lệch')->assertFailed();
    expect(array_column(($this->lines)(), 'note'))->toBe(['order:KHONGCODON']);
});

it('nhiều đơn cùng giữ một SKU gộp thành một dòng, hiện ở màn đối soát tồn', function () {
    [$first, $second] = [($this->place)(1), ($this->place)(2)];
    ($this->force)($first, ['order_status' => 'cancelled']);
    ($this->force)($second, ['order_status' => 'completed']);
    $this->artisan('vani:orders:verify-holds')->assertFailed();

    $run = DB::table('inventory_reconciliations')->where('source', 'orphan_holds')->sole();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'inventory.view'])->create(), 'staff')
        ->get(route('admin.inventory.reconciliations.show', $run->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('lines', 1)
            ->where('lines.0.actual', 3)
            ->where('lines.0.note', fn (string $note): bool => str_contains($note, $first->number) && str_contains($note, $second->number))
            ->where('run.source_label', __('inventory::texts.reconciliation_queries.orphan_holds'))
            ->has('labels.discrepancy.orphan_hold'));
});
