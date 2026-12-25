<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Ordering\Events\OrderAmountChanged;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Tin `order_updated`: khách biết đơn bị sửa gì, đơn hiện gồm gì và phải trả bao nhiêu. Đơn S 300.000 + phí giao 30.000.
*/
beforeEach(function () {
    H::prepare($this);
    $this->edit = fn (Order $order, string $action, array $data) => $this->post("/admin/orders/orders/{$order->id}/{$action}", ['reason' => 'khách khó tính', 'lock_version' => $order->fresh()->lock_version, ...$data])->assertSessionHasNoErrors();
    $this->last = fn (): string => collect(Mail::mailer('array')->getSymfonyTransport()->messages()->all())->last()->getOriginalMessage()->getTextBody();
    $this->updates = fn (): int => NotificationLog::query()->where('type', 'order_updated')->where('status', 'sent')->count();
});

it('mỗi lần sửa đơn gửi một tin đúng nội dung, không lộ lý do nội bộ, chạy lại event không gửi trùng', function () {
    $dress = H::product($this, 'Váy xếp ly', 400_000);
    $order = ($this->place)();
    $line = $order->lines()->sole();

    ($this->edit)($order, 'shipping-fee', ['amount' => 50_000, 'customer_agreed' => true]);
    expect(($this->last)())->toContain("Đơn {$order->number} của bạn vừa được cửa hàng cập nhật: Phí giao hàng đã được điều chỉnh.")
        ->toContain("Tổng tiền (gồm phí giao): 350.000 ₫\nTổng tiền tăng 20.000 ₫ so với trước.\nSố tiền cần trả khi nhận hàng: 350.000 ₫\n\nXem đơn")
        ->not->toContain('khách khó tính');

    ($this->edit)($order, 'change-variant', ['line_id' => $line->id, 'variant_id' => $this->m->id, 'quantity' => 1]);
    expect(($this->last)())->toContain('Đã đổi size/màu của một món.')->toContain("350.000 ₫\nSố tiền cần trả"); // tổng không đổi: không có dòng tăng giảm

    ($this->add)($order, [$this->s->id => 2], 950_000)->assertSessionHasNoErrors();
    expect(($this->last)())->toContain('Đã thêm hàng vào đơn.')->toContain('- 2 × Đầm lụa');

    ($this->edit)($order, "lines/{$line->id}/replace", ['variant_id' => $dress->id, 'quantity' => 1, 'expected_total' => 1_050_000, 'customer_agreed' => true]);
    expect(($this->last)())->toContain('Đã đổi một món sang mẫu khác.')->toContain('- 1 × Váy xếp ly')->not->toContain('- 0 ×');

    ($this->cancelLine)($order, (int) $order->lines()->where('variant_id', $this->s->id)->value('id'), 1);
    expect(($this->last)())->toContain('Đã bớt hàng khỏi đơn.')->toContain('Tổng tiền giảm 300.000 ₫')->toContain('Số tiền cần trả khi nhận hàng: 750.000 ₫')
        ->and(($this->updates)())->toBe(5);

    $changeId = (string) DB::table('order_adjustments')->where('order_id', $order->id)->where('type', 'shipping_fee')->value('code');
    OrderAmountChanged::dispatch($order->id, $order->public_id, $changeId, OrderAmountChanged::SHIPPING_FEE, 330_000, 350_000, 'x', 'staff');
    expect(($this->updates)())->toBe(5);
});

it('đơn đã trả: tăng thì báo đúng phần thu thêm, giảm thì báo hoàn phần trả thừa; đơn tiếng Anh nhận tin tiếng Anh', function () {
    $order = ($this->paid)();
    ($this->edit)($order, 'shipping-fee', ['amount' => 50_000, 'customer_agreed' => true]);
    expect(($this->last)())->toContain('Số tiền cần trả khi nhận hàng: 20.000 ₫');

    DB::table('orders')->where('id', $order->id)->update(['locale' => 'en']);
    ($this->edit)($order, 'shipping-fee', ['amount' => 10_000]);
    expect(($this->last)())->toContain('The shipping fee was adjusted.')->toContain('The total went down by 40,000')->toContain('the store will refund the difference')
        ->not->toContain('Amount due on delivery');
});
