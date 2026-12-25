<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Ordering\Tests\Feature\OrderEditHelpers;
use Modules\Payment\Contracts\RefundAccounts;
use Modules\Payment\Persistence\Models\Payment;

require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';
require_once __DIR__.'/../../modules/Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Tài khoản nhận tiền hoàn (L152) trên trình duyệt thật: khách nhập ở form trả hàng, nhân viên sửa ở trang đơn, người chuyển
| tiền đọc ở trang Thanh toán.
*/

beforeEach(fn () => OrderEditHelpers::prepare($this));

it('khách nhập tài khoản khi trả hàng → nhân viên sửa ở trang đơn → hiện ở khoản hoàn chờ chuyển trả', function () {
    $order = ($this->place)();
    ($this->deliver)($order);
    $customer = H::account('0912345678');
    $order->update(['customer_id' => $customer->id]);

    $page = visit('/tai-khoan/dang-nhap')->on()->mobile()
        ->fill('email', $customer->email)->fill('password', H::PASSWORD)->click('form[data-vani-login]:has(#vani-page-login-email) button[type="submit"]')->wait(1)
        ->assertPathIs('/tai-khoan')
        ->navigate("/tai-khoan/don-hang/{$order->public_id}")
        ->click('summary:has-text("Gửi yêu cầu đổi/trả")')
        ->select('select[id^="return-qty-"]', '1')
        ->fill('#refund-bank_name', 'Vietcombank')->fill('#refund-account_holder', 'NGUYEN THI LAN')
        ->press('Gửi yêu cầu')
        // Thiếu số: form mở lại, giữ ô đã nhập.
        ->assertVisible('#refund-account_number-error')->assertValue('#refund-bank_name', 'Vietcombank');
    $page->screenshot(filename: 'refund-account-form');
    $page->select('select[id^="return-qty-"]', '1')->fill('#refund-account_number', '0011 0022 3344')->press('Gửi yêu cầu')
        ->assertSee("{$order->number}-R1")->assertNoJavaScriptErrors();
    expect(app(RefundAccounts::class)->forOrder($order->id)?->accountNumber)->toBe('001100223344');

    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'returns.manage', 'payments.view', 'payments.confirm', 'payments.refund']), 'staff');
    $payment = Payment::query()->where('order_id', $order->id)->sole();
    if (! $payment->status->hasCollected()) {
        $this->post("/admin/payment/payments/{$payment->id}/collect", ['note' => 'Shipper nộp'])->assertSessionHasNoErrors();
    }
    $this->post("/admin/payment/payments/{$payment->id}/refunds", ['amount' => 100_000, 'reason' => 'Trả hàng', 'idempotency_key' => 'b1'])->assertSessionHasNoErrors();

    visit("/admin/orders/orders/{$order->id}")
        ->click('[data-panel-action="refund-account"]')
        ->fill('[role="alertdialog"] label:nth-of-type(2) input', '99887766')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã lưu tài khoản nhận tiền hoàn')->assertSee('Vietcombank · 99887766 · NGUYEN THI LAN')->assertNoJavaScriptErrors();

    visit('/admin/payment/payments')->assertSeeIn('[data-refund-account]', '99887766')->assertNoJavaScriptErrors()->screenshot(filename: 'refund-account-queue');
});

it('tạo yêu cầu hộ khách: ô tài khoản báo lỗi đúng ô thiếu, trang yêu cầu hiện tài khoản đã lưu', function () {
    $order = ($this->place)();
    ($this->deliver)($order);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'returns.manage', 'payments.refund']), 'staff');

    visit("/admin/returns/returns/create/{$order->id}")
        ->fill('table input[type="number"]', '1')
        ->fill('[data-refund-account] label:has-text("Ngân hàng") >> xpath=.. >> input', 'ACB')
        ->click('form button[type="submit"]')->assertSeeIn('[data-refund-account]', 'Số tài khoản')->assertVisible('[data-refund-account] input[maxlength="40"][aria-invalid="true"]')
        ->fill('[data-refund-account] label:has-text("Số tài khoản") >> xpath=.. >> input', '123456789')
        ->fill('[data-refund-account] label:has-text("Tên chủ tài khoản") >> xpath=.. >> input', 'TRAN VAN BINH')
        ->click('form button[type="submit"]')
        ->assertSee('ACB · 123456789 · TRAN VAN BINH')->assertNoJavaScriptErrors();
});
