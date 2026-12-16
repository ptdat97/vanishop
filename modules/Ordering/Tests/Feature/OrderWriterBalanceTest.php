<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Ordering\Contracts\Data\OrderDraft;
use Modules\Ordering\Contracts\Data\OrderLineDraft;
use Modules\Ordering\Contracts\OrderWriter;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Context\Actor;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

/*
| Snapshot đơn phải cân ở từng dòng, không chỉ ở tổng: huỷ một phần, trả hàng, thu hồi khuyến mãi chia theo tỷ lệ trên số
| liệu dòng. Sự kiện `placed` ghi đúng ai đặt đơn theo nguồn đơn (order §3).
*/

beforeEach(function () {
    Queue::fake();
    app(CurrentContext::class)->set(new ContextScope(Actor::guest(), 'vi'));
});

/**
 * @param  array{quantity?: int, unit?: int, subtotal?: int, discount?: int, total?: int}  $line
 */
function balanceDraft(array $line = [], string $source = 'web'): OrderDraft
{
    ['quantity' => $quantity, 'unit' => $unit, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $total] = [
        'quantity' => 2, 'unit' => 100_000, 'subtotal' => 200_000, 'discount' => 20_000, 'total' => 180_000, ...$line,
    ];

    return new OrderDraft(
        publicId: (string) Str::ulid(), source: $source, customerId: null, currencyCode: 'VND', paymentMethod: 'cod', paymentStatus: 'unpaid',
        lines: [new OrderLineDraft(1, 'SKU-1', 'Áo', [], null, $quantity, $unit, null, $subtotal, $discount, $total, 0, 0)],
        adjustments: [], subtotalAmount: $subtotal, discountAmount: $discount, shippingAmount: 30_000, taxAmount: 0, totalAmount: $total + 30_000,
        customer: ['full_name' => 'Chị Hoa', 'phone' => '+84987654321', 'email' => null], shippingAddress: [], shippingMethod: [],
        note: null, reservationKey: 'order:test', sourceCartId: null,
    );
}

it('từ chối dòng không cân dù tổng đơn khớp tổng dòng', function (array $line) {
    expect(fn () => app(OrderWriter::class)->create(balanceDraft($line)))->toThrow(InvalidArgumentException::class)
        ->and(Order::query()->withoutGlobalScopes()->count())->toBe(0);
})->with([
    'tạm tính khác đơn giá × số lượng' => [['subtotal' => 250_000, 'total' => 230_000]],
    'giảm giá âm' => [['discount' => -20_000, 'total' => 220_000]],
    'giảm giá vượt tạm tính' => [['discount' => 250_000, 'total' => -50_000]],
    'thành tiền khác tạm tính − giảm giá' => [['total' => 190_000]],
    'số lượng 0' => [['quantity' => 0, 'subtotal' => 0, 'discount' => 0, 'total' => 0]],
]);

it('ghi sự kiện đặt hàng theo nguồn đơn: khách, nhân viên tạo hộ, hệ thống (đơn đổi hàng)', function (string $source, string $eventSource) {
    $placed = app(OrderWriter::class)->create(balanceDraft(source: $source));

    expect(DB::table('order_events')->where('order_id', $placed->id)->where('type', 'placed')->value('source'))->toBe($eventSource);
})->with([
    'web' => ['web', 'customer'],
    'admin' => ['admin', 'staff'],
    'exchange' => ['exchange', 'system'],
]);
