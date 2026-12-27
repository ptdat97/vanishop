<?php

use Database\Seeders\Demo\CatalogSeeder;
use Database\Seeders\Demo\DemoClock;
use Database\Seeders\Demo\DemoProducts;
use Database\Seeders\Demo\DemoTour;
use Database\Seeders\Demo\PhotoLibrary;
use Database\Seeders\Demo\StaffSeeder;
use Database\Seeders\Demo\StoreSeeder;
use Database\Seeders\Demo\TodaySeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Catalog\Persistence\Models\Product;
use Modules\Extension\Application\Plugins\ManifestRepository;
use Modules\Extension\Persistence\Models\PluginRecord;
use Modules\Extension\Testing\DemoContentContract;
use Modules\Identity\Persistence\Models\StaffUser;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/*
| Dữ liệu demo toàn dự án (database/seeders/DemoSeeder).
*/

beforeEach(function () {
    Storage::fake('public');
    Cache::flush();
});

/** Trạng thái bộ chọn biến thể in trong HTML trang sản phẩm. */
function demoVariantState(string $html): array
{
    preg_match('#<script type="application/json" data-variant-state>(.*?)</script>#s', $html, $match);

    return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
}

function demoUrl(string $code): string
{
    return '/san-pham/'.DB::table('products')->where('product_code', $code)->value('slug');
}

it('bộ ảnh đi kèm: tên khung chuẩn hoá, ≤ 1600px, đủ mọi khung mà sản phẩm và set dùng', function () {
    $photos = app(PhotoLibrary::class);
    expect(PhotoLibrary::normalize('_1773799834VNQ07102 copy_1.jpg'))->toBe('vnq07102')
        ->and(PhotoLibrary::normalize('dtt_9853-1776220866.jpg'))->toBe('dtt9853')
        ->and(max(array_map(fn (string $file): int => max(array_slice(getimagesize($file) ?: [0, 0], 0, 2)), $photos->all())))->toBeLessThanOrEqual(1600);

    $frames = collect(DemoProducts::all())->flatMap(fn (array $data): array => [...array_merge(...array_values($data['colors'])), ...$data['photos'] ?? []])
        ->merge(collect(DemoProducts::sets())->flatMap(fn (array $set): array => $set['photos']))->unique();
    expect($frames->diff(array_keys($photos->all()))->all())->toBe([])
        ->and(fn () => $photos->path('khong-co'))->toThrow(InvalidArgumentException::class);
});

it('đồng hồ seed: chạy ở quá khứ, không vượt hiện tại, trả lại giờ cũ kể cả khi lỗi', function () {
    $this->freezeSecond();
    $now = now();

    expect(DemoClock::at(DemoClock::daysAgo(10), fn (): float => now()->diffInDays($now)))->toBeGreaterThan(9.0)
        ->and(DemoClock::at(now()->addDay(), fn (): Carbon => now())->equalTo($now))->toBeTrue()
        ->and(fn () => DemoClock::at(DemoClock::daysAgo(3), fn () => throw new RuntimeException('lỗi')))->toThrow(RuntimeException::class)
        ->and(now()->equalTo($now))->toBeTrue();
});

it('seed catalog: sản phẩm, set bán một SKU, vòng đời; chạy lại không trùng, khôi phục ảnh chung còn thiếu, giữ ảnh đã chọn', function () {
    $this->seed([StoreSeeder::class, CatalogSeeder::class]);

    $products = Product::query()->with('commonImages')->get()->keyBy('product_code');
    expect($products)->toHaveCount(count(DemoProducts::all()) + count(DemoProducts::sets()))
        ->and($products->filter(fn (Product $product): bool => $product->commonImages->isEmpty())->keys()->all())->toBe([]);

    // Set: SKU ghép từ SKU món, giá tự tính theo mức giảm, không có tồn riêng.
    $setId = DB::table('variants')->where('sku', 'VS-S01-M')->value('id');
    expect(DB::table('variant_components')->join('variants', 'variants.id', '=', 'variant_components.component_variant_id')->where('variant_components.variant_id', $setId)->orderBy('sku')->pluck('sku')->all())->toBe(['VS-A01-SKY-M', 'VS-K01', 'VS-Q01-CRM-M'])
        ->and(DB::table('prices')->where('variant_id', $setId)->value('amount'))->toBe(1_182_000)
        ->and(DB::table('stock_levels')->where('variant_id', $setId)->exists())->toBeFalse();
    $this->get(demoUrl('VS-S01'))->assertOk()->assertSee('Khăn lụa vuông kẻ xanh');

    $this->get(demoUrl(DemoProducts::DRAFT))->assertNotFound();
    $this->get(demoUrl(DemoProducts::SCHEDULED))->assertNotFound();
    $this->get(demoUrl(DemoProducts::ARCHIVED))->assertGone();

    $single = $products[DemoProducts::SINGLE_SKU];
    $series = $products['VS-D01'];
    $expected = $series->commonImages->pluck('media_id')->all();
    $series->commonImages()->delete();
    $single->commonImages()->whereKeyNot($single->commonImages->first()->id)->delete();
    $kept = $single->commonImages()->pluck('media_id')->all();
    $before = DemoContentContract::rowCounts();
    $this->seed(CatalogSeeder::class);

    expect($series->commonImages()->pluck('media_id')->all())->toBe($expected)
        ->and($single->commonImages()->pluck('media_id')->all())->toBe($kept)
        ->and(array_diff_assoc(DemoContentContract::rowCounts(), $before))->toBe(['mediables' => $before['mediables'] + count($expected)]);
});

it('mẫu nhiều màu: mỗi màu một bộ ảnh, Đen/M hết hàng, Nâu/S sắp hết, Trắng/XL ngừng bán, XL giá cao hơn', function () {
    $this->seed([StoreSeeder::class, CatalogSeeder::class]);
    $state = demoVariantState($this->get(demoUrl(DemoProducts::MULTI_COLOR))->assertOk()->getContent());
    $variants = collect($state['variants'])->keyBy(fn (array $variant): string => Str::after($variant['sku'], DemoProducts::MULTI_COLOR.'-'));

    expect(array_column($state['options'][0]['values'], 'code'))->toEqualCanonicalizing(['ESP', 'BLK', 'WHT'])
        ->and(array_column($state['options'][1]['values'], 'code'))->toBe(['S', 'M', 'L', 'XL'])
        ->and($variants->count())->toBe(11)
        ->and($variants->has('WHT-XL'))->toBeFalse()
        ->and($variants['BLK-M']['availability'])->toBe('out_of_stock')
        ->and($variants['BLK-M']['purchasable'])->toBeFalse()
        ->and($variants['ESP-S']['availability'])->toBe('low_stock')
        ->and($variants['BLK-L']['availability'])->toBe('in_stock')
        ->and($variants['BLK-XL']['price_html'])->toContain('740.000')
        ->and($variants['BLK-L']['price_html'])->toContain('690.000')
        ->and($state['common_images'])->not->toBe([])
        ->and($variants['BLK-S']['images'])->not->toBe([])
        ->and($variants['BLK-S']['images'])->toBe($variants['BLK-XL']['images'])
        ->and(array_intersect($variants['BLK-S']['images'], $variants['ESP-S']['images']))->toBe([])
        ->and(array_intersect($variants['ESP-S']['images'], $variants['WHT-S']['images']))->toBe([])
        ->and(DB::table('variants')->where('sku', DemoProducts::MULTI_COLOR.'-WHT-XL')->value('status'))->toBe('inactive');
});

it('mẫu ba trục: Màu × Size × Chất liệu (danh sách thả xuống), thiếu một tổ hợp, giá theo chất liệu, ảnh theo màu', function () {
    $this->seed([StoreSeeder::class, CatalogSeeder::class]);
    $state = demoVariantState($this->get(demoUrl(DemoProducts::THREE_AXIS))->assertOk()->getContent());
    $variants = collect($state['variants'])->keyBy(fn (array $variant): string => Str::after($variant['sku'], DemoProducts::THREE_AXIS.'-'));

    expect(array_map(fn (array $option): array => [$option['code'], $option['display_type']], $state['options']))->toBe([['color', 'swatch'], ['size', 'button'], ['material', 'dropdown']])
        ->and(array_column($state['options'][2]['values'], 'name'))->toBe(['Cotton', 'Cotton lụa'])
        ->and($variants->count())->toBe(11)
        ->and($variants->has('BLK-L-SLK'))->toBeFalse()
        ->and($variants['WHT-M-SLK']['availability'])->toBe('out_of_stock')
        ->and($variants['BLK-S-COT']['availability'])->toBe('low_stock')
        ->and($variants['WHT-S-COT']['price_html'])->toContain('390.000')
        ->and($variants['WHT-S-SLK']['price_html'])->toContain('490.000')
        ->and($variants['WHT-S-COT']['images'])->not->toBe([])
        ->and($variants['WHT-L-SLK']['images'])->toBe($variants['WHT-S-COT']['images'])
        ->and(array_intersect($variants['WHT-S-COT']['images'], $variants['BLK-S-SLK']['images']))->toBe([])
        ->and($state['common_images'])->not->toBe([])
        ->and($variants['BLK-S-COT']['images'])->toBe($state['common_images'])
        ->and($variants['BLK-S-SLK']['images'])->not->toBe($state['common_images']);

    $skuId = DB::table('variants')->where('sku', DemoProducts::THREE_AXIS.'-BLK-S-COT')->value('id');
    expect(DB::table('mediables')->where('mediable_type', 'catalog.variant')->where('mediable_id', $skuId)->count())->toBe(0);
});

it('danh sách tài khoản demo chỉ in chủ cửa hàng khi tài khoản đó có thật; không có thì chỉ cách tạo', function () {
    $print = function (): string {
        $command = new Command;
        $command->setOutput(new OutputStyle(new ArrayInput([]), $buffer = new BufferedOutput));
        app(DemoTour::class)->print($command);

        return $buffer->fetch();
    };

    expect($print())->not->toContain(StaffSeeder::OWNER)->toContain('vani:staff:create-owner')->toContain(StaffSeeder::ORDER_OPS);

    StaffUser::factory()->create(['email' => StaffSeeder::OWNER]);
    expect($print())->toContain(StaffSeeder::OWNER)->not->toContain('vani:staff:create-owner');
});

it('DemoSeeder chạy được khi chỉ có plugin hệ thống: đủ đơn hôm nay trừ đơn dùng mã giảm giá và đơn đặt trước, trang chủ mở được, chạy lại không trùng', function () {
    $manifests = new ManifestRepository(base_path('custom/plugin-base'));
    app()->instance(ManifestRepository::class, $manifests);
    $this->seed(DemoSeeder::class);

    expect(PluginRecord::query()->pluck('id')->sort()->values()->all())->toBe(collect(array_keys($manifests->all()))->sort()->values()->all())
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(DB::table('orders')->where('note', TodaySeeder::NOTE)->count())->toBe(7);
    $this->artisan('vani:inventory:verify')->assertSuccessful();
    $this->get('/')->assertOk()->assertSee('Hàng mới về');

    $orders = DB::table('orders')->count();
    $this->seed(DemoSeeder::class);
    expect(DB::table('orders')->count())->toBe($orders);
});
