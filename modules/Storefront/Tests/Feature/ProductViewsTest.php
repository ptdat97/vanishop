<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Event;
use Modules\Catalog\Events\ProductViewed;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

beforeEach(function () {
    ['s' => $this->s, 'brand' => $this->brand] = C::store();
    $this->product = $this->s->product;
    // Core không đếm (plugin vani.product-views): một lượt được tính = một ProductViewed.
    Event::fake([ProductViewed::class]);
    $this->counted = fn (): int => Event::dispatched(ProductViewed::class, fn (ProductViewed $event): bool => $event->productId === $this->product->id)->count();
});

it('beacon lượt xem (Storefront API, ADR-044): miễn CSRF, 204, lọc trùng cùng phiên 30 phút, phát ProductViewed; mẫu ẩn bị bỏ', function () {
    $this->useArrayCache(); // travel() qua khoảng lọc trùng 30 phút

    $this->post('/api/storefront/v1/products/views', ['product_id' => $this->product->id], ['Sec-Fetch-Site' => 'same-origin'])->assertNoContent();
    $this->post('/api/storefront/v1/products/views', ['product_id' => $this->product->id], ['Sec-Fetch-Site' => 'same-origin'])->assertNoContent();
    expect(($this->counted)())->toBe(1);

    $this->travel(31)->minutes();
    $this->post('/api/storefront/v1/products/views', ['product_id' => $this->product->id], ['Sec-Fetch-Site' => 'same-origin']);
    expect(($this->counted)())->toBe(2);

    $draft = T::product($this->brand->id, ['status' => 'draft']);
    $this->post('/api/storefront/v1/products/views', ['product_id' => $draft->id], ['Sec-Fetch-Site' => 'same-origin'])->assertNoContent();
    Event::assertNotDispatched(ProductViewed::class, fn (ProductViewed $event): bool => $event->productId === $draft->id);
});

it('beacon cùng IP phân biệt trình duyệt và chỉ tin viewer_id gửi cùng nguồn', function () {
    $headers = ['Sec-Fetch-Site' => 'same-origin', 'User-Agent' => 'Same Browser'];
    $url = '/api/storefront/v1/products/views';
    $send = fn (string $id, array $headers) => $this->post($url, ['product_id' => $this->product->id, 'viewer_id' => $id], $headers)->assertNoContent();

    $send(str_repeat('a', 32), $headers);
    $send(str_repeat('a', 32), $headers);
    $send(str_repeat('b', 32), $headers);
    expect(($this->counted)())->toBe(2);

    $headers['Sec-Fetch-Site'] = 'cross-site';
    $send(str_repeat('c', 32), $headers);
    $send(str_repeat('d', 32), $headers);
    expect(($this->counted)())->toBe(3);
});

it('beacon headless chỉ tin viewer_id từ proxy dành riêng cho BFF', function () {
    $url = '/api/storefront/v1/products/views';
    $send = fn (string $id, array $server = [], array $headers = []) => $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9'] + $server)
        ->postJson($url, ['product_id' => $this->product->id, 'viewer_id' => $id], ['User-Agent' => 'Same Browser'] + $headers)->assertNoContent();

    $send(str_repeat('a', 32));
    $send(str_repeat('b', 32));
    expect(($this->counted)())->toBe(1); // proxy chưa tin cậy: gộp theo IP + trình duyệt

    AppServiceProvider::trustProxies('10.0.0.0/8');
    $send(str_repeat('b', 32));
    $send(str_repeat('c', 32));
    expect(($this->counted)())->toBe(2); // proxy chung không cấp quyền tin viewer_id
    config(['vanishop.storefront.viewer_proxies' => ['10.0.0.0/8']]);
    $send(str_repeat('c', 32));
    $send(str_repeat('d', 32));
    $send(str_repeat('d', 32));
    expect(($this->counted)())->toBe(4);
    TrustProxies::flushState();

    config(['vanishop.storefront.trusted_keys' => [str_repeat('k', 32)]]);
    $send(str_repeat('e', 32), headers: ['X-Vani-Storefront-Key' => str_repeat('k', 32)]);
    $send(str_repeat('f', 32), headers: ['X-Vani-Storefront-Key' => 'wrong']);
    expect(($this->counted)())->toBe(4); // khóa SSR không cho phép gửi viewer_id
});

it('HTML cache CDN dùng chung và beacon cùng nguồn vẫn nhận khách từ phiên đăng nhập', function () {
    config(['vanishop.storefront.page_cache.mode' => 'cdn']);
    $customer = H::account();
    $this->post('/tai-khoan/dang-nhap', ['email' => $customer->email, 'password' => H::PASSWORD])->assertRedirect();
    $this->get('/san-pham/'.$this->product->slug)->assertOk()->assertHeaderMissing('Set-Cookie');

    $this->post('/api/storefront/v1/products/views', [
        'product_id' => $this->product->id,
        'viewer_id' => str_repeat('a', 32),
    ], ['Sec-Fetch-Site' => 'same-origin'])->assertNoContent();
    Event::assertDispatched(ProductViewed::class, fn (ProductViewed $event): bool => $event->customerId === $customer->id);
});

it('PDP không chứa markup của plugin gợi ý sản phẩm khi plugin chưa bật', function () {
    $this->get('/san-pham/'.$this->product->slug)->assertOk()
        ->assertDontSee('data-vani-recommendation', false);
});

it('trang sản phẩm có dữ liệu để theme gửi lượt xem, không cần plugin nào', function () {
    $this->get('/san-pham/'.$this->product->slug)->assertOk()
        ->assertSee('data-vani-product-view="'.$this->product->id.'" data-url="'.route('api.storefront.v1.products.views').'"', false);
});
