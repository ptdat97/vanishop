<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\Category;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Admin\AdminExtensions;
use Modules\Extension\Contracts\Data\FieldDefinition;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Domain\RuleViolation;

beforeEach(function () {
    $this->product = T::product(null, ['name' => 'Đầm lụa', 'product_code' => 'DL01', 'slug' => 'dam-lua']);
    $this->registry = app(AdminExtensions::class);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'catalog.view', 'catalog.manage'])->create(), 'staff');
    $this->payload = fn (array $extensions, string $name = 'Đầm lụa mới') => [
        'product_code' => 'DL01', 'slug' => 'dam-lua', 'status' => 'draft', 'lock_version' => $this->product->fresh()->lock_version,
        'translations' => ['vi' => ['name' => $name]], 'category_ids' => [], 'extensions' => $extensions,
    ];
});

it('lưu phần form của plugin cùng transaction: plugin lỗi → không lưu cả thay đổi của Core', function () {
    $saved = [];
    // `vani.cod` đang bật (plugin hệ thống) — dùng làm chủ sở hữu giả của phần mở rộng.
    $this->registry->section('product', 'vani.cod', 'seo', 'SEO', [FieldDefinition::string('keyword', 'Từ khoá', required: true)],
        load: fn (int $id): array => ['keyword' => $saved[$id] ?? null],
        save: function (int $id, array $values) use (&$saved): void {
            if ($values['keyword'] === 'boom') {
                throw new RuntimeException('plugin hỏng');
            }
            $saved[$id] = $values['keyword'];
        },
    );

    $this->put("/admin/catalog/products/{$this->product->id}", ($this->payload)([]))->assertSessionHasErrors('extensions.vani-cod.seo.keyword');
    $this->put("/admin/catalog/products/{$this->product->id}", ($this->payload)(['vani-cod' => ['seo' => ['keyword' => 'đầm', 'la' => 'x']]]))->assertSessionHasNoErrors();
    expect($saved)->toBe([$this->product->id => 'đầm']);

    expect(fn () => $this->withoutExceptionHandling()->put("/admin/catalog/products/{$this->product->id}", ($this->payload)(['vani-cod' => ['seo' => ['keyword' => 'boom']]], 'Tên không được lưu')))
        ->toThrow(RuntimeException::class);
    expect($this->product->fresh()->translate('name'))->toBe('Đầm lụa mới');
});

it('phần mở rộng của plugin chưa bật bị ẩn; cột lỗi bị bỏ, cột khác vẫn có; bộ lọc giao nhau', function () {
    $other = T::product(null, ['name' => 'Áo', 'product_code' => 'AO01']);
    $this->registry->column('product', 'vani.cod', 'ok', 'Cột OK', fn (array $ids): array => array_fill_keys($ids, 'v'));
    $this->registry->column('product', 'vani.cod', 'broken', 'Cột lỗi', fn (array $ids): array => throw new RuntimeException('x'));
    $this->registry->column('product', 'vani.not-enabled', 'hidden', 'Ẩn', fn (array $ids): array => array_fill_keys($ids, 'h'));
    $this->registry->filter('product', 'vani.cod', 'a', 'A', ['y' => 'Có'], fn (string $value): array => [$this->product->id, $other->id]);
    $this->registry->filter('product', 'vani.bank-transfer', 'b', 'B', ['y' => 'Có'], fn (string $value): array => [$other->id]);

    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page
        ->where('extensions.columns', [['key' => 'vani.cod:ok', 'label' => 'Cột OK']])
        ->where("extensions.values.{$this->product->id}", ['vani.cod:ok' => 'v']));

    $this->get('/admin/catalog/products?ext[vani.cod:a]=y&ext[vani.bank-transfer:b]=y')->assertInertia(fn (Assert $page) => $page
        ->has('products.data', 1)->where('products.data.0.id', $other->id));
});

it('phần danh sách của module Core (0.5.149): luôn có, đứng trước phần của plugin, giữ ô sửa nhanh và liên kết', function () {
    $this->registry->declareResource('module_test');
    $this->registry->column('module_test', 'vani.cod', 'note', 'Ghi chú', fn (array $ids): array => array_fill_keys($ids, 'p'));
    $this->registry->moduleColumn('module_test', 'stock', fn (array $ids): array => ['key' => 'stock', 'label' => 'Tồn', 'values' => [7 => '3', 8 => '0'], 'edit_values' => [7 => ['rows' => []]], 'urls' => [8 => '/ton']], order: 110);
    $this->registry->moduleColumn('module_test', 'price', fn (array $ids): array => ['key' => 'price', 'label' => 'Giá', 'values' => [7 => '100.000 ₫']], order: 100);
    $this->registry->moduleColumn('module_test', 'hidden', fn (array $ids): ?array => null);
    $this->registry->moduleActions('module_test', 'ship', fn (): array => [['key' => 'push', 'label' => 'Đẩy', 'url' => '/day', 'confirm' => true, 'fields' => [['key' => 'x', 'label' => 'X']]]]);
    $this->registry->action('module_test', 'vani.cod', 'mark', 'Đánh dấu', 'catalog.manage', fn (int $id): null => null, scope: 'both');
    $this->registry->moduleTools('module_test', 'ship', fn (): array => [['key' => 'import', 'label' => 'Nhập', 'url' => '/nhap']]);

    expect($this->registry->columns('module_test', [7, 8]))->toBe([
        'columns' => [['key' => 'price', 'label' => 'Giá'], ['key' => 'stock', 'label' => 'Tồn'], ['key' => 'vani.cod:note', 'label' => 'Ghi chú']],
        'values' => [7 => ['price' => '100.000 ₫', 'stock' => '3', 'vani.cod:note' => 'p'], 8 => ['price' => null, 'stock' => '0', 'vani.cod:note' => 'p']],
        'editValues' => [7 => ['stock' => ['rows' => []]]],
        'urls' => [8 => ['stock' => '/ton']],
    ])
        ->and(array_column($this->registry->actions('module_test', 'bulk'), 'key'))->toBe(['push', 'vani.cod:mark'])
        ->and($this->registry->actions('module_test', 'bulk')[0]['fields'])->toBe([['key' => 'x', 'label' => 'X']])
        ->and(array_column($this->registry->actions('module_test', 'detail'), 'key'))->toBe(['vani.cod:mark'])
        ->and(array_column($this->registry->tools('module_test'), 'key'))->toBe(['import'])
        ->and(fn () => $this->registry->moduleColumn('chua_khai_bao', 'x', fn (array $ids): null => null))->toThrow(InvalidArgumentException::class);
});

it('phần có permission: không có quyền thì cột, bộ lọc, phần form không hiện và phần form không bị validate/lưu', function () {
    $saved = [];
    $this->registry->column('product', 'vani.cod', 'cost', 'Giá vốn', fn (array $ids): array => array_fill_keys($ids, '100'), permission: 'pricing.manage');
    $this->registry->filter('product', 'vani.cod', 'cost', 'Có giá vốn', ['y' => 'Có'], fn (string $value): array => [], permission: 'pricing.manage');
    $this->registry->section('product', 'vani.cod', 'cost', 'Giá vốn', [FieldDefinition::string('cost', 'Giá vốn', required: true)],
        load: fn (int $id): array => [], save: function (int $id, array $values) use (&$saved): void {
            $saved[$id] = $values['cost'];
        }, permission: 'pricing.manage');

    $this->get('/admin/catalog/products?ext[vani.cod:cost]=y')->assertInertia(fn (Assert $page) => $page
        ->where('extensions.columns', [])->where('extensions.filters', [])->has('products.data', 1));
    $this->get("/admin/catalog/products/{$this->product->id}/edit")->assertInertia(fn (Assert $page) => $page->where('extensionSections', []));
    $this->put("/admin/catalog/products/{$this->product->id}", ($this->payload)([]))->assertSessionHasNoErrors();
    expect($saved)->toBe([]);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'catalog.view', 'catalog.manage', 'pricing.manage'])->create(), 'staff');
    $this->get('/admin/catalog/products')->assertInertia(fn (Assert $page) => $page
        ->where('extensions.columns', [['key' => 'vani.cod:cost', 'label' => 'Giá vốn']]));
    $this->put("/admin/catalog/products/{$this->product->id}", ($this->payload)([]))->assertSessionHasErrors('extensions.vani-cod.cost.cost');
});

it('thao tác: kiểm tra quyền, ghi audit, hàng loạt báo số thành công/lỗi, khoá lạ → 404', function () {
    $this->registry->action('product', 'vani.cod', 'sync', 'Đồng bộ', 'catalog.manage', fn (int $id): ?string => $id === 999 ? throw new RuntimeException('x') : null, scope: 'both');
    $this->registry->action('product', 'vani.cod', 'danger', 'Nguy hiểm', 'staff.manage', fn (int $id): ?string => null);

    $this->post('/admin/extensions/product/actions/vani.cod/sync', ['ids' => [$this->product->id, 999]])->assertSessionHas('success', '"Đồng bộ": 1 thành công, 1 lỗi.');
    expect(AuditLog::query()->where('action', 'plugin.action')->count())->toBe(1);

    $this->post('/admin/extensions/product/actions/vani.cod/danger', ['ids' => [$this->product->id]])->assertForbidden();
    $this->post('/admin/extensions/product/actions/vani.cod/khong-co', ['ids' => [1]])->assertNotFound();
    $this->post('/admin/extensions/product/actions/vani.cod/sync', ['ids' => []])->assertSessionHasErrors('ids');
});

it('thao tác có ô nhập (0.5.203): nút chỉ hiện khi có quyền, Core kiểm required/max/options rồi truyền giá trị đã trim; audit ghi giá trị', function () {
    $received = [];
    $this->registry->action('product', 'vani.cod', 'points', 'Cộng điểm', 'catalog.manage', function (int $id, array $values) use (&$received): string {
        $received[$id] = $values;

        return "Đã cộng {$values['points']} điểm.";
    }, fields: [
        ['key' => 'points', 'label' => 'Số điểm', 'required' => true, 'max' => 7],
        ['key' => 'reason', 'label' => 'Lý do', 'options' => ['gift' => 'Tặng', 'fix' => 'Sửa sai']],
        ['key' => 'note', 'label' => 'Ghi chú'],
    ]);
    $this->registry->action('product', 'vani.cod', 'danger', 'Nguy hiểm', 'staff.manage', fn (int $id): ?string => null);

    expect(app(AdminExtensions::class)->actions('product', 'detail'))->toBe([[
        'key' => 'vani.cod:points', 'label' => 'Cộng điểm', 'confirm' => false, 'url' => url('/admin/extensions/product/actions/vani.cod/points'),
        'fields' => [
            ['key' => 'points', 'label' => 'Số điểm', 'required' => true, 'maxlength' => 7],
            ['key' => 'reason', 'label' => 'Lý do', 'required' => false, 'maxlength' => 255, 'options' => [['value' => 'gift', 'label' => 'Tặng'], ['value' => 'fix', 'label' => 'Sửa sai']]],
            ['key' => 'note', 'label' => 'Ghi chú', 'required' => false, 'maxlength' => 255],
        ],
    ]]);

    $url = '/admin/extensions/product/actions/vani.cod/points';
    $this->post($url, ['ids' => [$this->product->id]])->assertSessionHasErrors('points');
    $this->post($url, ['ids' => [$this->product->id], 'points' => '12345678'])->assertSessionHasErrors('points');
    $this->post($url, ['ids' => [$this->product->id], 'points' => '50', 'reason' => 'khac'])->assertSessionHasErrors('reason');
    $this->post($url, ['ids' => [$this->product->id], 'points' => ' 50 ', 'reason' => 'gift'])->assertSessionHas('success', 'Đã cộng 50 điểm.');

    expect($received)->toBe([$this->product->id => ['points' => '50', 'reason' => 'gift', 'note' => '']])
        ->and(AuditLog::query()->where('action', 'plugin.action')->sole()->changes['values'] ?? null)->toBe(['points' => '50', 'reason' => 'gift', 'note' => '']);
});

it('thao tác plugin ném RuleViolation (0.5.204): nhân viên thấy đúng thông điệp của plugin, không ghi audit', function () {
    $this->registry->action('product', 'vani.cod', 'check', 'Kiểm', 'catalog.manage', fn (int $id): string => throw RuleViolation::of('cod.not_allowed', 'Sản phẩm này không bán COD.'));

    $this->post('/admin/extensions/product/actions/vani.cod/check', ['ids' => [$this->product->id]])->assertSessionHasErrors(['business' => 'Sản phẩm này không bán COD.']);
    expect(AuditLog::query()->where('action', 'plugin.action')->exists())->toBeFalse();
});

it('tài nguyên do module sở hữu màn hình khai báo; plugin mở rộng tài nguyên chưa khai báo → lỗi', function () {
    expect($this->registry->resources())->toContain('product', 'order', 'customer');

    expect(fn () => $this->registry->column('invoice', 'vani.cod', 'x', 'X', fn (array $ids): array => []))
        ->toThrow(InvalidArgumentException::class, 'invoice');

    $this->registry->declareResource('invoice');
    $this->registry->column('invoice', 'vani.cod', 'x', 'X', fn (array $ids): array => array_fill_keys($ids, 'v'));
    expect($this->registry->columns('invoice', [7])['values'])->toBe([7 => ['vani.cod:x' => 'v']]);
});

it('form danh mục và thương hiệu mở cho plugin (0.3.43): phần form trong props, lưu cùng transaction, lỗi plugin rollback', function () {
    $saved = [];
    foreach (['category', 'brand'] as $resource) {
        $this->registry->section($resource, 'vani.cod', 'size', 'Bảng size', [FieldDefinition::string('chart', 'Bảng', required: true)],
            load: function (int $id) use (&$saved, $resource): array {
                return ['chart' => $saved["{$resource}:{$id}"] ?? null];
            },
            save: function (int $id, array $values) use (&$saved, $resource): void {
                if ($values['chart'] === 'boom') {
                    throw new RuntimeException('plugin hỏng');
                }
                $saved["{$resource}:{$id}"] = $values['chart'];
            },
        );
    }
    $category = T::seed(fn () => Category::factory()->create(['slug' => 'dam']));
    $brand = Brand::factory()->create(['code' => 'LM', 'slug' => 'lumiere', 'name' => 'Lumière']);
    $categoryPayload = fn (array $extensions, string $name = 'Đầm') => ['slug' => 'dam', 'parent_id' => null, 'status' => 'active', 'position' => 0,
        'lock_version' => $category->fresh()->lock_version, 'translations' => ['vi' => ['name' => $name]], 'extensions' => $extensions];
    $brandPayload = fn (array $extensions, string $name = 'Lumière') => ['code' => 'LM', 'slug' => 'lumiere', 'name' => $name, 'description' => null, 'status' => 'active', 'position' => 0, 'lock_version' => $brand->fresh()->lock_version, 'extensions' => $extensions];

    $this->put("/admin/catalog/categories/{$category->id}", $categoryPayload([]))->assertSessionHasErrors('extensions.vani-cod.size.chart');
    $this->put("/admin/catalog/categories/{$category->id}", $categoryPayload(['vani-cod' => ['size' => ['chart' => 'đầm-nữ']]]))->assertSessionHasNoErrors();
    $this->put("/admin/catalog/brands/{$brand->id}", $brandPayload(['vani-cod' => ['size' => ['chart' => 'lumiere']]]))->assertSessionHasNoErrors();
    $this->post('/admin/catalog/brands', [...$brandPayload(['vani-cod' => ['size' => ['chart' => 'mới']]], 'Urban X'), 'code' => 'UX', 'slug' => 'urban-x'])->assertSessionHasNoErrors();
    $newBrand = Brand::query()->where('code', 'UX')->sole();
    expect($saved)->toBe(["category:{$category->id}" => 'đầm-nữ', "brand:{$brand->id}" => 'lumiere', "brand:{$newBrand->id}" => 'mới']);

    $this->get("/admin/catalog/categories/{$category->id}/edit")->assertInertia(fn (Assert $page) => $page->where('extensionSections.0.values.chart', 'đầm-nữ'));
    $this->get("/admin/catalog/brands/{$brand->id}/edit")->assertInertia(fn (Assert $page) => $page->where('extensionSections.0.values.chart', 'lumiere'));
    $this->get('/admin/catalog/brands/create')->assertInertia(fn (Assert $page) => $page->where('extensionSections.0.values', []));

    expect(fn () => $this->withoutExceptionHandling()->put("/admin/catalog/brands/{$brand->id}", $brandPayload(['vani-cod' => ['size' => ['chart' => 'boom']]], 'Không lưu')))
        ->toThrow(RuntimeException::class);
    expect($brand->fresh()->name)->toBe('Lumière');
});

it('phần form có thể khai báo trường bằng closure (0.3.44): chỉ tính khi mở/lưu form, lựa chọn đọc lúc chạy', function () {
    $calls = 0;
    $choices = ['a' => 'Bảng A'];
    $this->registry->section('product', 'vani.cod', 'chart', 'Bảng size', function () use (&$calls, &$choices): array {
        $calls++;

        return [FieldDefinition::select('chart', 'Bảng', $choices)];
    }, load: fn (int $id): array => [], save: fn (int $id, array $values) => null);
    expect($calls)->toBe(0);

    $choices['b'] = 'Bảng B';
    $this->get("/admin/catalog/products/{$this->product->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('extensionSections.0.fields.0.options', ['a' => 'Bảng A', 'b' => 'Bảng B']));
    $this->put("/admin/catalog/products/{$this->product->id}", ($this->payload)(['vani-cod' => ['chart' => ['chart' => 'x']]]))->assertSessionHasErrors('extensions.vani-cod.chart.chart');
    expect($calls)->toBeGreaterThan(0);
});
