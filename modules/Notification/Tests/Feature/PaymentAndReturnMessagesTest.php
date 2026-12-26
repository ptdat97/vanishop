<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Ordering\Application\CustomerStatusLabel;
use Modules\Ordering\Contracts\Data\OrderStatus;
use Modules\Ordering\Contracts\OrderTransitions;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;
use Modules\Payment\Application\RefundService;
use Modules\Payment\Contracts\Payments;
use Modules\Payment\Persistence\Models\Payment;
use Modules\Payment\Persistence\Models\Refund;
use Modules\Returns\Contracts\Returns;
use Modules\Returns\Persistence\Models\ReturnRequest;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Tin thanh toán, hoàn tiền, đổi/trả gửi khách và bản để nhân viên chép. Đơn S 300.000 + phí giao 30.000.
*/
beforeEach(function () {
    H::prepare($this);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'customers.pii', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
    $this->types = fn (): array => NotificationLog::query()->orderBy('id')->pluck('type')->all();
    $this->mailed = fn (): string => trim(collect(Mail::mailer('array')->getSymfonyTransport()->messages()->all())->last()->getOriginalMessage()->getTextBody());
    /** @return array<string, string> nhãn nút => nội dung chép */
    $this->messages = function (Order $order): array {
        $panel = null;
        $this->get("/admin/orders/orders/{$order->id}")->assertOk()->assertInertia(function (Assert $page) use (&$panel): void {
            $panel = collect($page->toArray()['props']['panels'])->firstWhere('title', 'Nhắn khách');
        });

        return $panel === null ? [] : array_column($panel['actions'], 'copy', 'label');
    };
    $this->requestReturn = function (Order $order): ReturnRequest {
        ($this->system)(fn () => app(Returns::class)->request($order->id, [(int) $order->lines()->value('id') => 1], 'wrong_size', null, 'customer'));

        return ReturnRequest::query()->latest('id')->firstOrFail();
    };
    $this->move = fn (ReturnRequest $return, string $to, ?string $note = null) => $this->post("/admin/returns/returns/{$return->id}/transition", ['to' => $to, 'note' => $note, 'lock_version' => $return->fresh()->lock_version])->assertSessionHasNoErrors();
});

it('đơn chuyển khoản: email đặt đơn báo đang chờ tiền và hạn trả, email riêng có tài khoản nhận tiền; nhận tiền thì báo một lần', function () {
    config(['vani.bank-transfer.account' => ['bank' => 'Vietcombank', 'account_number' => '0011001234567', 'account_name' => 'CUA HANG VANI']]);
    $order = ($this->place)(['payment_method' => 'manual_bank_transfer']);
    $request = ($this->messages)($order)['Chép tin nhắc thanh toán'];
    expect($request)->toContain('đang chờ thanh toán 330.000')->toContain("Ngân hàng: Vietcombank\nSố tài khoản: 0011001234567\nChủ tài khoản: CUA HANG VANI\n")->toContain("Nội dung chuyển khoản: {$order->number}")->toContain('Vui lòng thanh toán trước ')
        ->and(($this->types)())->toBe(['order_placed', 'payment_request'])
        ->and(($this->mailed)())->toBe($request)
        ->and(NotificationLog::query()->where('type', 'order_placed')->value('body'))->toContain("330.000 ₫\nĐơn đang chờ bạn thanh toán. Vui lòng thanh toán trước ");

    $payment = Payment::query()->where('order_id', $order->id)->sole();
    ($this->system)(fn () => app(Payments::class)->confirmManually($payment->id, 'đã thấy tiền'));

    expect(($this->types)())->toBe(['order_placed', 'payment_request', 'payment_received'])
        ->and(($this->mailed)())->toContain('đã nhận 330.000')
        ->and(($this->messages)($order))->not->toHaveKey('Chép tin nhắc thanh toán')
        ->and(($this->messages)($order)['Chép tin đã nhận tiền'])->toBe(($this->mailed)());
});

it('đơn chuyển khoản tự huỷ vì quá hạn: email nêu lý do; nhân viên huỷ thì lý do nội bộ không lộ ra', function () {
    config(['vani.bank-transfer.account' => ['bank' => 'Vietcombank', 'account_number' => '0011001234567', 'account_name' => 'CUA HANG VANI']]);
    $order = ($this->place)(['payment_method' => 'manual_bank_transfer']);
    $this->travel(3)->days();
    $this->artisan('vani:payment:expire');
    expect(($this->mailed)())->toContain("đã được huỷ.\nLý do: quá hạn thanh toán")
        ->and(($this->messages)($order)['Chép tin huỷ đơn'])->toBe(($this->mailed)());

    $other = ($this->place)();
    ($this->system)(fn () => app(OrderTransitions::class)->transition($other->id, OrderStatus::Cancelled, 'khách hay bùng hàng', 'staff'));
    expect(($this->mailed)())->toContain("{$other->number} đã được huỷ.")->not->toContain('Lý do')->not->toContain('bùng');
});

it('đơn trả online: email đặt đơn báo hạn trả, không gửi thêm tin hướng dẫn', function () {
    ($this->place)(['payment_method' => 'fake_online']);
    expect(($this->types)())->toBe(['order_placed'])->and(($this->mailed)())->toContain('Đơn đang chờ bạn thanh toán.');
});

it('đơn COD giao xong thu tiền: chỉ có tin đã giao, không báo thêm đã nhận tiền', function () {
    $order = ($this->place)();
    ($this->deliver)($order);

    expect(Payment::query()->where('order_id', $order->id)->value('status')->value)->toBe('paid')
        ->and(($this->types)())->toBe(['order_placed', 'shipment_shipped', 'shipment_delivered'])
        ->and(NotificationLog::query()->where('type', 'order_placed')->value('body'))->not->toContain('chờ bạn thanh toán');
});

it('trả hàng: báo khách từng bước, hoàn tiền thì chỉ báo khi tiền đã chuyển', function () {
    DB::table('locations')->update(['address' => '12 Nguyễn Trãi, Hà Nội', 'accepts_returns' => true]);
    $order = ($this->place)();
    ($this->deliver)($order);
    $return = ($this->requestReturn)($order);
    expect(($this->mailed)())->toContain("đã nhận yêu cầu đổi/trả {$return->number}")->toContain('- 1 × Đầm lụa')->toContain('chưa gửi hàng về')
        ->and(($this->messages)($order)['Chép tin đã nhận yêu cầu đổi/trả'])->toBe(($this->mailed)());

    ($this->move)($return, 'approved');
    expect(($this->mailed)())->toContain('đã được duyệt')->toContain("Địa chỉ nhận hàng trả: 12 Nguyễn Trãi, Hà Nội\n")
        ->and(($this->messages)($order)['Chép tin duyệt đổi/trả'])->toBe(($this->mailed)());

    ($this->move)($return, 'in_transit');
    $line = (int) DB::table('return_lines')->where('return_request_id', $return->id)->value('id');
    $this->post("/admin/returns/returns/{$return->id}/receive", ['conditions' => [$line => 'sellable'], 'lock_version' => $return->fresh()->lock_version])->assertSessionHasNoErrors();
    expect(($this->mailed)())->toContain('đã nhận hàng bạn gửi về');

    $this->post("/admin/returns/returns/{$return->id}/resolve", ['amount' => 300_000, 'lock_version' => $return->fresh()->lock_version])->assertSessionHasNoErrors();
    expect(($this->types)())->not->toContain('refund_completed')
        ->and(($this->messages)($order))->not->toHaveKey('Chép tin đã hoàn tiền');

    ($this->system)(fn () => app(RefundService::class)->completeManualRefund(Refund::query()->sole()->id, 'FT123'));
    expect(($this->mailed)())->toContain('đã hoàn 300.000')->not->toContain('FT123')
        ->and(($this->messages)($order)['Chép tin đã hoàn tiền'])->toBe(($this->mailed)())
        ->and(array_slice(($this->types)(), 3))->toBe(['return_requested', 'return_approved', 'return_received', 'refund_completed']);
});

it('trả hàng hoàn tất với 0đ: báo khách đã xử lý xong; đơn trả một món không hiện là đã trả cả đơn', function () {
    $order = ($this->place)([], 2);
    ($this->deliver)($order);
    $return = ($this->requestReturn)($order);
    ($this->move)($return, 'approved');
    $line = (int) DB::table('return_lines')->where('return_request_id', $return->id)->value('id');
    $this->post("/admin/returns/returns/{$return->id}/receive", ['conditions' => [$line => 'damaged'], 'lock_version' => $return->fresh()->lock_version])->assertSessionHasNoErrors();
    $this->post("/admin/returns/returns/{$return->id}/resolve", ['amount' => 0, 'note' => 'rách do khách', 'lock_version' => $return->fresh()->lock_version])->assertSessionHasNoErrors();

    expect(array_last(($this->types)()))->toBe('return_resolved')
        ->and(($this->mailed)())->toContain("yêu cầu trả hàng {$return->number}")->toContain('không có tiền hoàn')->not->toContain('rách do khách')
        ->and(($this->messages)($order)['Chép tin đã xử lý xong đổi/trả'])->toBe(($this->mailed)())
        ->and(CustomerStatusLabel::of('processing', 'paid', 'delivered', (string) $order->fresh()->return_status))->toBe(['code' => 'partially_returned', 'label' => 'Đã đổi/trả một phần']);
});

it('từ chối đổi/trả: khách nhận lý do nhân viên ghi; không có địa chỉ nhận hàng trả thì tin duyệt bỏ dòng địa chỉ', function () {
    DB::table('locations')->update(['address' => null]);
    $order = ($this->place)([], 2);
    ($this->deliver)($order);
    $first = ($this->requestReturn)($order);
    ($this->move)($first, 'approved');
    expect(($this->mailed)())->toContain('đã được duyệt')->not->toContain('Địa chỉ nhận hàng trả');

    ($this->move)(($this->requestReturn)($order), 'rejected', 'Sản phẩm đã cắt tem');
    expect(($this->mailed)())->toContain('Lý do: Sản phẩm đã cắt tem')
        ->and(($this->messages)($order)['Chép tin từ chối đổi/trả'])->toBe(($this->mailed)());
});
