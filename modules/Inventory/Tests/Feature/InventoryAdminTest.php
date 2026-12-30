<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Domain\ProductStatus;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Inventory\Application\Listeners\StockDashboardTasks;
use Modules\Inventory\Application\LowStockThreshold;
use Modules\Inventory\Application\StockGrid;
use Modules\Inventory\Application\StockLedger;
use Modules\Inventory\Application\StockQueries;
use Modules\Inventory\Contracts\Data\HeldAction;
use Modules\Inventory\Contracts\Data\HeldOwnerView;
use Modules\Inventory\Contracts\ReservationOwner;
use Modules\Inventory\Contracts\StockJournal;
use Modules\Inventory\Persistence\Models\Location;
use Modules\Inventory\Persistence\Models\StockMovement;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Support\SimpleXlsx;
use Tests\Support\QueryLog;

require_once __DIR__.'/InventoryTestHelpers.php';

beforeEach(function () {
    $this->brand = Brand::factory()->create(['slug' => 'lumiere']);
    $this->product = T::product($this->brand->id, ['product_code' => 'LM-DR01']);
    [$this->s, $this->m] = P::variants($this->product);
    $this->hn = I::location(['code' => 'WH-HN', 'priority' => 10]);
    $this->erp = I::location(['code' => 'ST-ERP', 'stock_authority' => 'erp']);
    $this->stockUrl = '/admin/inventory/stock';
});

function stockOnHand(Location $location, int $variantId): int
{
    return (int) DB::table('stock_levels')->where('location_id', $location->id)->where('variant_id', $variantId)->value('on_hand');
}

it('lưới tồn: variant × location, ATS = tồn − giữ − an toàn', function () {
    I::stock($this->hn, $this->s->id, 10, 2);
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');

    $this->get("{$this->stockUrl}?product=LM-DR01&per_page=50")->assertOk()->assertInertia(fn (Assert $page) => $page->component('Inventory::Stock/Index')
        ->where('pagination.per_page', 50)
        ->has('locations', 2)
        ->where('locations.0.code', 'WH-HN')
        ->where('locations.1.external', true)
        ->has('products', 1)
        ->has('products.0.variants', 2)
        ->where('products.0.variants.0.levels.0.available', 8)
        ->where('products.0.variants.1.levels.0.on_hand', 0)
        ->where('products.0.variants.0.sellable', 8)
        ->where('products.0.sellable', 8)
        ->where('canAdjust', false)
        ->where('urls.locations', null));
    $this->get("{$this->stockUrl}?per_page=101")->assertOk()->assertInertia(fn (Assert $page) => $page->where('pagination.per_page', 30));

    $this->post($this->stockUrl, ['location_id' => $this->hn->id, 'variant_id' => $this->s->id, 'action' => 'adjust', 'quantity' => 1, 'reason' => 'x'])->assertForbidden();
});

it('điều chỉnh, kiểm kê, tồn an toàn — ghi sổ và xem lịch sử', function () {
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $change = fn (array $data) => $this->post($this->stockUrl, ['location_id' => $this->hn->id, 'variant_id' => $this->s->id, ...$data]);

    $change(['action' => 'adjust', 'quantity' => 12, 'reason' => 'Nhập hàng'])->assertSessionHasNoErrors();
    $change(['action' => 'count', 'quantity' => 9, 'reason' => 'Kiểm kê tháng 10'])->assertSessionHasNoErrors();
    $change(['action' => 'safety', 'quantity' => 1])->assertSessionHasNoErrors();
    $change(['action' => 'adjust', 'quantity' => -50, 'cause' => 'lost'])->assertSessionHasErrors('quantity');
    $change(['action' => 'adjust', 'quantity' => 1])->assertSessionHasErrors('reason');

    expect(StockMovement::query()->where('variant_id', $this->s->id)->orderBy('id')->pluck('on_hand_after')->all())->toBe([12, 9, 9]);

    $this->get("/admin/inventory/movements?variant={$this->s->id}")->assertInertia(fn (Assert $page) => $page->component('Inventory::Stock/Movements')
        ->has('movements', 3)
        ->where('movements.0.type', 'Tồn an toàn')
        ->where('movements.0.reason', 'Đặt tồn an toàn: 1')
        ->where('movements.2.type', 'Điều chỉnh')
        ->where('movements.2.reason', 'Nhập hàng')
        ->where('movements.2.actor', StaffUser::query()->sole()->name));
});

it('trừ tồn phải chọn loại lý do; số giảm cộng theo loại, đếm lại ra ít hơn tự thành một loại, cộng tồn không tính', function () {
    I::stock($this->hn, $this->s->id, 20);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $change = fn (array $data) => $this->post($this->stockUrl, ['location_id' => $this->hn->id, 'variant_id' => $this->s->id, 'action' => 'adjust', ...$data]);

    $change(['quantity' => -2, 'reason' => 'Rách'])->assertSessionHasErrors('cause');
    $change(['quantity' => -2, 'cause' => 'count'])->assertSessionHasErrors('cause'); // hệ thống tự ghi
    $change(['quantity' => -2, 'cause' => 'other'])->assertSessionHasErrors('reason');

    $change(['quantity' => -2, 'cause' => 'damaged', 'reason' => 'Rách vai'])->assertSessionHasNoErrors();
    $change(['quantity' => -1, 'cause' => 'damaged'])->assertSessionHasNoErrors();
    $change(['quantity' => -3, 'cause' => 'other', 'reason' => 'Chuyển xưởng'])->assertSessionHasNoErrors();
    $change(['quantity' => 5, 'cause' => 'lost', 'reason' => 'Nhập hàng'])->assertSessionHasNoErrors();
    $change(['action' => 'count', 'quantity' => 15, 'reason' => 'Đếm lại'])->assertSessionHasNoErrors();
    $this->post("{$this->stockUrl}/bulk", ['location_id' => $this->hn->id, 'action' => 'adjust', 'quantity' => -4, 'cause' => 'sample', 'variant_ids' => [$this->s->id]])->assertSessionHasNoErrors();

    expect(stockOnHand($this->hn, $this->s->id))->toBe(11)
        ->and(app(StockJournal::class)->reductions(now()->subHour(), now()->addHour()))->toEqual([$this->s->id => ['damaged' => 3, 'other' => 3, 'count' => 4, 'sample' => 4]])
        ->and(app(StockJournal::class)->reductions(now()->addHour(), now()->addDay()))->toBe([]);
    $this->get("/admin/inventory/movements?variant={$this->s->id}")->assertInertia(fn (Assert $page) => $page->where('movements', fn (mixed $movements): bool => collect($movements)->take(6)->pluck('reason')->all()
        === ['Hàng mẫu, quà tặng', 'Đếm lại', 'Nhập hàng', 'Khác: Chuyển xưởng', 'Hỏng', 'Hỏng: Rách vai']));
});

it('thẻ kho lọc theo kho, loại biến động và phân trang hết sổ', function () {
    $other = I::location(['code' => 'WH-SG']);
    $write = fn (Location $location, string $type, int $after) => StockMovement::query()->create(['location_id' => $location->id, 'variant_id' => $this->s->id, 'type' => $type,
        'on_hand_delta' => 1, 'reserved_delta' => 0, 'on_hand_after' => $after, 'reserved_after' => 0]);
    foreach (range(1, 105) as $after) {
        $write($this->hn, 'receive', $after);
    }
    $write($this->hn, 'adjust', 106);
    $write($other, 'receive', 1);
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    $url = "/admin/inventory/movements?variant={$this->s->id}&per_page=100";

    $this->get("{$url}&page=2")->assertInertia(fn (Assert $page) => $page->where('pagination.total', 107)->has('movements', 7)->where('movements.6.on_hand_after', 1));
    $this->get("{$url}&location={$other->id}")->assertInertia(fn (Assert $page) => $page->where('filters.location', $other->id)->has('movements', 1)->where('movements.0.location', 'WH-SG'));
    $this->get("{$url}&location={$this->hn->id}&type=adjust")->assertInertia(fn (Assert $page) => $page->has('movements', 1)->where('movements.0.on_hand_after', 106));
    $this->get("{$url}&type=khong-co")->assertSessionHasErrors('type');
});

it('lịch sử tồn hiện số đơn và lý do bằng chữ, không hiện mã nội bộ', function () {
    I::stock($this->hn, $this->s->id, 5);
    $order = 'order:01MAF7TMNN24AJMEX5QCRSYB2C';
    app()->instance(ReservationOwner::class, new class($order) implements ReservationOwner
    {
        public function __construct(private readonly string $key) {}

        public function describe(array $keys): array
        {
            return in_array($this->key, $keys, true) ? [$this->key => new HeldOwnerView('VN2612-000001', '', '/don', null)] : [];
        }

        public function lockAction(string $key): ?HeldAction
        {
            return null;
        }
    });
    $write = fn (string $type, ?string $reason, string $reference) => StockMovement::query()->create(['location_id' => $this->hn->id, 'variant_id' => $this->s->id, 'type' => $type,
        'on_hand_delta' => 0, 'reserved_delta' => 0, 'on_hand_after' => 5, 'reserved_after' => 0, 'reason' => $reason, 'reference' => $reference, 'actor_type' => 'guest']);
    $write('release', 'order_cancelled:Khách đổi ý', $order);
    $write('return', 'customer_return', 'return:01MAF7TCADQ855E3PBREE3VGWD:7');
    $write('adjust', 'Kiểm kê KK2612-0001', 'KK2612-0001');
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');

    $this->get("/admin/inventory/movements?variant={$this->s->id}")->assertInertia(fn (Assert $page) => $page->where('movements', fn (mixed $movements): bool => collect($movements)->take(3)
        ->map(fn (array $row): array => [$row['type'], $row['reason'], $row['reference'], $row['reference_url'], $row['actor']])->all() === [
            ['Điều chỉnh', 'Kiểm kê KK2612-0001', null, null, 'Khách'],
            ['Hàng về kho', 'Khách trả hàng', null, null, 'Khách'],
            ['Nhả hàng', 'Huỷ đơn: Khách đổi ý', 'VN2612-000001', '/don', 'Khách'],
        ]));
});

it('không điều chỉnh tay location do hệ thống ngoài quản lý', function () {
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');

    $this->post($this->stockUrl, ['location_id' => $this->erp->id, 'variant_id' => $this->s->id, 'action' => 'adjust', 'quantity' => 5, 'reason' => 'x'])
        ->assertSessionHasErrors('location_id');
});

it('áp dụng tồn an toàn mặc định cho ô mới và giữ giá trị 0 đã đặt riêng khi đổi cấu hình', function () {
    T::seed(fn () => app(Settings::class)->set('core', StockLedger::DEFAULT_SAFETY_STOCK, 3));
    $this->actingAs(T::staff(['admin.access', 'inventory.adjust']), 'staff');
    $change = fn (int $id, array $data) => $this->post($this->stockUrl, ['location_id' => $this->hn->id, 'variant_id' => $id, ...$data]);
    $receive = ['action' => 'adjust', 'quantity' => 7, 'reason' => 'Nhập hàng'];
    $change($this->s->id, $receive)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('stock_levels', ['location_id' => $this->hn->id, 'variant_id' => $this->s->id, 'safety_stock' => 3]);

    $change($this->s->id, ['action' => 'safety', 'quantity' => 0])->assertSessionHasNoErrors();
    T::seed(fn () => app(Settings::class)->set('core', StockLedger::DEFAULT_SAFETY_STOCK, 5));
    $change($this->s->id, $receive)->assertSessionHasNoErrors();
    $change($this->m->id, $receive)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('stock_levels', ['location_id' => $this->hn->id, 'variant_id' => $this->s->id, 'safety_stock' => 0]);
    $this->assertDatabaseHas('stock_levels', ['location_id' => $this->hn->id, 'variant_id' => $this->m->id, 'safety_stock' => 5]);
});

it('variant/location không tồn tại trả 404', function () {
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');

    $this->post($this->stockUrl, ['location_id' => 999_999, 'variant_id' => $this->s->id, 'action' => 'adjust', 'quantity' => 1, 'reason' => 'x'])->assertNotFound();
    $this->get('/admin/inventory/movements?variant=999999')->assertNotFound();
});

it('lưới tồn mới: tìm theo tên/SKU, lọc hết hàng / sắp hết, phân trang; sản phẩm mở lưới tồn theo mã', function () {
    app(Settings::class)->set('core', 'inventory.low_stock_threshold', 3);
    I::stock($this->hn, $this->s->id, 2);
    $other = T::product($this->brand->id, ['product_code' => 'LM-TS02', 'name' => 'Áo thun']);
    [$otherS] = P::variants($other, ['S']);
    I::stock($this->hn, $otherS->id, 20);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'catalog.view', 'catalog.manage']), 'staff');
    $skus = fn (string $query) => collect($this->get("{$this->stockUrl}{$query}")->assertOk()->viewData('page')['props']['products'])->flatMap(fn (array $product) => $product['variants'])->pluck('sku')->all();

    expect($skus(''))->toHaveCount(3)
        ->and($skus('?q=thun'))->toBe([$otherS->sku])
        ->and($skus('?q='.$this->m->sku))->toBe([$this->m->sku])
        ->and($skus('?filter=out'))->toBe([$this->m->sku])
        ->and($skus('?filter=low'))->toBe([$this->s->sku])
        ->and($skus('?product=LM-DR01'))->toHaveCount(2)
        ->and($skus('?q=LM-DR01&opt[size]='.T::seed(fn () => $this->m->valueOf('size')?->code)))->toBe([$this->m->sku]);
    // Lọc theo loại tuỳ chọn (ADR-045): lựa chọn chỉ gồm giá trị có trong kết quả tìm; nhãn SKU là tổ hợp giá trị.
    $props = $this->get("{$this->stockUrl}?q=LM-DR01")->viewData('page')['props'];
    expect(collect($props['optionFilters'])->pluck('code')->all())->toBe(['color', 'size'])
        ->and(collect($props['optionFilters'])->firstWhere('code', 'size')['values'])->toHaveCount(2)
        ->and($props['products'][0]['variants'][0]['options_label'])->toContain(' / ');

    $this->get("/admin/catalog/products/{$this->product->id}/edit")->assertInertia(fn (Assert $page) => $page->where('stockUrl', fn (string $url) => str_ends_with($url, '/admin/inventory/stock?product=LM-DR01')));
    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page->where(
        "extensions.urls.{$this->product->id}.stock",
        route('admin.inventory.stock.index', ['product' => $this->product->product_code]),
    ));
});

it('lưu nhiều ô một lần như kiểm kê; ô có tồn đã đổi sau khi mở trang không bị ghi đè; kho đồng bộ bị chặn', function () {
    I::stock($this->hn, $this->s->id, 5);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');

    $this->post("{$this->stockUrl}/batch", ['changes' => [
        ['location_id' => $this->hn->id, 'variant_id' => $this->s->id, 'on_hand' => 12, 'expected' => 5],
        ['location_id' => $this->hn->id, 'variant_id' => $this->m->id, 'on_hand' => 4, 'expected' => 3], // đã đổi (đang 0)
    ]])->assertSessionHasErrors('changes')->assertSessionHas('success', 'Đã cập nhật 1 ô tồn.');

    expect(stockOnHand($this->hn, $this->s->id))->toBe(12)
        ->and(stockOnHand($this->hn, $this->m->id))->toBe(0)
        ->and(StockMovement::query()->where('variant_id', $this->s->id)->latest('id')->value('reason'))->toBe('Cập nhật tồn');

    $this->post("{$this->stockUrl}/batch", ['changes' => [['location_id' => $this->erp->id, 'variant_id' => $this->s->id, 'on_hand' => 1, 'expected' => 0]]])
        ->assertSessionHasErrors('location_id');
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    $this->post("{$this->stockUrl}/batch", ['changes' => [['location_id' => $this->hn->id, 'variant_id' => $this->s->id, 'on_hand' => 1, 'expected' => 12]]])->assertForbidden();
});

it('nhập CSV: xem trước (không ghi), áp dụng như kiểm kê, bỏ dòng có tồn đổi sau xem trước; xuất CSV nhập lại được', function () {
    I::stock($this->hn, $this->s->id, 5);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $csv = "\xEF\xBB\xBFsku;on_hand;location\n{$this->s->sku};8;wh-hn\n{$this->m->sku};3;\nKHONG-CO;1;\n{$this->s->sku};9;ST-ERP\n{$this->m->sku};x;\n";
    $file = UploadedFile::fake()->createWithContent('kiem-ke.csv', $csv);

    $response = $this->post("{$this->stockUrl}/import", ['file' => $file, 'location_id' => $this->hn->id])->assertOk();
    $preview = $response->viewData('page')['props']['preview'];
    expect(array_column($preview['lines'], 'status'))->toBe(['change', 'change', 'unknown_sku', 'external', 'invalid'])
        ->and(stockOnHand($this->hn, $this->s->id))->toBe(5);

    I::stock($this->hn, $this->m->id, 1); // đổi sau khi xem trước → dòng này bị bỏ qua
    $this->post("{$this->stockUrl}/import/{$preview['token']}")->assertRedirect()->assertSessionHasErrors('changes');
    expect(stockOnHand($this->hn, $this->s->id))->toBe(8)
        ->and(stockOnHand($this->hn, $this->m->id))->toBe(1)
        ->and(StockMovement::query()->where('variant_id', $this->s->id)->latest('id')->value('reason'))->toBe('Nhập file kiem-ke.csv');
    $this->post("{$this->stockUrl}/import/{$preview['token']}")->assertSessionHasErrors('business'); // dùng một lần

    $export = $this->get("{$this->stockUrl}/export?location=WH-HN")->assertOk()->streamedContent();
    expect($export)->toStartWith("\xEF\xBB\xBFsku,location,on_hand")->toContain("{$this->s->sku},WH-HN,8,");
    $roundTrip = UploadedFile::fake()->createWithContent('ton-kho.csv', $export);
    $again = $this->post("{$this->stockUrl}/import", ['file' => $roundTrip])->assertOk()->viewData('page')['props']['preview'];
    expect($again['token'])->toBeNull()->and($again['summary'])->toBe(['same' => 2]);
});

it('nhập .xlsx: cùng cột với CSV, ô số của Excel đọc đúng; file hỏng hoặc thiếu cột báo lỗi', function () {
    I::stock($this->hn, $this->s->id, 5);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $path = tempnam(sys_get_temp_dir(), 'ton').'.xlsx';
    $upload = function (array $rows) use ($path): UploadedFile {
        SimpleXlsx::write($path, $rows);

        return new UploadedFile($path, 'ton.xlsx', null, null, true);
    };

    $preview = $this->post("{$this->stockUrl}/import", ['file' => $upload([
        ['Tên', 'SKU', 'location', 'on_hand'], ['Đầm', $this->s->sku, 'WH-HN', 8], ['Đầm', $this->m->sku, 'wh-hn', '3'], ['Đầm', $this->m->sku, 'WH-HN', 2.5],
    ])])->assertOk()->viewData('page')['props']['preview'];
    expect(array_column($preview['lines'], 'status'))->toBe(['change', 'change', 'invalid']);
    $this->post("{$this->stockUrl}/import/{$preview['token']}")->assertSessionHasNoErrors();
    expect(stockOnHand($this->hn, $this->s->id))->toBe(8)->and(stockOnHand($this->hn, $this->m->id))->toBe(3);

    $this->post("{$this->stockUrl}/import", ['file' => $upload([['sku'], [$this->s->sku]])])->assertSessionHasErrors('file');
    $this->post("{$this->stockUrl}/import", ['file' => UploadedFile::fake()->createWithContent('hong.xlsx', 'không phải excel')])->assertSessionHasErrors('file');
    $this->post("{$this->stockUrl}/import", ['file' => UploadedFile::fake()->createWithContent('ton.pdf', 'x')])->assertSessionHasErrors('file');
    unlink($path);
});

it('cửa hàng chưa có kho: trang tồn cảnh báo, nút tạo Kho chính; lệnh ensure-location chạy lại an toàn', function () {
    T::seed(fn () => Location::query()->delete());
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'inventory.view', 'inventory.locations.manage'])->create(), 'staff');

    $this->get($this->stockUrl)->assertInertia(fn (Assert $page) => $page->where('warnings.no_location', true)->where('urls.default_location', fn (mixed $url) => $url !== null));
    $this->post("{$this->stockUrl}/default-location")->assertSessionHas('success');
    $location = T::seed(fn () => Location::query()->sole());
    expect($location->only(['code', 'name', 'ships_online_orders', 'accepts_returns', 'stock_authority', 'status']))
        ->toBe(['code' => 'KHO-CHINH', 'name' => 'Kho chính', 'ships_online_orders' => true, 'accepts_returns' => true, 'stock_authority' => 'vanishop', 'status' => 'active']);

    $this->artisan('vani:inventory:ensure-location')->assertSuccessful();
    expect(T::seed(fn () => Location::query()->count()))->toBe(1);
    $this->get($this->stockUrl)->assertInertia(fn (Assert $page) => $page->where('warnings.no_location', false)->where('warnings.no_online_location', false));
});

it('sửa hàng loạt tại một kho: SKU đã chọn, cả sản phẩm hoặc mọi kết quả lọc; trừ quá tồn thì bỏ qua SKU đó', function () {
    I::stock($this->hn, $this->s->id, 5);
    $other = T::product($this->brand->id, ['product_code' => 'LM-TS02', 'name' => 'Áo thun']);
    [$otherS, $otherM] = P::variants($other);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust']), 'staff');
    $bulk = fn (array $data) => $this->post("{$this->stockUrl}/bulk", ['location_id' => $this->hn->id, ...$data]);

    // Đặt tồn = 10 cho hai SKU đã chọn.
    $bulk(['action' => 'set', 'quantity' => 10, 'variant_ids' => [$this->s->id, $this->m->id]])->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Tại WH-HN: đã đổi 2 SKU, 0 SKU giữ nguyên.');
    expect(stockOnHand($this->hn, $this->s->id))->toBe(10)->and(stockOnHand($this->hn, $this->m->id))->toBe(10);

    // Chọn mọi kết quả lọc theo tên "thun" (cả trang khác): cộng 3, cần lý do.
    $bulk(['action' => 'adjust', 'quantity' => 3, 'all' => true, 'criteria' => ['q' => 'thun']])->assertSessionHasErrors('reason');
    $bulk(['action' => 'adjust', 'quantity' => 3, 'reason' => 'Nhập hàng', 'all' => true, 'criteria' => ['q' => 'thun']])->assertSessionHasNoErrors();
    expect(stockOnHand($this->hn, $otherS->id))->toBe(3)->and(stockOnHand($this->hn, $otherM->id))->toBe(3)
        ->and(stockOnHand($this->hn, $this->s->id))->toBe(10);

    // Trừ 5 cho cả 4 SKU: SKU chỉ có 3 bị bỏ qua, phần còn lại vẫn áp.
    $bulk(['action' => 'adjust', 'quantity' => -5, 'cause' => 'damaged', 'variant_ids' => [$this->s->id, $this->m->id, $otherS->id, $otherM->id]])
        ->assertSessionHasErrors('changes');
    expect(stockOnHand($this->hn, $this->s->id))->toBe(5)->and(stockOnHand($this->hn, $otherS->id))->toBe(3);

    // Tồn an toàn (được cả kho đồng bộ), số âm bị chặn; kho đồng bộ không đặt tồn được.
    $bulk(['action' => 'safety', 'quantity' => 1, 'variant_ids' => [$this->s->id]])->assertSessionHasNoErrors();
    $bulk(['action' => 'set', 'quantity' => -1, 'variant_ids' => [$this->s->id]])->assertSessionHasErrors('quantity');
    $this->post("{$this->stockUrl}/bulk", ['location_id' => $this->erp->id, 'action' => 'set', 'quantity' => 1, 'variant_ids' => [$this->s->id]])->assertSessionHasErrors('location_id');
    expect(T::seed(fn () => DB::table('stock_levels')->where('location_id', $this->hn->id)->where('variant_id', $this->s->id)->value('safety_stock')))->toBe(1)
        ->and(AuditLog::query()->where('action', 'inventory.stock.bulk')->count())->toBe(4);

    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    $bulk(['action' => 'set', 'quantity' => 1, 'variant_ids' => [$this->s->id]])->assertForbidden();
});

it('hết hàng / sắp hết chỉ tính SKU đang bán của sản phẩm đang bán; ô "Việc cần làm" khớp bộ lọc lưới, SKU khác vẫn có trong lưới', function () {
    I::stock($this->hn, $this->s->id, 5);
    $hidden = [];
    foreach (['LM-NHAP' => ProductStatus::Draft, 'LM-NGUNG' => ProductStatus::Archived] as $code => $status) {
        $product = T::product($this->brand->id, ['product_code' => $code]);
        [$out, $low] = P::variants($product, ['S', 'M']);
        I::stock($this->hn, $low->id, 1);
        $product->update(['status' => $status]);
        $hidden = [...$hidden, $out->sku, $low->sku];
    }
    $active = T::product($this->brand->id, ['product_code' => 'LM-BAN']);
    [$stopped, $selling] = P::variants($active, ['S', 'M']);
    $stopped->update(['status' => 'inactive']);
    I::stock($this->hn, $selling->id, 1);
    T::project();
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    $skus = fn (string $query): array => collect($this->get("{$this->stockUrl}{$query}")->assertOk()->viewData('page')['props']['products'])->flatMap(fn (array $product) => $product['variants'])->pluck('sku')->all();

    expect(app(StockGrid::class)->attentionCounts())->toBe(['out' => 1, 'low' => 1])
        ->and($skus('?filter=out'))->toBe([$this->m->sku])
        ->and($skus('?filter=low'))->toBe([$selling->sku])
        ->and($skus(''))->toContain($stopped->sku, ...$hidden);

    // Mở bán lại → tính ngay.
    $product = Product::query()->where('product_code', 'LM-NHAP')->firstOrFail();
    T::seed(fn () => $product->update(['status' => ProductStatus::Active]));
    T::project();
    expect(app(StockGrid::class)->attentionCounts())->toBe(['out' => 2, 'low' => 2]);
});

it('ngưỡng "sắp hết hàng" đổi ở Admin → Cài đặt: lưới tồn và Tổng quan theo ngưỡng mới; chỉ nhận 0–1000', function () {
    I::stock($this->hn, $this->s->id, 5);
    I::stock($this->hn, $this->m->id, 9);
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'settings.manage']), 'staff');
    $low = fn () => collect($this->get("{$this->stockUrl}?filter=low")->assertOk()->viewData('page')['props']['products'])->flatMap(fn (array $product) => $product['variants'])->pluck('sku')->all();
    expect($low())->toBe([]);

    T::seed(fn () => app(Settings::class)->set('core', LowStockThreshold::SETTING, 5));
    expect($low())->toBe([$this->s->sku])
        ->and($this->get($this->stockUrl)->viewData('page')['props']['threshold'])->toBe(5)
        ->and(app(StockGrid::class)->attentionCounts()['low'])->toBe(1);

    $definition = collect(app(Settings::class)->definitions('core'))->firstWhere('key', LowStockThreshold::SETTING);
    expect($definition->type)->toBe('int')->and($definition->rules)->toBe(['min:0', 'max:1000']);
});

it('danh sách sản phẩm: cửa hàng một kho sửa tồn ngay trong ô (từng màu/size); nhiều kho hoặc thiếu quyền thì chỉ có link sang lưới tồn', function () {
    // Cửa hàng SME: chỉ còn Kho chính.
    T::seed(fn () => $this->erp->delete());
    I::stock($this->hn, $this->s->id, 4);
    $productId = $this->s->product_id;
    $stockEdit = fn (): mixed => $this->get('/admin/catalog/products')->assertOk()->viewData('page')['props']['extensions']['editValues'][$productId]['stock'] ?? null;

    // Chỉ xem tồn: không có dữ liệu sửa.
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'inventory.view']), 'staff');
    expect($stockEdit())->toBeNull();

    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'inventory.view', 'inventory.adjust']), 'staff');
    $edit = $stockEdit();
    expect($edit['location_id'])->toBe($this->hn->id)
        ->and(collect($edit['rows'])->firstWhere('variant_id', $this->s->id)['on_hand'])->toBe(4)
        ->and(array_column($edit['rows'], 'variant_id'))->toContain($this->m->id);

    // Lưu đúng như giao diện gửi: chỉ ô đã đổi, kèm số tồn lúc mở trang.
    $this->post($edit['url'], ['changes' => [['location_id' => $edit['location_id'], 'variant_id' => $this->s->id, 'on_hand' => 9, 'expected' => 4]], 'reason' => 'Sửa nhanh ở danh sách sản phẩm'])
        ->assertSessionHasNoErrors();
    expect(collect($stockEdit()['rows'])->firstWhere('variant_id', $this->s->id)['on_hand'])->toBe(9)
        ->and(DB::table('stock_movements')->where('variant_id', $this->s->id)->latest('id')->value('reason'))->toBe('Sửa nhanh ở danh sách sản phẩm');

    // Có kho thứ hai (vani.warehouse): sửa ở lưới tồn theo từng kho.
    I::location(['code' => 'KHO-2']);
    expect($stockEdit())->toBeNull();
});

it('danh sách sản phẩm: cột giá và tồn đọc biến thể, kho, mức tồn mỗi thứ một lần (0.5.149)', function () {
    T::seed(fn () => $this->erp->delete());
    I::stock($this->hn, $this->s->id, 4);
    P::priceList(['code' => 'base'], [$this->s->id => [300_000], $this->m->id => [200_000]]);
    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'inventory.view', 'inventory.adjust', 'pricing.view']), 'staff');
    $this->get('/admin/catalog/products')->assertOk(); // làm nóng: lần đầu nạp quyền nhân viên
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = QueryLog::normalize($query->sql);
    });

    $extensions = $this->get('/admin/catalog/products')->assertOk()->viewData('page')['props']['extensions'];
    $reads = fn (string $table): int => count(array_filter($queries, fn (string $sql): bool => str_contains($sql, "from \"{$table}\"")));

    expect(array_column($extensions['columns'], 'key'))->toBe(['price', 'stock'])
        ->and($extensions['editValues'][$this->product->id]['stock'])->not->toBeNull()
        ->and($reads('variant_option_values'))->toBe(1)
        ->and($reads('stock_levels'))->toBe(1)
        ->and($reads('locations'))->toBe(1);
});

it('cửa hàng lớn (6.000 biến thể): lưới tồn, Tổng quan, "chọn mọi kết quả" và file xuất thấy đủ — không cắt âm thầm; số truy vấn không tăng theo số biến thể', function () {
    // Dựng nhanh bằng insert thô: 300 mẫu × 4 màu × 5 size, mẫu đầu tiên còn hàng ở kho giao online.
    $now = now();
    $type = fn (string $code): int => (int) DB::table('option_types')->where('code', $code)->value('id');
    [$colorType, $sizeType] = [$type('color'), $type('size')];
    $colors = collect(range(1, 4))->map(fn (int $i): int => DB::table('option_values')->insertGetId(['option_type_id' => $colorType, 'code' => "BIG-C{$i}", 'family' => 'black', 'position' => $i, 'created_at' => $now, 'updated_at' => $now]))->all();
    $sizes = collect(range(1, 5))->map(fn (int $i): int => DB::table('option_values')->insertGetId(['option_type_id' => $sizeType, 'group' => 'big', 'code' => "B{$i}", 'position' => $i, 'created_at' => $now, 'updated_at' => $now]))->all();
    $variants = [];
    for ($product = 1; $product <= 300; $product++) {
        $productId = DB::table('products')->insertGetId(['brand_id' => $this->brand->id, 'product_code' => sprintf('BIG-%04d', $product), 'slug' => "big-{$product}", 'status' => 'active', 'search_text' => "mau lon {$product}", 'created_at' => $now, 'updated_at' => $now]);
        DB::table('product_translations')->insert(['product_id' => $productId, 'locale' => 'vi', 'name' => sprintf('Mẫu lớn %04d', $product)]);
        $colorAxis = DB::table('product_options')->insertGetId(['product_id' => $productId, 'option_type_id' => $colorType, 'position' => 0]);
        $sizeAxis = DB::table('product_options')->insertGetId(['product_id' => $productId, 'option_type_id' => $sizeType, 'position' => 1]);
        DB::table('product_option_values')->insert([
            ...array_map(fn (int $valueId): array => ['product_option_id' => $colorAxis, 'option_value_id' => $valueId, 'position' => $valueId], $colors),
            ...array_map(fn (int $valueId): array => ['product_option_id' => $sizeAxis, 'option_value_id' => $valueId, 'position' => $valueId], $sizes),
        ]);
        foreach ($colors as $colorId) {
            foreach ($sizes as $sizeId) {
                $variants[] = ['product_id' => $productId, 'option_key' => "{$colorId}-{$sizeId}", 'sku' => "BIG-{$product}-{$colorId}-{$sizeId}", 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
            }
        }
    }
    foreach (array_chunk($variants, 500) as $chunk) {
        DB::table('variants')->insert($chunk);
    }
    $links = [];
    foreach (DB::table('variants')->where('sku', 'like', 'BIG-%')->get(['id', 'option_key']) as $row) {
        [$colorId, $sizeId] = array_map('intval', explode('-', $row->option_key));
        $links[] = ['variant_id' => $row->id, 'option_type_id' => $colorType, 'option_value_id' => $colorId];
        $links[] = ['variant_id' => $row->id, 'option_type_id' => $sizeType, 'option_value_id' => $sizeId];
    }
    foreach (array_chunk($links, 500) as $chunk) {
        DB::table('variant_option_values')->insert($chunk);
    }
    T::project(); // ghi thẳng DB: dựng read model (Catalog → lưới tồn)
    $firstBig = (int) DB::table('variants')->where('sku', 'like', 'BIG-1-%')->min('id');
    I::stock($this->hn, $firstBig, 50);
    $total = 6000 + 2; // + 2 biến thể của LM-DR01 (hết hàng)
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust', 'catalog.view']), 'staff');

    DB::enableQueryLog();
    $page = $this->get("{$this->stockUrl}?page=11")->assertOk()->viewData('page')['props'];
    $queries = count(QueryLog::entries());
    DB::disableQueryLog();

    expect($page['pagination'])->toMatchArray(['total' => 301, 'current' => 11, 'last' => 11, 'from' => 301, 'to' => 301])
        ->and($page['variantTotal'])->toBe($total)
        ->and(collect($page['products'])->pluck('product_code')->all())->toHaveCount(1) // trang cuối: 301 mẫu, 30 mẫu/trang
        ->and($queries)->toBeLessThan(40)
        ->and(app(StockGrid::class)->attentionCounts()['out'])->toBe($total - 1)
        ->and(app(StockGrid::class)->variantIds(['filter' => 'out']))->toHaveCount($total - 1)
        ->and(app(StockGrid::class)->page([], 151, 20)['total_variants'])->toBe($total);

    $exported = $this->get("{$this->stockUrl}/export")->assertOk()->streamedContent();
    expect(substr_count($exported, "\n"))->toBeGreaterThanOrEqual(1 + $total * 2); // tiêu đề + mỗi biến thể × 2 kho

    // L20: quá 1.000 biến thể → chạy nền theo lô 500 (queue sync trong test: chạy xong ngay); trang tồn hỏi tiến độ.
    $response = $this->post("{$this->stockUrl}/bulk", ['location_id' => $this->hn->id, 'action' => 'safety', 'quantity' => 1, 'all' => true, 'criteria' => ['filter' => 'out']])
        ->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $message) => str_contains($message, (string) ($total - 1)));
    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect(DB::table('stock_levels')->where('location_id', $this->hn->id)->where('safety_stock', 1)->count())->toBe($total - 1);
    $this->get("{$this->stockUrl}?run={$query['run']}")->assertOk()->assertInertia(fn (mixed $page) => $page->where('bulkRun.url', route('admin.inventory.stock.runs.show', ['run' => $query['run']])));
    $this->getJson(route('admin.inventory.stock.runs.show', ['run' => $query['run']]))->assertOk()
        ->assertJsonPath('data.finished', true)->assertJsonPath('data.progress', 100)
        ->assertJsonPath('data.counts.updated', $total - 1)->assertJsonPath('data.failed_jobs', 0);
    expect(DB::table('job_batches')->value('total_jobs'))->toBe((int) ceil(($total - 1) / 500));

    // L20: nhập file 1.200 dòng thay đổi → xem trước chỉ trả 1.000 dòng (tổng vẫn đủ) → áp dụng chạy nền, ghi đủ 1.200.
    $skus = DB::table('variants')->where('sku', 'like', 'BIG-%')->orderBy('id')->limit(1200)->pluck('sku');
    $csv = "sku,location,on_hand\n".$skus->map(fn (string $sku) => "{$sku},{$this->hn->code},7")->implode("\n");
    $preview = $this->post("{$this->stockUrl}/import", ['file' => UploadedFile::fake()->createWithContent('ton.csv', $csv)])->assertOk()->viewData('page')['props']['preview'];
    expect($preview['lines'])->toHaveCount(1000)->and($preview['hidden_lines'])->toBe(200)->and($preview['summary']['change'])->toBe(1200);
    $applied = $this->post("{$this->stockUrl}/import/{$preview['token']}")->assertSessionHasNoErrors();
    parse_str((string) parse_url((string) $applied->headers->get('Location'), PHP_URL_QUERY), $importRun);
    $this->getJson(route('admin.inventory.stock.runs.show', ['run' => $importRun['run']]))->assertJsonPath('data.finished', true)->assertJsonPath('data.counts.updated', 1200);
    expect(DB::table('stock_levels')->where('location_id', $this->hn->id)->where('on_hand', 7)->count())->toBe(1200);
});

it('sản phẩm không theo dõi tồn: lưới tồn có nhãn riêng, không vào lọc hết hàng/sắp hết và "Việc cần làm"; danh sách sản phẩm ghi "Không theo dõi tồn", không sửa tồn trong ô', function () {
    T::seed(fn () => $this->erp->delete());
    $made = T::product($this->brand->id, ['product_code' => 'LM-MTO', 'name' => 'Đầm đặt may']);
    [$madeS] = P::variants($made, ['S']);
    DB::table('products')->where('id', $made->id)->update(['track_inventory' => false]);
    T::project();
    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'inventory.adjust', 'catalog.view']), 'staff');
    $products = fn (string $query): array => $this->get("{$this->stockUrl}{$query}")->assertOk()->viewData('page')['props']['products'];
    $skus = fn (string $query): array => collect($products($query))->flatMap(fn (array $product) => $product['variants'])->pluck('sku')->all();

    $row = collect($products('?product=LM-MTO'))->sole();
    expect($row['tracked'])->toBeFalse()->and($row['variants'][0]['tracked'])->toBeFalse()
        ->and($skus('?filter=out'))->toBe([$this->s->sku, $this->m->sku])
        ->and(app(StockGrid::class)->attentionCounts()['out'])->toBe(2);

    $extensions = $this->get('/admin/catalog/products')->assertOk()->viewData('page')['props']['extensions'];
    expect($extensions['values'][$made->id]['stock'])->toBe('Không theo dõi tồn')
        ->and($extensions['values'][$this->product->id]['stock'])->toBe('Hết hàng')
        ->and($extensions['editValues'][$made->id]['stock'] ?? null)->toBeNull()
        ->and($extensions['editValues'][$this->product->id]['stock'])->not->toBeNull();
});

it('tồn an toàn lớn hơn tồn (cột UNSIGNED trên MySQL): số bán được không lỗi tràn số, biến thể đó không bán được', function () {
    I::stock($this->hn, $this->s->id, 2);
    DB::table('stock_levels')->where('location_id', $this->hn->id)->where('variant_id', $this->s->id)->update(['safety_stock' => 5]);

    expect(app(StockQueries::class)->sellableByVariant([$this->hn->id]))->not->toHaveKey($this->s->id);
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff')->get($this->stockUrl)->assertOk();
});

it('việc cần làm "Sắp hết hàng" ở Tổng quan ghi đúng ngưỡng đặt ở Admin', function () {
    app(Settings::class)->set('core', 'inventory.low_stock_threshold', 8);
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');

    expect(collect(app(StockDashboardTasks::class)())->firstWhere('key', 'stock.low')['hint'])->toContain('≤ 8 ');
});
