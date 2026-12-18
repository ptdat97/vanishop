<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Inventory\Contracts\LocationRegistry;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\Warehouse\Persistence\Transfer;
use Plugin\Warehouse\WarehouseServiceProvider;

require_once __DIR__.'/../../../../../modules/Inventory/Tests/Feature/InventoryTestHelpers.php';

beforeEach(function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(WarehouseServiceProvider::ID);
        app(PluginManager::class)->enable(WarehouseServiceProvider::ID);
    });
    app()->register(WarehouseServiceProvider::class);
    $this->data = fn (mixed $location) => app(LocationRegistry::class)->find($location->id);
    $this->brand = Brand::factory()->create();
    $this->product = T::product($this->brand->id, ['product_code' => 'LM-DR01']);
    [$this->s, $this->m] = P::variants($this->product);
    $this->hn = I::location(['code' => 'WH-HN', 'priority' => 10]);
    $this->hcm = I::location(['code' => 'WH-HCM', 'priority' => 5]);
    $this->url = '/admin/plugins/vani-warehouse/transfers';
    $this->manager = fn () => $this->actingAs(T::staff(['admin.access', 'inventory.view', 'warehouse.transfer']), 'staff');
});

it('tạo phiếu theo SKU rồi gửi và nhận từ Admin', function () {
    I::stock($this->hn, $this->s->id, 10);
    ($this->manager)();

    $this->post($this->url, [
        'from_location_id' => $this->hn->id,
        'to_location_id' => $this->hcm->id,
        'lines' => [['sku' => $this->s->sku, 'quantity' => 4]],
    ])->assertSessionHasNoErrors();

    $transfer = Transfer::query()->sole();
    $this->post("{$this->url}/{$transfer->id}/ship")->assertSessionHasNoErrors();
    $this->post("{$this->url}/{$transfer->id}/receive")->assertSessionHasNoErrors();

    expect($transfer->fresh()->status->value)->toBe('received')
        ->and((int) DB::table('stock_levels')->where('location_id', $this->hcm->id)->where('variant_id', $this->s->id)->value('on_hand'))->toBe(4);
});

it('SKU không tồn tại bị từ chối', function () {
    ($this->manager)();

    $this->post($this->url, [
        'from_location_id' => $this->hn->id,
        'to_location_id' => $this->hcm->id,
        'lines' => [['sku' => 'NOPE', 'quantity' => 1]],
    ])->assertSessionHasErrors('lines.0.sku');
});

it('màn hình chuyển kho cần quyền xem; thao tác cần quyền chuyển kho', function () {
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    $this->get($this->url)->assertOk();
    $this->post($this->url, [
        'from_location_id' => $this->hn->id,
        'to_location_id' => $this->hcm->id,
        'lines' => [['sku' => $this->s->sku, 'quantity' => 1]],
    ])->assertForbidden();
});

it('danh sách phiếu chuyển: phân trang server (không còn cắt 100 phiếu), tìm theo mã phiếu hoặc tham chiếu', function () {
    $now = now();
    DB::table('plg_warehouse_transfers')->insert(array_map(fn (int $i): array => [
        'public_id' => sprintf('01TRANSFER%016d', $i), 'from_location_id' => $this->hn->id, 'to_location_id' => $this->hcm->id,
        'reference' => $i === 7 ? 'PN-2026-007' : null, 'created_at' => $now, 'updated_at' => $now,
    ], range(1, 105)));
    ($this->manager)();

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->has('transfers', 30)->where('pagination.total', 105)->where('pagination.last', 4));
    $this->get("{$this->url}?page=4")->assertInertia(fn (Assert $page) => $page->has('transfers', 15));
    $this->get("{$this->url}?q=PN-2026")->assertInertia(fn (Assert $page) => $page->has('transfers', 1)->where('transfers.0.reference', 'PN-2026-007'));
    $this->get("{$this->url}?q=0000000000000042")->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1));
});

it('danh sách phiếu chuyển: lọc theo trạng thái, theo kho (đi hoặc đến) và sắp xếp theo mã phiếu (L100)', function () {
    $now = now();
    $da = I::location(['code' => 'WH-DN', 'priority' => 1]);
    DB::table('plg_warehouse_transfers')->insert([
        ['public_id' => '01TRANSFERA', 'from_location_id' => $this->hn->id, 'to_location_id' => $this->hcm->id, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now],
        ['public_id' => '01TRANSFERB', 'from_location_id' => $this->hcm->id, 'to_location_id' => $da->id, 'status' => 'shipped', 'created_at' => $now, 'updated_at' => $now],
        ['public_id' => '01TRANSFERC', 'from_location_id' => $da->id, 'to_location_id' => $this->hn->id, 'status' => 'shipped', 'created_at' => $now, 'updated_at' => $now],
    ]);
    ($this->manager)();

    $this->get("{$this->url}?status=shipped")->assertInertia(fn (Assert $page) => $page->where('pagination.total', 2)->where('filters.status', 'shipped'));
    $this->get("{$this->url}?location={$da->id}")->assertInertia(fn (Assert $page) => $page->where('pagination.total', 2));
    $this->get("{$this->url}?status=shipped&location={$this->hn->id}")->assertInertia(fn (Assert $page) => $page->has('transfers', 1)->where('transfers.0.public_id', '01TRANSFERC'));
    $this->get("{$this->url}?status=bogus&location=999999")->assertInertia(fn (Assert $page) => $page->where('pagination.total', 3)->where('filters.status', '')->where('filters.location', null));
    $this->get("{$this->url}?sort=public_id&direction=asc")->assertInertia(fn (Assert $page) => $page->where('transfers.0.public_id', '01TRANSFERA')->where('sort.key', 'public_id'));
    $this->get("{$this->url}?sort=public_id&direction=desc")->assertInertia(fn (Assert $page) => $page->where('transfers.0.public_id', '01TRANSFERC'));
});
