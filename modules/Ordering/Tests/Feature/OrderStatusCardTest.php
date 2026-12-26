<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Ordering\Application\CancellationReasons;
use Modules\Ordering\Contracts\OrderActionRejected;
use Modules\Ordering\Contracts\OrderActions;
use Modules\Ordering\Contracts\OrderStatistics;
use Modules\Ordering\Contracts\OrderStatusAction;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Fixtures\RequeryPaymentStatusAction;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Thẻ "Trạng thái đơn" (0.3.98): 4 chiều trạng thái + thao tác của Core (xác nhận, hoàn tất, huỷ) và của plugin qua extension
| point OrderStatusAction (Core hiển thị, kiểm quyền, validate, gọi perform, ghi audit).
*/

beforeEach(function () {
    config(['vani.bank-transfer.account' => ['bank' => 'VCB', 'account_number' => '0123456789', 'account_name' => 'VANI']]);
    ['s' => $this->s] = C::store(stock: 20);
    T::seed(fn () => app(Settings::class)->set('vani.cod', 'auto_confirm_mode', 'off'));
    $this->place = function (string $method = 'cod'): Order {
        $api = '/api/storefront/v1';
        $created = $this->postJson("{$api}/carts")->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $cart = $created->json('data.id');
        $this->postJson("{$api}/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("{$api}/checkout/{$cart}/orders", C::orderPayload(['payment_method' => $method, 'expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-'.$cart])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->first();
    };
    $this->staff = fn (array $permissions = ['orders.manage', 'orders.cancel', 'payments.confirm']) => $this->actingAs(T::staff(['admin.access', 'orders.view', ...$permissions]), 'staff');
    $this->card = fn (Order $order): array => $this->get("/admin/orders/orders/{$order->id}")->assertOk()->viewData('page')['props']['statusCard'];
    $this->action = fn (Order $order, string $key): ?array => collect(($this->card)($order)['actions'])->firstWhere('key', $key);
    RequeryPaymentStatusAction::$mode = 'ok';
    RequeryPaymentStatusAction::$performed = [];
});

it('chọn lý do huỷ khai báo ở Admin, lưu mã riêng và báo cáo cả ghi chú cũ', function () {
    $configured = ($this->place)();
    $legacy = ($this->place)();
    ($this->staff)(['orders.cancel', 'settings.manage']);
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => [CancellationReasons::SETTING => 'Thiếu mã']])
        ->assertSessionHasErrors('values.'.CancellationReasons::SETTING);
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => [CancellationReasons::SETTING => "invalid_address|Sai địa chỉ\nother|Lý do khác"]])
        ->assertSessionHasNoErrors();

    $action = ($this->action)($configured, 'cancel');
    expect(array_column($action['fields'][0]['options'], 'label', 'value'))
        ->toMatchArray(['invalid_address' => 'Sai địa chỉ', 'other' => 'Lý do khác']);
    $this->post($action['url'], ['reason_code' => 'unknown'])->assertSessionHasErrors('reason_code');
    $this->post($action['url'], ['reason_code' => 'invalid_address', 'reason' => 'Đã gọi khách'])->assertSessionHasNoErrors();
    $this->post(($this->action)($legacy, 'cancel')['url'], ['reason' => 'Ghi chú tự do'])->assertSessionHasNoErrors();

    expect(DB::table('order_events')->where('order_id', $configured->id)->where('to_status', 'cancelled')->value('reason'))->toBe('Đã gọi khách');
    expect(app(OrderStatistics::class)->cancellations(now()->subHour()->toDateTimeImmutable(), now()->addHour()->toDateTimeImmutable()))
        ->toHaveCount(2)->toContain(
            ['code' => 'invalid_address', 'label' => 'Sai địa chỉ', 'count' => 1],
            ['code' => null, 'label' => 'Chưa phân loại', 'count' => 1],
        );
});

it('huỷ để tạo lại đơn có lý do riêng và được đếm riêng trong thống kê; khách không thấy lý do này', function () {
    $order = ($this->place)();
    ($this->staff)(['orders.cancel']);

    $this->post(($this->action)($order, 'cancel')['url'], ['reason_code' => 'recreated'])->assertSessionHasNoErrors();

    expect(app(OrderStatistics::class)->cancellations(now()->subHour()->toDateTimeImmutable(), now()->addHour()->toDateTimeImmutable()))
        ->toBe([['code' => 'recreated', 'label' => 'Tạo lại đơn để thêm/đổi hàng', 'count' => 1]])
        ->and(app(CancellationReasons::class)->customerOptions())->not->toHaveKey('recreated');
});

it('Core: 4 chiều trạng thái; Xác nhận (bước tiếp theo) và Huỷ khi chờ xác nhận; Hoàn tất chỉ khi đã giao hết, không có đổi/trả đang mở', function () {
    $order = ($this->place)();
    ($this->staff)();

    $card = ($this->card)($order);
    expect(collect($card['rows'])->map(fn (array $row): string => "{$row['label']}: {$row['text']}")->all())->toBe([
        'Đơn hàng: Chờ xác nhận', 'Thanh toán: COD chờ thu', 'Giao hàng: Chưa giao', 'Đổi/trả: Không',
    ])->and(collect($card['actions'])->pluck('key')->all())->toBe(['confirm', 'cancel'])
        ->and($card['actions'][0]['primary'])->toBeTrue();

    $this->post($card['actions'][0]['url'])->assertRedirect();
    expect($order->fresh()->order_status->value)->toBe('processing');

    // Chưa giao: không hoàn tất được (nút không hiện, gọi thẳng bị từ chối).
    expect(($this->action)($order, 'complete'))->toBeNull();
    $this->post("/admin/orders/orders/{$order->id}/complete", ['reason' => 'x'])->assertSessionHasErrors('business');

    DB::table('orders')->where('id', $order->id)->update(['fulfillment_status' => 'delivered', 'return_status' => 'requested']);
    expect(($this->action)($order, 'complete'))->toBeNull();

    DB::table('orders')->where('id', $order->id)->update(['return_status' => 'none']);
    $complete = ($this->action)($order, 'complete');
    $this->post($complete['url'], ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post($complete['url'], ['reason_code' => 'delivery_confirmed', 'reason' => 'Khách xác nhận qua Zalo'])->assertRedirect()->assertSessionHas('success', 'Đã hoàn tất đơn.');
    $event = DB::table('order_events')->where('order_id', $order->id)->where('to_status', 'completed')->sole();
    expect($order->fresh()->order_status->value)->toBe('completed')
        ->and(json_decode($event->data, true))->toBe(['reason_code' => 'delivery_confirmed'])
        ->and(DB::table('audit_logs')->where('action', 'order.completed')->where('subject_id', (string) $order->id)->exists())->toBeTrue()
        ->and(($this->card)($order)['actions'])->toBe([]);
});

it('đơn chuyển khoản chưa nhận tiền: không có nút Xác nhận đơn; gọi thẳng, hàng loạt hay từ plugin đều bị từ chối, không tạo vận đơn', function () {
    $transfer = ($this->place)('manual_bank_transfer');
    $cod = ($this->place)();
    ($this->staff)();
    $unpaid = 'Đơn trả trước chưa nhận được tiền. Khi tiền về, bấm "Xác nhận đã nhận tiền" ở thẻ Thanh toán, đơn sẽ tự được xác nhận.';

    expect(collect(($this->card)($transfer)['actions'])->pluck('key')->all())->toBe(['cancel']);
    $this->post("/admin/orders/orders/{$transfer->id}/confirm")->assertSessionHasErrors(['business' => $unpaid]);
    DB::table('orders')->where('id', $transfer->id)->update(['payment_status' => 'failed']);
    $this->post("/admin/orders/orders/{$transfer->id}/confirm")->assertSessionHasErrors(['business' => $unpaid]);
    expect(fn () => app(OrderActions::class)->confirm($transfer->id, 'auto', 'system:test'))->toThrow(OrderActionRejected::class, $unpaid);

    // Đơn COD trong cùng lô vẫn được xác nhận.
    $this->post('/admin/orders/orders/bulk-confirm', ['ids' => [$transfer->id, $cod->id]])
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'reason', 'label') === [$transfer->number => $unpaid]);

    expect($transfer->fresh()->order_status->value)->toBe('pending')
        ->and($cod->fresh()->order_status->value)->toBe('processing')
        ->and(DB::table('shipments')->where('order_id', $transfer->id)->exists())->toBeFalse();
});

it('đơn chuyển khoản chưa nhận tiền: đổi sang Đã xác nhận ở ô trạng thái cần quyền ngoài trình tự và ghi chú', function () {
    $transfer = ($this->place)('manual_bank_transfer');
    $url = "/admin/orders/orders/{$transfer->id}/status";

    ($this->staff)();
    $this->post($url, ['status' => 'confirmed', 'reason' => 'Khách quen'])->assertForbidden();
    expect($transfer->fresh()->order_status->value)->toBe('pending');

    ($this->staff)(['orders.manage', 'orders.override_status']);
    $this->post($url, ['status' => 'confirmed'])->assertSessionHasErrors();
    $this->post($url, ['status' => 'confirmed', 'reason' => 'Khách quen, giao trước trả sau'])->assertSessionHasNoErrors();
    expect($transfer->fresh()->order_status->value)->toBe('processing')
        ->and(DB::table('audit_logs')->where('action', 'order.status_overridden')->where('subject_id', (string) $transfer->id)->exists())->toBeTrue();
});

it('đơn 0 đồng không có tiền phải chờ: vẫn xác nhận được', function () {
    $order = ($this->place)('manual_bank_transfer');
    DB::table('orders')->where('id', $order->id)->update(['total_amount' => 0]);
    ($this->staff)();

    $this->post("/admin/orders/orders/{$order->id}/confirm")->assertSessionHasNoErrors();
    expect($order->fresh()->order_status->value)->toBe('processing');
});

it('plugin cắm thao tác đổi trạng thái (OrderStatusAction): hiện khi áp dụng + đủ quyền; validate ô nhập; perform qua contract Core; audit', function () {
    app(Extensions::class)->tag([RequeryPaymentStatusAction::class], OrderStatusAction::TAG);
    $transfer = ($this->place)('manual_bank_transfer');
    $cod = ($this->place)();
    ($this->staff)();

    $action = ($this->action)($transfer, 'ext-test.requery');
    expect($action)->toMatchArray(['label' => 'Đối soát với cổng', 'primary' => true])
        ->and($action['fields'][0])->toMatchArray(['key' => 'reference', 'required' => true])
        // Không áp dụng cho đơn COD.
        ->and(($this->action)($cod, 'ext-test.requery'))->toBeNull();

    $this->post($action['url'], [])->assertSessionHasErrors('reference');
    $this->post($action['url'], ['reference' => 'FT001'])->assertRedirect()->assertSessionHas('success', 'Cổng xác nhận đã thanh toán.');
    expect($transfer->fresh()->payment_status)->toBe('paid')
        ->and(RequeryPaymentStatusAction::$performed)->toBe([['reference' => 'FT001']])
        ->and(DB::table('audit_logs')->where('action', 'order.status_action')->where('subject_id', (string) $transfer->id)->exists())->toBeTrue()
        // Đã thanh toán: không còn áp dụng → gọi lại bị từ chối.
        ->and(($this->action)($transfer, 'ext-test.requery'))->toBeNull();
    $this->post($action['url'], ['reference' => 'FT002'])->assertSessionHasErrors('business');
    $this->post("/admin/orders/orders/{$transfer->id}/status-actions/khong-co", [])->assertNotFound();
});

it('plugin: không đủ quyền thì không thấy/không gọi được; lỗi nghiệp vụ hiện cho nhân viên, lỗi khác báo chung', function () {
    app(Extensions::class)->tag([RequeryPaymentStatusAction::class], OrderStatusAction::TAG);
    $transfer = ($this->place)('manual_bank_transfer');
    $url = "/admin/orders/orders/{$transfer->id}/status-actions/test.requery";

    ($this->staff)(['orders.manage']);
    expect(($this->action)($transfer, 'ext-test.requery'))->toBeNull();
    $this->post($url, ['reference' => 'FT001'])->assertForbidden();

    ($this->staff)();
    RequeryPaymentStatusAction::$mode = 'business';
    $this->post($url, ['reference' => 'FT001'])->assertSessionHasErrors(['business' => 'Chỉ hoàn tất được đơn đã giao hết và không có yêu cầu đổi/trả đang mở.']);
    RequeryPaymentStatusAction::$mode = 'crash';
    $this->post($url, ['reference' => 'FT001'])->assertSessionHasErrors(['business' => 'Thao tác của plugin bị lỗi. Thử lại hoặc báo quản trị.']);
    expect($transfer->fresh()->payment_status)->toBe('unpaid');
});
