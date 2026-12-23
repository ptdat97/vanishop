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

describe('nhân viên xử lý ở màn đối soát tồn', function () {
    beforeEach(function () {
        $this->run = function (): int {
            $this->artisan('vani:orders:verify-holds')->assertFailed();

            return (int) DB::table('inventory_reconciliations')->where('source', 'orphan_holds')->max('id');
        };
        $this->settle = fn (int $run, Order|string $target, string $action, array $permissions = ['admin.access', 'inventory.view', 'inventory.adjust']) => $this
            ->actingAs(StaffUser::factory()->withPermissions($permissions)->create(), 'staff')
            ->post(route('admin.inventory.reconciliations.holds', $run), ['key' => $target instanceof Order ? $target->reservation_key : $target, 'action' => $action]);
        $this->stock = function (): array {
            $level = DB::table('stock_levels')->where('variant_id', $this->s->id)->sole();

            return [(int) $level->on_hand, (int) $level->reserved];
        };
        $this->open = fn (int $run): int => (int) DB::table('inventory_reconciliations')->where('id', $run)->selectRaw('discrepancies - repaired as open')->value('open');
    });

    it('nhả hàng hoặc trừ kho theo trạng thái đơn, đóng dòng lệch và ghi nhật ký; bấm lại không trừ lần hai', function (array $columns, string $action, int $taken, string $audit) {
        [$onHand] = ($this->stock)();
        $order = ($this->place)(2);
        ($this->force)($order, $columns);
        $run = ($this->run)();

        ($this->settle)($run, $order, $action)->assertSessionHasNoErrors()->assertRedirect();
        ($this->settle)($run, $order, $action)->assertSessionHasNoErrors()->assertSessionHas('success', __('inventory::messages.hold_already_settled'));

        expect(($this->stock)())->toBe([$onHand - $taken, 0])
            ->and(($this->open)($run))->toBe(0)
            ->and(($this->lines)()[0]->resolution)->toBe('settled')
            ->and(DB::table('audit_logs')->where('action', $audit)->count())->toBe(1);
        $this->artisan('vani:inventory:verify')->assertSuccessful();
        $this->artisan('vani:orders:verify-holds')->assertSuccessful();
    })->with([
        'đã huỷ → nhả' => [['order_status' => 'cancelled'], 'release', 0, 'inventory.hold.released'],
        'hoàn tất → trừ kho' => [['order_status' => 'completed'], 'commit', 2, 'inventory.hold.committed'],
        'đã giao → trừ kho' => [['order_status' => 'processing', 'fulfillment_status' => 'delivered'], 'commit', 2, 'inventory.hold.committed'],
    ]);

    it('từ chối thao tác không khớp trạng thái đơn, tồn giữ nguyên', function (array $columns, string $action) {
        $order = ($this->place)(2);
        ($this->force)($order, $columns);
        $run = ($this->run)();
        $before = ($this->stock)();

        ($this->settle)($run, $order, $action)->assertSessionHasErrors('action');

        expect(($this->stock)())->toBe($before)->and(($this->open)($run))->toBe(1);
    })->with([
        'trừ kho đơn đã huỷ' => [['order_status' => 'cancelled'], 'commit'],
        'nhả đơn hoàn tất' => [['order_status' => 'completed'], 'release'],
        'nhả đơn đã giao' => [['order_status' => 'processing', 'fulfillment_status' => 'delivered'], 'release'],
        'trừ kho đơn đang giao' => [['order_status' => 'processing', 'fulfillment_status' => 'shipped'], 'commit'],
        'trừ kho đơn hoàn về' => [['order_status' => 'processing', 'fulfillment_status' => 'returned_to_sender'], 'commit'],
        'nhả đơn huỷ sau khi hàng rời kho' => [['order_status' => 'cancelled', 'fulfillment_status' => 'shipped'], 'release'],
    ]);

    it('kiểm lại trạng thái lúc bấm, không theo lúc mở trang', function () {
        $order = ($this->place)();
        ($this->force)($order, ['order_status' => 'completed']);
        $run = ($this->run)();
        ($this->force)($order, ['order_status' => 'processing']);

        ($this->settle)($run, $order, 'commit')->assertSessionHasErrors('action');
        expect(($this->stock)()[1])->toBe(1);
    });

    it('chỉ nhận đơn thuộc phiên và nhân viên có quyền sửa tồn', function () {
        $order = ($this->place)();
        ($this->force)($order, ['order_status' => 'cancelled']);
        $run = ($this->run)();
        $other = ($this->place)();
        ($this->force)($other, ['order_status' => 'cancelled']);

        ($this->settle)($run, $order, 'release', ['admin.access', 'inventory.view'])->assertForbidden();
        ($this->settle)($run, $other, 'release')->assertSessionHasErrors('key');
        expect(($this->stock)()[1])->toBe(2);
    });

    it('dòng gộp nhiều đơn chỉ đóng khi đơn cuối xử lý xong, và đóng cả ở phiên của ngày trước', function () {
        [$first, $second] = [($this->place)(1), ($this->place)(2)];
        ($this->force)($first, ['order_status' => 'cancelled']);
        ($this->force)($second, ['order_status' => 'completed']);
        [$yesterday, $today] = [($this->run)(), ($this->run)()];

        ($this->settle)($today, $first, 'release')->assertSessionHasNoErrors();
        expect([($this->open)($yesterday), ($this->open)($today)])->toBe([1, 1]);

        ($this->settle)($today, $second, 'commit')->assertSessionHasNoErrors();
        expect([($this->open)($yesterday), ($this->open)($today)])->toBe([0, 0]);
    });

    it('trang phiên liệt kê đơn kèm thao tác được làm; khoá không có đơn và người chỉ xem thì không có nút', function () {
        $order = ($this->place)(2);
        ($this->force)($order, ['order_status' => 'cancelled']);
        ($this->hold)('order:KHONGCODON');
        $run = ($this->run)();
        $page = fn (array $permissions) => $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'inventory.view', ...$permissions])->create(), 'staff')
            ->get(route('admin.inventory.reconciliations.show', $run))->assertOk();

        $page(['inventory.adjust', 'orders.view'])->assertInertia(fn (Assert $inertia) => $inertia->has('holds', 2)
            ->where('holds.0.label', $order->number)->where('holds.0.action', 'release')->where('holds.0.items', $this->s->sku.' × 2')
            ->where('holds.0.url', route('admin.orders.orders.show', $order))
            ->where('holds.1.label', 'order:KHONGCODON')->where('holds.1.action', null)
            ->where('settleUrl', route('admin.inventory.reconciliations.holds', $run)));
        $page([])->assertInertia(fn (Assert $inertia) => $inertia->where('settleUrl', null)->where('holds.0.url', null));

        ($this->settle)($run, 'order:KHONGCODON', 'release')->assertSessionHasErrors('action');
    });
});
