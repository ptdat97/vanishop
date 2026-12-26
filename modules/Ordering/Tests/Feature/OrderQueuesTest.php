<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Application\OrderQueries;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Danh sách đơn theo hàng đợi việc (0.3.96): giai đoạn vận hành tính từ 4 chiều trạng thái, thao tác hàng loạt của Ordering
| (xác nhận) và Fulfillment (tạo vận đơn, đã bàn giao) qua slot.
*/

beforeEach(function () {
    C::freeShipping();
    config(['vani.bank-transfer.account' => ['bank' => 'VCB', 'account_number' => '0123456789', 'account_name' => 'VANI']]);
    ['s' => $this->s] = C::store(stock: 50);
    // CSKH gọi xác nhận: đơn COD dừng ở "Cần xác nhận".
    T::seed(fn () => app(Settings::class)->set('vani.cod', 'auto_confirm_mode', 'off'));
    $this->place = function (string $method = 'cod', ?string $phone = null): Order {
        $api = '/api/storefront/v1';
        $created = $this->postJson("{$api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $headers)->assertOk();
        $this->postJson("{$api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => $method, 'expected_total' => 600_000, ...($phone === null ? [] : ['contact' => ['phone' => $phone]])]), [...$headers, 'Idempotency-Key' => 'k-'.$cart])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->first();
    };
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'fulfillment.view', 'fulfillment.manage']), 'staff');
    $this->url = '/admin/orders/orders';
});

it('thẻ hàng đợi: số đếm và lọc theo giai đoạn vận hành; cột sản phẩm, tuổi đơn, tỉnh; thao tác hàng loạt của Ordering và Fulfillment', function () {
    [$a, $b] = [($this->place)(), ($this->place)()];
    $transfer = ($this->place)('manual_bank_transfer');
    $shipping = ($this->place)();
    $returned = ($this->place)();
    DB::table('orders')->where('id', $shipping->id)->update(['order_status' => 'processing', 'fulfillment_status' => 'shipped']);
    DB::table('orders')->where('id', $returned->id)->update(['order_status' => 'processing', 'fulfillment_status' => 'returned_to_sender']);

    $this->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Ordering::Orders/Index')
        ->where('stageCounts.to_confirm', 2)
        ->where('stageCounts.awaiting_payment', 1)
        ->where('stageCounts.shipping', 1)
        ->where('stageCounts.issue', 1)
        ->where('labels.stage.to_ship', 'Chờ đóng gói')
        // Nhãn cách thanh toán do Payment cung cấp (cổng đang cài), Ordering không ghi cứng mã cổng.
        ->where('labels.payment_method.cod', fn (string $label): bool => $label !== 'cod' && $label !== '')
        ->where('orders.0.items.0.quantity', 2)
        ->where('pagination.from', 1)
        ->where('pagination.to', 5)
        ->where('orders.0.province', 'Thành phố Hồ Chí Minh')
        ->where('orders.0.age_hours', 0)
        ->where('extensions.actions', fn (mixed $actions) => collect($actions)->pluck('key')->all() === ['confirm', 'print', 'status', 'create_shipments', 'hand_over', 'export'])
        ->where('extensions.columns.0.label', 'Vận đơn')
        ->where('tools.0.key', 'import_tracking'));

    $this->get("{$this->url}?stage=to_confirm")->assertInertia(fn (Assert $page) => $page->has('orders', 2)
        ->where('orders.0.stage', 'to_confirm')->where('filters.stage', 'to_confirm')
        // Số trên thẻ không đổi theo thẻ đang mở.
        ->where('stageCounts.awaiting_payment', 1));
    $this->get("{$this->url}?stage=awaiting_payment")->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $transfer->id));

    // Xác nhận hàng loạt: đơn không còn chờ xác nhận (đang giao) bị bỏ qua. Xác nhận → Fulfillment tự tạo vận đơn → Chờ đóng gói.
    $this->post("{$this->url}/bulk-confirm", ['ids' => [$a->id, $b->id, $shipping->id]])->assertRedirect()
        ->assertSessionHas('success', 'Đã xác nhận 2 đơn; bỏ qua 1 đơn chưa hoặc không còn xác nhận được.')
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => count($skipped) === 1 && $skipped[0]['label'] === $shipping->number
            && str_contains($skipped[0]['reason'], 'không còn chờ xác nhận') && $skipped[0]['url'] === route('admin.orders.orders.show', $shipping));
    $this->get("{$this->url}?stage=to_ship")->assertInertia(fn (Assert $page) => $page->has('orders', 2)
        ->where("extensions.values.{$a->id}.shipments", 'Chưa có mã — Chờ đặt vận đơn'));
});

it('Fulfillment hàng loạt: tạo vận đơn cho đơn đã xác nhận chưa có vận đơn; đã bàn giao chỉ với vận đơn đã có mã → đơn sang Đang giao', function () {
    app(Settings::class)->set('core', 'fulfillment.auto_create', false);
    [$a, $b] = [($this->place)(), ($this->place)()];
    $this->post("{$this->url}/bulk-confirm", ['ids' => [$a->id, $b->id]])->assertRedirect();
    expect(Shipment::query()->count())->toBe(0);

    $pending = ($this->place)();
    $this->post('/admin/fulfillment/shipments/bulk-create', ['ids' => [$a->id, $b->id, $pending->id]])->assertRedirect()
        ->assertSessionHas('success', 'Đã tạo vận đơn cho 2 đơn; bỏ qua 1 đơn chưa xác nhận hoặc đã có vận đơn.')
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'reason', 'label') === [$pending->number => 'Đơn đang ở trạng thái "Chờ xác nhận", chưa tạo vận đơn được.']);
    expect(Shipment::query()->count())->toBe(2);

    $shipment = Shipment::query()->where('order_id', $a->id)->sole();
    $this->post("/admin/fulfillment/shipments/{$shipment->id}/book", ['tracking_number' => 'GHN123', 'service_code' => 'GHN'])->assertRedirect();
    $this->post('/admin/fulfillment/shipments/bulk-hand-over', ['ids' => [$a->id, $b->id, $pending->id]])->assertRedirect()
        ->assertSessionHas('success', 'Đã ghi nhận bàn giao 1 vận đơn cho hãng.')
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'reason', 'label') === [
            $b->number => 'Vận đơn chưa có mã — nhập mã trước.', $pending->number => 'Đơn chưa có vận đơn.',
        ]);

    expect($shipment->fresh()->status->value)->toBe('picked_up');
    $this->get("{$this->url}?stage=shipping")->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $a->id)
        ->where("extensions.values.{$a->id}.shipments", 'GHN · GHN123 — Đã bàn giao hãng'));

    // Chỉ xem đơn: vẫn thấy cột Vận đơn, chỉ in phiếu được; không có thao tác ghi, không có công cụ nhập file.
    $this->actingAs(T::staff(['admin.access', 'orders.view']), 'staff');
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('extensions.actions', fn (mixed $actions) => collect($actions)->pluck('key')->all() === ['print'])
        ->where('extensions.columns.0.label', 'Vận đơn')->where('tools', []));
    $this->post('/admin/fulfillment/shipments/bulk-create', ['ids' => [$b->id]])->assertForbidden();
});

it('lọc theo ngày đặt (giờ cửa hàng), nguồn và cách thanh toán', function () {
    $old = ($this->place)();
    DB::table('orders')->where('id', $old->id)->update(['placed_at' => now()->subDays(10)]);
    $today = ($this->place)('manual_bank_transfer');
    $day = now()->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d');

    $this->get("{$this->url}?from={$day}&to={$day}")->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $today->id)->where('stageCounts.to_confirm', 0));
    $this->get("{$this->url}?payment_method=cod")->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $old->id));
    $this->get("{$this->url}?source=admin")->assertInertia(fn (Assert $page) => $page->has('orders', 0));
});

it('ưu tiên đơn quá hạn lâu nhất trước mà không đổi thứ tự danh sách thông thường', function () {
    $oldest = ($this->place)();
    $newest = ($this->place)();
    DB::table('orders')->where('id', $oldest->id)->update(['placed_at' => now()->subDays(4)]);
    DB::table('orders')->where('id', $newest->id)->update(['placed_at' => now()->subDays(2)]);

    $this->get("{$this->url}?aged=24")->assertInertia(fn (Assert $page) => $page
        ->where('agedCount', 2)
        ->where('orders.0.id', $oldest->id)
        ->where('orders.1.id', $newest->id));
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('orders.0.id', $newest->id)
        ->where('orders.1.id', $oldest->id));
    $this->get("{$this->url}?actionable=1")->assertInertia(fn (Assert $page) => $page
        ->where('filters.actionable', '1')
        ->where('orders.0.id', $oldest->id)
        ->where('orders.1.id', $newest->id));
});

it('danh sách đơn sắp theo tổng tiền khi bấm tiêu đề cột; mặc định mới nhất trước', function () {
    [$first, $second, $third] = [($this->place)(), ($this->place)(), ($this->place)()];
    DB::table('orders')->where('id', $first->id)->update(['total_amount' => 900_000]);
    DB::table('orders')->where('id', $second->id)->update(['total_amount' => 100_000]);
    DB::table('orders')->where('id', $third->id)->update(['total_amount' => 500_000]);
    $numbers = fn (string $query): array => array_column($this->get("{$this->url}{$query}")->assertOk()->viewData('page')['props']['orders'], 'number');

    expect($numbers('?sort=total&direction=asc'))->toBe([$second->number, $third->number, $first->number])
        ->and($numbers('?sort=total&direction=desc'))->toBe([$first->number, $third->number, $second->number])
        ->and($numbers(''))->toBe([$third->number, $second->number, $first->number]);
});

it('"Cần xác nhận": mỗi dòng kèm lịch sử nhận hàng của SĐT (đơn khác) để xác nhận hàng loạt; đơn đã qua chốt không kèm; một truy vấn cho cả trang', function () {
    $delivered = ($this->place)();
    $returned = ($this->place)();
    DB::table('orders')->where('id', $delivered->id)->update(['order_status' => 'processing', 'fulfillment_status' => 'delivered']);
    DB::table('orders')->where('id', $returned->id)->update(['order_status' => 'processing', 'fulfillment_status' => 'returned_to_sender']);
    $repeat = ($this->place)();
    $newcomer = ($this->place)('cod', '0987 000 111');
    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($this->url.'?stage=to_confirm')->assertOk();

        return count(DB::getQueryLog());
    };
    $queries(); // làm nóng: lần đầu nạp quyền nhân viên
    $before = $queries();
    ($this->place)('cod', '0987 000 222');

    $this->get($this->url.'?stage=to_confirm')->assertInertia(fn (Assert $page) => $page->has('orders', 3)
        ->where('orders', fn (mixed $orders) => collect($orders)->keyBy('id')->pipe(fn (mixed $rows) => $rows[$repeat->id]['history'] === ['orders' => 2, 'delivered' => 1, 'returned_to_sender' => 1, 'cancelled' => 0]
            && $rows[$newcomer->id]['history'] === ['orders' => 0, 'delivered' => 0, 'returned_to_sender' => 0, 'cancelled' => 0])));
    $this->get($this->url.'?stage=shipping')->assertInertia(fn (Assert $page) => $page->has('orders', 0));
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('orders', fn (mixed $orders) => collect($orders)->firstWhere('id', $delivered->id)['history'] === null));
    expect($queries())->toBe($before);
});

it('lựa chọn cách thanh toán lấy từ cổng đang cài và mã trên trang, không quét bảng đơn', function () {
    $order = ($this->place)();
    DB::table('orders')->where('id', $order->id)->update(['payment_method' => 'cong_da_go']);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $this->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('labels.payment_method.cong_da_go', 'cong_da_go')
        ->where('labels.payment_method.cod', fn (string $label): bool => $label !== 'cod' && $label !== ''));

    expect(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'distinct') && str_contains($sql, 'payment_method')))->toBe([]);
});

it('đếm theo bước khi không lọc: bước đang xử lý đếm trực tiếp, bước đã kết thúc dùng số cache tối đa 60 giây (db-refactor L56)', function () {
    $this->useArrayCache();
    [$a, $b] = [($this->place)(), ($this->place)()];
    $queries = app(OrderQueries::class);
    expect($queries->stageCounts([]))->toMatchArray(['to_confirm' => 2, 'cancelled' => 0]);

    DB::table('orders')->where('id', $a->id)->update(['order_status' => 'cancelled', 'payment_status' => 'voided']);

    expect($queries->stageCounts([]))->toMatchArray(['to_confirm' => 1, 'cancelled' => 0])
        ->and($queries->stageCounts(['source' => 'web']))->toMatchArray(['to_confirm' => 1, 'cancelled' => 1]) // có lọc: luôn đếm trực tiếp
        ->and($queries->stageCounts([], ['to_confirm']))->toBe(['to_confirm' => 1]);
    $this->travel(61)->seconds();
    expect($queries->stageCounts([]))->toMatchArray(['to_confirm' => 1, 'cancelled' => 1]);
});
