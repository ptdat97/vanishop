<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Inventory\Application\Listeners\StockDashboardTasks;
use Modules\Ordering\Application\OrderStatusChanger;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| "Việc cần làm" đầu trang tổng quan Admin (0.3.101, SME): mỗi module góp ô hàng đợi có số đếm qua slot
| vani.admin.dashboard.tasks; bấm vào → danh sách đã lọc; chỉ ô thuộc quyền nhân viên.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m] = C::store(stock: 2);
    T::seed(fn () => app(Settings::class)->set('vani.cod', 'auto_confirm_mode', 'off'));
    Cache::forget(StockDashboardTasks::CACHE_KEY);
    $this->place = function (): Order {
        $api = '/api/storefront/v1';
        $created = $this->postJson("{$api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("{$api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => 'cod', 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-'.$cart])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->first();
    };
    $this->tasks = fn (): array => collect($this->get('/admin')->assertOk()->viewData('page')['props']['tasks'])->keyBy('key')->all();
});

it('đủ quyền: ô của mọi module theo thứ tự, số đếm đúng, link tới danh sách đã lọc', function () {
    ($this->place)();
    $old = ($this->place)();
    DB::table('orders')->where('id', $old->id)->update(['placed_at' => now()->subHours(30)]);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'fulfillment.view', 'payments.view', 'inventory.view']), 'staff');

    $tasks = ($this->tasks)();
    expect(array_keys($tasks))->toBe(['orders.to_confirm', 'orders.aged', 'orders.awaiting_payment', 'orders.to_ship', 'returns.requested', 'returns.received', 'orders.issue', 'shipments.failed_attempt', 'payments.refunds_requested', 'stock.out', 'stock.low'])
        ->and($tasks['orders.to_confirm']['count'])->toBe(2)
        ->and($tasks['orders.aged']['count'])->toBe(1)
        ->and($tasks['orders.aged']['url'])->toBe(route('admin.orders.orders.index', ['aged' => 24]))
        ->and($tasks['returns.requested']['count'])->toBe(0)
        // Chỉ hiện "Đặt vận đơn lỗi" khi có.
        ->and($tasks)->not->toHaveKey('shipments.booking_failed')
        // Kho 2 → giữ 2 cho 2 đơn: size S hết hàng bán được; size M còn 2 (≤ ngưỡng 3) → sắp hết.
        ->and($tasks['stock.out']['count'])->toBe(1)
        ->and($tasks['stock.low']['count'])->toBe(1)
        ->and($tasks['stock.low']['url'])->toBe(route('admin.inventory.stock.index', ['filter' => 'low']));

    $this->get($tasks['orders.aged']['url'])->assertOk()->assertInertia(fn ($page) => $page->has('orders', 1)->where('orders.0.id', $old->id)->where('filters.aged', '24'));

    // Ngưỡng "tồn đọng" theo Admin → Cài đặt → Đơn hàng & đổi trả: 48 giờ → đơn 30 giờ chưa tính.
    app(Settings::class)->set('core', 'orders.aged_hours', 48);
    $tasks = ($this->tasks)();
    expect($tasks['orders.aged']['count'])->toBe(0)
        ->and($tasks['orders.aged']['url'])->toBe(route('admin.orders.orders.index', ['aged' => 48]))
        ->and($tasks['orders.aged']['label'])->toContain('48');
});

it('đơn hoàn tất ngoài trình tự còn COD chưa thu: hiện ô, mở ra đúng đơn; ghi nhận đã thu thì ô biến mất', function () {
    $order = ($this->place)();
    ($this->place)();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderStatusChanger::class)->change($order->fresh(), OrderStatus::Completed, 'khách nhận tại cửa hàng'));
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'payments.view', 'payments.confirm']), 'staff');

    $task = ($this->tasks)()['orders.completed_cod_pending'];

    expect($task['count'])->toBe(1);
    $this->get($task['url'])->assertInertia(fn ($page) => $page->has('orders', 1)->where('orders.0.id', $order->id));
    $this->post('/admin/payment/payments/'.DB::table('payments')->where('order_id', $order->id)->value('id').'/collect', ['note' => 'thu tại quầy'])->assertSessionHasNoErrors();
    expect(($this->tasks)())->not->toHaveKey('orders.completed_cod_pending');
});

it('hiện đơn cũ đã giao nhưng COD còn chờ ghi nhận trong danh sách cần đối soát', function () {
    $delivered = ($this->place)();
    ($this->place)();
    DB::table('orders')->where('id', $delivered->id)->update(['order_status' => 'processing', 'fulfillment_status' => 'delivered']);
    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');

    $task = ($this->tasks)()['orders.delivered_cod_pending'];

    expect($task['count'])->toBe(1);
    $this->get($task['url'])->assertInertia(fn ($page) => $page->has('orders', 1)
        ->where('orders.0.id', $delivered->id)
        ->where('filters.stage', 'delivered')
        ->where('filters.payment_status', 'cod_pending'));
});

it('lệch tồn kho: mỗi nguồn một ô theo phiên mới nhất, mở thẳng phiên; lần chạy sau đã khớp thì hết ô; cần quyền kho', function () {
    $run = fn (string $source, int $discrepancies, int $repaired = 0): int => (int) DB::table('inventory_reconciliations')->insertGetId([
        'source' => $source, 'checked' => 5, 'discrepancies' => $discrepancies, 'repaired' => $repaired, 'started_at' => now(), 'finished_at' => now(),
    ]);
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    $mismatches = fn (): array => array_filter(($this->tasks)(), fn (string $key): bool => str_starts_with($key, 'stock.mismatch.'), ARRAY_FILTER_USE_KEY);
    expect($mismatches())->toBe([]);

    $run('internal_verify', 9);
    $latest = $run('internal_verify', 3, 1);
    $holds = $run('orphan_holds', 1);
    expect(array_column($mismatches(), 'count', 'key'))->toBe(['stock.mismatch.internal_verify' => 2, 'stock.mismatch.orphan_holds' => 1])
        ->and(array_column($mismatches(), 'url'))->toBe([route('admin.inventory.reconciliations.show', $latest), route('admin.inventory.reconciliations.show', $holds)]);
    $this->get($mismatches()['stock.mismatch.internal_verify']['url'])->assertOk();

    $run('internal_verify', 0);
    expect(array_keys($mismatches()))->toBe(['stock.mismatch.orphan_holds']);

    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    expect($mismatches())->toBe([]);
});

it('chỉ ô thuộc quyền; không có ô nào thì trang vẫn mở', function () {
    ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    expect(collect(($this->tasks)())->keys()->every(fn (string $key): bool => str_starts_with($key, 'orders.')))->toBeTrue();

    $this->actingAs(T::staff(['admin.access']), 'staff');
    expect(($this->tasks)())->toBe([]);
});
