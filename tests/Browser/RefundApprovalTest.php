<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Ordering\Tests\Feature\OrderEditHelpers;
use Modules\Payment\Application\RefundService;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/../../modules/Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Hoàn tiền hai bước trên trình duyệt thật: người tạo gửi yêu cầu ở trang Thanh toán, người khác duyệt hoặc từ chối.
*/

beforeEach(function () {
    OrderEditHelpers::prepare($this);
    app(Settings::class)->set('core', RefundService::APPROVAL_SETTING, true);
});

it('người tạo gửi yêu cầu và không tự duyệt được; người khác từ chối ở trang đơn, duyệt ở trang Thanh toán', function () {
    $order = ($this->paid)();
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.refund', 'payments.approve_refund']), 'staff');
    visit('/admin/payment/payments')
        ->click('button:has-text("Hoàn tiền")')
        ->fill('[data-refund-form] input[maxlength="255"]', 'Giao thiếu')
        ->click('button[form="refund-form"]')
        ->assertSee('Đã gửi yêu cầu hoàn tiền')
        ->assertVisible('[data-refund-approvals] [data-own-request]')->assertNotPresent('[data-approve-refund]')->assertNoJavaScriptErrors();
    expect(Refund::query()->sole()->status)->toBe('pending_approval');

    $approver = T::staff(['admin.access', 'orders.view', 'payments.view', 'payments.refund', 'payments.approve_refund']);
    $this->actingAs($approver, 'staff');
    $refundId = Refund::query()->value('id');
    visit("/admin/orders/orders/{$order->id}")
        ->click("[data-panel-action=\"refund-{$refundId}-reject\"]")
        ->fill('[role="alertdialog"] input', 'Sai số tiền')->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã từ chối yêu cầu hoàn tiền')->assertSee('Sai số tiền')->assertNoJavaScriptErrors();

    $payment = Payment::query()->where('order_id', $order->id)->sole();
    $this->actingAs(T::staff(['admin.access', 'payments.view', 'payments.refund']), 'staff')
        ->post("/admin/payment/payments/{$payment->id}/refunds", ['amount' => 100_000, 'reason' => 'Giao thiếu', 'idempotency_key' => 'b2'])->assertSessionHasNoErrors();
    $this->actingAs($approver, 'staff');
    $page = visit('/admin/payment/payments')->assertVisible('[data-refund-approvals]');
    $page->screenshot(filename: 'refund-approvals');
    $page->click('[data-approve-refund]')->assertSee('Duyệt hoàn 100.000 ₫ cho khách?')->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã duyệt hoàn tiền')->assertNotPresent('[data-refund-approvals]')->assertNoJavaScriptErrors();
    expect($payment->fresh()->refunded_amount)->toBe(100_000);
});
