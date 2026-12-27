<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Operations\OperationSchedules;
use Modules\Extension\Application\Operations\OperationTaskRegistry;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Domain\Plugin\DependencyResolver;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Ordering\Persistence\Models\Order;
use Modules\Shared\Contracts\Data\OperationTask;

require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Mọi plugin trong custom/plugin bật cùng lúc trên một cửa hàng (rà soát 2026-12-04, R7). Test của từng plugin chỉ bật
| plugin đó; ở đây các plugin cùng chen vào giá, khuyến mãi, tổng tiền, slot storefront, trang Admin. Suite Plugins:
| được phép đỏ khi Core vừa đổi API và plugin chờ cập nhật (R38).
*/

beforeEach(function () {
    $manifests = app(ManifestRepository::class)->all();
    Catalog::seed(fn () => app(PluginManager::class)->installListed(array_keys($manifests)));
    foreach (app(DependencyResolver::class)->loadOrder($manifests) as $id) {
        app()->register($manifests[$id]->provider);
    }
    app(PluginActivation::class)->flush();
});

it('mọi plugin cài và bật được cùng nhau; doctor và vani:flows không báo vấn đề', function () {
    $manifests = app(ManifestRepository::class)->all();
    Artisan::call('vani:plugin:doctor', ['--json' => true]);
    // health_error: plugin thiếu khoá của dịch vụ ngoài — môi trường test không có khoá thật, không phải xung đột.
    $issues = array_values(array_filter(json_decode(Artisan::output(), true), fn (array $issue): bool => $issue['code'] !== 'health_error'));

    expect(array_values(array_filter(array_keys($manifests), fn (string $id): bool => ! app(PluginActivation::class)->isActive($id))))->toBe([])
        ->and($issues)->toBe([])
        ->and(Artisan::call('vani:flows'))->toBe(0, Artisan::output());
});

it('tác vụ vận hành của Core và mọi plugin: lệnh có thật, đủ nhãn vi + en, tác vụ không giới hạn thời gian không có lịch', function () {
    $registry = app(OperationTaskRegistry::class);
    $schedules = app(OperationSchedules::class);
    app(Kernel::class)->setArtisan(null); // console dựng trước khi provider của plugin đăng ký lệnh
    $commands = array_keys(Artisan::all());

    expect(array_filter($registry->all(), fn (OperationTask $task): bool => $registry->pluginOf($task->key) !== null))->not->toBeEmpty();
    foreach ($registry->all() as $task) {
        expect($commands)->toContain($task->commandName(), explode(' ', $task->manualCommand)[0]);
        foreach (['vi', 'en'] as $locale) {
            expect(trans($task->label, [], $locale))->not->toBe($task->label, "{$task->key} thiếu nhãn {$locale}")
                ->and(trans($task->description, [], $locale))->not->toBe($task->description, "{$task->key} thiếu mô tả {$locale}");
        }
        if ($task->unlimited) {
            expect($schedules->event($task->command))->toBeNull("{$task->key} có lịch: tiến trình không giới hạn thời gian không giữ khoá của lịch");
        }
    }
});

it('khách đặt được đơn COD qua Storefront API khi mọi plugin cùng bật', function () {
    ['s' => $variant] = C::store();
    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $cart = $created->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $variant->id, 'quantity' => 1], $headers)->assertOk();

    $total = $this->postJson("/api/storefront/v1/checkout/{$cart}/quote", C::orderPayload(), $headers)->assertOk()->json('data.total.amount');
    $this->postJson("/api/storefront/v1/checkout/{$cart}/orders", C::orderPayload(['expected_total' => $total]), [...$headers, 'Idempotency-Key' => 'all-plugins-1'])
        ->assertCreated();

    expect(Order::query()->count())->toBe(1);
});

it('trang storefront và Admin chính mở được khi mọi plugin cùng bật', function () {
    ['s' => $variant] = C::store();
    $product = $variant->product;

    foreach (['/', '/san-pham/'.$product->slug, '/gio-hang'] as $url) {
        $this->get($url)->assertOk();
    }

    $this->actingAs(StaffUser::factory()->withPermissions(['*'])->create(), 'staff');
    foreach ([route('admin.dashboard'), route('admin.catalog.products.index'), route('admin.catalog.products.edit', $product), route('admin.plugins.index')] as $url) {
        $this->get($url)->assertOk();
    }
});
