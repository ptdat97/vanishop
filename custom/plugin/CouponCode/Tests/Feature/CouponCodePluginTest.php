<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Persistence\Models\ProductCollection;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as Checkout;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as Customers;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Extension\Testing\StorefrontApiContract;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as Inventory;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as Pricing;
use Modules\Promotion\Contracts\Vouchers;
use Modules\Promotion\Persistence\Models\Promotion;
use Modules\Promotion\Persistence\Models\Voucher;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;
use Modules\Shared\Support\StoreClock;
use Plugin\CouponCode\CouponCodeServiceProvider;
use Plugin\CouponCode\Database\CouponCodeDemoContent;
use Plugin\CouponCode\Infrastructure\IssueCouponCodes;
use Plugin\CouponCode\Persistence\Coupon;
use Plugin\PromotionRules\PromotionRulesServiceProvider;
use Tests\Support\QueryLog;
use Tests\TestCase;

require_once dirname(__DIR__, 5).'/modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once dirname(__DIR__, 5).'/modules/Customer/Tests/Feature/CustomerTestHelpers.php';

beforeEach(function () {
    Catalog::seed(function () {
        $plugins = app(PluginManager::class);
        foreach (['vani.promotion-rules', CouponCodeServiceProvider::ID] as $id) {
            $plugins->install($id);
            $plugins->enable($id);
        }
    });
    app()->register(PromotionRulesServiceProvider::class);
    app()->register(CouponCodeServiceProvider::class);
    app(PluginActivation::class)->flush();

    // Đầm lụa (S 300.000đ, M 200.000đ) và Túi da 500.000đ.
    ['s' => $this->s, 'location' => $location] = Checkout::store();
    $bag = Catalog::product(null, ['name' => 'Túi da', 'slug' => 'tui-da']);
    [$this->bag] = Pricing::variants($bag, ['F']);
    Pricing::priceList([], [$this->bag->id => [500_000]]);
    Inventory::stock($location, $this->bag->id, 10);
    $this->base = '/admin/plugins/vani-coupon-code';
});

function manageCoupons(TestCase $test, array $permissions = ['admin.access', 'coupon_code.view', 'coupon_code.manage', 'promotion.view']): void
{
    $test->actingAs(StaffUser::factory()->withPermissions($permissions)->create(), 'staff');
}

function couponPayload(array $overrides = []): array
{
    return array_replace([
        'kind' => 'shared', 'code' => 'giam10', 'name' => 'Giảm 10% đầm', 'description' => 'Giảm 10% cho đầm lụa.',
        'discount_type' => 'percent', 'discount_value' => 10, 'max_discount' => 20_000, 'min_subtotal' => null,
        'scope_type' => 'all', 'scope_values' => [], 'exclude_on_sale' => false, 'customer_groups' => [],
        'usage_limit' => 100, 'usage_per_customer' => 1, 'active' => true, 'exclusive' => false, 'public' => true,
    ], $overrides);
}

/** Giỏ qua Storefront API: trả [id, header]. */
function apiCart(TestCase $test, int $variantId, int $quantity = 1): array
{
    $created = $test->postJson('/api/storefront/v1/carts')->assertCreated();
    $headers = ['X-Vani-Cart-Token' => $created->json('meta.token')];
    $test->postJson('/api/storefront/v1/carts/'.$created->json('data.id').'/lines', ['variant_id' => $variantId, 'quantity' => $quantity], $headers)->assertOk();

    return [$created->json('data.id'), $headers];
}

it('tạo mã dùng chung: đồng bộ khuyến mãi cần mã của Core (rule theo thứ tự, giảm tối đa, lượt mỗi khách) và tạo mã', function () {
    manageCoupons($this);

    $this->post($this->base, couponPayload([
        'scope_type' => 'products', 'scope_values' => [$this->s->product_id], 'exclude_on_sale' => true, 'min_subtotal' => 200_000,
    ]))->assertSessionHasNoErrors();

    $coupon = Coupon::query()->sole();
    $promotion = Catalog::seed(fn () => Promotion::query()->with('rules')->findOrFail($coupon->promotion_id));
    expect([$promotion->managed_by, $promotion->requires_voucher, $promotion->usage_limit, $promotion->usage_limit_per_customer])->toBe([CouponCodeServiceProvider::ID, true, 100, 1])
        ->and($promotion->action_config)->toEqual(['basis_points' => 1000, 'max_amount' => 20_000])
        ->and($promotion->rules->pluck('rule_type')->all())->toBe(['in_products', 'exclude_on_sale', 'min_order_subtotal'])
        ->and($promotion->rules->last()->config)->toEqual(['min_subtotal' => 200_000, 'basis' => 'after_discount'])
        ->and(Voucher::query()->where('promotion_id', $promotion->id)->pluck('code')->all())->toBe(['GIAM10']);

    // Đơn tối thiểu tính trước giảm: lưu xuống rule của Core.
    $this->put(route('admin.plugins.vani-coupon-code.update', $coupon->id), array_diff_key(couponPayload([
        'scope_type' => 'products', 'scope_values' => [$this->s->product_id], 'exclude_on_sale' => true, 'min_subtotal' => 200_000,
        'min_subtotal_basis' => 'before_discount', 'lock_version' => $coupon->lock_version,
    ]), ['kind' => 1, 'code' => 1]))->assertSessionHasNoErrors();
    expect(Catalog::seed(fn () => Promotion::query()->with('rules')->findOrFail($coupon->promotion_id))->rules->last()->config['basis'])->toBe('before_discount');

    // Admin → Khuyến mãi: bấm vào dòng mở thẳng màn hình sửa của plugin.
    $this->get('/admin/promotion/promotions')->assertInertia(fn (Assert $page) => $page
        ->where('promotions.0.managed', true)->where('promotions.0.edit_url', route('admin.plugins.vani-coupon-code.edit', $coupon->id)));
});

it('từ chối % vượt mức, mã trùng, kết thúc trước bắt đầu; nhân viên chỉ xem không tạo được', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload())->assertSessionHasNoErrors();

    $this->post($this->base, couponPayload(['code' => 'KHAC', 'discount_value' => 95]))->assertSessionHasErrors('discount_value');
    $this->post($this->base, couponPayload())->assertSessionHasErrors('code');
    $this->post($this->base, couponPayload(['code' => 'KHAC', 'starts_at' => '2026-12-10T10:00', 'ends_at' => '2026-12-01T10:00']))->assertSessionHasErrors('ends_at');
    expect(Coupon::query()->count())->toBe(1);

    manageCoupons($this, ['admin.access', 'coupon_code.view']);
    $this->post($this->base, couponPayload(['code' => 'KHAC']))->assertForbidden();
    $this->get($this->base)->assertInertia(fn (Assert $page) => $page->component('CouponCode::Index')->where('coupons.0.code', 'GIAM10')->where('can.manage', false));
});

it('sửa theo khoá lạc quan: bản cũ bị từ chối; xoá mã gỡ khuyến mãi', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload())->assertSessionHasNoErrors();
    $coupon = Coupon::query()->sole();

    $this->put("{$this->base}/{$coupon->id}", couponPayload(['kind' => null, 'code' => null, 'discount_value' => 15, 'lock_version' => 0]) + [])->assertSessionHasErrors('kind');
    $update = array_diff_key(couponPayload(['discount_value' => 15, 'lock_version' => 0]), ['kind' => 1, 'code' => 1]);
    $this->put("{$this->base}/{$coupon->id}", $update)->assertSessionHasNoErrors();
    $this->put("{$this->base}/{$coupon->id}", $update)->assertSessionHasErrors('lock_version');

    expect(Catalog::seed(fn () => Promotion::query()->findOrFail($coupon->promotion_id))->action_config['basis_points'])->toBe(1500);

    $this->delete("{$this->base}/{$coupon->id}")->assertRedirect();
    expect(Coupon::query()->count())->toBe(0)
        ->and(Catalog::seed(fn () => Promotion::query()->whereKey($coupon->promotion_id)->exists()))->toBeFalse();
});

it('ví voucher (API): tính thử từng mã trên giỏ, mã giảm nhiều nhất là best, mã chưa đủ đơn tối thiểu có gợi ý mua thêm', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload(['code' => 'GIAM10']))->assertSessionHasNoErrors();
    $this->post($this->base, couponPayload(['code' => 'GIAM50K', 'discount_type' => 'amount', 'discount_value' => 50_000, 'max_discount' => null]))->assertSessionHasNoErrors();
    $this->post($this->base, couponPayload(['code' => 'DON1TR', 'discount_type' => 'amount', 'discount_value' => 100_000, 'min_subtotal' => 1_000_000]))->assertSessionHasNoErrors();
    $this->post($this->base, couponPayload(['code' => 'ANMA', 'public' => false]))->assertSessionHasNoErrors();
    [$cart, $headers] = apiCart($this, $this->s->id); // 300.000đ

    StorefrontApiContract::assertRoutesDocumented(dirname(__DIR__, 2));
    $response = StorefrontApiContract::assertResponse($this->getJson("/api/storefront/v1/x/vani-coupon-code/carts/{$cart}/wallet", $headers), dirname(__DIR__, 2), '/carts/{cart}/wallet', 'GET')
        ->assertOk();

    expect(collect($response->json('data'))->map(fn (array $item) => [$item['code'], $item['applicable'], $item['discount']['amount']])->all())->toBe([
        ['GIAM50K', true, 50_000],
        ['GIAM10', true, 20_000], // 10% = 30.000 → tối đa 20.000
        ['DON1TR', false, 0],
    ])->and($response->json('meta.best'))->toBe('GIAM50K')
        ->and($response->json('data.2.message'))->toContain('Mua thêm')
        ->and($response->json('data.2.message'))->toContain('700.000');

    $this->getJson("/api/storefront/v1/x/vani-coupon-code/carts/{$cart}/wallet", ['X-Vani-Cart-Token' => 'sai'])->assertNotFound();
});

it('G28 (Core 0.5.160): ví của giỏ khách đăng nhập nhận Bearer, không cần token giỏ', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload(['code' => 'GIAM10']))->assertSessionHasNoErrors();
    $auth = Customers::auth(Customers::login($this, '0987200001'));
    $cart = $this->getJson('/api/storefront/v1/me/cart', $auth)->assertOk()->json('data.id');
    $this->postJson("/api/storefront/v1/carts/{$cart}/lines", ['variant_id' => $this->s->id, 'quantity' => 1], $auth)->assertOk();

    StorefrontApiContract::assertResponse($this->getJson("/api/storefront/v1/x/vani-coupon-code/carts/{$cart}/wallet", $auth), dirname(__DIR__, 2), '/carts/{cart}/wallet', 'GET')
        ->assertOk()->assertJsonPath('data.0.code', 'GIAM10');
    $this->getJson("/api/storefront/v1/x/vani-coupon-code/carts/{$cart}/wallet")->assertNotFound();
    $this->getJson("/api/storefront/v1/x/vani-coupon-code/carts/{$cart}/wallet", ['Authorization' => 'Bearer sai'])->assertUnauthorized();
});

it('trang giỏ hiện ví voucher; trang sản phẩm chỉ hiện mã có phạm vi chứa sản phẩm', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload(['code' => 'DAM10', 'scope_type' => 'products', 'scope_values' => [$this->s->product_id]]))->assertSessionHasNoErrors();
    $this->post($this->base, couponPayload(['code' => 'TUI10', 'scope_type' => 'products', 'scope_values' => [$this->bag->product_id]]))->assertSessionHasNoErrors();
    auth('staff')->logout();

    $this->post(route('storefront.cart.add'), ['variant_id' => $this->s->id, 'quantity' => 1])->assertRedirect();
    $this->get(route('storefront.cart'))->assertOk()
        ->assertSee('data-vani-coupon-wallet="cart"', false)
        ->assertSee('data-vani-coupon-use="DAM10"', false)
        ->assertDontSee('data-vani-coupon-use="TUI10"', false);

    $this->get(route('storefront.product', 'tui-da'))->assertOk()->assertSee('data-vani-coupon-copy="TUI10"', false)->assertDontSee('DAM10');
    StorefrontApiContract::assertResponse($this->getJson('/api/storefront/v1/x/vani-coupon-code/products/'.$this->bag->product_id), dirname(__DIR__, 2), '/products/{product}', 'GET')
        ->assertJsonPath('data.0.code', 'TUI10')->assertJsonCount(1, 'data');
});

it('mã mẫu: phát mã riêng cho khách chọn (không phát trùng), cả nhóm khách chạy nền; khách thấy mã ở tài khoản và chỉ khách đó dùng được', function () {
    $lan = Customers::account('0912000001');
    $mai = Customers::account('0912000002');
    $vip = Catalog::seed(fn () => CustomerGroup::query()->create(['code' => 'vip', 'name' => 'VIP']));
    app(CustomerSegments::class)->assignGroup($mai->id, $vip->id, 'test');
    manageCoupons($this);
    $this->post($this->base, couponPayload(['kind' => 'template', 'code' => null, 'prefix' => 'chao', 'name' => 'Chào mừng', 'valid_days' => 30, 'public' => false]))->assertSessionHasNoErrors();
    $coupon = Coupon::query()->sole();

    $this->post("{$this->base}/{$coupon->id}/issue", ['target' => 'customers', 'customer_ids' => [$lan->id]])->assertSessionHasNoErrors();
    $this->post("{$this->base}/{$coupon->id}/issue", ['target' => 'customers', 'customer_ids' => [$lan->id]])->assertSessionHasNoErrors();
    Queue::fake();
    $this->post("{$this->base}/{$coupon->id}/issue", ['target' => 'segment', 'group_id' => $vip->id])->assertSessionHasNoErrors();
    Queue::assertPushedOn('bulk', IssueCouponCodes::class, fn (IssueCouponCodes $job): bool => $job->couponId === $coupon->id && $job->groupId === $vip->id);
    app()->call([new IssueCouponCodes($coupon->id, $vip->id, null), 'handle']);

    $vouchers = app(Vouchers::class)->ofPromotion((int) $coupon->promotion_id);
    $lanCode = collect($vouchers)->firstWhere('customerId', $lan->id);
    expect(collect($vouchers)->pluck('customerId')->sort()->values()->all())->toBe([$lan->id, $mai->id])
        ->and($lanCode->code)->toStartWith('CHAO')
        ->and($lanCode->usageLimit)->toBe(1)
        ->and($lanCode->expiresAt)->toBeGreaterThan(now()->addDays(29)->getTimestamp());

    auth('staff')->logout();
    Customers::webLogin($this, '0912000001');
    $this->get('/tai-khoan/ma-giam-gia')->assertOk()->assertSee($lanCode->code);
    StorefrontApiContract::assertResponse($this->getJson('/api/storefront/v1/x/vani-coupon-code/mine', ['Sec-Fetch-Site' => 'same-origin']), dirname(__DIR__, 2), '/mine', 'GET')
        ->assertOk()->assertJsonPath('data.usable.0.code', $lanCode->code)
        // G43: `expires_at` là thời điểm ISO-8601 giờ cửa hàng, `expires_label` là câu để in (trang Blade in cùng câu).
        ->assertJsonPath('data.usable.0.expires_at', StoreClock::iso(now()->setTimestamp($lanCode->expiresAt)))
        ->assertJsonPath('data.usable.0.expires_label', $label = StoreClock::format(now()->setTimestamp($lanCode->expiresAt)));
    $this->get('/tai-khoan/ma-giam-gia')->assertSee('HSD: '.$label);
    $this->post(route('storefront.cart.add'), ['variant_id' => $this->s->id, 'quantity' => 1])->assertRedirect();
    $this->get(route('storefront.cart'))->assertSee('data-vani-coupon-use="'.$lanCode->code.'"', false);
});

it('cache trang: danh sách mã công khai tra một lần cho các trang; nhân viên lưu mã thì trang thấy mã mới ngay', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    manageCoupons($this);
    $this->post($this->base, couponPayload(['code' => 'TUI10', 'scope_type' => 'products', 'scope_values' => [$this->bag->product_id]]))->assertSessionHasNoErrors();
    auth('staff')->logout();
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $couponReads = function (string $slug, bool $sees, string $code): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->get(route('storefront.product', $slug))->assertOk()->assertHeader('X-Vani-Cache', 'MISS');
        $sees ? $response->assertSee('data-vani-coupon-copy="'.$code.'"', false) : $response->assertDontSee('data-vani-coupon-copy="'.$code.'"', false);

        return count(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "plg_coupons"')));
    };

    expect($couponReads('tui-da', true, 'TUI10'))->toBe(1)
        ->and($couponReads($this->s->product->slug, false, 'TUI10'))->toBe(0);

    manageCoupons($this);
    $this->post($this->base, couponPayload(['code' => 'DAM10', 'scope_type' => 'products', 'scope_values' => [$this->s->product_id]]))->assertSessionHasNoErrors();
    auth('staff')->logout();

    expect($couponReads($this->s->product->slug, true, 'DAM10'))->toBe(1);
});

it('tắt cache trang: mã công khai không bị đọc lại để tính hạn cache', function () {
    config(['vanishop.storefront.page_cache.mode' => 'off']);
    manageCoupons($this);
    $this->post($this->base, couponPayload(['scope_type' => 'products', 'scope_values' => [$this->s->product_id]]))->assertSessionHasNoErrors();
    auth('staff')->logout();
    $slug = $this->s->product->slug;
    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get(route('storefront.product', $slug))->assertOk()->assertSee('data-vani-coupon-copy="GIAM10"', false);

    $reads = count(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "plg_coupons"')));
    expect($reads)->toBe(1);
});

it('cache trang: mã hẹn giờ hiện trên trang sản phẩm đúng lúc bắt đầu', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    manageCoupons($this);
    $this->post($this->base, couponPayload(['code' => 'SAP10', 'starts_at' => StoreClock::toInput(now()->addMinutes(10))]))->assertSessionHasNoErrors();
    auth('staff')->logout();
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();

    $this->get(route('storefront.product', 'tui-da'))->assertHeader('X-Vani-Cache', 'MISS')->assertDontSee('SAP10');
    $this->get(route('storefront.product', 'tui-da'))->assertHeader('X-Vani-Cache', 'HIT');

    $this->travel(11)->minutes();
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $this->get(route('storefront.product', 'tui-da'))->assertHeader('X-Vani-Cache', 'MISS')->assertSee('data-vani-coupon-copy="SAP10"', false);
});

it('trang giỏ có ví mã: giỏ, khuyến mãi đang bật, voucher mỗi thứ tra một lần dù tính thử từng mã', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload(['code' => 'GIAM10']))->assertSessionHasNoErrors();
    $this->post($this->base, couponPayload(['code' => 'GIAM20', 'discount_value' => 20]))->assertSessionHasNoErrors();
    auth('staff')->logout();
    $this->post(route('storefront.cart.add'), ['variant_id' => $this->s->id, 'quantity' => 1])->assertRedirect();

    // Khuyến mãi được nhớ theo giây: trang chạy vắt qua hai giây thì đọc lại một lần.
    $this->freezeSecond();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('storefront.cart'))->assertOk()->assertSee('data-vani-coupon-use="GIAM20"', false);
    $queries = QueryLog::queries();
    $count = fn (string $pattern): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match($pattern, $sql)));

    expect($count('/^select \* from "carts" where "public_id"/'))->toBe(1)
        ->and($count('/^select \* from "promotions" where "status"/'))->toBe(1)
        ->and($count('/from "promotion_rules"/'))->toBe(1)
        ->and($count('/from "vouchers"/'))->toBe(1);
});

it('ví mã qua Storefront API (route GET của plugin chạy chỉ đọc): giỏ, khuyến mãi đang bật, voucher mỗi thứ tra một lần dù tính thử từng mã', function () {
    manageCoupons($this);
    foreach (['GIAM10' => 10, 'GIAM20' => 20, 'GIAM30' => 30] as $code => $percent) {
        $this->post($this->base, couponPayload(['code' => $code, 'discount_value' => $percent]))->assertSessionHasNoErrors();
    }
    auth('staff')->logout();
    [$cart, $headers] = apiCart($this, $this->s->id);

    $this->freezeSecond();
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $codes = array_column($this->getJson("/api/storefront/v1/x/vani-coupon-code/carts/{$cart}/wallet", $headers)->assertOk()->json('data'), 'code');
    $queries = QueryLog::queries();
    $count = fn (string $pattern): int => count(array_filter($queries, fn (string $sql): bool => (bool) preg_match($pattern, $sql)));

    expect($codes)->toBe(['GIAM30', 'GIAM20', 'GIAM10'])
        ->and($count('/^select \* from "carts" where "public_id"/'))->toBe(1)
        ->and($count('/^select \* from "promotions" where "status"/'))->toBe(1)
        ->and($count('/from "vouchers"/'))->toBe(1);
});

it('mã giảm phí giao (0.1.13, Core 0.5.194): action free_shipping giảm tối đa; đi cùng một mã sản phẩm, mã phí giao thứ hai bị từ chối; ví có "Đổi sang mã này"', function () {
    config(['vani.shipping-flat-rate.fee' => 30_000]);
    manageCoupons($this);
    $this->post($this->base, couponPayload(['code' => 'GIAM10', 'max_discount' => null]))->assertSessionHasNoErrors();
    $this->post($this->base, couponPayload(['code' => 'FREESHIP', 'name' => 'Miễn phí giao', 'discount_type' => 'shipping', 'discount_value' => null, 'max_discount' => null]))->assertSessionHasNoErrors();
    $this->post($this->base, couponPayload(['code' => 'SHIP15K', 'name' => 'Giảm 15k phí giao', 'discount_type' => 'shipping', 'discount_value' => null, 'max_discount' => 15_000]))->assertSessionHasNoErrors();

    $ship = Coupon::query()->where('code', 'SHIP15K')->sole();
    expect($ship->discount_value)->toBe(0)
        ->and(Promotion::query()->findOrFail($ship->promotion_id)->only(['action_type', 'action_config']))->toBe(['action_type' => 'free_shipping', 'action_config' => ['max_discount' => 15_000]]);
    $this->get($this->base)->assertOk();

    [$cart, $headers] = apiCart($this, $this->s->id); // 300.000đ
    $this->putJson("/api/storefront/v1/carts/{$cart}/vouchers", ['voucher_codes' => ['GIAM10', 'SHIP15K', 'FREESHIP']], $headers)->assertOk()
        ->assertJsonPath('data.voucher_codes', ['GIAM10', 'SHIP15K'])
        ->assertJsonPath('meta.rejected_vouchers', [['code' => 'FREESHIP', 'reason' => 'duplicate_type', 'message' => 'Đơn đã có mã cùng loại với mã FREESHIP (mỗi đơn dùng tối đa một mã giảm giá sản phẩm và một mã giảm phí giao). Bỏ mã đang dùng trước nếu muốn đổi sang mã này.']]);
    $this->postJson("/api/storefront/v1/checkout/{$cart}/quote", Checkout::orderPayload(), $headers)->assertOk()
        ->assertJsonPath('data.shipping_fee.amount', 15_000)
        ->assertJsonPath('data.total.amount', 300_000 - 30_000 + 15_000);

    $wallet = collect($this->getJson("/api/storefront/v1/x/vani-coupon-code/carts/{$cart}/wallet", $headers)->assertOk()->json('data'))->keyBy('code');
    expect($wallet['FREESHIP'])->toMatchArray(['applicable' => true, 'applied' => false, 'replaces' => 'SHIP15K', 'title' => 'Miễn phí giao hàng'])
        ->and($wallet['SHIP15K'])->toMatchArray(['applied' => true, 'replaces' => null, 'title' => 'Giảm phí giao đến 15.000 ₫']);
});

DemoContentContract::define('vani.coupon-code', fn () => app(CouponCodeDemoContent::class), fn () => new FakeDemoStore);

it('danh sách mã: phân trang server 30 dòng, tìm theo mã hoặc tên, giữ bộ lọc khi chuyển trang', function () {
    $now = now();
    DB::table('plg_coupons')->insert(array_map(fn (int $i): array => [
        'kind' => 'shared', 'code' => sprintf('SALE%02d', $i), 'name' => "Mã số {$i}", 'translations' => '{}', 'discount_type' => 'amount', 'discount_value' => 10_000,
        'scope_values' => '[]', 'customer_groups' => '[]', 'created_at' => $now, 'updated_at' => $now,
    ], range(1, 31)));
    DB::table('plg_coupons')->insert(['kind' => 'template', 'prefix' => 'VIP', 'name' => 'Tri ân khách VIP', 'translations' => '{}', 'discount_type' => 'percent', 'discount_value' => 5,
        'scope_values' => '[]', 'customer_groups' => '[]', 'created_at' => $now, 'updated_at' => $now]);
    manageCoupons($this);

    $this->get($this->base)->assertInertia(fn (Assert $page) => $page->has('coupons', 30)->where('pagination.total', 32)->where('pagination.last', 2));
    $this->get("{$this->base}?q=sale&page=2")->assertInertia(fn (Assert $page) => $page->has('coupons', 1)->where('pagination.total', 31)->where('filters.q', 'sale'));
    $this->get("{$this->base}?q=tri ân")->assertInertia(fn (Assert $page) => $page->has('coupons', 1)->where('coupons.0.name', 'Tri ân khách VIP'));
    $this->get("{$this->base}?q=vip")->assertInertia(fn (Assert $page) => $page->where('pagination.total', 1));
});

it('tìm theo mã riêng đã phát (bảng voucher của Core): khớp đầu mã, không phân biệt hoa thường (L101)', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload())->assertSessionHasNoErrors();
    $coupon = Coupon::query()->sole();
    app(Vouchers::class)->create((int) $coupon->promotion_id, 'TRIAN-7KQ2X');

    $this->get("{$this->base}?q=trian-7k")->assertInertia(fn (Assert $page) => $page->has('coupons', 1)->where('coupons.0.id', $coupon->id));
    $this->get("{$this->base}?q=7KQ2X")->assertInertia(fn (Assert $page) => $page->has('coupons', 0));
});

it('danh sách mã: lọc theo trạng thái (đang chạy, sắp chạy, đã kết thúc, tắt) và sắp xếp theo tên (L100)', function () {
    $now = now();
    $row = fn (string $code, bool $active, ?string $starts, ?string $ends): array => [
        'kind' => 'shared', 'code' => $code, 'name' => "Mã {$code}", 'translations' => '{}', 'discount_type' => 'amount', 'discount_value' => 10_000,
        'scope_values' => '[]', 'customer_groups' => '[]', 'active' => $active, 'starts_at' => $starts, 'ends_at' => $ends, 'created_at' => $now, 'updated_at' => $now,
    ];
    DB::table('plg_coupons')->insert([
        $row('CHAY', true, null, null),
        $row('SAP', true, $now->copy()->addDay()->toDateTimeString(), null),
        $row('HET', true, null, $now->copy()->subDay()->toDateTimeString()),
        $row('TAT', false, null, null),
    ]);
    manageCoupons($this);

    foreach (['running' => 'CHAY', 'scheduled' => 'SAP', 'ended' => 'HET', 'off' => 'TAT'] as $state => $code) {
        $this->get("{$this->base}?state={$state}")->assertInertia(fn (Assert $page) => $page->has('coupons', 1)->where('coupons.0.code', $code)->where('coupons.0.state', $state)->where('filters.state', $state));
    }
    $this->get("{$this->base}?state=khac")->assertInertia(fn (Assert $page) => $page->has('coupons', 4)->where('filters.state', ''));
    $this->get("{$this->base}?sort=name&direction=asc")->assertInertia(fn (Assert $page) => $page->where('coupons.0.code', 'CHAY')->where('coupons.3.code', 'TAT')->where('sort.key', 'name'));
});

it('mã theo bộ sưu tập, thương hiệu: đổi slug vẫn áp ở giỏ và vẫn hiện trên trang sản phẩm; ẩn thì ngừng (L76)', function (string $scope) {
    $target = Catalog::seed(function () use ($scope) {
        if ($scope === 'brands') {
            return Brand::query()->findOrFail($this->s->product->brand_id);
        }
        $collection = ProductCollection::query()->create(['slug' => 'he-2026', 'status' => 'active']);
        $collection->products()->attach($this->s->product_id);

        return $collection;
    });
    manageCoupons($this);
    $this->post($this->base, couponPayload(['scope_type' => $scope, 'scope_values' => [$target->id]]))->assertSessionHasNoErrors();
    auth('staff')->logout();
    $offers = fn (): array => $this->getJson('/api/storefront/v1/x/vani-coupon-code/products/'.$this->s->product_id)->assertOk()->json('data.*.code');
    $discount = function (): int {
        [$cart, $headers] = apiCart($this, $this->s->id);

        $this->putJson("/api/storefront/v1/carts/{$cart}/vouchers", ['voucher_codes' => ['GIAM10']], $headers);

        return (int) $this->postJson("/api/storefront/v1/checkout/{$cart}/quote", Checkout::orderPayload(), $headers)->assertOk()->json('data.discount.amount');
    };
    expect($offers())->toBe(['GIAM10'])->and($discount())->toBe(20_000);

    Catalog::seed(fn () => $target->update(['slug' => 'duong-dan-moi']));
    expect($offers())->toBe(['GIAM10'])->and($discount())->toBe(20_000);

    Catalog::seed(fn () => $target->update(['status' => 'hidden']));
    expect($discount())->toBe(0);
})->with(['collections', 'brands']);

it('nâng cấp: mã đã lưu theo slug được chuyển điều kiện sang id (L76)', function () {
    manageCoupons($this);
    $brandId = (int) $this->s->product->brand_id;
    $this->post($this->base, couponPayload(['scope_type' => 'brands', 'scope_values' => [$brandId]]))->assertSessionHasNoErrors();
    $rule = DB::table('promotion_rules')->where('rule_type', 'in_brands');
    $migration = require dirname(__DIR__, 2).'/Database/migrations/2026_12_23_000300_scope_coupons_by_id.php';
    $migration->down();
    $rule->update(['config' => json_encode(['slugs' => ['slug-cu']])]);

    $migration->up();

    expect(json_decode((string) DB::table('promotion_rules')->where('rule_type', 'in_brands')->value('config'), true))->toBe(['brand_ids' => [$brandId]]);
});

/** Bán thêm bằng USD (ADR-061): giao tới Mỹ, size S giá 19,99 $. */
function sellInUsd(mixed $variant): void
{
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);
    Pricing::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$variant->id => [1_999]]);
}

it('tiền tệ của mã: có số tiền mà không chọn thì là tiền tệ cửa hàng, không có số tiền thì là mọi tiền tệ; Core nhận đúng', function (array $data, ?string $expected) {
    sellInUsd($this->s);
    manageCoupons($this);
    $this->post($this->base, couponPayload($data))->assertSessionHasNoErrors();

    expect(Coupon::query()->sole()->currency_code)->toBe($expected)
        ->and(Promotion::query()->sole()->currency_code)->toBe($expected);
})->with([
    'giảm tối đa' => [['max_discount' => 20_000], 'VND'],
    'đơn tối thiểu' => [['max_discount' => null, 'min_subtotal' => 100_000], 'VND'],
    'giảm số tiền' => [['discount_type' => 'amount', 'discount_value' => 10_000], 'VND'],
    'chỉ phần trăm' => [['max_discount' => null], null],
    'chọn USD' => [['discount_type' => 'amount', 'discount_value' => 500, 'currency_code' => 'USD'], 'USD'],
]);

it('từ chối tiền tệ cửa hàng không bán; danh sách và form trả tiền tệ của mã', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload(['currency_code' => 'USD']))->assertSessionHasErrors('currency_code');

    sellInUsd($this->s);
    $this->post($this->base, couponPayload(['currency_code' => 'USD', 'max_discount' => 500]))->assertSessionHasNoErrors();
    $this->get($this->base)->assertInertia(fn (Assert $page) => $page->where('coupons.0.currency', 'USD'));
    $this->get($this->base.'/'.Coupon::query()->sole()->id)->assertInertia(fn (Assert $page) => $page
        ->where('coupon.currency_code', 'USD')->where('currencies', ['VND', 'USD']));
});

it('ví mã và trang sản phẩm chỉ hiện mã dùng được cho tiền tệ khách đang mua, số tiền theo tiền tệ của mã', function () {
    sellInUsd($this->s);
    manageCoupons($this);
    foreach ([
        ['code' => 'BOT10K', 'discount_type' => 'amount', 'discount_value' => 10_000],
        ['code' => 'USD5', 'discount_type' => 'amount', 'discount_value' => 500, 'currency_code' => 'USD'],
        ['code' => 'MOI10', 'discount_value' => 10, 'max_discount' => null],
    ] as $data) {
        $this->post($this->base, couponPayload($data))->assertSessionHasNoErrors();
    }
    auth('staff')->logout();
    [$cart, $headers] = apiCart($this, $this->s->id);
    $wallet = fn (): array => collect($this->getJson("/api/storefront/v1/x/vani-coupon-code/carts/{$cart}/wallet", $headers)->assertOk()->json('data'))->pluck('title', 'code')->all();
    $offers = fn (string $market): array => collect($this->getJson('/api/storefront/v1/x/vani-coupon-code/products/'.$this->s->product_id, ['X-Vani-Market' => $market])->assertOk()->json('data'))->pluck('code')->sort()->values()->all();

    expect($wallet())->toHaveCount(2)->toHaveKeys(['BOT10K', 'MOI10'])
        ->and($offers('vn'))->toBe(['BOT10K', 'MOI10'])
        ->and($offers('intl'))->toBe(['MOI10', 'USD5']);

    $this->putJson("/api/storefront/v1/carts/{$cart}/market", ['country' => 'US'], $headers)->assertOk();
    expect($wallet())->toHaveCount(2)->toHaveKeys(['USD5', 'MOI10'])
        ->and($wallet()['USD5'])->toContain('5,00')->toContain('$');
});

it('nâng cấp: mã đang có nhận tiền tệ cửa hàng, khuyến mãi của Core khớp theo (ADR-061)', function () {
    manageCoupons($this);
    $this->post($this->base, couponPayload(['max_discount' => null]))->assertSessionHasNoErrors();
    expect(Promotion::query()->sole()->currency_code)->toBeNull();
    $migration = require dirname(__DIR__, 2).'/Database/migrations/2026_12_24_000600_add_currency_code_to_plg_coupons.php';
    $migration->down();

    $migration->up();

    expect(Coupon::query()->sole()->currency_code)->toBe('VND')
        ->and(Promotion::query()->sole()->currency_code)->toBe('VND');
});
