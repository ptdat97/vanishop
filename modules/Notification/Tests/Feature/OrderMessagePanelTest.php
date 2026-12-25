<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Notification\Persistence\Models\NotificationTemplate;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| L151: thẻ "Nhắn khách" ở trang đơn — tin chép tay lấy từ mẫu email, đúng tình trạng đơn. Đơn S 300.000 + phí giao 30.000.
*/
beforeEach(function () {
    H::prepare($this);
    $this->as = fn (string ...$permissions) => $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel', ...$permissions]), 'staff');
    ($this->as)('customers.pii');
    /** @return array<string, string> nhãn nút => nội dung chép */
    $this->messages = function (Order $order): array {
        $panel = null;
        $this->get("/admin/orders/orders/{$order->id}")->assertOk()->assertInertia(function (Assert $page) use (&$panel): void {
            $panel = collect($page->toArray()['props']['panels'])->firstWhere('title', 'Nhắn khách');
        });

        return $panel === null ? [] : array_column($panel['actions'], 'copy', 'label');
    };
    $this->mailed = fn (): string => trim(collect(Mail::mailer('array')->getSymfonyTransport()->messages()->all())->last()->getOriginalMessage()->getTextBody());
});

it('theo từng bước của đơn: đã nhận, đã sửa, đang giao, đã giao; nội dung trùng email tự gửi; chép không ghi nhật ký gửi', function () {
    $order = ($this->place)();
    expect(($this->messages)($order))->toBe(['Chép tin đã nhận đơn' => ($this->mailed)()]);

    $this->post("/admin/orders/orders/{$order->id}/shipping-fee", ['amount' => 50_000, 'customer_agreed' => true, 'reason' => 'giao xa', 'lock_version' => $order->fresh()->lock_version])->assertSessionHasNoErrors();
    $updated = ($this->mailed)();
    expect($updated)->toContain('Tổng tiền tăng 20.000 ₫')
        ->and(($this->messages)($order))->toHaveKeys(['Chép tin đơn đã sửa', 'Chép tin đã nhận đơn'])
        ->and(($this->messages)($order)['Chép tin đơn đã sửa'])->toBe($updated)->not->toContain('giao xa');

    $logs = NotificationLog::query()->count();
    ($this->messages)($order);
    expect(NotificationLog::query()->count())->toBe($logs);

    ($this->deliver)($order);
    expect(($this->messages)($order))->toBe(['Chép tin đã giao' => ($this->mailed)()]);

    DB::table('shipments')->where('order_id', $order->id)->update(['status' => 'failed_attempt']);
    expect(($this->messages)($order))->toHaveKey('Chép tin đang giao')
        ->and(($this->messages)($order)['Chép tin đang giao'])->toContain('Mã vận đơn: '.DB::table('shipments')->where('order_id', $order->id)->value('tracking_number')."\n");

    DB::table('shipments')->where('order_id', $order->id)->update(['status' => 'returned']);
    expect(($this->messages)($order))->toBe([]);
});

it('bớt hàng rồi huỷ đơn: tin nói đúng số tiền giảm, sau khi huỷ chỉ còn tin huỷ', function () {
    $order = ($this->place)([], 2);
    ($this->cancelLine)($order, (int) $order->lines()->value('id'), 1);
    expect(($this->messages)($order)['Chép tin đơn đã sửa'])->toBe(($this->mailed)())->toContain('Tổng tiền giảm 300.000 ₫');

    $order->fresh()->update(['order_status' => 'cancelled']);
    expect(array_keys(($this->messages)($order)))->toBe(['Chép tin huỷ đơn']);
});

it('khách không để email vẫn có tin để chép; mẫu nhân viên đã sửa được dùng, mẫu đang tắt thì không có nút', function () {
    $order = ($this->place)();
    $order->update(['customer_snapshot' => [...$order->customer_snapshot, 'email' => null]]);
    $template = NotificationTemplate::query()->where(['type' => 'order_placed', 'channel' => 'mail', 'locale' => 'vi'])->sole();

    $template->update(['body' => 'Chào {{ customer_name }}, shop nhận đơn {{ order_number }} rồi nhé!']);
    expect(($this->messages)($order))->toBe(['Chép tin đã nhận đơn' => "Chào {$order->customer_snapshot['full_name']}, shop nhận đơn {$order->number} rồi nhé!"]);
    $this->get("/admin/orders/orders/{$order->id}")->assertInertia(fn (Assert $page) => $page
        ->where('panels', fn (mixed $panels): bool => collect($panels)->pluck('rows.0.label')->contains(__('notification::texts.order_message_panel.no_email'))));

    $template->update(['active' => false]);
    expect(($this->messages)($order))->toBe([]);
});

it('người không được xem liên hệ khách thì không có thẻ', function () {
    $order = ($this->place)();
    ($this->as)();

    expect(($this->messages)($order))->toBe([]);
});
