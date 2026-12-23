<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Payment\Persistence\Models\Payment;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Trang đơn Admin là chỗ làm việc (0.3.96): thẻ Giao hàng / Thanh toán có thao tác theo trạng thái (bước tiếp theo đánh dấu
| `primary`), giai đoạn vận hành cho thanh tiến trình, lịch sử gộp sự kiện vận đơn + thanh toán.
*/

beforeEach(function () {
    C::autoConfirmCod();
    config(['vani.bank-transfer.account' => ['bank' => 'VCB', 'account_number' => '0123456789', 'account_name' => 'VANI']]);
    ['s' => $this->s] = C::store(stock: 20);
    $this->place = function (string $method = 'cod'): Order {
        $api = '/api/storefront/v1';
        $created = $this->postJson("{$api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("{$api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => $method, 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-'.$cart])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->first();
    };
    $this->staff = fn (array $extra = ['fulfillment.view', 'fulfillment.manage', 'payments.view', 'payments.confirm', 'payments.refund']) => $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'customers.pii', ...$extra]), 'staff');
    $this->page = fn (Order $order): array => $this->get("/admin/orders/orders/{$order->id}")->assertOk()->viewData('page')['props'];
});

it('giao hàng ngay trên trang đơn: nhập mã → đã bàn giao → đã giao; mỗi bước là "bước tiếp theo"; lịch sử gộp sự kiện vận đơn', function () {
    // COD tự xác nhận (mặc định của vani.cod) → Fulfillment tự tạo vận đơn chờ nhập mã.
    $order = ($this->place)();
    ($this->staff)();

    $props = ($this->page)($order);
    $shipping = collect($props['panels'])->firstWhere('title', 'Giao hàng');
    $primary = collect($shipping['actions'])->firstWhere('primary', true);
    expect($props['stage'])->toBe('to_ship')
        ->and($shipping['rows'][0]['value'])->toBe('chưa có mã · Chờ đặt vận đơn')
        ->and($primary['label'])->toBe('Nhập mã vận đơn')
        ->and(array_column($primary['fields'], 'key'))->toBe(['tracking_number', 'service_code'])
        ->and(collect($props['timeline'])->pluck('title'))->toContain('Vận đơn: Chờ đặt vận đơn')
        ->and(collect($props['order']['events'])->every(fn (array $event): bool => $event['ts'] > 0))->toBeTrue();

    $this->post($primary['url'], ['tracking_number' => 'JT0001', 'service_code' => 'J&T'])->assertRedirect();
    $primary = collect(collect(($this->page)($order)['panels'])->firstWhere('title', 'Giao hàng')['actions'])->firstWhere('primary', true);
    expect($primary['label'])->toBe('Đã bàn giao cho hãng');

    $this->post($primary['url'], $primary['data'])->assertRedirect();
    $props = ($this->page)($order);
    $primary = collect(collect($props['panels'])->firstWhere('title', 'Giao hàng')['actions'])->firstWhere('primary', true);
    expect($props['stage'])->toBe('shipping')->and($primary['label'])->toBe('Đã giao')
        ->and(collect(collect($props['panels'])->firstWhere('title', 'Giao hàng')['actions'])->pluck('label')->all())->toBe(['Đã giao', 'Giao không thành công', 'Đang hoàn về', 'Sửa phí hãng']);

    $this->post($primary['url'], $primary['data'])->assertRedirect();
    $props = ($this->page)($order);
    expect($props['stage'])->toBe('delivered')
        ->and(Shipment::query()->sole()->status->value)->toBe('delivered')
        ->and(collect($props['timeline'])->pluck('title')->all())->toContain('Vận đơn: Đã bàn giao hãng', 'Vận đơn: Đã giao')
        // COD thu hộ → thanh toán ghi nhận đã thu, hiện trong lịch sử.
        ->and(collect($props['timeline'])->pluck('title')->all())->toContain('Thanh toán: Đã thu COD')
        // Loại mục cho bộ lọc lịch sử; ngày/giờ theo giờ cửa hàng để nhóm theo ngày.
        ->and(collect($props['timeline'])->firstWhere('title', 'Vận đơn: Đã giao')['kind'])->toBe('shipping')
        ->and(collect($props['timeline'])->firstWhere('title', 'Thanh toán: Đã thu COD')['kind'])->toBe('payment')
        ->and(collect($props['order']['events'])->firstWhere('type', 'placed'))->toMatchArray(['kind' => 'status', 'day' => now('Asia/Ho_Chi_Minh')->format('d/m/Y')])
        ->and(collect($props['order']['events'])->firstWhere('type', 'placed')['time'])->toMatch('/^\d{2}:\d{2}$/')
        // Lịch sử là chữ cho nhân viên đọc: trạng thái, lý do, người làm; id khoản thanh toán không hiện.
        ->and(collect($props['order']['events'])->map(fn (array $event): array => [$event['type'], $event['to_label'], $event['reason'], $event['actor']])->all())
        ->toContain(['placed', 'Chờ xác nhận', null, 'Khách'])
        ->toContain(['status_changed', 'Đang xử lý', 'Đã tạo vận đơn', 'Khách'])
        ->toContain(['fulfillment_status_changed', 'Đã giao', 'Theo vận đơn', StaffUser::query()->sole()->name])
        ->toContain(['payment_status_changed', 'COD đã thu', null, StaffUser::query()->sole()->name])
        ->and(collect($props['timeline'])->firstWhere('title', 'Thanh toán: Đã thu COD')['detail'])->toBe('330.000 ₫')
        ->and(collect($props['timeline'])->firstWhere('title', 'Vận đơn: Đã giao')['source'])->toBe('Nhân viên');
});

it('đơn chuyển khoản: "Xác nhận đã nhận tiền" là bước tiếp theo trên thẻ Thanh toán → đơn sang chờ giao hãng', function () {
    $order = ($this->place)('manual_bank_transfer');
    ($this->staff)();

    $props = ($this->page)($order);
    $payment = collect($props['panels'])->firstWhere('title', 'Thanh toán');
    $confirm = collect($payment['actions'])->firstWhere('primary', true);
    expect($props['stage'])->toBe('awaiting_payment')
        ->and($payment['rows'][0]['value'])->toStartWith('Chờ thanh toán · ')
        ->and($confirm['label'])->toBe('Xác nhận đã nhận tiền');

    $this->post($confirm['url'], ['note' => 'VCB FT123'])->assertRedirect();
    expect(Payment::query()->sole()->status->value)->toBe('paid')
        ->and(($this->page)($order)['stage'])->toBe('to_ship');
});

it('phân quyền: chỉ xem đơn vẫn thấy thẻ và lịch sử giao hàng/thanh toán, nhưng không có thao tác', function () {
    $order = ($this->place)();
    ($this->staff)(['fulfillment.view', 'payments.view']);
    $props = ($this->page)($order);
    expect(collect($props['panels'])->firstWhere('title', 'Giao hàng')['actions'])->toBe([])
        ->and(collect($props['panels'])->firstWhere('title', 'Thanh toán')['actions'])->toBe([]);

    ($this->staff)([]);
    $props = ($this->page)($order);
    expect(collect($props['panels'])->firstWhere('title', 'Giao hàng')['actions'])->toBe([])
        ->and(collect($props['timeline'])->pluck('title'))->toContain('Vận đơn: Chờ đặt vận đơn');
});

it('in phiếu giao nhiều đơn (0.3.97): mỗi đơn một trang theo thứ tự chọn, số lượng đã trừ phần huỷ, COD thu hộ hoặc "đã thanh toán"', function () {
    $cod = ($this->place)();
    $transfer = ($this->place)('manual_bank_transfer');
    ($this->staff)([]);

    $html = $this->get('/admin/orders/orders/print?'.http_build_query(['ids' => [$transfer->id, $cod->id]]))->assertOk()->getContent();
    expect($html)->toContain('data-order="'.$transfer->number.'"')
        ->toContain('THU HỘ (COD)')->toContain('330.000')
        ->toContain('Đã thanh toán — không thu tiền')
        // Mỗi phiếu có mã vạch của số đơn (SVG chỉ gồm các thanh).
        ->and(substr_count($html, 'data-barcode'))->toBe(2)
        ->and($html)->toContain('Nguyễn Thị Lan')->toContain('12 Lê Lợi, Phường Bến Thành, Thành phố Hồ Chí Minh')
        ->and(strpos($html, 'data-order="'.$transfer->number.'"'))->toBeLessThan(strpos($html, 'data-order="'.$cod->number.'"'));

    $this->actingAs(T::staff(['admin.access']), 'staff');
    $this->get('/admin/orders/orders/print?ids[]='.$cod->id)->assertForbidden();
});

it('thẻ Khách (0.3.97): lịch sử nhận hàng theo SĐT để đánh giá rủi ro COD', function () {
    $first = ($this->place)();
    DB::table('orders')->where('id', $first->id)->update(['fulfillment_status' => 'returned_to_sender']);
    $second = ($this->place)();
    ($this->staff)([]);

    expect(($this->page)($second)['customerHistory'])->toMatchArray(['orders' => 1, 'delivered' => 0, 'returned_to_sender' => 1, 'cancelled' => 0])
        ->and(($this->page)($second)['customerHistory']['orders_url'])->toContain('q=');
});
