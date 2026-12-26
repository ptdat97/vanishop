<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Events\CustomerAnonymized;
use Modules\Customer\Events\CustomerMerged;
use Modules\Customer\Testing\PersonalDataProviderContract;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Application\Plugins\PluginAssets;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\StorefrontApiContract as Api;
use Modules\Inventory\Application\StockAdjustmentService;
use Modules\Inventory\Contracts\IncomingStock;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;
use Plugin\BackInStock\BackInStockServiceProvider;
use Plugin\BackInStock\Console\PruneCommand;
use Plugin\BackInStock\Console\SweepCommand;
use Plugin\BackInStock\Infrastructure\BackInStockPersonalData;
use Plugin\BackInStock\Infrastructure\RestockNotifier;
use Plugin\BackInStock\Persistence\Subscription;
use Plugin\Preorder\PreorderServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| vani.back-in-stock — docs/05-plugin/specs/back-in-stock.md §8. Hàng đợi khi test chạy ngay, nên nhập kho xong là lô đầu đã gửi.
*/

beforeEach(function () {
    H::fakeOtp();
    ['s' => $this->s, 'm' => $this->m, 'location' => $this->location] = C::store(stock: 0);
    $this->product = $this->s->product;
    $this->assets = storage_path('framework/testing/back-in-stock-assets-'.uniqid());
    app()->instance(PluginAssets::class, new PluginAssets($this->assets, 'https://shop.test/plugins'));
    $this->enable = fn (string $provider) => T::seed(function () use ($provider): void {
        app(PluginManager::class)->install($provider::ID);
        app(PluginManager::class)->enable($provider::ID);
        app()->register($provider);
    });
    ($this->enable)(BackInStockServiceProvider::class);
    foreach ([SweepCommand::class, PruneCommand::class] as $command) {
        app(Kernel::class)->registerCommand(app($command));
    }
    $this->api = '/api/storefront/v1/x/vani-back-in-stock';
    $this->plugin = dirname(__DIR__, 2);
    $this->set = fn (string $key, mixed $value) => T::seed(fn () => app(Settings::class)->set(BackInStockServiceProvider::ID, $key, $value));
    $this->receive = fn (int $delta) => T::seed(fn () => app(StockAdjustmentService::class)->adjust($this->location, $this->s->id, $delta, 'nhập'));
    $this->waiting = fn (int $count, array $attributes = []) => array_map(fn (int $i): Subscription => Subscription::query()->create([
        'variant_id' => $this->s->id, 'product_id' => $this->s->product_id, 'email' => "khach{$i}@example.test", 'locale' => 'vi', 'currency_code' => 'VND',
        'variant_label' => 'S', 'token' => "token-{$i}-".uniqid(), 'waiting_key' => hash('sha256', "key-{$i}-".uniqid()), 'status' => 'waiting', ...$attributes,
    ]), range(1, $count));
    $this->sentTo = fn (): array => DB::table('notification_logs')->where('type', RestockNotifier::TYPE)->orderBy('id')->pluck('recipient')->all();
});

afterEach(fn () => File::deleteDirectory($this->assets));

it('khách vãng lai đăng ký bằng email; gửi lại cùng SKU, cùng email (khác hoa thường) trả đăng ký cũ', function () {
    Api::assertRoutesDocumented($this->plugin);
    $first = Api::assertResponse($this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => 'Lan@Example.test']), $this->plugin, '/subscriptions', 'POST')
        ->assertCreated()->assertJsonPath('data.status', 'waiting')->assertJsonPath('data.variant_id', $this->s->id);
    $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => 'lan@example.test'])->assertCreated()->assertJsonPath('data.id', $first->json('data.id'));

    expect(Subscription::query()->sole())->email->toBe('lan@example.test')->customer_id->toBeNull()->locale->toBe('vi')->currency_code->toBe('VND')
        ->variant_label->toContain('S');
});

it('khách đăng nhập: đăng ký gắn tài khoản, không gửi liên hệ thì dùng email tài khoản; xem và huỷ được của mình, không huỷ được của người khác', function () {
    $customer = H::webLogin($this);
    $origin = ['Sec-Fetch-Site' => 'same-origin'];
    $id = $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id], $origin)->assertCreated()->json('data.id');
    [$other] = ($this->waiting)(1);
    expect(Subscription::query()->findOrFail($id))->customer_id->toBe($customer->id)->email->toBe($customer->email);

    Api::assertResponse($this->getJson("{$this->api}/subscriptions", $origin), $this->plugin, '/subscriptions', 'GET')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.id', $this->product->id);
    $this->get('/tai-khoan/bao-co-hang')->assertOk()->assertSee('data-bis-cancel="'.$id.'"', false)->assertSee('Đầm lụa');
    Api::assertResponse($this->deleteJson("{$this->api}/subscriptions/{$other->id}", [], $origin), $this->plugin, '/subscriptions/{subscription}', 'DELETE')->assertNotFound();
    $this->deleteJson("{$this->api}/subscriptions/{$id}", [], $origin)->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect($other->refresh()->status)->toBe('waiting');
});

it('đăng ký của khách vãng lai chỉ vào tài khoản khi khách đăng nhập đúng email đó', function () {
    $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => 'nguoi-khac@example.test'])->assertCreated();
    $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => H::email()])->assertCreated();
    $customer = H::webLogin($this);
    foreach (['nguoi-khac@example.test', H::email()] as $email) {
        $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => $email], ['Sec-Fetch-Site' => 'same-origin'])->assertCreated();
    }

    expect(Subscription::query()->orderBy('id')->pluck('customer_id', 'email')->all())->toBe(['nguoi-khac@example.test' => null, H::email() => $customer->id]);
});

it('từ chối: SKU còn hàng, SKU ngừng bán hoặc không có, quá 20 đăng ký chờ, liên hệ sai', function () {
    $post = fn (array $data) => Api::assertResponse($this->postJson("{$this->api}/subscriptions", $data), $this->plugin, '/subscriptions', 'POST')->assertUnprocessable();
    $post(['variant_id' => $this->s->id])->assertJsonPath('error.code', 'validation.failed');
    $post(['variant_id' => $this->s->id, 'email' => 'khong-phai-email'])->assertJsonPath('error.code', 'validation.failed');
    // Mặc định chỉ nhận email: SĐT bị bỏ qua.
    $post(['variant_id' => $this->s->id, 'phone' => '0912345678'])->assertJsonPath('error.code', 'validation.failed');
    $post(['variant_id' => 99999999, 'email' => 'lan@example.test'])->assertJsonPath('error.code', 'variant_unavailable');

    ($this->waiting)(20, ['variant_id' => 1, 'email' => 'lan@example.test']);
    $post(['variant_id' => $this->s->id, 'email' => 'lan@example.test'])->assertJsonPath('error.code', 'too_many_subscriptions');

    ($this->receive)(1);
    $post(['variant_id' => $this->s->id, 'email' => 'mai@example.test'])->assertJsonPath('error.code', 'already_in_stock');
    T::seed(fn () => $this->m->update(['status' => 'inactive']));
    $post(['variant_id' => $this->m->id, 'email' => 'mai@example.test'])->assertJsonPath('error.code', 'variant_unavailable');
});

it('giới hạn 10 lần đăng ký mỗi phút theo IP', function () {
    foreach (range(1, 10) as $i) {
        $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => "a{$i}@example.test"])->assertCreated();
    }
    $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => 'a11@example.test'])->assertTooManyRequests();
});

it('bật số điện thoại: chuẩn hoá E.164, số sai bị từ chối; chưa có mẫu tin cho SĐT thì khách vẫn chờ và không chiếm chỗ trong lô', function () {
    ($this->set)('enabled_channels', 'email_phone');
    $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'phone' => '123'])->assertUnprocessable();
    $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'phone' => '0912 345 678'])->assertCreated();
    $byPhone = Subscription::query()->sole();
    expect($byPhone->phone)->toBe('+84912345678');

    ($this->set)('notify_ratio', 1);
    [$byEmail] = ($this->waiting)(1);
    ($this->receive)(1);
    expect($byPhone->refresh()->status)->toBe('waiting')->and($byEmail->refresh()->status)->toBe('notified');
});

it('nhập 2 cái, 10 khách chờ: báo 6 khách đăng ký sớm nhất, mỗi khách một tin có link đúng SKU và link huỷ', function () {
    $waiting = ($this->waiting)(10);
    ($this->receive)(2);

    expect(($this->sentTo)())->toBe(array_map(fn (int $i): string => "khach{$i}@example.test", range(1, 6)))
        ->and(Subscription::query()->where('status', 'waiting')->pluck('id')->all())->toBe(array_map(fn (Subscription $row): int => $row->id, array_slice($waiting, 6)));
    $log = DB::table('notification_logs')->where('type', RestockNotifier::TYPE)->first();
    expect($log->subject)->toBe('Đầm lụa (S) đã có hàng lại')
        ->and($log->body)->toContain("/san-pham/{$this->product->slug}?sku=")->toContain(rawurlencode($this->s->sku))->toContain('/huy-bao-co-hang?token='.$waiting[0]->token)
        ->and($log->category)->toBe('transactional')->and($log->idempotency_key)->toBe("back_in_stock:{$waiting[0]->id}:mail");
});

it('khách đăng ký ở trang tiếng Anh nhận email và link tiếng Anh', function () {
    $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => 'anna@example.test'], ['X-Vani-Locale' => 'en'])->assertCreated();
    ($this->receive)(1);

    $log = DB::table('notification_logs')->where('type', RestockNotifier::TYPE)->sole();
    expect($log->subject)->toEndWith('is back in stock')->and($log->body)->toContain('View and order: ')->toContain('/en/')->toContain('/en/back-in-stock-unsubscribe?token=');
});

it('tồn đổi liên tục trong mức cũ không báo thêm; nhập thêm hoặc hết hàng rồi có lại thì báo lô mới', function () {
    ($this->set)('notify_ratio', 1);
    ($this->waiting)(8);
    ($this->receive)(2);
    expect(($this->sentTo)())->toHaveCount(2);

    ($this->receive)(-1);
    ($this->receive)(1); // giỏ giữ rồi nhả
    expect(($this->sentTo)())->toHaveCount(2);

    ($this->receive)(1);
    expect(($this->sentTo)())->toHaveCount(5);

    ($this->receive)(-3);
    ($this->receive)(1);
    expect(($this->sentTo)())->toHaveCount(6);
});

it('sau thời gian chờ giữa hai lô mà vẫn còn hàng: lệnh hằng giờ báo lô kế tiếp, chưa tới giờ thì không', function () {
    ($this->set)('notify_ratio', 1);
    ($this->waiting)(3);
    ($this->receive)(1);
    $this->artisan('vani:back-in-stock:sweep')->assertSuccessful();
    expect(($this->sentTo)())->toHaveCount(1);

    $this->travel(6)->hours();
    $this->artisan('vani:back-in-stock:sweep')->assertSuccessful();
    expect(($this->sentTo)())->toHaveCount(2);
});

it('tồn dưới mức tối thiểu thì chưa báo; hệ số 0 báo tất cả', function () {
    ($this->set)('min_available', 2);
    ($this->set)('notify_ratio', 0);
    ($this->waiting)(12);
    ($this->receive)(1);
    expect(($this->sentTo)())->toBe([]);
    ($this->receive)(1);
    expect(($this->sentTo)())->toHaveCount(12);
});

it('SKU ngừng bán: đóng đăng ký, không gửi tin', function () {
    [$waiting] = ($this->waiting)(1);
    T::seed(fn () => $this->s->update(['status' => 'inactive']));
    ($this->receive)(3);

    expect($waiting->refresh())->status->toBe('discontinued')->waiting_key->toBeNull()->and(($this->sentTo)())->toBe([]);
});

it('mở đặt trước chưa phải có hàng: không báo khách; đặt trước được thì không nhận đăng ký, không hiện form', function () {
    [$waiting] = ($this->waiting)(1);
    ($this->enable)(PreorderServiceProvider::class);
    T::seed(fn () => app(IncomingStock::class)->set($this->s->id, 10, now()->addMonth()->toDateString(), 'staff'));
    expect($waiting->refresh()->status)->toBe('waiting');
    $this->postJson("{$this->api}/subscriptions", ['variant_id' => $this->s->id, 'email' => 'mai@example.test'])->assertJsonPath('error.code', 'already_in_stock');
    expect($this->get('/san-pham/'.$this->product->slug)->assertOk()->getContent())->toContain('data-vani-back-in-stock="{&quot;'.$this->m->id.'&quot;:');

    ($this->receive)(1);
    expect($waiting->refresh()->status)->toBe('notified');
});

it('khách đang xem bằng tiền tệ chưa có giá cho SKU thì chưa báo: họ chưa mua được', function () {
    [$waiting] = ($this->waiting)(1, ['currency_code' => 'USD']);
    ($this->receive)(1);
    expect($waiting->refresh()->status)->toBe('waiting')->and(($this->sentTo)())->toBe([]);
});

it('huỷ bằng link trong tin: mở trang chưa huỷ, bấm mới huỷ; đã đóng vẫn 200, mã sai 404', function () {
    [$waiting, $notified] = ($this->waiting)(2);
    $notified->update([...Subscription::closing(Subscription::NOTIFIED), 'notified_at' => now()]);
    $this->get('/huy-bao-co-hang?token='.$waiting->token)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertDontSee($waiting->email);
    $this->get('/en/back-in-stock-unsubscribe?token='.$waiting->token)->assertOk()->assertSee('Cancel alert');
    expect($waiting->refresh()->status)->toBe('waiting');

    $post = fn (string $token) => Api::assertResponse($this->postJson("{$this->api}/unsubscribe", ['token' => $token]), $this->plugin, '/unsubscribe', 'POST');
    $post($waiting->token)->assertOk()->assertJsonPath('data.status', 'cancelled');
    $post($notified->token)->assertOk()->assertJsonPath('data.status', 'notified');
    $post('khong-dung')->assertNotFound();
    ($this->receive)(5);
    expect(($this->sentTo)())->toBe([]);
});

it('dọn hằng ngày: đóng đăng ký quá hạn, xoá liên hệ của đăng ký đã đóng quá 180 ngày', function () {
    [$old, $fresh] = ($this->waiting)(2);
    Subscription::query()->whereKey($old->id)->update(['created_at' => now()->subDays(91)]);
    $this->artisan('vani:back-in-stock:prune')->assertSuccessful();
    expect($old->refresh())->status->toBe('expired')->email->not->toBeNull()->and($fresh->refresh()->status)->toBe('waiting');

    $this->travel(181)->days();
    $this->artisan('vani:back-in-stock:prune')->assertSuccessful();
    expect($old->refresh()->email)->toBeNull();
});

it('gộp khách chuyển đăng ký sang hồ sơ đích; ẩn danh thì huỷ đăng ký chờ và xoá liên hệ', function () {
    [$waiting] = ($this->waiting)(1, ['customer_id' => 501]);
    event(new CustomerMerged(501, 502, 0));
    expect($waiting->refresh()->customer_id)->toBe(502);
    event(new CustomerAnonymized(502));
    expect($waiting->refresh())->status->toBe('cancelled')->email->toBeNull()->phone->toBeNull();
});

it('khách đặt đúng SKU trong 7 ngày sau khi được báo: ghi đơn vào đăng ký; khách khác thì không', function () {
    [$lan, $mai] = ($this->waiting)(2);
    $lan->update(['email' => 'lan@example.com']);
    ($this->receive)(5);
    $cart = $this->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $cart->json('meta.token')];
    $this->postJson("/api/storefront/v1/carts/{$cart->json('data.id')}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $headers)->assertOk();
    $this->postJson("/api/storefront/v1/checkout/{$cart->json('data.id')}/orders", C::orderPayload(['expected_total' => 330_000]), [...$headers, 'Idempotency-Key' => 'bis-order'])->assertCreated();

    expect($lan->refresh()->converted_order_id)->not->toBeNull()->and($mai->refresh()->converted_order_id)->toBeNull();
});

it('trang sản phẩm có form với các SKU hết hàng, giống nhau với mọi khách; hết SKU hết hàng thì không còn form', function () {
    config(['vanishop.storefront.page_cache.mode' => 'cdn']);
    $guest = $this->get('/san-pham/'.$this->product->slug)->assertOk()->assertSee('data-vani-back-in-stock=', false)->assertSee('name="email"', false)->getContent();
    H::webLogin($this);
    expect($this->get('/san-pham/'.$this->product->slug)->getContent())->toBe($guest);

    foreach ([$this->s->id, $this->m->id] as $variantId) {
        T::seed(fn () => app(StockAdjustmentService::class)->adjust($this->location, $variantId, 2, 'nhập'));
    }
    $this->get('/san-pham/'.$this->product->slug)->assertOk()->assertDontSee('data-vani-back-in-stock=', false);
});

it('SKU còn hàng nhưng chưa bán ở thị trường đang xem thì không mời đăng ký (G49)', function () {
    foreach ([$this->s->id, $this->m->id] as $variantId) {
        T::seed(fn () => app(StockAdjustmentService::class)->adjust($this->location, $variantId, 2, 'nhập'));
    }
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);

    $this->withUnencryptedCookies(['vani_ship_to' => 'US'])->get('/san-pham/'.$this->product->slug)->assertOk()
        ->assertSee('Chưa bán ở nơi giao đang chọn')->assertDontSee('data-vani-back-in-stock=', false);
});

it('Admin: thống kê theo SKU không lộ liên hệ, lọc, xuất CSV, cột ở Tồn kho, việc cần làm', function () {
    ($this->waiting)(5);
    ($this->waiting)(1, ['variant_id' => $this->m->id]);
    $url = route('admin.plugins.vani-back-in-stock.index');
    $this->actingAs(T::staff(['admin.access', 'inventory.view']), 'staff');
    $this->get($url)->assertForbidden();
    $this->get("{$url}/export")->assertForbidden();
    expect($this->get('/admin/inventory/stock')->viewData('page')['props']['extensions']['values'][$this->s->id]['vani.back-in-stock:waiting'] ?? null)->toBeNull();

    $this->actingAs(T::staff(['admin.access', 'inventory.view', 'back_in_stock.view']), 'staff');
    $props = $this->get($url)->assertOk()->assertDontSee('khach1@example.test')->viewData('page')['props'];
    expect(array_column($props['rows'], 'waiting', 'id'))->toBe([$this->s->id => 5, $this->m->id => 1])
        ->and($props['rows'][0])->available->toBe(0)->url->toBeNull()
        ->and($this->get("{$url}?q=".urlencode($this->m->sku))->viewData('page')['props']['rows'])->toHaveCount(1)
        ->and($this->get("{$url}?brand={$this->product->brand_id}&sort=waiting&direction=asc")->viewData('page')['props']['rows'][0]['id'])->toBe($this->m->id)
        ->and($this->get("{$url}?brand=99999")->viewData('page')['props']['rows'])->toBe([])
        ->and($this->get("{$url}?category=99999")->viewData('page')['props']['rows'])->toBe([])
        ->and($this->get('/admin/inventory/stock')->viewData('page')['props']['extensions']['values'][$this->s->id]['vani.back-in-stock:waiting'])->toBe(5);
    expect($this->get("{$url}/export")->assertOk()->streamedContent())->toContain($this->s->sku)->not->toContain('@example.test');
    expect(json_encode($this->get('/admin')->viewData('page')['props']))->toContain('back_in_stock.urgent');
    $this->get("{$url}/{$this->s->id}")->assertForbidden();
});

it('Admin một SKU: liên hệ đã che, báo ngay bỏ qua thời gian chờ giữa hai lô, huỷ đăng ký', function () {
    ($this->set)('notify_ratio', 1);
    $waiting = ($this->waiting)(3);
    ($this->receive)(1);
    $url = route('admin.plugins.vani-back-in-stock.show', $this->s->id);
    $this->actingAs(T::staff(['admin.access', 'back_in_stock.view']), 'staff');
    $this->post("{$url}/notify")->assertForbidden();
    $this->delete(route('admin.plugins.vani-back-in-stock.cancel', $waiting[1]->id))->assertForbidden();

    $this->actingAs(T::staff(['admin.access', 'back_in_stock.view', 'back_in_stock.manage']), 'staff');
    $props = $this->get($url)->assertOk()->assertDontSee('khach2@example.test')->viewData('page')['props'];
    expect($props['variant'])->waiting->toBe(2)->in_stock->toBeTrue()->and($props['subscriptions'][0])->contact->toBe('k***@example.test');
    $this->post("{$url}/notify")->assertSessionHas('success', 'Đã báo 1 khách.');
    $this->delete(route('admin.plugins.vani-back-in-stock.cancel', $waiting[2]->id))->assertSessionHas('success');
    expect(array_map(fn (Subscription $row): string => $row->refresh()->status, $waiting))->toBe(['notified', 'notified', 'cancelled']);
    $this->post("{$url}/notify")->assertSessionHas('error');
});

$subscribed = function (): int {
    ($this->waiting)(1, ['customer_id' => 501]);
    ($this->waiting)(1, ['customer_id' => 502, 'email' => 'nguoi-khac@example.test']);

    return 501;
};
PersonalDataProviderContract::define('vani.back-in-stock', fn () => app(BackInStockPersonalData::class), customer: $subscribed);

it('L161: bản sao dữ liệu cá nhân có đăng ký của khách: sản phẩm, liên hệ, trạng thái', function () use ($subscribed) {
    $entry = app(BackInStockPersonalData::class)->entries($subscribed->call($this))[0];
    expect($entry->item)->toBe('Đầm lụa')->and($entry->content)->toBe('S · khach1@example.test · Đang chờ');
});
