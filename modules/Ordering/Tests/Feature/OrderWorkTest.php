<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Application\OrderQueries;
use Modules\Ordering\Persistence\Models\Order;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['s' => $variant] = C::store(stock: 10);
    $place = function () use ($variant): Order {
        $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
        $id = $cart->json('data.id');
        $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token')];
        $this->postJson("/api/storefront/v1/carts/{$id}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();
        $this->postJson("/api/storefront/v1/checkout/{$id}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => "work-{$id}"])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    };

    $this->orders = [$place(), $place()];
    $this->staff = T::staff(['admin.access', 'orders.view', 'orders.manage']);
    $this->assignee = T::staff(['admin.access', 'orders.view']);
    $this->actingAs($this->staff, 'staff');
    $this->url = '/admin/orders/orders';
});

it('gắn nhãn và giao việc nhiều đơn, lọc theo cả hai tiêu chí rồi gỡ nhãn và bỏ phân công', function () {
    [$first, $second] = $this->orders;
    $payload = ['ids' => [$first->id, $second->id, 999999], 'assignee_id' => $this->assignee->id, 'add_labels' => [' Ưu   tiên ', 'ưu tiên']];

    $this->post($this->url.'/bulk-work', $payload)
        ->assertSessionHas('success', 'Đã cập nhật 2 đơn, 0 đơn giữ nguyên, 1 đơn không tìm thấy.');
    $this->post($this->url.'/bulk-work', $payload)
        ->assertSessionHas('success', 'Đã cập nhật 0 đơn, 2 đơn giữ nguyên, 1 đơn không tìm thấy.');

    $filter = $this->url.'?'.http_build_query(['work_label' => 'ưu tiên', 'assignee' => $this->assignee->id], encoding_type: PHP_QUERY_RFC3986);
    $this->get($filter)->assertInertia(fn (Assert $page) => $page->has('orders', 2)
        ->where('pagination.total', 2)->where('orders.0.work_labels', ['ưu tiên'])
        ->where('orders.0.assignee', $this->assignee->name));
    $this->get("{$this->url}/{$first->id}?".parse_url($filter, PHP_URL_QUERY))->assertInertia(fn (Assert $page) => $page
        ->where('listUrl', url($filter))->where('order.events', fn (mixed $events) => collect($events)->contains('type', 'work_updated')));

    expect(DB::table('order_events')->where('type', 'work_updated')->count())->toBe(2)
        ->and(DB::table('audit_logs')->where('action', 'orders.work_updated')->count())->toBe(2)
        ->and(collect(app(OrderQueries::class)->detail($first)->events)->contains('type', 'work_updated'))->toBeFalse()
        ->and($first->fresh()->lock_version)->toBe($first->lock_version);

    $this->assignee->update(['status' => StaffUser::STATUS_LOCKED]);
    $this->get($filter)->assertInertia(fn (Assert $page) => $page
        ->missing("work.assignees.{$this->assignee->id}")
        ->where("work.filterAssignees.{$this->assignee->id}", $this->assignee->name));

    $this->from($filter)->post($this->url.'/bulk-work', ['ids' => [$first->id], 'assignee_id' => null, 'remove_labels' => ['Ưu tiên']])
        ->assertRedirect($filter)->assertSessionHasNoErrors();
    $this->get($this->url.'?assignee=unassigned')->assertInertia(fn (Assert $page) => $page->has('orders', 1)
        ->where('orders.0.id', $first->id)->where('orders.0.work_labels', [])->where('orders.0.assignee', null));
    $this->get($filter)->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $second->id));
});

it('từ chối nhãn mâu thuẫn, người không có quyền xem đơn và thao tác từ người chỉ xem', function () {
    $id = $this->orders[0]->id;
    $other = T::staff(['admin.access']);
    $url = $this->url.'/bulk-work';

    $this->post($url, ['ids' => [$id], 'add_labels' => ['Ưu tiên'], 'remove_labels' => [' ưu tiên ']])
        ->assertSessionHasErrors('add_labels');
    $this->post($url, ['ids' => [$id], 'assignee_id' => $other->id, 'add_labels' => ['ưu tiên']])
        ->assertSessionHasErrors('assignee_id');

    $this->actingAs($this->assignee, 'staff');
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('work.url', null));
    $this->post($url, ['ids' => [$id], 'add_labels' => ['ưu tiên']])->assertForbidden();
    $this->assertDatabaseCount('order_labels', 0);
    $this->assertDatabaseMissing('order_events', ['type' => 'work_updated']);
});
