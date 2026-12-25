<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as Catalog;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as Checkout;
use Modules\Customer\Persistence\Models\CustomerGroup;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Extension\Testing\FakeDemoStore;
use Modules\Extension\Testing\StorefrontApiContract;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Pricing\Application\PriceListService;
use Modules\Pricing\Contracts\Data\PricingContext;
use Modules\Pricing\Contracts\Data\QuotaLine;
use Modules\Pricing\Contracts\PriceQuotas;
use Modules\Pricing\Contracts\PriceResolver;
use Modules\Pricing\Events\PriceChanged;
use Modules\Pricing\Persistence\Models\PriceList;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as Pricing;
use Modules\Promotion\Persistence\Models\Campaign;
use Modules\Shared\Application\PageCache\BatchedPageCacheInvalidator;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;
use Modules\Storefront\Testing\StorefrontBlockContract;
use Plugin\PricingCampaign\Console\SyncCampaignPricesCommand;
use Plugin\PricingCampaign\Database\PricingCampaignDemoContent;
use Plugin\PricingCampaign\Infrastructure\CampaignBlock;
use Plugin\PricingCampaign\Infrastructure\CampaignPresenter;
use Plugin\PricingCampaign\Persistence\PricingCampaign;
use Plugin\PricingCampaign\PricingCampaignServiceProvider;
use Tests\Support\QueryLog;

require_once dirname(__DIR__, 5).'/modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    Catalog::seed(function () {
        $plugins = app(PluginManager::class);
        $plugins->install(PricingCampaignServiceProvider::ID);
        $plugins->enable(PricingCampaignServiceProvider::ID);
    });
    app()->register(PricingCampaignServiceProvider::class);
    app(PluginActivation::class)->flush();
    app(Kernel::class)->registerCommand(app(SyncCampaignPricesCommand::class));
    $this->freezeTime();

    ['s' => $this->s, 'm' => $this->m] = Checkout::store(); // Đầm lụa: S 300.000, M 200.000
    $this->base = '/admin/plugins/vani-pricing-campaign';
    $this->price = fn (mixed $variant): int => app(PriceResolver::class)->forVariants([$variant->id], new PricingContext(now()->getTimestamp()))[$variant->id]->amount->amount;
    $this->payload = fn (array $overrides = [], array $item = []) => array_replace([
        'template' => 'flash_sale', 'name' => 'Flash sale 12.12', 'label' => 'Flash sale', 'badge' => 'Flash sale', 'content' => '', 'badge_style' => 'danger',
        'accent_color' => null, 'banner_media_id' => null, 'show_countdown' => true, 'show_stock' => true, 'priority' => 40, 'customer_group_id' => null,
        'starts_at' => now()->subHour()->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
        'ends_at' => now()->addDay()->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
        'recurrence' => null, 'quota_total' => null, 'per_customer_total' => null, 'status' => 'active',
        'items' => [array_replace(['product_id' => $this->s->product_id, 'strategy' => 'percent', 'value' => 20, 'quota' => 10, 'per_customer' => 2], $item)],
    ], $overrides);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'pricing_campaign.view', 'pricing_campaign.manage', 'media.view'])->create(), 'staff');
});

// R26: chưa có chiến dịch (campaign 0) — khối vẫn dựng và render được.
StorefrontBlockContract::define('vani.pricing-campaign', fn () => app(CampaignBlock::class), config: ['title' => 'Flash sale', 'campaign' => 0, 'limit' => 4]);

it('lưu chiến dịch → bảng giá của plugin (giá từng size từ giá niêm yết), suất theo sản phẩm, Campaign của Core; giá sale có hiệu lực', function () {
    $this->post($this->base, ($this->payload)())->assertSessionHasNoErrors();

    $campaign = PricingCampaign::query()->sole();
    $list = Catalog::seed(fn () => PriceList::query()->findOrFail($campaign->price_list_id));
    expect($list->managed_by)->toBe(PricingCampaignServiceProvider::ID)
        ->and($list->prices()->pluck('amount', 'variant_id')->all())->toBe([$this->s->id => 240_000, $this->m->id => 160_000])
        ->and(($this->price)($this->s))->toBe(240_000)
        ->and(app(PriceQuotas::class)->status($list->id)[0])->scope->toBe('product')->limit->toBe(10)->perCustomerLimit->toBe(2)
        ->and(Campaign::query()->findOrFail($campaign->campaign_id))->managed_by->toBe(PricingCampaignServiceProvider::ID)->status->toBe('active');

    $this->get($this->base)->assertInertia(fn (Assert $page) => $page->component('PricingCampaign::Index')
        ->where('campaigns.0.state', 'running')->where('campaigns.0.items_count', 1));
});

it('từ chối: giảm vượt mức tối đa của cửa hàng (báo ở dòng sản phẩm), đồng giá không thấp hơn giá niêm yết, kết thúc trước bắt đầu, nhân viên chỉ xem', function () {
    $this->post($this->base, ($this->payload)(item: ['value' => 60]))->assertSessionHasErrors('items.0.value');
    $this->post($this->base, ($this->payload)(item: ['strategy' => 'fixed_price', 'value' => 400_000]))->assertSessionHasErrors('items.0.value');
    $this->post($this->base, ($this->payload)(['ends_at' => now()->subDays(2)->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i')]))->assertSessionHasErrors('ends_at');
    expect(PricingCampaign::query()->count())->toBe(0)
        ->and(Catalog::seed(fn () => PriceList::query()->whereNotNull('managed_by')->count()))->toBe(0);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'pricing_campaign.view'])->create(), 'staff');
    $this->post($this->base, ($this->payload)())->assertForbidden();
});

it('giá niêm yết đổi → giá chiến dịch tính lại; xoá chiến dịch gỡ bảng giá và Campaign', function () {
    $this->post($this->base, ($this->payload)())->assertSessionHasNoErrors();
    $campaign = PricingCampaign::query()->sole();

    Catalog::seed(fn () => app(PriceListService::class)->setPrices(PriceList::query()->where('code', 'base')->firstOrFail(), [
        ['variant_id' => $this->s->id, 'amount' => 500_000, 'compare_at_amount' => null],
    ]));
    expect(($this->price)($this->s))->toBe(400_000);

    $this->delete("{$this->base}/{$campaign->id}")->assertRedirect();
    expect(Catalog::seed(fn () => PriceList::query()->whereKey($campaign->price_list_id)->exists()))->toBeFalse()
        ->and(Campaign::query()->whereKey($campaign->campaign_id)->exists())->toBeFalse()
        ->and(($this->price)($this->s))->toBe(500_000);
});

it('mất sự kiện đổi giá niêm yết: vani:pricing-campaign:sync tính lại giá chiến dịch lệch, chiến dịch khớp thì không ghi', function () {
    $this->post($this->base, ($this->payload)())->assertSessionHasNoErrors();
    $lockVersion = fn (): int => (int) DB::table('price_lists')->where('managed_by', PricingCampaignServiceProvider::ID)->value('lock_version');
    $before = $lockVersion();
    $this->artisan('vani:pricing-campaign:sync')->expectsOutputToContain('Đã tính lại giá 0 chiến dịch')->assertSuccessful();
    expect($lockVersion())->toBe($before);

    Event::forget(PriceChanged::class);
    Catalog::seed(fn () => app(PriceListService::class)->setPrices(PriceList::query()->where('code', 'base')->firstOrFail(), [
        ['variant_id' => $this->s->id, 'amount' => 500_000, 'compare_at_amount' => null],
    ]));
    expect(($this->price)($this->s))->toBe(240_000);

    $this->artisan('vani:pricing-campaign:sync')->expectsOutputToContain('Đã tính lại giá 1 chiến dịch')->assertSuccessful();
    expect(($this->price)($this->s))->toBe(400_000);
});

it('vani:pricing-campaign:sync: chiến dịch không tính được giữ giá cũ và báo lý do; chiến dịch đã dừng thì bỏ qua', function () {
    $this->post($this->base, ($this->payload)([], ['strategy' => 'amount', 'value' => 100_000]))->assertSessionHasNoErrors();
    Event::forget(PriceChanged::class);
    Catalog::seed(fn () => app(PriceListService::class)->setPrices(PriceList::query()->where('code', 'base')->firstOrFail(), [
        ['variant_id' => $this->s->id, 'amount' => 150_000, 'compare_at_amount' => null],
    ]));

    $this->artisan('vani:pricing-campaign:sync')->expectsOutputToContain('Flash sale 12.12')->assertFailed();
    // 150.000 − 100.000 vượt trần giảm 50%: bảng giá chiến dịch giữ 200.000, khách mua theo giá niêm yết thấp hơn.
    expect((int) DB::table('prices')->where('price_list_id', PricingCampaign::query()->sole()->price_list_id)->where('variant_id', $this->s->id)->value('amount'))->toBe(200_000);

    PricingCampaign::query()->update(['status' => 'stopped']);
    $this->artisan('vani:pricing-campaign:sync')->assertSuccessful();
});

it('storefront: trang sản phẩm có đếm ngược và suất còn lại, trang Ưu đãi + API + block liệt kê chiến dịch; ngoài khung giờ thì giá về giá thường', function () {
    $this->post($this->base, ($this->payload)())->assertSessionHasNoErrors();
    auth('staff')->logout();
    $pluginDir = dirname(__DIR__, 2);

    $this->get(route('storefront.product', $this->s->product->slug))->assertOk()
        ->assertSeeInOrder(['data-vani-product-details', 'data-slot="vani.storefront.pdp.badges"', 'data-vani-campaign-badge', 'Flash sale · còn 10', 'data-product-price'], false)
        ->assertSee('data-vani-campaign-offer', false)->assertSee('data-vani-countdown', false)->assertSee('Còn 10 suất')->assertSee('Mỗi khách tối đa 2');
    $this->get('/uu-dai')->assertOk()->assertSee('data-vani-campaign=', false)
        ->assertSeeInOrder(['data-vani-campaign-badge', 'Flash sale · còn 10'], false);
    StorefrontApiContract::assertRoutesDocumented($pluginDir);
    StorefrontApiContract::assertResponse($this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns'), $pluginDir, '/campaigns', 'GET')
        ->assertJsonPath('data.0.running', true)->assertJsonPath('data.0.products.0.id', $this->s->product_id);
    StorefrontApiContract::assertResponse($this->getJson("/api/storefront/v1/x/vani-pricing-campaign/products/{$this->s->product_id}"), $pluginDir, '/products/{product}', 'GET')
        ->assertJsonPath('data.remaining', 10)->assertJsonPath('data.per_customer', 2);
    $block = app(CampaignBlock::class)->resolve(['campaign' => '0'], 'vi');
    expect($block['campaign']['label'])->toBe('Flash sale')
        // khai báo trước đúng sản phẩm khối hiện (Core dựng thẻ cả trang một lần)
        ->and(app(CampaignBlock::class)->productIds(['campaign' => '0'], 'vi'))->toBe(array_column($block['campaign']['products'], 'id'));

    // Nền khối theo màu nhấn, chỉ khi chữ trắng đọc được.
    expect($block['band_color'])->toBeNull();
    foreach (['#b91c1c' => '#b91c1c', '#ffd400' => null] as $accent => $band) {
        PricingCampaign::query()->sole()->update(['accent_color' => $accent]);
        app()->forgetScopedInstances(); // sang request mới: chiến dịch đọc lại
        Cache::flush();
        expect(app(CampaignBlock::class)->resolve(['campaign' => '0'], 'vi')['band_color'])->toBe($band);
    }
    PricingCampaign::query()->sole()->update(['accent_color' => null]);
    app()->forgetScopedInstances();
    Cache::flush();

    // Chỉ chạy khung 01:00–02:00 hằng ngày (giờ cửa hàng) → ngoài khung.
    $campaign = PricingCampaign::query()->sole();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'pricing_campaign.view', 'pricing_campaign.manage'])->create(), 'staff');
    $closed = now()->timezone('Asia/Ho_Chi_Minh')->addHours(3)->format('H:00');
    $closedEnd = now()->timezone('Asia/Ho_Chi_Minh')->addHours(4)->format('H:00');
    $this->put("{$this->base}/{$campaign->id}", [...($this->payload)(['recurrence' => [['days' => [1, 2, 3, 4, 5, 6, 7], 'from' => $closed, 'to' => $closedEnd]]]), 'lock_version' => $campaign->lock_version])
        ->assertSessionHasNoErrors();
    expect(($this->price)($this->s))->toBe(300_000)
        ->and($campaign->fresh()->state(now()->getTimestamp()))->toBe('waiting');
});

it('trang Ưu đãi lọc đang chạy / sắp chạy, sắp xếp và render Markdown an toàn', function () {
    $this->post($this->base, ($this->payload)([
        'name' => 'Đang chạy', 'label' => 'Đang chạy',
        'content' => "**Giảm sâu**\n<script>alert(1)</script>",
        'ends_at' => now()->addHours(5)->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
    ]))->assertSessionHasNoErrors();

    $this->post($this->base, ($this->payload)([
        'name' => 'Sắp chạy', 'label' => 'Sắp chạy',
        'starts_at' => now()->addHours(2)->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
        'ends_at' => now()->addHours(6)->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
    ]))->assertSessionHasNoErrors();

    auth('staff')->logout();

    $this->get('/uu-dai')->assertOk()
        ->assertSee('<strong>Giảm sâu</strong>', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('Đang chạy')
        ->assertSee('Sắp chạy');

    $this->get('/uu-dai?status=running')->assertOk()->assertSee('Đang chạy')->assertDontSee('Sắp chạy');
    $this->get('/uu-dai?status=upcoming')->assertOk()->assertSee('Sắp chạy')->assertDontSee('Đang chạy');
    $running = $this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns?status=running&sort=low_stock')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'Đang chạy')->json('data.0');
    // G40 (0.1.15): API trả sẵn HTML an toàn — cùng chuỗi trang Blade in; không có nội dung → null.
    expect($running['content_html'])->toContain('<strong>Giảm sâu</strong>')->not->toContain('<script>');
    $this->get('/uu-dai?status=running')->assertSee($running['content_html'], false);
    expect($this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns?status=upcoming')->json('data.0.content_html'))->toBeNull();
});

it('giữ Markdown nếu nội dung không đổi và trả HTML đã lọc khi biên tập chiến dịch', function () {
    $legacy = '**Giảm sâu**';
    $this->post($this->base, ($this->payload)(['content' => $legacy]))->assertSessionHasNoErrors();
    $campaign = PricingCampaign::query()->sole();
    $url = "{$this->base}/{$campaign->id}";
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('campaign.content', "<p><strong>Giảm sâu</strong></p>\n"));

    $this->put($url, ($this->payload)(['lock_version' => $campaign->lock_version, 'content' => "<p><strong>Giảm sâu</strong></p>\n"]))
        ->assertSessionHasNoErrors();
    expect($campaign->refresh()->text('content', 'vi'))->toBe($legacy);

    $this->put($url, ($this->payload)(['lock_version' => $campaign->lock_version, 'content' => '<h2 onclick="ignored">Giảm thêm</h2>']))
        ->assertSessionHasNoErrors();
    $this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns')->assertOk()
        ->assertJsonPath('data.0.content', 'Giảm thêm')
        ->assertJsonPath('data.0.content_html', '<h2>Giảm thêm</h2>');
});

it('giá thành viên chỉ áp dụng cho khách thuộc nhóm khách hàng đã chọn', function () {
    $group = Catalog::seed(fn () => CustomerGroup::query()->create([
        'code' => 'vip', 'name' => 'VIP',
    ]));

    $this->post($this->base, ($this->payload)([
        'template' => 'member', 'name' => 'Giá VIP', 'customer_group_id' => $group->id,
    ]))->assertSessionHasNoErrors();

    // Khách công khai không thấy giá VIP.
    expect(($this->price)($this->s))->toBe(300_000);

    // Khách thuộc nhóm VIP thấy giá 240.000.
    $memberPrice = app(PriceResolver::class)->forVariants([$this->s->id], new PricingContext(now()->getTimestamp(), customerGroupId: $group->id))[$this->s->id]->amount->amount;
    expect($memberPrice)->toBe(240_000);

    auth('staff')->logout();
    $this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/storefront/v1/x/vani-pricing-campaign/products/{$this->s->product_id}")->assertOk()->assertJsonPath('data', null);
    $this->get(route('storefront.product', $this->s->product->slug))->assertOk()->assertDontSee('data-vani-campaign-offer', false);
});

it('trang sản phẩm hiển thị giá dự kiến của chiến dịch mở gần nhất và giữ giá hiện tại tới giờ bắt đầu', function () {
    foreach ([[4, 100, 30], [2, 20, 25]] as [$hours, $priority, $discount]) {
        $this->post($this->base, ($this->payload)([
            'name' => "Sale sau {$hours} giờ",
            'starts_at' => now()->addHours($hours)->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i'),
            'priority' => $priority,
        ], ['value' => $discount]))->assertSessionHasNoErrors();
    }

    auth('staff')->logout();
    $this->get(route('storefront.product', $this->s->product->slug))->assertOk()
        ->assertDontSee('data-vani-campaign-badge', false)
        ->assertSee('Bắt đầu sau')->assertSee('Giá dự kiến: 150.000 ₫ – 225.000 ₫');
    $this->getJson("/api/storefront/v1/x/vani-pricing-campaign/products/{$this->s->product_id}")->assertOk()
        ->assertJsonPath('data.running', false)->assertJsonPath('data.expected_price', '150.000 ₫ – 225.000 ₫');
    expect(($this->price)($this->s))->toBe(300_000);
});

it('trang sản phẩm báo hết suất khi suất chung đã hết dù suất sản phẩm vẫn còn', function () {
    $this->post($this->base, ($this->payload)(['quota_total' => 1, 'per_customer_total' => 1]))->assertSessionHasNoErrors();
    $campaign = PricingCampaign::query()->sole();
    $code = PriceList::query()->findOrFail($campaign->price_list_id)->code;
    $url = "/api/storefront/v1/x/vani-pricing-campaign/products/{$this->s->product_id}";
    auth('staff')->logout();

    $this->getJson("{$url}?campaign_id={$campaign->id}")->assertOk()
        ->assertJsonPath('data.remaining', 1)->assertJsonPath('data.per_customer', 1);

    DB::transaction(fn () => app(PriceQuotas::class)->consume(9001, null, [new QuotaLine($this->s->id, $this->s->product_id, 1, $code)]));
    app()->forgetInstance(CampaignPresenter::class);

    expect(($this->price)($this->s))->toBe(300_000);
    $this->get(route('storefront.product', $this->s->product->slug))->assertOk()->assertSee('Đã hết suất giá ưu đãi')->assertDontSee('data-vani-campaign-badge', false);
    $this->get('/uu-dai')->assertOk()->assertDontSee('data-vani-campaign-badge', false);
    $this->getJson("{$url}?campaign_id={$campaign->id}")->assertOk()
        ->assertJsonPath('data.remaining', 0)->assertJsonPath('data.sold_percent', 100);
    $this->getJson("{$url}?campaign_id=0")->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation.failed')->assertJsonPath('error.details.0.field', 'campaign_id');
});

it('badge trên thẻ và trang sản phẩm chỉ hiện khi bảng giá chiến dịch đang thắng giá (L79)', function () {
    $this->post($this->base, ($this->payload)(['priority' => 10]))->assertSessionHasNoErrors();

    // Tạo bảng giá sale ưu tiên cao hơn (priority 50) với giá thấp hơn → thẻ sản phẩm dùng bảng giá đó, không hiện badge chiến dịch.
    Catalog::seed(function () {
        $list = PriceList::query()->create([
            'code' => 'higher-sale', 'name' => 'Higher Sale', 'type' => 'sale', 'priority' => 50,
            'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'status' => 'active',
        ]);
        app(PriceListService::class)->setPrices($list, [
            ['variant_id' => $this->s->id, 'amount' => 180_000, 'compare_at_amount' => null],
            ['variant_id' => $this->m->id, 'amount' => 120_000, 'compare_at_amount' => null],
        ]);
    });

    auth('staff')->logout();

    $this->get('/uu-dai')->assertOk()->assertDontSee('data-vani-campaign-badge', false);
    $this->get(route('storefront.product', $this->s->product->slug))->assertOk()->assertDontSee('data-vani-campaign-badge', false);
});

it('cache trang: chiến dịch đang bật tra một lần cho các trang; sửa chiến dịch thì trang thấy ngay', function () {
    config(['vanishop.storefront.page_cache.mode' => 'app']);
    Cache::put(BatchedPageCacheInvalidator::PROCESSED_AT_KEY, now()->getTimestamp(), 3600);
    $this->post($this->base, ($this->payload)())->assertSessionHasNoErrors();
    auth('staff')->logout();
    $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    $campaignReads = function (Closure $request): int {
        app()->forgetInstance(CampaignPresenter::class); // production: mỗi request một instance
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();

        return count(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "plg_pricing_campaigns"')));
    };
    $page = route('storefront.product', $this->s->product->slug);

    expect($campaignReads(fn () => $this->get($page)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Flash sale · còn 10')))->toBe(1)
        ->and($campaignReads(fn () => $this->get('/uu-dai')->assertOk()->assertSee('Flash sale · còn 10')))->toBe(0);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'pricing_campaign.view', 'pricing_campaign.manage', 'media.view'])->create(), 'staff');
    $campaign = PricingCampaign::query()->sole();
    $this->put("{$this->base}/{$campaign->id}", ($this->payload)(['label' => 'Giờ vàng', 'badge' => 'Giờ vàng', 'lock_version' => $campaign->lock_version]))->assertSessionHasNoErrors();
    auth('staff')->logout();
    app()->forgetInstance(CampaignPresenter::class); // production: mỗi request một instance

    $this->get($page)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('Giờ vàng · còn 10');
});

it('/uu-dai: thẻ, suất và giá của mọi chiến dịch nạp một lượt, thêm chiến dịch không thêm truy vấn', function () {
    $add = function (string $name, int $priority) {
        $product = Catalog::product($this->s->product->brand_id, ['name' => "Đầm {$name}"]);
        [$variant] = Pricing::variants($product, ['S']);
        Catalog::seed(fn () => app(PriceListService::class)->setPrices(PriceList::query()->where('code', 'base')->sole(), [['variant_id' => $variant->id, 'amount' => 500_000, 'compare_at_amount' => null]]));
        $this->post($this->base, ($this->payload)(['name' => $name, 'label' => $name, 'priority' => $priority], ['product_id' => $product->id]))->assertSessionHasNoErrors();
    };
    $products = function (): array {
        app()->forgetInstance(CampaignPresenter::class); // production: mỗi request một instance
        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = $this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns')->assertOk()->json('data');
        $this->queries = QueryLog::queries();

        return array_column(array_map(fn (array $campaign): array => [$campaign['label'], array_column($campaign['products'], 'name')], $data), 1, 0);
    };
    $add('Một', 30);
    $add('Hai', 20);
    $products();
    expect($products())->toBe(['Một' => ['Đầm Một'], 'Hai' => ['Đầm Hai']]);
    $before = count($this->queries);
    $add('Ba', 10);
    $products();

    expect($products())->toBe(['Một' => ['Đầm Một'], 'Hai' => ['Đầm Hai'], 'Ba' => ['Đầm Ba']])
        ->and(count($this->queries))->toBeLessThanOrEqual($before)
        ->and(array_filter($this->queries, fn (string $sql): bool => str_contains($sql, 'from "price_quotas"')))->toHaveCount(1)
        ->and(array_filter($this->queries, fn (string $sql): bool => str_contains($sql, '"managed_by" = ?')))->toHaveCount(count(array_filter($this->queries, fn (string $sql): bool => str_contains($sql, 'from "plg_pricing_campaigns"'))));
});

DemoContentContract::define('vani.pricing-campaign', fn () => app(PricingCampaignDemoContent::class), fn () => new FakeDemoStore(products: ['VS-1' => test()->s->product_id]));

it('danh sách chiến dịch: phân trang server, tìm theo tên', function () {
    $now = now();
    DB::table('plg_pricing_campaigns')->insert(array_map(fn (int $i): array => [
        'name' => "Flash sale {$i}", 'translations' => '{}', 'starts_at' => $now, 'ends_at' => $now->copy()->addDay(), 'created_at' => $now, 'updated_at' => $now,
    ], range(1, 31)));
    DB::table('plg_pricing_campaigns')->insert(['name' => 'Tri ân thành viên', 'translations' => '{}', 'starts_at' => $now, 'ends_at' => $now->copy()->addDay(), 'created_at' => $now, 'updated_at' => $now]);

    $this->get($this->base)->assertInertia(fn (Assert $page) => $page->has('campaigns', 30)->where('pagination.total', 32));
    $this->get("{$this->base}?page=2")->assertInertia(fn (Assert $page) => $page->has('campaigns', 2)->where('pagination.current', 2));
    $this->get("{$this->base}?q=tri ân")->assertInertia(fn (Assert $page) => $page->has('campaigns', 1)->where('campaigns.0.name', 'Tri ân thành viên'));
});

it('danh sách chiến dịch tra suất của cả trang trong một truy vấn (L103)', function () {
    $this->post($this->base, ($this->payload)(['name' => 'Flash sale A', 'quota_total' => 50]))->assertSessionHasNoErrors();
    $this->post($this->base, ($this->payload)(['name' => 'Flash sale B', 'quota_total' => 20]))->assertSessionHasNoErrors();
    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->get($this->base)->assertInertia(fn (Assert $page) => $page->has('campaigns', 2)
        ->where('campaigns.0.name', 'Flash sale B')->where('campaigns.0.quota', 20)->where('campaigns.0.sold', 0)
        ->where('campaigns.1.quota', 50));
    expect(array_filter(QueryLog::queries(), fn (string $sql): bool => str_contains($sql, 'from "price_quotas"')))->toHaveCount(1);
});

it('danh sách chiến dịch: lọc theo trạng thái và sắp xếp theo tên (L100)', function () {
    $now = now();
    $row = fn (string $name, string $status, Carbon $starts, Carbon $ends): array => [
        'name' => $name, 'translations' => '{}', 'status' => $status, 'starts_at' => $starts, 'ends_at' => $ends, 'created_at' => $now, 'updated_at' => $now,
    ];
    DB::table('plg_pricing_campaigns')->insert([
        $row('Chạy', 'active', $now->copy()->subHour(), $now->copy()->addDay()),
        $row('Sắp', 'active', $now->copy()->addDay(), $now->copy()->addDays(2)),
        $row('Hết', 'active', $now->copy()->subDays(2), $now->copy()->subDay()),
        $row('Nháp', 'draft', $now->copy()->subHour(), $now->copy()->addDay()),
        $row('Dừng', 'stopped', $now->copy()->subHour(), $now->copy()->addDay()),
    ]);

    foreach (['running' => 'Chạy', 'scheduled' => 'Sắp', 'ended' => 'Hết', 'draft' => 'Nháp', 'stopped' => 'Dừng'] as $state => $name) {
        $this->get("{$this->base}?state={$state}")->assertInertia(fn (Assert $page) => $page->has('campaigns', 1)->where('campaigns.0.name', $name)->where('campaigns.0.state', $state));
    }
    $this->get("{$this->base}?sort=name&direction=asc")->assertInertia(fn (Assert $page) => $page->where('campaigns.0.name', 'Chạy')->where('campaigns.4.name', 'Sắp'));
});

it('khách xem bằng tiền tệ khác tiền tệ cửa hàng: không hiện chiến dịch vì giá chiến dịch không áp (ADR-061)', function () {
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);
    Pricing::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [1_999]]);
    $this->post($this->base, ($this->payload)())->assertSessionHasNoErrors();
    $campaigns = function (string $market): array {
        app()->forgetInstance(CampaignPresenter::class); // production: mỗi request một instance

        return $this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns', ['X-Vani-Market' => $market])->assertOk()->json('data');
    };
    $page = function (string $country): string {
        app()->forgetInstance(CampaignPresenter::class);

        return $this->withUnencryptedCookies(['vani_ship_to' => $country])->get('/san-pham/'.$this->s->product->slug)->assertOk()->getContent();
    };

    expect($campaigns('vn'))->toHaveCount(1)
        ->and($campaigns('intl'))->toBe([])
        ->and($page('VN'))->toContain('240.000 ₫')->toContain('data-vani-campaign')
        ->and($page('US'))->toContain('19,99 $')->not->toContain('240.000 ₫')->not->toContain('data-vani-campaign=');
});
