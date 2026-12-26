<?php

use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Notification\Persistence\Models\NotificationLog;
use Modules\Ordering\Tests\Feature\OrderEditHelpers as H;

require_once __DIR__.'/../../../Ordering/Tests/Feature/OrderEditHelpers.php';

/*
| Đơn 2 món giao hai kiện: khách biết kiện nào đã tới, phần nào còn lại, và chỉ nhận một tin khi cửa hàng chốt đơn.
*/
beforeEach(function () {
    H::prepare($this);
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'orders.manage', 'orders.cancel', 'customers.pii', 'fulfillment.view', 'fulfillment.manage']), 'staff');
    $this->order = ($this->place)([], 2);
    [$this->first, $this->second] = ($this->system)(function (): array {
        $first = ($this->shipment)($this->order)->id;
        $second = app(FulfillmentService::class)->split($first, [$this->order->lines()->value('id') => 1]);
        foreach ([$first => 'A1', $second => 'B1'] as $id => $tracking) {
            app(FulfillmentService::class)->book($id, $tracking);
        }

        return [$first, $second];
    });
    $this->move = fn (int $shipment, string ...$statuses) => ($this->system)(function () use ($shipment, $statuses): void {
        foreach ($statuses as $status) {
            app(FulfillmentService::class)->updateStatus($shipment, ShipmentStatus::from($status), "{$shipment}:{$status}", 'staff');
        }
    });
    $this->types = fn (): array => NotificationLog::query()->orderBy('id')->pluck('type')->all();
    $this->last = fn (): string => trim(collect(Mail::mailer('array')->getSymfonyTransport()->messages()->all())->last()->getOriginalMessage()->getTextBody());
});

it('kiện đầu tới: báo đã giao một phần và phần còn lại sẽ giao riêng; kiện cuối tới mới báo đơn đã giao thành công', function () {
    ($this->move)($this->first, 'picked_up');
    expect(($this->last)())->toContain("Mã vận đơn: A1\nĐơn này được giao làm nhiều kiện. Kiện này gồm:\n- 1 × Đầm lụa");
    ($this->move)($this->first, 'delivered');
    expect(($this->last)())->toContain("đã giao thành công, gồm:\n- 1 × Đầm lụa")->toContain('Phần còn lại của đơn sẽ được giao riêng');

    ($this->move)($this->second, 'picked_up', 'delivered');
    expect(($this->types)())->toBe(['order_placed', 'shipment_shipped', 'shipment_part_delivered', 'shipment_shipped', 'shipment_delivered'])
        ->and(($this->last)())->toContain("Đơn {$this->order->number} đã giao thành công.");
});

it('kiện kia đã hoàn về: không hứa giao tiếp; chốt đơn chỉ gửi một tin, dù bỏ cả phí giao', function (bool $firstReturned, int $total) {
    [$returned, $delivered] = $firstReturned ? [$this->first, $this->second] : [$this->second, $this->first];
    ($this->move)($returned, 'picked_up', 'returned');
    ($this->move)($delivered, 'picked_up', 'delivered');
    expect(array_last(($this->types)()))->toBe('shipment_part_delivered')->and(($this->last)())->not->toContain('Phần còn lại');

    $before = count(($this->types)());
    $this->post('/admin/fulfillment/shipments/settle-returned', ['order_id' => $this->order->id, 'reason' => 'khách hẹn mãi'])->assertSessionHasNoErrors();

    $formatted = number_format($total, 0, ',', '.');
    expect(array_slice(($this->types)(), $before))->toBe(['order_settled'])
        ->and(($this->last)())->toContain("Hàng đã giao cho bạn:\n- 1 × Đầm lụa")->toContain("Tổng tiền (gồm phí giao): {$formatted} ₫")
        ->toContain('Tổng tiền giảm '.number_format(630_000 - $total, 0, ',', '.').' ₫')->not->toContain('trước khi nhận hàng')->not->toContain('khách hẹn mãi');
})->with(['phí giao thu ở kiện đã giao' => [false, 330_000], 'phí giao nằm ở kiện hoàn về' => [true, 300_000]]);

it('trang đơn: nút chép tin của từng kiện trùng tin đã gửi', function () {
    ($this->move)($this->first, 'picked_up', 'delivered');
    $actions = null;
    $this->get("/admin/orders/orders/{$this->order->id}")->assertOk()->assertInertia(function (Assert $page) use (&$actions): void {
        $actions = array_column(collect($page->toArray()['props']['panels'])->firstWhere('title', 'Nhắn khách')['actions'], 'copy', 'label');
    });
    expect($actions)->toBe(['Chép tin đã giao một phần' => ($this->last)()]);
});
