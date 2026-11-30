<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Ordering\Application\OrderStatusChanger;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Trang đơn Admin trên trình duyệt thật: lỗi JS lúc render (vd. "Cannot access … before initialization") làm trang trắng
| mà test phía server (props Inertia) không bắt được.
*/

beforeEach(function () {
    ['s' => $this->s] = C::store();
    $this->place = function (): Order {
        $s = $this->s;
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-'.$created->json('data.id')])->assertCreated();

        return Order::query()->withoutGlobalScopes()->latest('id')->firstOrFail();
    };
});

it('trang đơn mở được: bước tiếp theo, nhãn rủi ro khách, không lỗi JS', function () {
    $s = $this->s;
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'k-browser'])->assertCreated();
    $order = Order::query()->withoutGlobalScopes()->sole();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'fulfillment.view', 'payments.view']), 'staff');

    visit("/admin/orders/orders/{$order->id}")->assertSee("Đơn {$order->number}")->assertSee('Xác nhận đơn')->assertSee('Khách mới')->assertNoJavaScriptErrors();
});

it('đơn hoàn tất ngoài trình tự (vận đơn huỷ, COD chưa thu, có lịch sử đổi trạng thái): trang mở được, không lỗi JS', function () {
    C::autoConfirmCod();
    $order = ($this->place)();
    T::seed(fn () => app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(OrderStatusChanger::class)->change($order->fresh(), OrderStatus::Completed, 'khách nhận tại cửa hàng')));
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.override_status', 'fulfillment.view', 'fulfillment.manage', 'payments.view', 'payments.confirm', 'payments.refund']), 'staff');

    visit("/admin/orders/orders/{$order->id}")->assertSee("Đơn {$order->number}")->assertSee('Đã thu tiền')->assertNoJavaScriptErrors();
});

it('cảnh báo khi rời đơn đang sửa địa chỉ và gửi được lý do huỷ có mã', function () {
    $order = ($this->place)();
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');
    $url = "/admin/orders/orders/{$order->id}";

    visit($url)->click('#order-edit-address')->type('#order-street-line', '22 Lê Lợi')
        ->click('Danh sách')->assertSee('Rời trang khi còn thay đổi chưa lưu?')
        ->press('Rời trang')->assertPathIs('/admin/orders/orders')->assertNoJavaScriptErrors();

    visit($url)->press('Huỷ đơn')
        ->click('[aria-label="Lý do huỷ đơn"]')->click('[role="option"] >> text=Hết hàng')
        ->click('[role="alertdialog"] button[type="submit"]')->assertSee('Đã huỷ đơn')->assertNoJavaScriptErrors();
    expect($order->fresh()->order_status)->toBe(OrderStatus::Cancelled);
});

it('đổi trạng thái riêng lẻ và hàng loạt tải đúng lý do theo trạng thái mới', function () {
    [$single, $bulk] = [($this->place)(), ($this->place)()];
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel']), 'staff');

    visit("/admin/orders/orders/{$single->id}")
        ->click('[data-status-change] [aria-label="Trạng thái mới"]')->click('[role="option"] >> text=Đã xác nhận')
        ->click('[data-status-change] [aria-label="Lý do"]')->click('[role="option"] >> text=Khách đã xác nhận')
        ->click('[data-status-change] [aria-label="Trạng thái mới"]')->click('[role="option"] >> text=Đã huỷ')
        ->assertSee('Chọn lý do')
        ->click('[data-status-change] [aria-label="Lý do"]')->click('[role="option"] >> text=Hết hàng')
        ->fill('#order-status-note', 'Kho đang kiểm kê')
        ->click('[data-status-change] button[type="submit"]')
        ->assertSee('Đã đổi trạng thái đơn.')->assertSee('Hết hàng')->assertSee('Kho đang kiểm kê')->assertNoJavaScriptErrors();

    visit('/admin/orders/orders')
        ->click('input[aria-label="Chọn '.$bulk->number.'"]')->click('[data-extension-action="status"]')
        ->click('[data-bulk-status] [aria-label="Trạng thái mới"]')->click('[role="option"] >> text=Đã huỷ')
        ->click('[data-bulk-status] [aria-label="Lý do"]')->click('[role="option"] >> text=Hết hàng')
        ->click('[data-bulk-status] button[type="submit"]')
        ->assertSee('Đã đổi trạng thái 1 đơn; bỏ qua 0 đơn.')->assertNoJavaScriptErrors();

    expect($single->fresh()->order_status)->toBe(OrderStatus::Cancelled)
        ->and($bulk->fresh()->order_status)->toBe(OrderStatus::Cancelled);
});

it('gắn nhãn, phân công và lọc đơn từ danh sách Admin', function () {
    [$first, $second] = [($this->place)(), ($this->place)()];
    $assignee = T::staff(['admin.access', 'orders.view']);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage']), 'staff');

    visit('/admin/orders/orders')
        ->click('input[aria-label="Chọn '.$first->number.'"]')
        ->click('[data-bulk-order-work]')
        ->click('#order-work-assignee')->click('[role="option"] >> text='.$assignee->name)
        ->fill('#order-work-add-labels', "Ưu tiên\nĐóng gói riêng")
        ->click('button[form="order-work-form"]')
        ->assertSee('Đã cập nhật 1 đơn')
        ->assertSee('ưu tiên')
        ->click('button[aria-expanded="false"] >> text=Bộ lọc')
        ->click('[aria-label="Nhãn đơn"]')->click('[role="option"] >> text=ưu tiên')
        ->click('form button[type="submit"]')
        ->assertQueryStringHas('work_label', 'ưu tiên')
        ->assertSee($first->number)
        ->assertDontSee($second->number)
        ->assertNoJavaScriptErrors();

    expect($first->fresh()->assignee_id)->toBe($assignee->id);
});
