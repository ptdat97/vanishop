<?php

use Illuminate\Support\Facades\File;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Contracts\Customers;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Customer\Testing\PersonalDataProviderContract;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Extension\Testing\StorefrontApiContract as Api;
use Modules\Inventory\Events\AvailabilityChanged;
use Modules\Notification\Contracts\Data\NotificationRequest;
use Modules\Notification\Contracts\Notifier;
use Modules\Pricing\Events\PriceChanged;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\Phones;
use Modules\Shared\Support\SimpleXlsx;
use Plugin\Wishlist\Database\WishlistDemoContent;
use Plugin\Wishlist\Infrastructure\WishlistPersonalData;
use Plugin\Wishlist\Infrastructure\Wishlists;
use Plugin\Wishlist\Persistence\WishlistItem;
use Plugin\Wishlist\WishlistServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

beforeEach(function () {
    H::fakeOtp();
    ['s' => $this->s, 'brand' => $this->brand, 'location' => $this->location] = C::store();
    $this->product = $this->s->product;
    $this->assets = storage_path('framework/testing/wishlist-assets-'.uniqid());
    app()->instance(PluginAssets::class, new PluginAssets($this->assets, 'https://shop.test/plugins'));
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(WishlistServiceProvider::ID);
        app(PluginManager::class)->enable(WishlistServiceProvider::ID);
    });
    app()->register(WishlistServiceProvider::class);
    $this->signIn = function (string $phone = '0912345678'): int {
        $this->post('/tai-khoan/dang-nhap', ['email' => H::account($phone)->email, 'password' => H::PASSWORD]);

        return (int) Customer::query()->where('phone', Phones::fromString($phone)->e164)->value('id');
    };
    $this->api = '/api/storefront/v1/x/vani-wishlist';
    $this->sameOrigin = ['Sec-Fetch-Site' => 'same-origin'];
});

afterEach(fn () => File::deleteDirectory($this->assets));

it('thẻ sản phẩm hiện nút tim có nhãn trợ năng trong slot phía phải ảnh', function () {
    skipOnMysqlSearch();
    $this->get('/tim-kiem?q=dam')->assertOk()->assertSeeInOrder([
        'data-slot="vani.storefront.plp.card_badges.right"',
        'data-vani-wishlist="'.$this->product->id.'"',
        'data-vani-wishlist-button',
        'data-vani-wishlist-label',
        'Yêu thích',
        'class="vani-product-card-link"',
    ], false);
});

it('trang sản phẩm có nút tim + script của plugin; HTML trang cache giống nhau giữa khách vãng lai và khách đăng nhập', function () {
    config(['vanishop.storefront.page_cache.mode' => 'cdn']);
    $guest = $this->get('/san-pham/'.$this->product->slug)->assertOk()
        ->assertSee('data-vani-wishlist="'.$this->product->id.'"', false)
        ->assertSee('data-vani-wishlist-script', false)
        ->assertSee('https://shop.test/plugins/vani.wishlist/wishlist.', false)
        ->assertSee('data-vani-wishlist-count', false)
        ->getContent();

    ($this->signIn)();
    expect($this->get('/san-pham/'.$this->product->slug)->getContent())->toBe($guest)
        ->and($guest)->not->toContain('name="_token"');

    // Nút tim là nút JS (không form, không route web riêng): thêm/bỏ qua Storefront API.
    expect($guest)->toMatch('/data-vani-wishlist="'.$this->product->id.'"[^>]*>\s*<button type="button"/');
});

it('header và thanh đáy điện thoại có mục yêu thích dùng biểu tượng Lucide, kèm nhãn', function () {
    $this->get('/')->assertOk()
        ->assertSee('data-vani-wishlist-link aria-label="Yêu thích"', false)
        ->assertSee('data-lucide="heart"', false)
        ->assertSee('data-vani-wishlist-count', false)
        // Thanh điều hướng đáy điện thoại: mục "Yêu thích" trước "Tài khoản".
        ->assertSeeInOrder(['data-vani-bottom-nav', 'data-vani-cart-count', 'class="vani-bottom-nav-tab"', 'data-vani-wishlist-link', 'Yêu thích', 'data-vani-account'], false);
});

it('khách xem danh sách cục bộ, sản phẩm ngừng bán và giá theo chính sách storefront', function () {
    $this->get('/yeu-thich')->assertOk()->assertSee('data-wishlist-guest', false);
    $this->get('/en/wishlist')->assertOk();
    T::seed(fn () => app(Settings::class)->set('core', 'storefront.price_visibility', 'members'));
    $this->post('/yeu-thich/items', ['product_ids' => [$this->product->id, 99999999]])
        ->assertOk()->assertSee($this->product->translate('name', 'vi'))->assertSee('Sản phẩm không còn bán')
        ->assertSee('data-vani-price-for', false)->assertDontSee('data-vani-amount', false)
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->postJson('/yeu-thich/items', ['product_ids' => [0]])->assertUnprocessable();
    expect(WishlistItem::query()->count())->toBe(0);
    ($this->signIn)();
    $this->get('/yeu-thich')->assertRedirect('/tai-khoan/yeu-thich');
});

it('khách đăng nhập: thêm/bỏ như wishlist.js (Storefront API, phiên cùng nguồn), trạng thái qua ids; vãng lai bị từ chối', function () {
    $this->postJson("{$this->api}/items", ['product_id' => $this->product->id], $this->sameOrigin)->assertUnauthorized();
    Api::assertRoutesDocumented(dirname(__DIR__, 2));
    Api::assertResponse($this->getJson("{$this->api}/ids", $this->sameOrigin), dirname(__DIR__, 2), '/ids', 'GET')->assertUnauthorized();

    ($this->signIn)();
    $this->postJson("{$this->api}/items", ['product_id' => $this->product->id], $this->sameOrigin)->assertCreated()->assertJsonPath('data.ids', [$this->product->id]);
    Api::assertResponse($this->getJson("{$this->api}/ids", $this->sameOrigin), dirname(__DIR__, 2), '/ids', 'GET')->assertOk()->assertExactJson(['data' => ['ids' => [$this->product->id]]])->assertHeader('Cache-Control', 'no-store, private');
    // Trang tài khoản: nút bỏ gọi DELETE của API.
    $this->get('/tai-khoan/yeu-thich')->assertOk()->assertSee('data-vani-wishlist-remove="'.$this->product->id.'"', false);
    $this->deleteJson("{$this->api}/items/{$this->product->id}", [], $this->sameOrigin)->assertOk()->assertJsonPath('data.ids', []);
    expect(WishlistItem::query()->count())->toBe(0);

    [$hidden] = P::variants(T::product($this->brand->id, ['status' => 'draft']), ['M']);
    $this->postJson("{$this->api}/items", ['product_id' => $hidden->product_id], $this->sameOrigin)->assertStatus(422);
});

it('gộp danh sách của trình duyệt khi đăng nhập: bỏ trùng, bỏ mẫu không bán, giữ giới hạn', function () {
    [$other] = P::variants(T::product($this->brand->id, ['name' => 'Áo khác']), ['M']);
    [$draft] = P::variants(T::product($this->brand->id, ['status' => 'draft']), ['M']);
    $customerId = ($this->signIn)();
    app(Wishlists::class)->add($customerId, [$this->product->id]);

    Api::assertResponse($this->postJson('/api/storefront/v1/x/vani-wishlist/items/merge', ['product_ids' => [$this->product->id, $other->product_id, $draft->product_id]], ['Sec-Fetch-Site' => 'same-origin']), dirname(__DIR__, 2), '/items/merge', 'POST')->assertOk()
        ->assertJson(['data' => ['added' => 1, 'ids' => [$other->product_id, $this->product->id]]]);
    // Thêm/bỏ như wishlist.js: POST/DELETE items, phản hồi danh sách mới.
    Api::assertResponse($this->deleteJson("/api/storefront/v1/x/vani-wishlist/items/{$other->product_id}", [], ['Sec-Fetch-Site' => 'same-origin']), dirname(__DIR__, 2), '/items/{product}', 'DELETE')->assertOk()->assertJsonPath('data.ids', [$this->product->id]);
});

it('trang /tai-khoan/yeu-thich (cần đăng nhập) + mục menu tài khoản; bản /en/account/wishlist', function () {
    $this->get('/tai-khoan/yeu-thich')->assertRedirect();

    $customerId = ($this->signIn)();
    $this->get('/tai-khoan/yeu-thich')->assertOk()->assertSee('Chưa có sản phẩm yêu thích')->assertSee('data-account-page="vani.wishlist:wishlist"', false);
    app(Wishlists::class)->add($customerId, [$this->product->id]);
    $this->get('/tai-khoan/yeu-thich')->assertOk()->assertSee('data-vani-wishlist-page', false)->assertSee($this->product->translate('name', 'vi'));
    $this->get('/en/account/wishlist')->assertOk()->assertSee('Wishlist');
});

it('Storefront API (Bearer): danh sách thẻ sản phẩm, thêm, bỏ', function () {
    $headers = H::auth(H::login($this));
    Api::assertResponse($this->postJson('/api/storefront/v1/x/vani-wishlist/items', ['product_id' => $this->product->id], $headers), dirname(__DIR__, 2), '/items', 'POST')->assertCreated()->assertJsonPath('data.ids', [$this->product->id]);
    Api::assertResponse($this->getJson('/api/storefront/v1/x/vani-wishlist/items', $headers), dirname(__DIR__, 2), '/items', 'GET')->assertOk()->assertJsonPath('data.0.product.slug', $this->product->slug);
    $this->deleteJson("/api/storefront/v1/x/vani-wishlist/items/{$this->product->id}", [], $headers)->assertOk()->assertJsonPath('data.ids', []);
    $this->getJson('/api/storefront/v1/x/vani-wishlist/items')->assertUnauthorized();
});

it('báo có hàng lại khi bật cấu hình: marketing, một lần; tắt cấu hình thì chỉ cập nhật trạng thái', function () {
    $sent = [];
    app()->instance(Notifier::class, new class($sent) implements Notifier
    {
        public function __construct(private array &$sent) {}

        public function notify(NotificationRequest $request): array
        {
            $this->sent[] = $request;

            return ['mail'];
        }
    });
    $customerId = app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Customers::class)->resolveForCheckout('0912345678', 'Lan', 'lan@example.com'));
    app(Wishlists::class)->add($customerId, [$this->product->id]);
    WishlistItem::query()->update(['in_stock' => false]);

    event(new AvailabilityChanged([$this->s->id]));
    expect($sent)->toBe([])->and(WishlistItem::query()->value('in_stock'))->toBeTrue();

    WishlistItem::query()->update(['in_stock' => false]);
    T::seed(fn () => app(Settings::class)->set(WishlistServiceProvider::ID, 'notify_back_in_stock', true));
    event(new AvailabilityChanged([$this->s->id]));
    event(new AvailabilityChanged([$this->s->id]));
    expect($sent)->toHaveCount(1)
        ->and($sent[0]->type)->toBe('wishlist_back_in_stock')
        ->and($sent[0]->category)->toBe(NotificationRequest::MARKETING)
        ->and($sent[0]->variables['product_url'])->toBe(url('/san-pham/'.$this->product->slug));
});

it('báo giảm giá: giá thấp nhất thấp hơn giá lúc thêm', function () {
    $sent = [];
    app()->instance(Notifier::class, new class($sent) implements Notifier
    {
        public function __construct(private array &$sent) {}

        public function notify(NotificationRequest $request): array
        {
            $this->sent[] = $request;

            return ['mail'];
        }
    });
    T::seed(fn () => app(Settings::class)->set(WishlistServiceProvider::ID, 'notify_price_drop', true));
    $customerId = app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(Customers::class)->resolveForCheckout('0912345678', 'Lan', null));
    app(Wishlists::class)->add($customerId, [$this->product->id]);
    expect(WishlistItem::query()->value('price_amount'))->toBe(200_000);

    P::priceList(['code' => 'sale', 'type' => 'sale', 'priority' => 10], [$this->s->id => [150_000]]);
    event(new PriceChanged(1, [$this->s->id]));
    expect($sent)->toHaveCount(1)->and($sent[0]->type)->toBe('wishlist_price_drop')
        ->and(WishlistItem::query()->value('price_amount'))->toBe(150_000);
});

it('chỉ báo giảm giá cho đúng nhóm khi storefront ẩn giá và đặt lại mốc khi khách đổi nhóm', function () {
    $notifier = Mockery::mock(Notifier::class);
    $vip = H::account('0912345678');
    $regular = H::account('0912345679');
    $group = T::seed(fn () => CustomerGroup::query()->create(['code' => 'vip', 'name' => 'VIP']));
    $member = P::priceList(['code' => 'vip', 'type' => 'member', 'priority' => 20], [$this->s->id => [180_000]]);
    T::seed(function () use ($member, $group, $vip): void {
        $member->update(['customer_group_id' => $group->id]);
        app(CustomerSegments::class)->assignGroup($vip->id, $group->id, 'system:test');
        app(Settings::class)->set('core', 'storefront.price_visibility', 'members');
        app(Settings::class)->set(WishlistServiceProvider::ID, 'notify_price_drop', true);
    });
    $this->get('/san-pham/'.$this->product->slug)->assertOk()->assertDontSee('data-vani-amount', false);
    $wishlists = app(Wishlists::class);
    $wishlists->add($vip->id, [$this->product->id]);
    $wishlists->add($regular->id, [$this->product->id]);
    expect(WishlistItem::query()->where('customer_id', $vip->id)->value('price_amount'))->toBe(180_000)
        ->and(WishlistItem::query()->where('customer_id', $regular->id)->value('price_amount'))->toBe(200_000);

    $notifier->shouldReceive('notify')->once()->with(Mockery::on(fn (NotificationRequest $request): bool => $request->recipient->customerId === $vip->id
        && $request->type === 'wishlist_price_drop'
        && $request->variables['price'] === app(MoneyFormatter::class)->toArray(Money::vnd(150_000))['formatted']))->andReturn(['mail']);
    app()->instance(Notifier::class, $notifier);
    T::seed(fn () => $member->prices()->update(['amount' => 150_000]));
    event(new PriceChanged($member->id, [$this->s->id]));

    T::seed(fn () => app(CustomerSegments::class)->assignGroup($regular->id, $group->id, 'system:test'));
    event(new PriceChanged($member->id, [$this->s->id]));
    expect(WishlistItem::query()->where('customer_id', $vip->id)->value('price_amount'))->toBe(150_000)
        ->and(WishlistItem::query()->where('customer_id', $regular->id)->value('price_amount'))->toBe(150_000)
        ->and(WishlistItem::query()->where('customer_id', $regular->id)->value('notified_price_at'))->toBeNull();
});

it('gộp hồ sơ khách chuyển danh sách (bỏ trùng); ẩn danh hoá xoá danh sách', function () {
    [$other] = P::variants(T::product($this->brand->id, ['name' => 'Áo khác']), ['M']);
    $wishlists = app(Wishlists::class);
    $wishlists->add(1001, [$this->product->id, $other->product_id]);
    $wishlists->add(1002, [$this->product->id]);

    event(new CustomerMerged(1001, 1002, 0));
    expect($wishlists->ids(1002))->toEqualCanonicalizing([$this->product->id, $other->product_id])->and($wishlists->ids(1001))->toBe([]);

    event(new CustomerAnonymized(1002));
    expect(WishlistItem::query()->count())->toBe(0);
});

it('bấm tim hai lần cùng lúc: request đến sau thấy mẫu đã có thì bỏ qua, không lỗi', function () {
    $customerId = ($this->signIn)();
    // Request kia ghi đúng mẫu này giữa lúc đọc danh sách và lúc ghi.
    WishlistItem::creating(function (WishlistItem $item): void {
        WishlistItem::withoutEvents(fn () => WishlistItem::query()->create($item->getAttributes()));
    });

    expect(app(Wishlists::class)->add($customerId, [$this->product->id]))->toBe(0)
        ->and(WishlistItem::query()->where('customer_id', $customerId)->count())->toBe(1);
});

DemoContentContract::define('vani.wishlist', fn () => app(WishlistDemoContent::class), fn () => new FakeDemoStore(products: ['VS-D02' => test()->product->id], customers: ['lan.nguyen@example.com' => (test()->signIn)()]));

PersonalDataProviderContract::define('vani.wishlist', fn () => app(WishlistPersonalData::class), customer: function (): int {
    WishlistItem::query()->create(['customer_id' => 501, 'product_id' => $this->product->id, 'in_stock' => true]);

    return 501;
});

it('L161: nhân viên xuất dữ liệu cá nhân: có sản phẩm yêu thích, sản phẩm không còn bán vẫn có dòng; tắt plugin thì không có phần này', function () {
    $customerId = ($this->signIn)();
    foreach ([$this->product->id, 99_999] as $productId) {
        WishlistItem::query()->create(['customer_id' => $customerId, 'product_id' => $productId, 'in_stock' => true]);
    }
    $this->actingAs(T::staff(['admin.access', 'customers.view', 'customers.export', 'customers.pii']), 'staff');
    $url = '/admin/customers/'.Customer::query()->whereKey($customerId)->value('public_id').'/export';
    $wishes = fn (): array => array_values(array_filter(SimpleXlsx::read($this->get($url)->assertOk()->baseResponse->getFile()->getPathname()), fn (array $row): bool => $row[0] === 'Sản phẩm yêu thích'));

    $rows = $wishes();
    expect($rows)->toHaveCount(2)->and($rows[0][2])->toStartWith('Đầm lụa · ')->and($rows[1][2])->toStartWith('Sản phẩm không còn bán · ');

    app(CurrentContext::class)->runAs(ContextScope::system('test'), fn () => app(PluginManager::class)->disable(WishlistServiceProvider::ID));
    expect($wishes())->toBe([]);
});
