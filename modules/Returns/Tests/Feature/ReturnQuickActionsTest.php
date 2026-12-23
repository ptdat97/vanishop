<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Fulfillment\Application\FulfillmentService;
use Modules\Fulfillment\Domain\ShipmentStatus;
use Modules\Fulfillment\Persistence\Models\Shipment;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Returns\Persistence\Models\ReturnRequest;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Đổi trả ít bước (0.3.102): thao tác ngay trên trang đơn (thẻ Đổi/trả, bước tiếp theo đánh dấu primary) và hàng loạt ở
| danh sách đổi/trả (Duyệt, Đã nhận hàng còn bán được).
*/

beforeEach(function () {
    C::freeShipping();
    C::autoConfirmCod();
    ['s' => $this->s, 'm' => $this->m] = C::store(stock: 10);
    $this->deliveredOrder = function (bool $mixed = false): Order {
        $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
        $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 2], $headers)->assertOk();
        if ($mixed) {
            $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->m->id, 'quantity' => 1], $headers)->assertOk();
        }
        $this->postJson("/api/storefront/v1/checkout/{$created->json('data.id')}/orders", C::orderPayload(['expected_total' => $mixed ? 800_000 : 600_000]), [...$headers, 'Idempotency-Key' => 'k-'.$created->json('data.id')])->assertCreated();
        $order = Order::query()->withoutGlobalScopes()->latest('id')->first();
        app(CurrentContext::class)->runAs(ContextScope::system('test'), function () use ($order) {
            $shipment = Shipment::query()->where('order_id', $order->id)->sole();
            $service = app(FulfillmentService::class);
            $service->book($shipment->id, 'T'.$order->id);
            $service->updateStatus($shipment->id, ShipmentStatus::PickedUp, "p{$order->id}", 'staff');
            $service->updateStatus($shipment->id, ShipmentStatus::Delivered, "d{$order->id}", 'staff');
        });

        return $order->fresh();
    };
    $this->requestReturn = function (Order $order): ReturnRequest {
        $lines = array_fill_keys($order->lines()->pluck('id')->all(), 1);
        $this->post('/admin/returns/returns', ['order_id' => $order->id, 'lines' => $lines, 'reason_code' => 'wrong_size'])->assertRedirect();

        return ReturnRequest::query()->where('order_id', $order->id)->latest('id')->first();
    };
    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view', 'returns.manage', 'returns.refund']), 'staff');
    $this->panel = fn (Order $order): array => collect($this->get("/admin/orders/orders/{$order->id}")->viewData('page')['props']['panels'])->firstWhere('title', 'Đổi/trả');
    $this->primary = fn (Order $order): ?array => collect(($this->panel)($order)['actions'])->firstWhere('primary', true);
    $this->onHand = fn (): int => (int) DB::table('stock_levels')->where('variant_id', $this->s->id)->value('on_hand');
});

it('trên trang đơn: Duyệt → Đã nhận hàng (nhập lại kho) → Hoàn tất & hoàn tiền, mỗi bước là "bước tiếp theo"; nhãn tiếng Việt', function () {
    $order = ($this->deliveredOrder)();
    $return = ($this->requestReturn)($order);
    $stock = ($this->onHand)();

    $panel = ($this->panel)($order);
    expect($panel['rows'][0]['value'])->toStartWith('Chờ duyệt · ')
        ->and(collect($panel['actions'])->pluck('label')->all())->toBe(['Duyệt đổi/trả', 'Từ chối']);

    $approve = ($this->primary)($order);
    $this->post($approve['url'], $approve['data'])->assertRedirect();
    expect($return->fresh()->status->value)->toBe('approved')
        ->and(collect(($this->panel)($order)['actions'])->pluck('label')->all())->toBe(['Khách đã gửi hàng', 'Đã nhận hàng (còn bán được)']);

    $receive = ($this->primary)($order);
    $this->post($receive['url'])->assertRedirect();
    expect($return->fresh()->status->value)->toBe('received')->and(($this->onHand)())->toBe($stock + 1);

    $resolve = ($this->primary)($order);
    expect($resolve['label'])->toBe('Hoàn tất & hoàn tiền')->and($resolve['fields'][0]['value'])->toBe((string) $return->refund_amount);
    $this->post($resolve['url'], ['amount' => $return->refund_amount])->assertRedirect();
    expect($return->fresh()->status->value)->toBe('resolved')->and(($this->panel)($order)['actions'])->toBe([]);
});

it('Từ chối cần lý do; không có quyền thì không có thao tác', function () {
    $order = ($this->deliveredOrder)();
    $return = ($this->requestReturn)($order);
    $reject = collect(($this->panel)($order)['actions'])->firstWhere('label', 'Từ chối');
    $this->post($reject['url'], $reject['data'])->assertSessionHasErrors('note');
    $this->post($reject['url'], [...$reject['data'], 'note' => 'Đã quá hạn'])->assertRedirect();
    expect($return->fresh()->status->value)->toBe('rejected');

    $this->actingAs(T::staff(['admin.access', 'orders.view', 'returns.view']), 'staff');
    expect(($this->panel)($order)['actions'])->toBe([]);
});

it('hàng loạt ở danh sách: Duyệt rồi Đã nhận hàng; yêu cầu không đúng trạng thái được bỏ qua', function () {
    $a = ($this->requestReturn)(($this->deliveredOrder)());
    $b = ($this->requestReturn)(($this->deliveredOrder)());
    $stock = ($this->onHand)();

    $actions = collect($this->get('/admin/returns/returns')->viewData('page')['props']['actions'])->pluck('key')->all();
    expect($actions)->toBe(['approve', 'receive', 'receive_damaged', 'receive_mixed']);

    $this->post('/admin/returns/returns/bulk-receive', ['ids' => [$a->id, $b->id]])->assertSessionHas('success', 'Đã nhận hàng 0 yêu cầu (nhập lại kho); bỏ qua 2 yêu cầu chưa duyệt hoặc đã nhận.')
        ->assertSessionHas('bulk_result.skipped', array_map(fn (ReturnRequest $return): array => [
            'label' => $return->number, 'reason' => 'Yêu cầu đang ở trạng thái "Chờ duyệt", không làm được thao tác này.', 'url' => route('admin.returns.returns.show', $return),
        ], [$a, $b]));
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => [$a->id, $b->id]])->assertSessionHas('success', 'Đã duyệt 2 yêu cầu; bỏ qua 0 yêu cầu không còn chờ duyệt.')->assertSessionMissing('bulk_result');
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => [$a->id, 999_999]])->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'reason', 'label') === [
        $a->number => 'Yêu cầu đang ở trạng thái "Đã duyệt", không làm được thao tác này.', '#999999' => 'Yêu cầu không còn tồn tại.',
    ]);
    $this->post('/admin/returns/returns/bulk-receive', ['ids' => [$a->id, $b->id]])->assertSessionHas('success', 'Đã nhận hàng 2 yêu cầu (nhập lại kho); bỏ qua 0 yêu cầu chưa duyệt hoặc đã nhận.');
    expect(ReturnRequest::query()->pluck('status')->map->value->unique()->all())->toBe(['received'])
        ->and(($this->onHand)())->toBe($stock + 2);

    $this->actingAs(T::staff(['admin.access', 'returns.view']), 'staff');
    expect($this->get('/admin/returns/returns')->viewData('page')['props']['actions'])->toBe([]);
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => [$a->id]])->assertForbidden();
});

it('hàng loạt "Đã nhận hàng (hỏng)": ghi tình trạng hỏng cho mọi dòng, không nhập lại kho; giá trị lạ bị từ chối', function () {
    $a = ($this->requestReturn)(($this->deliveredOrder)());
    $b = ($this->requestReturn)(($this->deliveredOrder)());
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
    $stock = ($this->onHand)();
    $action = collect($this->get('/admin/returns/returns')->viewData('page')['props']['actions'])->firstWhere('key', 'receive_damaged');

    $this->post('/admin/returns/returns/bulk-receive?condition=khac', ['ids' => [$a->id]])->assertSessionHasErrors('condition');
    $this->post($action['url'], ['ids' => [$a->id, $b->id]])->assertSessionHas('success', 'Đã nhận hàng 2 yêu cầu (hàng hỏng, không nhập kho); bỏ qua 0 yêu cầu chưa duyệt hoặc đã nhận.');

    expect(ReturnRequest::query()->pluck('status')->map->value->unique()->all())->toBe(['received'])
        ->and(DB::table('return_lines')->pluck('condition')->unique()->all())->toBe(['damaged'])
        ->and(DB::table('return_lines')->whereNotNull('restock_location_id')->count())->toBe(0)
        ->and(($this->onHand)())->toBe($stock);
});

it('danh sách: hiện số đơn (mở trang đơn), tìm theo số đơn hoặc số yêu cầu', function () {
    $orderA = ($this->deliveredOrder)();
    $a = ($this->requestReturn)($orderA);
    $b = ($this->requestReturn)(($this->deliveredOrder)());

    $byOrder = $this->get('/admin/returns/returns?q='.strtolower($orderA->number));
    $byNumber = $this->get("/admin/returns/returns?q={$b->number}");

    $byOrder->assertInertia(fn (mixed $page) => $page->has('returns', 1)->where('returns.0.id', $a->id)->where('returns.0.order_number', $orderA->number)->where('returns.0.order_url', route('admin.orders.orders.show', ['order' => $orderA->id])));
    $byNumber->assertInertia(fn (mixed $page) => $page->has('returns', 1)->where('returns.0.id', $b->id));
    $this->get('/admin/returns/returns?q=KHONG-CO')->assertInertia(fn (mixed $page) => $page->has('returns', 0));
});

it('nhận hàng theo từng dòng: chỉ nhập kho hàng còn bán được và bỏ qua yêu cầu chưa duyệt hoặc đã nhận', function () {
    $mixed = ($this->requestReturn)(($this->deliveredOrder)(true));
    $other = ($this->requestReturn)(($this->deliveredOrder)());
    $pending = ($this->requestReturn)(($this->deliveredOrder)());
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => [$mixed->id, $other->id]])->assertSessionHasNoErrors();
    $stock = ($this->onHand)();
    $stockM = fn (): int => (int) DB::table('stock_levels')->where('variant_id', $this->m->id)->value('on_hand');
    $beforeM = $stockM();
    $sellable = $mixed->lines()->where('variant_id', $this->s->id)->sole();
    $damaged = $mixed->lines()->where('variant_id', $this->m->id)->sole();
    $otherLine = $other->lines()->sole();
    $ids = [$mixed->id, $other->id, $pending->id];
    $base = '/admin/returns/returns/bulk-receive';

    $this->postJson("{$base}/preview", ['ids' => $ids])->assertOk()
        ->assertJsonCount(2, 'returns')->assertJsonPath('skipped', 1)
        ->assertJsonPath('skipped_items', [['label' => $pending->number, 'reason' => 'Yêu cầu đang ở trạng thái "Chờ duyệt", không làm được thao tác này.', 'url' => route('admin.returns.returns.show', $pending)]])
        ->assertJsonFragment(['id' => $damaged->id, 'sku' => $this->m->sku, 'quantity' => 1]);
    $payload = ['ids' => $ids, 'conditions' => [$sellable->id => 'sellable', $damaged->id => 'damaged', $otherLine->id => 'damaged']];
    $this->post("{$base}?condition=mixed", $payload)->assertSessionHas('success', 'Đã nhận hàng 2 yêu cầu theo tình trạng từng dòng; bỏ qua 1 yêu cầu.')
        ->assertSessionHas('bulk_result.skipped', fn (array $skipped): bool => array_column($skipped, 'label') === [$pending->number]);
    expect($sellable->fresh()->condition)->toBe('sellable')
        ->and($sellable->fresh()->restock_location_id)->not->toBeNull()
        ->and($damaged->fresh()->condition)->toBe('damaged')
        ->and($damaged->fresh()->restock_location_id)->toBeNull()
        ->and($otherLine->fresh()->condition)->toBe('damaged')
        ->and($pending->fresh()->status->value)->toBe('requested')
        ->and(($this->onHand)())->toBe($stock + 1)
        ->and($stockM())->toBe($beforeM);

    $this->post("{$base}?condition=mixed", $payload)->assertSessionHas('success', 'Đã nhận hàng 0 yêu cầu theo tình trạng từng dòng; bỏ qua 3 yêu cầu.');
    expect(($this->onHand)())->toBe($stock + 1);
});

it('nhận theo từng dòng xác thực cả lô trước khi nhập kho', function () {
    [$first, $second, $outside] = [
        ($this->requestReturn)(($this->deliveredOrder)()),
        ($this->requestReturn)(($this->deliveredOrder)()),
        ($this->requestReturn)(($this->deliveredOrder)()),
    ];
    $ids = [$first->id, $second->id];
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => $ids])->assertSessionHasNoErrors();
    $stock = ($this->onHand)();
    $firstLine = $first->lines()->sole()->id;
    $secondLine = $second->lines()->sole()->id;
    $base = '/admin/returns/returns/bulk-receive';
    $this->post("{$base}?condition=mixed", ['ids' => $ids, 'conditions' => [$firstLine => 'sellable']])->assertSessionHasErrors('conditions');
    $complete = [$firstLine => 'sellable', $secondLine => 'damaged'];
    $foreign = $complete + [$outside->lines()->sole()->id => 'damaged'];
    $this->post("{$base}?condition=mixed", ['ids' => $ids, 'conditions' => $foreign])->assertSessionHasErrors('conditions');
    $this->post("{$base}?condition=mixed", ['ids' => $ids, 'conditions' => array_replace($complete, [$secondLine => 'unknown'])])->assertSessionHasErrors("conditions.{$secondLine}");
    expect($first->fresh()->status->value)->toBe('approved')->and($second->fresh()->status->value)->toBe('approved')
        ->and(($this->onHand)())->toBe($stock);

    $this->actingAs(T::staff(['admin.access', 'returns.view']), 'staff');
    $this->postJson("{$base}/preview", ['ids' => $ids])->assertForbidden();
    $this->post("{$base}?condition=mixed", ['ids' => $ids, 'conditions' => $complete])->assertForbidden();
});

it('xem trước đã cũ bỏ qua yêu cầu người khác vừa nhận và vẫn nhận yêu cầu còn hợp lệ', function () {
    $alreadyReceived = ($this->requestReturn)(($this->deliveredOrder)());
    $mixed = ($this->requestReturn)(($this->deliveredOrder)(true));
    $ids = [$alreadyReceived->id, $mixed->id];
    $base = '/admin/returns/returns/bulk-receive';
    $this->post('/admin/returns/returns/bulk-approve', ['ids' => $ids])->assertSessionHasNoErrors();
    $this->postJson("{$base}/preview", ['ids' => $ids])->assertOk()->assertJsonCount(2, 'returns');
    $stock = ($this->onHand)();
    $receivedLine = $alreadyReceived->lines()->sole();
    $sellable = $mixed->lines()->where('variant_id', $this->s->id)->sole();
    $damaged = $mixed->lines()->where('variant_id', $this->m->id)->sole();

    $this->post("/admin/returns/returns/{$alreadyReceived->id}/receive", ['conditions' => [$receivedLine->id => 'damaged']])->assertSessionHasNoErrors();
    $this->post("{$base}?condition=mixed", [
        'ids' => $ids,
        'conditions' => [$receivedLine->id => 'sellable', $sellable->id => 'sellable', $damaged->id => 'damaged'],
    ])->assertSessionHas('success', 'Đã nhận hàng 1 yêu cầu theo tình trạng từng dòng; bỏ qua 1 yêu cầu.');

    expect($receivedLine->fresh()->condition)->toBe('damaged')
        ->and($receivedLine->fresh()->restock_location_id)->toBeNull()
        ->and($sellable->fresh()->condition)->toBe('sellable')
        ->and($damaged->fresh()->condition)->toBe('damaged')
        ->and(($this->onHand)())->toBe($stock + 1);
});
