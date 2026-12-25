<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Contracts\OrderReader;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    C::autoConfirmCod();
    config(['vani.bank-transfer.account' => ['bank' => 'VCB', 'account_number' => '0123456789', 'account_name' => 'VANI']]);
    ['brand' => $this->brand, 's' => $this->s] = C::store();
    $this->api = '/api/storefront/v1';
    $this->headers = [];
    $this->place = function (string $method = 'cod', array $overrides = []) {
        $created = $this->postJson("{$this->api}/carts", [], $this->headers)->assertCreated();
        $headers = [...$this->headers, 'X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$this->api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        // Mã giảm giá gắn với giỏ (ADR-044).
        if (isset($overrides['voucher_codes'])) {
            $this->putJson("{$this->api}/carts/{$cart}/vouchers", ['voucher_codes' => $overrides['voucher_codes']], $headers)->assertOk();
            unset($overrides['voucher_codes']);
        }

        return $this->postJson("{$this->api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => $method, 'expected_total' => 330_000, ...$overrides]), [...$headers, 'Idempotency-Key' => 'k-'.$cart])->assertCreated();
    };
    $this->order = fn () => Order::query()->withoutGlobalScopes()->latest('id')->first();
    $this->reserved = fn () => (int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('reserved');
    $this->admin = '/admin/orders/orders';
    $this->staff = fn (array $permissions = ['admin.access', 'orders.view', 'orders.manage', 'orders.cancel', 'payments.view', 'customers.pii']) => $this->actingAs(T::staff($permissions), 'staff');
});

it('OrderReader: khách đã từng đặt đơn (không tính đơn đã huỷ)', function () {
    ($this->place)();
    $order = ($this->order)();
    DB::table('orders')->where('id', $order->id)->update(['customer_id' => 501]);

    $reader = app(OrderReader::class);
    $context = app(CurrentContext::class);
    $asBrand = fn () => $context->runAs(new ContextScope(Actor::guest(), 'vi'), fn (): bool => $reader->customerHasPlacedOrder(501));

    expect($asBrand())->toBeTrue()
        ->and($context->runAs(new ContextScope(Actor::guest(), 'vi'), fn (): bool => $reader->customerHasPlacedOrder(999)))->toBeFalse();

    DB::table('orders')->where('id', $order->id)->update(['order_status' => 'cancelled']);

    expect($asBrand())->toBeFalse();
});

it('Admin: danh sách, lọc theo trạng thái, tìm theo số đơn hoặc SĐT', function () {
    ($this->place)();
    ($this->place)('cod', ['contact' => ['phone' => '0987 000 111']]);
    $first = Order::query()->withoutGlobalScopes()->orderBy('id')->first();
    ($this->staff)();

    $this->get($this->admin)->assertInertia(fn (Assert $page) => $page->component('Ordering::Orders/Index')->has('orders', 2)->where('pagination.total', 2)->where('pagination.per_page', 30)
        ->where('labels.order_status.pending', 'Chờ xác nhận')
        ->where('labels.payment_status.cod_pending', 'COD chờ thu')
        ->where('app.money', ['currency' => 'VND', 'exponent' => 0, 'thousandsSeparator' => '.', 'decimalSeparator' => ',', 'symbol' => '₫', 'symbolFirst' => false, 'compactUnits' => ['N', 'Tr', 'Tỷ']])
        ->where('app.clock.timezone', config('vanishop.locale.timezone'))
        ->where('app.clock.formats.datetime', config('vanishop.locale.formats.datetime')));
    $this->get("{$this->admin}?q=".strtolower($first->number))->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.number', $first->number));
    $this->get("{$this->admin}?q=0987000111")->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.phone', '0987000111'));
    $this->get("{$this->admin}?status=cancelled")->assertInertia(fn (Assert $page) => $page->has('orders', 0));
});

it('Admin: applies allowed order page sizes and rejects unsupported values', function () {
    ($this->place)();
    ($this->staff)();

    $this->get("{$this->admin}?per_page=50")->assertInertia(fn (Assert $page) => $page->where('pagination.per_page', 50));
    $this->get("{$this->admin}?per_page=500")->assertOk()->assertInertia(fn (Assert $page) => $page->where('pagination.per_page', 30));
});

it('Admin: chi tiết đơn có panel thanh toán do module Payment cung cấp', function () {
    ($this->place)();
    ($this->staff)();
    $order = ($this->order)();

    $this->get("{$this->admin}/{$order->id}?stage=to_ship&page=3&per_page=50&ext%5Bcarrier%5D=ready&return_to=https%3A%2F%2Fevil.test")
        ->assertInertia(fn (Assert $page) => $page->component('Ordering::Orders/Show')
            ->where('listUrl', route('admin.orders.orders.index', ['stage' => 'to_ship', 'page' => 3, 'per_page' => 50, 'ext' => ['carrier' => 'ready']]))
            ->where('order.number', ($this->order)()->number)
            ->where('order.customerStatus.code', 'preparing')
            ->where('panels', fn (mixed $panels) => collect($panels)->pluck('title')->sort()->values()->all() === ['Giao hàng', 'Nhắn khách', 'Thanh toán'])
            ->where('can.cancel', true)
            ->where('can.confirm', false)
            ->where('labels.event_type.placed', 'Đặt hàng'));
});

it('Admin: xác nhận đơn COD khi tắt tự xác nhận', function () {
    T::seed(fn () => app(Settings::class)->set('vani.cod', 'auto_confirm_mode', 'off'));
    ($this->place)();
    ($this->staff)();
    $order = ($this->order)();

    $this->post("{$this->admin}/{$order->id}/confirm")->assertSessionHasNoErrors();

    // Xác nhận → tự tạo vận đơn → processing.
    expect($order->fresh()->order_status->value)->toBe('processing')
        ->and(DB::table('order_events')->where('order_id', $order->id)->where('to_status', 'confirmed')->value('source'))->toBe('staff')
        ->and(DB::table('audit_logs')->where('action', 'order.confirmed')->exists())->toBeTrue();
});

it('Admin huỷ đơn đã thanh toán: nhả hàng, hoàn lượt voucher, tạo yêu cầu hoàn tiền', function () {
    C::promotion([], ['GIAM10' => 5]);
    ($this->place)('manual_bank_transfer', ['voucher_codes' => ['GIAM10'], 'expected_total' => 300_000]);
    $order = ($this->order)();
    ($this->staff)(['admin.access', 'orders.view', 'orders.cancel', 'payments.view', 'payments.confirm']);
    $paymentId = DB::table('payments')->value('id');
    $this->post("/admin/payment/payments/{$paymentId}/confirm", ['note' => 'VCB'])->assertSessionHasNoErrors();

    $this->post("{$this->admin}/{$order->id}/cancel", ['reason' => 'Khách đổi ý'])->assertSessionHasNoErrors();

    expect($order->fresh()->order_status->value)->toBe('cancelled')
        ->and(($this->reserved)())->toBe(0)
        ->and(DB::table('vouchers')->value('used_count'))->toEqual(0)
        ->and(DB::table('refunds')->value('status'))->toBe('requested')
        ->and((int) DB::table('refunds')->value('amount'))->toBe(300_000)
        ->and($order->fresh()->payment_status)->toBe('refunded');
});

it('Admin: không huỷ được đơn đã xuất kho; không có quyền thì 403', function () {
    ($this->place)();
    $order = ($this->order)();
    ($this->staff)(['admin.access', 'orders.view']);
    $this->post("{$this->admin}/{$order->id}/cancel", ['reason' => 'x'])->assertForbidden();

    ($this->staff)();
    DB::table('orders')->where('id', $order->id)->update(['order_status' => 'processing', 'fulfillment_status' => 'shipped']);
    $this->post("{$this->admin}/{$order->id}/cancel", ['reason' => 'x'])->assertSessionHasErrors('business');
    expect($order->fresh()->order_status->value)->toBe('processing');
});

it('Admin: đổi địa chỉ trước khi giao (lưu địa chỉ cũ trong lịch sử), khoá lạc quan, ghi chú', function () {
    ($this->place)();
    $order = ($this->order)();
    ($this->staff)();
    // Tên gửi lên bị thay bằng tên theo danh mục (vani.provinces-vn); mã sai/không khớp tỉnh → từ chối.
    $address = ['province_code' => '01', 'province_name' => 'Hà Nội', 'ward_code' => '10101003', 'ward_name' => 'Ba Đình', 'street_line' => '1 Hoàng Diệu', 'reason' => 'Khách gọi đổi'];

    $this->put("{$this->admin}/{$order->id}/shipping-address", [...$address, 'ward_code' => '70101065', 'lock_version' => $order->lock_version])->assertSessionHasErrors('business');
    $this->put("{$this->admin}/{$order->id}/shipping-address", [...$address, 'lock_version' => $order->lock_version])->assertSessionHasNoErrors();
    $this->put("{$this->admin}/{$order->id}/shipping-address", [...$address, 'lock_version' => $order->lock_version])->assertSessionHasErrors('business');
    $this->post("{$this->admin}/{$order->id}/notes", ['note' => 'Giao sau 17h'])->assertSessionHasNoErrors();

    $event = DB::table('order_events')->where('order_id', $order->id)->where('type', 'address_changed')->first();
    expect($order->fresh()->shipping_address)->toEqual(['province_code' => '01', 'province_name' => 'Thành phố Hà Nội', 'ward_code' => '10101003', 'ward_name' => 'Phường Ba Đình', 'street_line' => '1 Hoàng Diệu', 'country_code' => 'VN'])
        ->and(json_decode($event->data, true)['from']['province_name'])->toBe('Thành phố Hồ Chí Minh')
        ->and(DB::table('order_events')->where('type', 'note')->exists())->toBeTrue();

    DB::table('orders')->where('id', $order->id)->update(['fulfillment_status' => 'shipped']);
    $this->put("{$this->admin}/{$order->id}/shipping-address", [...$address, 'lock_version' => $order->fresh()->lock_version])->assertSessionHasErrors('business');
});

it('Admin: đổi địa chỉ của đơn giao nước ngoài giữ nguyên nước, bắt buộc trường theo nước đó', function () {
    ($this->place)();
    $order = ($this->order)();
    $order->update(['shipping_address' => ['country_code' => 'US', 'street_line' => '1 Main St', 'city' => 'Austin', 'region' => 'TX', 'postal_code' => '78701',
        'province_code' => '', 'province_name' => '', 'ward_code' => '', 'ward_name' => '']]);
    ($this->staff)();
    $change = fn (array $address) => $this->put("{$this->admin}/{$order->id}/shipping-address", ['street_line' => '9 Oak St', 'reason' => 'Khách đổi', 'lock_version' => $order->fresh()->lock_version, ...$address]);

    $change(['region' => 'TX', 'postal_code' => '75001'])->assertSessionHasErrors('city');
    $change(['city' => 'Dallas', 'postal_code' => '75001'])->assertSessionHasErrors('business'); // Mỹ cần bang
    $change(['city' => 'Dallas', 'region' => 'TX', 'postal_code' => '75001'])->assertSessionHasNoErrors();

    expect($order->fresh()->shipping_address)->toMatchArray(['country_code' => 'US', 'city' => 'Dallas', 'postal_code' => '75001', 'street_line' => '9 Oak St', 'province_name' => '']);
});

it('lưu nguồn đơn từ X-Vani-Source và snapshot thương hiệu trên dòng đơn', function () {
    $this->headers = ['X-Vani-Source' => 'app'];
    ($this->place)();
    $order = ($this->order)();

    expect($order->source)->toBe('app')
        ->and($order->lines()->value('brand_id'))->toBe($this->brand->id)
        ->and($order->lines()->value('brand_name'))->toBe($this->brand->name);

    $this->brand->update(['name' => 'Tên mới']);
    expect($order->lines()->value('brand_name'))->not->toBe('Tên mới');

    $this->headers = ['X-Vani-Source' => 'la'];
    ($this->place)();
    expect(($this->order)()->source)->toBe('web');
});

it('snapshot: đổi tên, giá, ngừng bán sản phẩm không làm đổi đơn cũ', function () {
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();

    T::seed(function () {
        DB::table('product_translations')->update(['name' => 'Tên mới']);
        DB::table('prices')->update(['amount' => 999_000]);
        $this->s->update(['status' => 'inactive', 'sku' => 'SKU-DOI']);
    });

    $this->getJson("{$this->api}/orders/{$order->public_id}", [...$this->headers, 'X-Vani-Order-Token' => $token])->assertOk()
        ->assertJsonPath('data.lines.0.name', 'Đầm lụa')
        ->assertJsonPath('data.lines.0.sku', $order->lines()->value('sku'))
        ->assertJsonPath('data.lines.0.unit_price.amount', 300_000)
        ->assertJsonPath('data.total.amount', 330_000);
    ($this->staff)();
    $this->get("{$this->admin}/{$order->id}")->assertInertia(fn (Assert $page) => $page->where('order.lines.0.name', 'Đầm lụa')->where('order.lines.0.unit_amount', 300_000));
});

it('khách: tra cứu bằng số đơn + SĐT (thông tin bị che), xem bằng token, huỷ đơn', function () {
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();
    expect($token)->toHaveLength(40);

    $this->getJson("{$this->api}/orders/track?number={$order->number}&phone=0912345678", $this->headers)->assertOk()
        ->assertJsonPath('data.number', $order->number)
        ->assertJsonPath('data.status.code', 'preparing')
        ->assertJsonPath('data.customer.full_name', 'N. T. Lan')
        ->assertJsonPath('data.shipping_address.street_line', '***');
    $this->getJson("{$this->api}/orders/track?number={$order->number}&phone=0900000000", $this->headers)->assertNotFound();
    $this->getJson("{$this->api}/orders/{$order->public_id}", [...$this->headers, 'X-Vani-Order-Token' => 'sai'])->assertNotFound();

    $this->postJson("{$this->api}/orders/{$order->public_id}/cancel", ['reason' => 'Đặt nhầm size'], [...$this->headers, 'X-Vani-Order-Token' => $token])->assertOk()
        ->assertJsonPath('data.status.code', 'cancelled')
        ->assertJsonPath('data.can_cancel', false);
    expect(($this->reserved)())->toBe(0)
        ->and(DB::table('order_events')->where('to_status', 'cancelled')->value('source'))->toBe('customer');

    $this->postJson("{$this->api}/orders/{$order->public_id}/cancel", ['reason' => 'lần 2'], [...$this->headers, 'X-Vani-Order-Token' => $token])
        ->assertStatus(409)->assertJsonPath('error.code', 'order.cannot_cancel');
});

it('khách không huỷ được đơn đã rời kho', function () {
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();
    DB::table('orders')->where('id', $order->id)->update(['order_status' => 'processing', 'fulfillment_status' => 'shipped']);

    $this->postJson("{$this->api}/orders/{$order->public_id}/cancel", ['reason' => 'x'], [...$this->headers, 'X-Vani-Order-Token' => $token])
        ->assertStatus(409)->assertJsonPath('error.code', 'order.cannot_cancel');
});

it('khách dùng token có thể huỷ theo mã lý do và báo cáo đếm mã đã chọn', function () {
    $token = ($this->place)()->json('data.access_token');
    $order = ($this->order)();
    $url = "{$this->api}/orders/{$order->public_id}/cancel";
    $headers = [...$this->headers, 'X-Vani-Order-Token' => $token];

    $this->postJson($url, ['reason_code' => 'out_of_stock'], [...$headers, 'X-Vani-Order-Token' => 'bad-token'])->assertNotFound();
    $this->postJson($url, ['reason_code' => 'out_of_stock'], $headers)->assertUnprocessable()->assertJsonPath('error.code', 'validation.failed');
    expect(($this->reserved)())->toBe(1);
    $this->postJson($url, ['reason_code' => 'delivery_timing', 'reason' => 'Tôi đi xa'], $headers)
        ->assertOk()->assertJsonPath('data.status.code', 'cancelled');

    $event = DB::table('order_events')->where('order_id', $order->id)->where('to_status', 'cancelled')->sole();
    expect($event->reason)->toBe('customer:Tôi đi xa');
    expect(json_decode($event->data, true))->toMatchArray(['reason_code' => 'delivery_timing']);
    expect(($this->reserved)())->toBe(0);
    expect(app(OrderStatistics::class)->cancellations(now()->subDay()->toDateTimeImmutable(), now()->addDay()->toDateTimeImmutable()))
        ->toMatchArray([['code' => 'delivery_timing', 'label' => 'Thời gian giao hàng không phù hợp', 'count' => 1]]);
});

it('tra cứu đơn bị giới hạn tần suất', function () {
    foreach (range(1, 10) as $ignored) {
        $this->getJson("{$this->api}/orders/track?number=X&phone=0912345678", $this->headers)->assertNotFound();
    }
    $this->getJson("{$this->api}/orders/track?number=X&phone=0912345678", $this->headers)->assertStatus(429);
});
