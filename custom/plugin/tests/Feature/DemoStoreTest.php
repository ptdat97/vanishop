<?php

use Database\Seeders\Demo\AfterSalesSeeder;
use Database\Seeders\Demo\DemoPassword;
use Database\Seeders\Demo\DemoProducts;
use Database\Seeders\Demo\HomeBlocksSeeder;
use Database\Seeders\Demo\LayoutSeeder;
use Database\Seeders\Demo\MenuSeeder;
use Database\Seeders\Demo\OrderSeeder;
use Database\Seeders\Demo\StaffSeeder;
use Database\Seeders\Demo\TodaySeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\Menus\MenuPresenter;
use Modules\Storefront\Application\Menus\MenuRepository;

/*
| Cửa hàng demo đầy đủ với mọi plugin tuỳ chọn. Phần chỉ có Core và plugin hệ thống: tests/Feature/DemoSeederTest.
*/

beforeEach(function () {
    Storage::fake('public');
    Cache::flush();
});

function optionalDemoUrl(string $code): string
{
    return '/san-pham/'.DB::table('products')->where('product_code', $code)->value('slug');
}

it('DemoSeeder dựng cả cửa hàng, in danh sách xem ở đâu; chạy lại không trùng, chiến dịch hết hạn được làm mới', function () {
    $queue = config('queue.default');
    $this->artisan('db:seed', ['--class' => DemoSeeder::class])->expectsOutputToContain('Set bán một SKU')->expectsOutputToContain(StaffSeeder::OWNER)->assertSuccessful();
    expect(config('queue.default'))->toBe($queue)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    // Khuyến mãi: mã chia sẻ, mã riêng của khách, flash sale có suất, chiến dịch lên lịch, miễn phí giao là khuyến mãi tự động.
    $flashSale = DB::table('plg_pricing_campaigns')->where('template', 'flash_sale')->first();
    $sharedCoupon = DB::table('plg_coupons')->where('code', 'VANIDEMO10')->first();
    $privateCoupon = DB::table('plg_coupons')->where('kind', 'template')->first();
    $customerId = DB::table('customers')->where('email', 'lan.nguyen@example.com')->value('id');
    $this->assertDatabaseHas('price_lists', ['id' => $flashSale->price_list_id, 'managed_by' => 'vani.pricing-campaign']);
    $this->assertDatabaseHas('campaigns', ['id' => $flashSale->campaign_id, 'managed_by' => 'vani.pricing-campaign']);
    $this->assertDatabaseHas('price_quotas', ['price_list_id' => $flashSale->price_list_id, 'scope' => 'list', 'quota_limit' => 10]);
    $this->assertDatabaseHas('promotions', ['id' => $sharedCoupon->promotion_id, 'managed_by' => 'vani.coupon-code']);
    $this->assertDatabaseHas('vouchers', ['promotion_id' => $privateCoupon->promotion_id, 'customer_id' => $customerId, 'usage_limit' => 1]);
    $this->assertDatabaseHas('campaigns', ['code' => 'demo-sale-tet', 'status' => 'active']);
    $this->assertDatabaseHas('promotions', ['action_type' => 'free_shipping', 'requires_voucher' => false]);

    // Nội dung và giao diện.
    expect(DB::table('plg_cms_pages')->where('status', 'published')->count())->toBe(9)
        ->and(DB::table('plg_cms_posts')->count())->toBe(3)
        ->and(DB::table('plg_lookbooks')->count())->toBe(6)
        ->and(DB::table('plg_bundles')->count())->toBe(2)
        ->and(DB::table('plg_size_charts')->where('is_default', true)->count())->toBe(1)
        ->and(DB::table('plg_store_contents_banners')->where('subject_type', 'category')->count())->toBe(3)
        ->and(app(MenuRepository::class)->published('footer_1'))->not->toBeEmpty();
    $layout = app(BuilderEngine::class)->blocks();
    $home = collect($layout)->unique('type')->keyBy('type');
    expect(array_filter(array_column($home['extras_slideshow']['config']['slides'], 'media')))->toHaveCount(3)
        ->and($home['extras_slideshow']['config']['layout'])->toBe('cover')
        ->and(array_filter($home['extras_category_tiles']['config']['tiles'], fn (array $tile): bool => (int) $tile['category'] > 0 && (int) $tile['media'] > 0))->toHaveCount(2)
        ->and(array_filter(array_column($home['extras_story_grid']['config']['stories'], 'media')))->toHaveCount(7)
        ->and(array_column($layout, 'type'))->toBe(['extras_slideshow', 'extras_features', 'lookbook_latest', 'pricing_campaign', 'product_grid', 'extras_category_tiles', 'extras_collection_rail', 'extras_product_tabs', 'extras_product_rail', 'extras_story_grid', 'extras_story_grid', 'cms_latest_posts'])
        ->and($home['extras_collection_rail']['config']['collections'])->toHaveCount(3)
        ->and($home['lookbook_latest']['config']['style'])->toBe('circle')
        ->and($home['extras_product_rail']['config']['source'])->toBe('bestsellers')
        ->and($home['extras_features']['config']['items'])->toHaveCount(4)
        ->and(array_column($home['extras_product_tabs']['config']['tabs'], 'value'))->toBe(['set-do', 'dam', 'ao']);
    $header = app(MenuRepository::class)->published('header');
    $this->seed(HomeBlocksSeeder::class);
    expect(app(BuilderEngine::class)->blocks())->toBe($layout)
        ->and(app(MenuRepository::class)->published('header'))->toBe($header);

    // Menu minh hoạ đủ tính năng; DemoSeeder chạy lại giữ nguyên (ở trên), MenuSeeder dựng lại và đẩy bản cũ vào lịch sử.
    $menus = app(MenuRepository::class);
    $shown = collect(app(MenuPresenter::class)->items('header', 'vi'));
    $mega = $shown->where('display', 'mega')->values();
    $types = [];
    array_walk_recursive($header, function (mixed $value, string|int $key) use (&$types): void {
        if ($key === 'type') {
            $types[$value] = true;
        }
    });
    expect($shown->pluck('label')->all())->toBe(['Hàng mới về', 'Nữ', 'Bộ sưu tập', 'Thương hiệu', 'Khám phá'])
        ->and($mega->map(fn (array $item): int => count($item['banners']))->all())->toBe([2, 3])
        ->and($shown[3]['children'][0]['children'])->not->toBeEmpty()
        ->and(collect($header)->where('enabled', false))->toHaveCount(1)
        ->and(collect($header)->whereNotNull('visible_from'))->toHaveCount(1)
        ->and(array_keys($types))->toEqualCanonicalizing(['category', 'collection', 'brand', 'product', 'route', 'url', 'page', 'article'])
        ->and($menus->state('header')['versions'])->toHaveCount(1)
        ->and(collect($menus->published('mobile'))->contains(fn (array $item): bool => isset($item['image_mobile_media_id'])))->toBeTrue()
        ->and($menus->state('footer_4')['draft'])->not->toBe($menus->published('footer_4'));
    foreach (['footer_1', 'footer_2', 'footer_3', 'footer_4'] as $location) {
        expect($menus->published($location))->not->toBeEmpty()->and($menus->state($location)['published_title'])->toHaveKey('vi');
    }
    $this->seed(MenuSeeder::class);
    expect($menus->state('header')['versions'])->toHaveCount(2)->and($menus->state('header')['versions'][0]['items'])->toBe($header);

    // Lịch sử bán: rải nhiều tuần, đủ trạng thái, COD và chuyển khoản, có giá vốn cho báo cáo lợi nhuận (cả set). Tồn khớp sổ.
    $history = DB::table('orders')->where('note', OrderSeeder::NOTE)->get();
    expect($history->count())->toBeGreaterThan(40)
        ->and($history->pluck('order_status')->unique()->sort()->values()->all())->toBe(['cancelled', 'completed', 'processing'])
        ->and($history->pluck('fulfillment_status')->unique()->all())->toContain('shipped', 'delivered', 'returned_to_sender')
        ->and($history->pluck('payment_status')->unique()->all())->toContain('cod_collected', 'paid', 'voided')
        ->and($history->groupBy(fn (object $order): string => substr($order->placed_at, 0, 10))->count())->toBeGreaterThan(25)
        ->and(DB::table('order_lines')->whereIn('order_id', $history->pluck('id'))->whereNull('meta->unit_cost_at_sale')->count())->toBe(0);
    $this->artisan('vani:inventory:verify')->assertSuccessful();

    // Sau bán: đổi trả đủ trạng thái, set hỏng một món, đổi size trước khi gửi, huỷ bớt, tách kiện, giao lỗi, sao kê COD lệch.
    $afterSales = DB::table('orders')->where('note', AfterSalesSeeder::NOTE)->get();
    $scarf = DB::table('variants')->where('sku', DemoProducts::SINGLE_SKU)->value('id');
    expect($afterSales)->toHaveCount(13)
        ->and(DB::table('return_requests')->where('resolution', 'refund')->pluck('status')->countBy()->all())->toEqual(['requested' => 1, 'in_transit' => 1, 'rejected' => 1, 'resolved' => 3])
        ->and(DB::table('return_requests')->where('resolution', 'exchange')->value('status'))->toBe('resolved')
        ->and((string) DB::table('return_lines')->where('condition', 'partial')->value('damaged_components'))->toContain((string) $scarf)
        ->and(DB::table('orders')->where('source', 'exchange')->count())->toBe(1)
        ->and(DB::table('refunds')->pluck('status')->unique()->count())->toBe(2)
        ->and(DB::table('order_lines')->whereIn('order_id', $afterSales->pluck('id'))->where('cancelled_quantity', '>', 0)->count())->toBe(1)
        ->and(DB::table('shipments')->pluck('status')->all())->toContain('failed_attempt', 'returned')
        ->and(DB::table('reconciliation_entries')->pluck('status')->countBy()->all())->toEqual(['matched' => 3, 'mismatch' => 2])
        ->and(DB::table('stock_receipts')->pluck('status')->sort()->values()->all())->toBe(['cancelled', 'draft', 'received'])
        ->and(DB::table('stock_counts')->pluck('status')->sort()->values()->all())->toBe(['applied', 'counting'])
        ->and(DB::table('staff_users')->pluck('status')->countBy()->all())->toEqual(['active' => 5, 'invited' => 1, 'locked' => 1]);

    // Hôm nay: mỗi đơn một tính năng; luật tự động ghi chú đơn COD lớn; giỏ khách có set.
    $today = DB::table('orders')->where('note', TodaySeeder::NOTE)->get()->keyBy(fn (object $order): string => (string) DB::table('order_lines')->where('order_id', $order->id)->orderBy('id')->value('sku'));
    expect($today)->toHaveCount(9)
        ->and($today['VS-D01-BUT-M']->total_amount)->toBe(968_000)
        ->and($today['VS-A03-WHT-M-COT']->discount_amount)->toBeGreaterThan(0)
        ->and($today['VS-A04-NUD-S']->discount_amount)->toBe(30_000)
        ->and($today['VS-V02-CRM-L']->payment_status)->toBe('unpaid')
        ->and((string) $today['VS-S04-L']->meta)->toContain('0312345678')
        ->and(DB::table('order_events')->where('order_id', $today['VS-D02-TEA-M']->id)->where('type', 'note')->exists())->toBeTrue()
        ->and(DB::table('cart_lines')->join('carts', 'carts.id', '=', 'cart_lines.cart_id')->where('carts.customer_id', $customerId)->where('carts.status', 'active')->count())->toBe(2);

    // Plugin: hoá đơn, chuyển kho, điểm, lượt xem, yêu thích.
    expect(DB::table('plg_einvoice_invoices')->pluck('status')->unique()->sort()->values()->all())->toBe(['issued', 'pending'])
        ->and(DB::table('plg_warehouse_transfers')->pluck('status')->sort()->values()->all())->toBe(['cancelled', 'pending', 'received', 'shipped'])
        ->and(DB::table('plg_loyalty_accounts')->where('customer_id', $customerId)->value('available'))->toBeGreaterThan(500)
        ->and(DB::table('plg_product_views_stats')->count())->toBeGreaterThan(0)
        ->and(DB::table('plg_wishlist_items')->where('customer_id', $customerId)->count())->toBe(4);

    // Đánh giá: đủ trạng thái, có ảnh, có trả lời; khách VIP còn món chờ viết; điểm sao có trên trang sản phẩm.
    expect(DB::table('plg_product_reviews_reviews')->pluck('status')->countBy()->except('published')->sortKeys()->all())->toBe(['hidden' => 1, 'pending' => 2, 'rejected' => 1])
        ->and(DB::table('plg_product_reviews_summaries')->where('count', '>', 0)->count())->toBeGreaterThan(8)
        ->and(DB::table('plg_product_reviews_photos')->count())->toBeGreaterThan(5)
        ->and(DB::table('plg_product_reviews_reviews')->whereNotNull('reply')->count())->toBeGreaterThan(3)
        ->and(DB::table('plg_product_reviews_purchases as p')->leftJoin('plg_product_reviews_reviews as r', 'r.purchase_id', '=', 'p.id')->whereNull('r.id')->where('p.customer_id', $customerId)->count())->toBeGreaterThan(0);
    $this->get(optionalDemoUrl('VS-A02'))->assertOk()->assertSee('data-vani-rating', false)->assertSee('id="vani-reviews"', false);

    // Khách VIP đăng nhập được bằng mật khẩu demo; trang storefront hiển thị được.
    $this->postJson('/api/storefront/v1/auth/login', ['email' => 'lan.nguyen@example.com', 'password' => DemoPassword::LOCAL])->assertOk();
    $this->get('/')->assertOk()->assertSee('Hàng mới về')->assertSee('Set phối sẵn')->assertSee('Giao nhanh 2h')->assertSee('Ưu đãi 3 ngày')->assertSee('data-lookbook-circle', false);
    $this->get('/danh-muc/dam')->assertOk()->assertSee('data-vani-store-contents-banner', false);
    $this->get(optionalDemoUrl('VS-A05'))->assertOk()->assertSee('VANIDEMO30K')->assertSee('Thành phần vải')->assertDontSee('Xưởng may')->assertDontSee('data-vani-free-shipping', false);
    $this->get('/bo-suu-tap/mac-dep-mot-mon')->assertOk()->assertSee('Mặc đẹp một món')->assertSee('Set dạo biển 3 món');
    $this->get('/bo-suu-tap/cong-so-thanh-lich')->assertOk()->assertSeeInOrder(['data-collection-banner', 'Công sở thanh lịch', 'data-vani-listing'], false);
    $this->get('/uu-dai')->assertOk()->assertSee('Flash sale Vani Studio')->assertSee('Hot deal sắp mở');
    $this->get(route('storefront.brands'))->assertOk();
    $this->get(route('storefront.cart'))->assertOk();
    // Dữ liệu cho storefront ngoài: chiến dịch có nội dung (`content_html`, G40).
    $campaigns = collect($this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns')->assertOk()->json('data'));
    expect($campaigns->whereNotNull('content_html')->count())->toBeGreaterThanOrEqual(2);

    $ignored = array_flip(['personal_access_tokens', 'sessions', 'customer_tokens', 'plugin_histories']);
    $counts = fn (): array => array_diff_key(DemoContentContract::rowCounts(), $ignored);
    $before = $counts();
    $this->seed(DemoSeeder::class);
    expect(array_diff_assoc($counts(), $before))->toBe([]);

    // Cửa hàng demo đang dùng trang chủ khác: LayoutSeeder thay lại bố cục, không thêm dữ liệu.
    app(BuilderEngine::class)->save([['type' => 'product_grid', 'config' => ['title' => 'Cũ', 'source' => 'newest', 'limit' => 4]]]);
    $this->seed(LayoutSeeder::class);
    expect(app(BuilderEngine::class)->blocks())->toBe($layout)->and(array_diff_assoc($counts(), $before))->toBe([]);

    // Chạy lại sau khi chiến dịch demo hết hạn / "sắp mở" đã mở → làm mới thời gian, không tạo bản mới.
    $campaignRows = fn (): array => [DB::table('plg_pricing_campaigns')->count(), DB::table('orders')->count(), DB::table('products')->count()];
    $rows = $campaignRows();
    $this->travel(8)->days();
    $this->seed(DemoSeeder::class);
    expect($campaignRows())->toBe($rows)
        ->and(DB::table('plg_pricing_campaigns')->where('template', 'flash_sale')->value('ends_at'))->toBeGreaterThan(now()->utc()->toDateTimeString())
        ->and(DB::table('plg_pricing_campaigns')->where('template', 'hot_deal')->value('starts_at'))->toBeGreaterThan(now()->utc()->toDateTimeString());
    $this->get('/uu-dai')->assertOk()->assertSee('Flash sale Vani Studio');
});
