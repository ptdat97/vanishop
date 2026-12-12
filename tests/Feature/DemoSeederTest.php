<?php

use Database\Seeders\Demo\AfterSalesSeeder;
use Database\Seeders\Demo\CatalogSeeder;
use Database\Seeders\Demo\DemoCatalog;
use Database\Seeders\Demo\DemoPassword;
use Database\Seeders\Demo\HomeBlocksSeeder;
use Database\Seeders\Demo\PhotoLibrary;
use Database\Seeders\Demo\StoreSeeder;
use Database\Seeders\Demo\VariantShowcaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Storefront\Application\Builder\BuilderEngine;
use Modules\Storefront\Application\Menus\MenuRepository;

/*
| Dữ liệu demo toàn dự án (database/seeders/DemoSeeder — gộp từ plugin vani.demo-catalog cũ, 2026-11-05).
*/

/** Ảnh JPEG nhỏ, màu khác nhau để checksum khác nhau. */
function demoSeedPhoto(string $directory, string $name, int $seed, int $width = 60): void
{
    $image = imagecreatetruecolor($width, (int) ($width * 1.5));
    imagefill($image, 0, 0, imagecolorallocate($image, $seed % 255, ($seed * 7) % 255, ($seed * 13) % 255));
    imagejpeg($image, $directory.'/'.$name, 90);
    imagedestroy($image);
}

beforeEach(function () {
    Storage::fake('public');
    Cache::flush();
    $this->source = storage_path('framework/testing/demo-photos-'.uniqid());
    File::ensureDirectoryExists($this->source);
    // Bộ 1: VNQ06582/06585/06590 (cùng bộ đồ) + bản tải lại của 06582 (lớn hơn → được giữ). Bộ 2: _DSC6767.
    demoSeedPhoto($this->source, '_1773800497VNQ06582 copy_1.jpg', 1);
    demoSeedPhoto($this->source, 'vnq06582-copy-1773800503.jpg', 2, 90);
    demoSeedPhoto($this->source, '_1773800496VNQ06585 copy_1.jpg', 3);
    demoSeedPhoto($this->source, '_1773800497VNQ06590 copy_1.jpg', 4);
    demoSeedPhoto($this->source, '_DSC6767.jpg', 5);
    File::put($this->source.'/ghi-chu.txt', 'không phải ảnh');
    config(['vanishop.demo.images' => $this->source]);
});

afterEach(fn () => File::deleteDirectory($this->source));

it('gom ảnh: chuẩn hoá tên, bỏ ảnh tải lại (giữ bản lớn), nhóm theo số khung liền nhau; thư mục không có → báo lỗi', function () {
    expect(PhotoLibrary::normalize('_1773799834VNQ07102 copy_1.jpg'))->toBe('vnq07102')
        ->and(PhotoLibrary::normalize('dtt_9853-1776220866.jpg'))->toBe('dtt9853')
        ->and(PhotoLibrary::normalize('_1772166247_DSC7352_1.jpg'))->toBe('dsc7352');

    $groups = app(PhotoLibrary::class)->groups($this->source);
    expect(array_column($groups, 'key'))->toBe(['dsc6767', 'vnq6582'])
        ->and(array_map('basename', $groups[1]['files']))->toBe(['vnq06582-copy-1773800503.jpg', '_1773800496VNQ06585 copy_1.jpg', '_1773800497VNQ06590 copy_1.jpg'])
        ->and(fn () => app(PhotoLibrary::class)->groups('/khong/co/thu-muc'))->toThrow(InvalidArgumentException::class);
});

it('bộ ảnh đi kèm: 56 ảnh đã thu về ≤ 1600px → 25 sản phẩm', function () {
    $source = base_path('database/seeders/Demo/photos');
    $groups = app(PhotoLibrary::class)->groups($source);

    expect($groups)->toHaveCount(25)
        ->and(array_sum(array_map(fn (array $group): int => count($group['files']), $groups)))->toBe(56)
        ->and(collect($groups)->firstWhere('key', 'vnq5143')['files'])->toHaveCount(4)
        ->and(max(array_map(fn (string $file): int => max(array_slice(getimagesize($file) ?: [0, 0], 0, 2)), glob($source.'/*.jpg') ?: [])))->toBeLessThanOrEqual(1600);
});

it('seed catalog khôi phục ảnh chung còn thiếu, giữ ảnh đã chọn và dùng lại tệp có sẵn', function () {
    demoSeedPhoto($this->source, '_DSC6767.jpg', 5, 1400);
    $this->seed(StoreSeeder::class);
    $this->seed(CatalogSeeder::class);
    $products = Product::query()->where('product_code', 'like', 'VS-%')->with('commonImages', 'variants.gallery')->orderBy('id')->get();
    expect($products)->toHaveCount(2)
        ->and($products->map(fn (Product $product): int => $product->commonImages->count())->all())->toBe([1, 3])
        ->and($products->flatMap->variants->flatMap->gallery)->toBeEmpty();

    [$single, $series] = $products->all();
    $original = $single->commonImages()->with('media')->sole()->media;
    expect([$original->width, $original->height])->toBe([1400, 2100])
        ->and($original->checksum)->toBe(hash_file('sha256', $this->source.'/_DSC6767.jpg'));
    $expected = $series->commonImages->pluck('media_id')->all();
    $series->commonImages()->delete();
    $single->commonImages()->update(['media_id' => $expected[0]]);
    $mediaCount = DB::table('media')->count();
    $this->seed(CatalogSeeder::class);

    expect($series->commonImages()->pluck('media_id')->all())->toBe($expected)
        ->and($single->commonImages()->pluck('media_id')->all())->toBe([$expected[0]])
        ->and(DB::table('media')->count())->toBe($mediaCount);

    $this->get('/san-pham/'.$series->slug)->assertOk()->assertSee('data-gallery-main', false);
});

it('DemoSeeder dựng cả cửa hàng (catalog có ảnh, kho, nội dung, trang chủ, menu, đơn nhiều trạng thái); chạy lại không trùng', function () {
    $this->seed(DemoSeeder::class);

    $product = DB::table('products')->where('product_code', 'VS-VNQ6582')->first();
    $counts = fn (): array => [
        'products' => DB::table('products')->count(), 'media' => DB::table('mediables')->where('role', 'gallery')->count(),
        'locations' => DB::table('locations')->count(), 'orders' => DB::table('orders')->count(), 'posts' => DB::table('plg_cms_posts')->count(),
        'lookbooks' => DB::table('plg_lookbooks')->count(), 'collections' => DB::table('collections')->count(), 'promotions' => DB::table('promotions')->count(),
        'attribute_values' => DB::table('product_attribute_values')->count(), 'links' => DB::table('product_link_group_items')->count(), 'price_rows' => DB::table('prices')->count(),
        'staff' => DB::table('staff_users')->count(), 'customer_notes' => DB::table('customer_notes')->count(), 'addresses' => DB::table('customer_addresses')->count(),
        'returns' => DB::table('return_requests')->count(), 'refunds' => DB::table('refunds')->count(), 'reconciliations' => DB::table('reconciliation_entries')->count(),
        'receipts' => DB::table('stock_receipts')->count(), 'stock_counts' => DB::table('stock_counts')->count(), 'incoming' => DB::table('incoming_stock')->count(), 'campaigns' => DB::table('campaigns')->count(),
        'pricing_campaigns' => DB::table('plg_pricing_campaigns')->count(), 'coupons' => DB::table('plg_coupons')->count(), 'vouchers' => DB::table('vouchers')->count(),
    ];

    // Catalog: danh mục con của "Nữ" theo tên + "Hàng mới về", ảnh, giá, sale, bộ sưu tập, tồn ở kho online + cửa hàng.
    expect($product)->not->toBeNull()
        ->and(DB::table('categories')->where('id', $product->primary_category_id)->value('slug'))->toBe('ao') // nhóm ảnh thứ hai → "Áo sơ mi lụa cổ đức"
        ->and(DB::table('category_product')->where('product_id', $product->id)->count())->toBe(2)
        ->and(DB::table('variants')->where('product_id', $product->id)->count())->toBe(3)
        ->and(DB::table('media')->max('width'))->toBeLessThanOrEqual(1600)
        ->and(DB::table('prices')->join('price_lists', 'price_lists.id', '=', 'prices.price_list_id')->where('price_lists.type', 'base')->count())->toBe(6 + 8 + 11) // 2 sản phẩm × 3 size + minh hoạ bộ chọn: 2 màu × 4 size, ba trục 2 × 3 × 2 − 1
        ->and(DB::table('locations')->pluck('code')->sort()->values()->all())->toBe(['CH-Q1', 'KHO-CHINH'])
        ->and(DB::table('stock_levels')->count())->toBe(12 + 8 + 11)
        ->and(DB::table('collections')->count())->toBeGreaterThan(0)
        ->and(DB::table('promotions')->whereNull('managed_by')->count())->toBe(6)
        // Miễn phí giao theo ngưỡng là khuyến mãi tự động (thay `free_over` của phí giao cố định — Core 0.5.193).
        ->and(DB::table('promotions')->where('action_type', 'free_shipping')->where('requires_voucher', false)->exists())->toBeTrue();
    expect(Product::query()->whereHas('commonImages')->count())->toBe(DB::table('products')->count());

    $flashSale = DB::table('plg_pricing_campaigns')->where('template', 'flash_sale')->first();
    $sharedCoupon = DB::table('plg_coupons')->where('code', 'VANIDEMO10')->first();
    $privateCoupon = DB::table('plg_coupons')->where('kind', 'template')->first();
    $customerId = DB::table('customers')->where('email', 'lan.nguyen@example.com')->value('id');
    expect($flashSale)->not->toBeNull()
        ->and($sharedCoupon)->not->toBeNull()
        ->and($privateCoupon)->not->toBeNull()
        ->and($customerId)->not->toBeNull();

    $this->assertDatabaseHas('price_lists', ['id' => $flashSale->price_list_id, 'managed_by' => 'vani.pricing-campaign']);
    $this->assertDatabaseHas('campaigns', ['id' => $flashSale->campaign_id, 'managed_by' => 'vani.pricing-campaign']);
    $this->assertDatabaseHas('price_quotas', ['price_list_id' => $flashSale->price_list_id, 'scope' => 'list', 'quota_limit' => 10]);
    $this->assertDatabaseHas('promotions', ['id' => $sharedCoupon->promotion_id, 'managed_by' => 'vani.coupon-code']);
    $this->assertDatabaseHas('vouchers', ['promotion_id' => $sharedCoupon->promotion_id, 'code' => 'VANIDEMO10']);
    $this->assertDatabaseHas('vouchers', ['promotion_id' => $privateCoupon->promotion_id, 'customer_id' => $customerId, 'usage_limit' => 1]);

    // Nội dung (plugin bật sẵn), giao diện.
    expect(DB::table('plg_cms_pages')->where('status', 'published')->count())->toBe(4)
        ->and(DB::table('plg_cms_posts')->count())->toBe(3)
        ->and(DB::table('plg_lookbooks')->count())->toBeGreaterThan(0)
        ->and(DB::table('plg_size_charts')->where('is_default', true)->count())->toBe(1)
        ->and(DB::table('plg_store_contents_banners')->where('subject_type', 'category')->count())->toBeGreaterThan(0)
        ->and(app(BuilderEngine::class)->blocks())->not->toBeEmpty()
        ->and(app(MenuRepository::class)->published('header'))->not->toBeEmpty()
        ->and(app(MenuRepository::class)->published('footer_1'))->not->toBeEmpty();

    $home = collect(app(BuilderEngine::class)->blocks())->keyBy('type');
    expect(array_values(array_filter(array_column($home['extras_slideshow']['config']['slides'], 'media'))))->toBe(DemoCatalog::covers(3))
        ->and($home['extras_banner_grid']['config']['cells'])->toHaveCount(3)
        ->and($home['extras_features']['config']['items'])->toHaveCount(4)
        ->and(array_column($home['extras_product_tabs']['config']['tabs'], 'value'))->toBe(['dam', 'ao', 'chan-vay']);
    $header = app(MenuRepository::class)->published('header');
    $this->seed(HomeBlocksSeeder::class);
    expect(collect(app(BuilderEngine::class)->blocks())->keyBy('type')->all())->toBe($home->all())
        ->and(app(MenuRepository::class)->published('header'))->toBe($header);

    // Đơn đi đúng luồng: cần xác nhận (COD mặc định chờ nhân viên — ADR-046), đang xử lý, đang giao, đã giao (COD đã thu),
    // hoàn tất, đã huỷ; tồn khớp sổ biến động.
    $orders = DB::table('orders')->where('note', '[demo] Đơn mẫu')->get();
    expect($orders)->toHaveCount(12)
        ->and($orders->pluck('order_status')->unique()->sort()->values()->all())->toBe(['cancelled', 'completed', 'pending', 'processing'])
        ->and($orders->where('payment_status', 'cod_collected')->count())->toBeGreaterThan(0)
        ->and($orders->whereIn('fulfillment_status', ['shipped'])->count())->toBeGreaterThan(0);
    $this->artisan('vani:inventory:verify')->assertSuccessful();

    // Nghiệp vụ Core: đổi trả đủ trạng thái, hoàn tiền xong và chờ chuyển, huỷ bớt món, tách kiện, giao lỗi, sao kê COD lệch, kho, CRM, nhân viên.
    $afterSales = DB::table('orders')->where('note', AfterSalesSeeder::NOTE)->get();
    expect($afterSales)->toHaveCount(11)
        ->and(DB::table('return_requests')->where('resolution', 'refund')->pluck('status')->sort()->values()->all())->toBe(['in_transit', 'rejected', 'requested', 'resolved', 'resolved'])
        ->and(DB::table('return_requests')->where('resolution', 'exchange')->value('status'))->toBe('resolved')
        ->and(DB::table('orders')->where('source', 'exchange')->count())->toBe(1)
        ->and(DB::table('refunds')->pluck('status')->unique()->count())->toBe(2)
        ->and(DB::table('order_lines')->whereIn('order_id', $afterSales->pluck('id'))->where('cancelled_quantity', '>', 0)->count())->toBe(1)
        ->and(DB::table('shipments')->where('status', '!=', 'cancelled')->select('order_id')->groupBy('order_id')->havingRaw('count(*) > 1')->get())->toHaveCount(1)
        ->and(DB::table('shipments')->pluck('status')->all())->toContain('failed_attempt', 'returned')
        ->and(DB::table('promotion_usages')->count())->toBeGreaterThan(0)
        ->and($afterSales->whereNotNull('assignee_id')->count())->toBe(5)
        ->and(DB::table('reconciliation_entries')->pluck('status')->countBy()->all())->toEqual(['matched' => 3, 'mismatch' => 2])
        ->and(DB::table('stock_receipts')->pluck('status')->sort()->values()->all())->toBe(['cancelled', 'draft', 'received'])
        ->and(DB::table('stock_counts')->pluck('status')->sort()->values()->all())->toBe(['applied', 'counting'])
        ->and(DB::table('staff_users')->pluck('status')->countBy()->all())->toEqual(['active' => 4, 'invited' => 1, 'locked' => 1])
        ->and(DB::table('campaigns')->where('code', 'demo-sale-tet')->value('status'))->toBe('active')
        ->and(DB::table('product_attribute_values')->where('product_id', $product->id)->count())->toBeGreaterThanOrEqual(6);

    // Khách VIP đăng nhập được bằng mật khẩu demo.
    $this->postJson('/api/storefront/v1/auth/login', ['email' => 'lan.nguyen@example.com', 'password' => DemoPassword::LOCAL])->assertOk();

    // Storefront hiển thị được.
    $this->get('/')->assertOk()->assertSee('Hàng mới về')->assertSee('Thu Đông 2026')->assertSee('Giao nhanh 2h');
    $this->get('/danh-muc/dam')->assertOk()->assertSee('data-vani-store-contents-banner', false);
    $this->get('/san-pham/'.$product->slug)->assertOk()->assertSee('VANIDEMO30K')->assertSee('Thành phần vải')->assertDontSee('Xưởng may');
    $this->get('/bo-suu-tap/mac-dep-mot-mon')->assertOk()->assertSee('Mặc đẹp một món');
    $this->get('/uu-dai')->assertOk()->assertSee('Flash sale Vani Studio')->assertSee('Hot deal sắp mở');
    $this->get('/bo-suu-tap/thu-dong-2026')->assertOk()
        ->assertSeeInOrder(['data-collection-banner', 'Thu Đông 2026', 'Len, dạ và lụa cho mùa se lạnh.', 'data-vani-listing'], false);
    $this->get(route('storefront.brands'))->assertOk();
    $this->get(route('storefront.cart'))->assertOk();

    // Dữ liệu cho storefront ngoài: chiến dịch có nội dung (`content_html`, G40). Dòng ngưỡng miễn phí giao ở trang sản phẩm
    // (G20) bỏ từ Core 0.5.193 — ngưỡng là điều kiện khuyến mãi, thanh tiến độ ở giỏ/thanh toán (vani.promotion-rules).
    $campaigns = collect($this->getJson('/api/storefront/v1/x/vani-pricing-campaign/campaigns')->assertOk()->json('data'));
    expect($campaigns->whereNotNull('content_html')->count())->toBeGreaterThanOrEqual(2);
    $this->get('/san-pham/'.$product->slug)->assertOk()->assertDontSee('data-vani-free-shipping', false);

    $before = $counts();
    $this->seed(DemoSeeder::class);
    expect($counts())->toBe($before);

    // Chạy lại sau khi chiến dịch demo hết hạn / "sắp mở" đã mở → làm mới thời gian, không tạo bản mới.
    $this->travel(8)->days();
    $this->seed(DemoSeeder::class);
    expect($counts())->toBe($before)
        ->and(DB::table('plg_pricing_campaigns')->where('template', 'flash_sale')->value('ends_at'))->toBeGreaterThan(now()->utc()->toDateTimeString())
        ->and(DB::table('plg_pricing_campaigns')->where('template', 'hot_deal')->value('starts_at'))->toBeGreaterThan(now()->utc()->toDateTimeString());
    $this->get('/uu-dai')->assertOk()->assertSee('Flash sale Vani Studio');
});

it('sản phẩm minh hoạ bộ chọn: mỗi màu một bộ ảnh, Đen/M hết hàng, Be/S sắp hết, Xanh navy/XL ngừng bán, XL giá cao hơn; chạy lại không trùng', function () {
    demoSeedPhoto($this->source, 'IMG_5804.jpg', 6); // nhóm ảnh thứ ba → màu thứ ba
    $this->seed(StoreSeeder::class);
    $this->seed(VariantShowcaseSeeder::class);

    $html = $this->get('/san-pham/'.VariantShowcaseSeeder::SLUG)->assertOk()->getContent();
    preg_match('#<script type="application/json" data-variant-state>(.*?)</script>#s', $html, $match);
    $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    $variants = collect($state['variants'])->keyBy(fn (array $variant): string => Str::after($variant['sku'], VariantShowcaseSeeder::PRODUCT_CODE.'-'));

    expect(array_column($state['options'][0]['values'], 'code'))->toBe(['BLK', 'BEI', 'NAV'])
        ->and(array_column($state['options'][1]['values'], 'code'))->toBe(['S', 'M', 'L', 'XL'])
        ->and($variants->keys()->sort()->values()->all())->not->toContain('NAV-XL')
        ->and($variants->count())->toBe(11)
        ->and($variants['BLK-M']['availability'])->toBe('out_of_stock')
        ->and($variants['BLK-M']['purchasable'])->toBeFalse()
        ->and($variants['BEI-S']['availability'])->toBe('low_stock')
        ->and($variants['BLK-L']['availability'])->toBe('in_stock')
        ->and($variants['BLK-XL']['price_html'])->toContain('740.000')
        ->and($variants['BLK-L']['price_html'])->toContain('690.000')
        ->and($state['common_images'])->not->toBe([])
        ->and($variants['BLK-S']['images'])->not->toBe([])
        ->and($variants['BLK-S']['images'])->toBe($variants['BLK-XL']['images'])
        ->and(array_intersect($variants['BLK-S']['images'], $variants['BEI-S']['images']))->toBe([])
        ->and(array_intersect($variants['BEI-S']['images'], $variants['NAV-S']['images']))->toBe([]);

    $rows = fn (): array => [DB::table('variants')->count(), DB::table('prices')->count(), DB::table('stock_levels')->count(), DB::table('mediables')->count()];
    $before = $rows();
    $this->seed(VariantShowcaseSeeder::class);
    expect($rows())->toBe($before)
        ->and(DB::table('variants')->where('sku', VariantShowcaseSeeder::PRODUCT_CODE.'-NAV-XL')->value('status'))->toBe('inactive');

    // Đổi mã sản phẩm demo trong Admin rồi chạy lại seed: không tạo lại (trùng slug), không sửa sản phẩm đã chỉnh.
    DB::table('products')->where('product_code', VariantShowcaseSeeder::PRODUCT_CODE)->update(['product_code' => 'VS-BO-CHON']);
    $products = DB::table('products')->count();
    $this->seed(VariantShowcaseSeeder::class);
    expect(DB::table('products')->count())->toBe($products)
        ->and(DB::table('products')->where('slug', VariantShowcaseSeeder::SLUG)->value('product_code'))->toBe('VS-BO-CHON');
});

it('sản phẩm minh hoạ ba trục: Màu × Size × Chất liệu (danh sách thả xuống), thiếu một tổ hợp, giá theo chất liệu, ảnh theo màu; chạy lại không trùng', function () {
    demoSeedPhoto($this->source, 'IMG_5804.jpg', 6);
    $this->seed(StoreSeeder::class);
    $this->seed(VariantShowcaseSeeder::class);

    $html = $this->get('/san-pham/'.VariantShowcaseSeeder::THREE_AXIS_SLUG)->assertOk()->getContent();
    preg_match('#<script type="application/json" data-variant-state>(.*?)</script>#s', $html, $match);
    $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    $variants = collect($state['variants'])->keyBy(fn (array $variant): string => Str::after($variant['sku'], VariantShowcaseSeeder::THREE_AXIS_CODE.'-'));

    expect(array_map(fn (array $option): array => [$option['code'], $option['display_type']], $state['options']))->toBe([['color', 'swatch'], ['size', 'button'], ['material', 'dropdown']])
        ->and(array_column($state['options'][2]['values'], 'name'))->toBe(['Cotton', 'Lụa'])
        ->and($variants->count())->toBe(11)
        ->and($variants->has('ROS-L-SILK'))->toBeFalse()
        ->and($variants['IVR-M-SILK']['availability'])->toBe('out_of_stock')
        ->and($variants['ROS-S-COTTON']['availability'])->toBe('low_stock')
        ->and($variants['IVR-S-COTTON']['price_html'])->toContain('590.000')
        ->and($variants['IVR-S-SILK']['price_html'])->toContain('890.000')
        ->and($variants['IVR-S-COTTON']['images'])->not->toBe([])
        ->and($variants['IVR-L-SILK']['images'])->toBe($variants['IVR-S-COTTON']['images'])
        ->and(array_intersect($variants['IVR-S-COTTON']['images'], $variants['ROS-S-SILK']['images']))->toBe([])
        ->and($state['common_images'])->not->toBe([])
        ->and($variants['ROS-S-COTTON']['images'])->toBe($state['common_images'])
        ->and($variants['ROS-S-SILK']['images'])->not->toBe($state['common_images']);

    $skuId = DB::table('variants')->where('sku', VariantShowcaseSeeder::THREE_AXIS_CODE.'-ROS-S-COTTON')->value('id');
    expect(DB::table('mediables')->where('mediable_type', 'catalog.variant')->where('mediable_id', $skuId)->count())->toBe(0);

    $rows = fn (): array => [DB::table('variants')->count(), DB::table('prices')->count(), DB::table('stock_levels')->count(), DB::table('mediables')->count(), DB::table('option_types')->count()];
    $before = $rows();
    $this->seed(VariantShowcaseSeeder::class);
    expect($rows())->toBe($before);
});
