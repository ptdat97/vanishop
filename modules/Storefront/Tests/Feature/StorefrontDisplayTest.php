<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Contracts\Extensions;
use Modules\Storefront\Contracts\Data\Badge;
use Modules\Storefront\Contracts\Data\Notice;
use Modules\Storefront\Contracts\StorefrontDisplay;
use Modules\Storefront\Testing\StorefrontDisplayContract;
use Modules\Storefront\Tests\Feature\Fixtures\MisplacedDisplay;
use Modules\Storefront\Tests\Feature\Fixtures\SampleDisplay;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/Fixtures/Enrichers.php';

/*
| ADR-065 §4: plugin giả thêm nhãn, thông báo → API và Blade cùng hiện mà không sửa theme. `vani.cod` là plugin hệ thống đang bật.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m] = C::store();
    $this->contribute = fn (string $class, string $plugin = 'vani.cod') => app(Extensions::class)->contribute(StorefrontDisplay::TAG, $class, $plugin);
    $this->product = '/api/storefront/v1/products/'.$this->s->product->slug;
});

// Chữ của thẻ mẫu có `<b>` để thử escape nên bộ contract test chỉ chạy với trang sản phẩm và giỏ.
StorefrontDisplayContract::define('fixture', fn () => new class implements StorefrontDisplay
{
    public function resources(): array
    {
        return ['product', 'cart'];
    }

    public function display(string $resource, array $items, string $locale): array
    {
        return new SampleDisplay()->display($resource, $items, $locale);
    }
}, fn () => ['product' => [['id' => 1, 'variants' => [['id' => 5]]]], 'cart' => [['id' => 'abc']]]);

it('API: mã theo tên tính năng, sắp theo `order`, luôn có mảng kể cả khi rỗng', function () {
    expect($this->getJson($this->product)->assertOk()->json('data'))->toMatchArray(['badges' => [], 'notices' => []]);

    ($this->contribute)(SampleDisplay::class);

    expect($this->getJson('/api/storefront/v1/products')->assertOk()->json('data.0.badges'))->toBe([
        ['code' => 'vani.cod.hot', 'label' => 'Hot', 'suffix' => '-20%', 'tone' => 'danger', 'color' => '#112233'],
        ['code' => 'vani.cod.new', 'label' => 'Mới <b>', 'suffix' => null, 'tone' => 'neutral', 'color' => null],
    ])->and($this->getJson($this->product)->json('data.notices'))->toBe([
        ['code' => 'vani.cod.gift', 'text' => 'Tặng hộp quà', 'tone' => 'neutral', 'variant_ids' => null],
        ['code' => 'vani.cod.left', 'text' => 'Còn 2 chiếc', 'tone' => 'accent', 'variant_ids' => [$this->s->id]],
    ])->and($this->getJson('/api/storefront/v1/products')->json('data.0'))->not->toHaveKey('notices');
});

it('Blade: thẻ và trang sản phẩm in nhãn đã escape; thông báo theo SKU chỉ hiện với SKU đang chọn', function () {
    ($this->contribute)(SampleDisplay::class);

    $this->get('/tim-kiem')->assertOk()->assertSeeInOrder(['data-vani-badge="vani.cod.hot"', '-20%', 'data-vani-badge="vani.cod.new"', 'Mới &lt;b&gt;'], false);

    $url = '/san-pham/'.$this->s->product->slug;
    $hidden = fn (string $url): bool => preg_match('/<p [^>]*data-vani-notice="vani\.cod\.left"[^>]*\shidden\s*>/', (string) $this->get($url)->assertOk()->getContent()) === 1;
    $this->get($url)->assertSeeInOrder(['data-vani-badge="vani.cod.new"', 'data-product-price', 'data-vani-notice="vani.cod.gift"', "data-variants=\"{$this->s->id}\"", 'Còn 2 chiếc'], false);
    expect($hidden($url.'?sku='.$this->s->sku))->toBeFalse()
        ->and($hidden($url.'?sku='.$this->m->sku))->toBeTrue()
        ->and($hidden($url))->toBeTrue();
});

it('giỏ: API và trang giỏ cùng thông báo; phần sai loại và plugin lỗi bị bỏ', function () {
    ($this->contribute)(SampleDisplay::class);
    ($this->contribute)(MisplacedDisplay::class, 'vani.bank-transfer');

    $created = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $cart = $this->postJson("/api/storefront/v1/carts/{$created->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], ['X-Vani-Cart-Token' => $created->json('meta.token')])->assertOk()->json('data');
    expect($cart['notices'])->toBe([['code' => 'vani.cod.gift', 'text' => 'Tặng hộp quà', 'tone' => 'success', 'variant_ids' => null]])
        ->and($this->getJson('/api/storefront/v1/products')->assertOk()->json('data.0.badges'))->toHaveCount(2);

    $this->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1]);
    $this->get('/gio-hang')->assertOk()->assertSee('data-vani-notice="vani.cod.gift"', false);
});

it('nhãn, thông báo sai sắc thái, mã hoặc màu bị từ chối khi tạo', function (Closure $make) {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'sắc thái nhãn' => [fn () => new Badge('new', 'Mới', 'hong')],
    'mã nhãn' => [fn () => new Badge('New!', 'Mới')],
    'màu nhãn' => [fn () => new Badge('new', 'Mới', color: 'red;')],
    'sắc thái thông báo' => [fn () => new Notice('gift', 'Quà', 'primary')],
]);
