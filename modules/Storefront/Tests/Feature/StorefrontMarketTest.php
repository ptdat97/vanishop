<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Persistence\Models\Cart;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Pricing\Application\ListPriceSync;
use Modules\Pricing\Tests\Feature\PricingTestHelpers as P;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;
use Tests\Support\QueryLog;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Thị trường trên storefront (ADR-061 §2, §6, bất biến 3 và 7): ngôn ngữ và tiền tệ độc lập, cache không lẫn, không thêm
| truy vấn khi bật thị trường thứ hai.
*/

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m] = C::store(); // 300.000 ₫ và 200.000 ₫
    app(MarketSetup::class)->save('intl', ['US', 'AU'], false);
    P::priceList(['code' => 'base-usd', 'currency_code' => 'USD'], [$this->s->id => [1_999]]); // M chưa có giá USD
    T::seed(fn () => app(ListPriceSync::class)->all());
    $this->open = function (): void {
        app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
        app(MarketSetup::class)->save('intl', ['US', 'AU'], true);
    };
    $this->vi = '/san-pham/'.$this->s->product->slug;
    $this->en = '/en/products/'.$this->s->product->slug;
    // `null` = khách chưa chọn "Giao đến".
    $this->visit = fn (string $url, ?string $country = null) => $this->withUnencryptedCookies($country === null ? [] : ['vani_ship_to' => $country])->get($url)->assertOk();
});

it('bốn kết hợp ngôn ngữ và tiền tệ; định dạng tiền theo ngôn ngữ', function (string $page, ?string $country, string $price, string $currency) {
    ($this->open)();
    $html = ($this->visit)($this->{$page}, $country)->getContent();

    expect($html)->toContain($price)->toContain('"priceCurrency":"'.$currency.'"');
})->with([
    'tiếng Việt, mặc định VND' => ['vi', null, '200.000 ₫', 'VND'],
    'tiếng Việt, giao tới Mỹ' => ['vi', 'US', '19,99 $', 'USD'],
    'tiếng Anh, mặc định USD' => ['en', null, '$19.99', 'USD'],
    'tiếng Anh, giao tới Việt Nam' => ['en', 'VN', '200,000 ₫', 'VND'],
    'nước không giao tới thì theo ngôn ngữ' => ['vi', 'FR', '200.000 ₫', 'VND'],
]);

it('chỉ có thị trường mặc định: tiếng Anh vẫn VND, không hiện ô "Giao đến", cookie không có tác dụng', function () {
    $html = ($this->visit)($this->en, 'US')->getContent();

    expect($html)->toContain('200,000 ₫')->not->toContain('$19.99')->not->toContain('data-vani-ship-to');
});

it('SKU chưa có giá USD thì không bán ở thị trường USD, không lấy giá VND thay', function () {
    ($this->open)();
    $variants = collect($this->withHeader('X-Vani-Market', 'intl')->getJson('/api/storefront/v1/products/'.$this->s->product->slug)->assertOk()->json('data.variants'))->keyBy('id');

    expect($variants[$this->s->id]['price']['amount'])->toMatchArray(['amount' => 1_999, 'currency' => 'USD'])
        ->and($variants[$this->m->id]['price'])->toBeNull();
});

it('dữ liệu có cấu trúc ghi giá theo đơn vị chính', function () {
    ($this->open)();

    expect(($this->visit)($this->en)->getContent())->toContain('"price":"19.99"')
        ->and(($this->visit)($this->vi)->getContent())->toContain('"lowPrice":200000');
});

it('Storefront API: header chọn thị trường, thiếu thì theo ngôn ngữ, mã lạ bị bỏ qua', function () {
    ($this->open)();
    $currency = fn (array $headers): string => $this->flushHeaders()->withHeaders($headers)->getJson('/api/storefront/v1/store')->assertOk()->json('data.currency.currency');

    expect($currency([]))->toBe('VND')
        ->and($currency(['X-Vani-Market' => 'intl']))->toBe('USD')
        ->and($currency(['X-Vani-Locale' => 'en']))->toBe('USD')
        ->and($currency(['X-Vani-Locale' => 'en', 'X-Vani-Market' => 'vn']))->toBe('VND')
        ->and($currency(['X-Vani-Market' => 'mars']))->toBe('VND');

    $store = $this->flushHeaders()->withHeaders(['X-Vani-Locale' => 'en'])->getJson('/api/storefront/v1/store')->json('data');
    expect($store['market']['current'])->toBe('intl')
        ->and(array_column($store['market']['options'], 'label'))->toBe(['Vietnam', 'Australia', 'United States'])
        ->and($store['currency'])->toMatchArray(['thousands_separator' => ',', 'decimal_separator' => '.', 'symbol' => '$', 'symbol_first' => true]);
});

it('lọc và sắp xếp theo giá dùng tiền tệ đang xem; ô nhập giá theo đô la', function () {
    // Bộ lọc giá chỉ hiện khi có hơn một mức giá.
    [$other] = P::variants(T::product(), ['S']);
    DB::table('prices')->insert(DB::table('price_lists')->whereIn('code', ['base', 'base-usd'])->orderBy('code')->pluck('id')
        ->map(fn (int $list, int $index): array => ['price_list_id' => $list, 'variant_id' => $other->id, 'amount' => [500_000, 9_900][$index]])->all());
    T::seed(fn () => app(ListPriceSync::class)->all());
    ($this->open)();
    $total = fn (string $market, string $query): int => $this->withHeader('X-Vani-Market', $market)->getJson("/api/storefront/v1/products?{$query}")->assertOk()->json('meta.total');

    expect($total('intl', 'price_min=1500&price_max=2500'))->toBe(1)
        ->and($total('vn', 'price_min=1500&price_max=2500'))->toBe(0);

    $this->flushHeaders();
    ($this->visit)('/en/search?price_min=1500')->assertSee('value="15"', false)->assertSee('data-price-scale="100"', false)->assertSee('$15.00');
    ($this->visit)('/tim-kiem?price_min=150000')->assertSee('value="150000"', false)->assertSee('data-price-scale="1"', false);
});

it('giỏ mới theo thị trường đang xem; giỏ đã tạo giữ tiền tệ khi khách đổi trang', function () {
    ($this->open)();
    $this->withUnencryptedCookies(['vani_ship_to' => 'US'])->post('/gio-hang', ['variant_id' => $this->s->id, 'quantity' => 1])->assertRedirect();

    expect(Cart::query()->sole()->currency_code)->toBe('USD');
    ($this->visit)('/gio-hang', 'VN')->assertSee('19,99 $')->assertDontSee('300.000 ₫');
    expect(Cart::query()->count())->toBe(1);
});

it('ô "Giao đến" liệt kê mọi nước đang giao, chọn sẵn thị trường của trang', function () {
    ($this->open)();

    expect(($this->visit)($this->en)->getContent())
        ->toMatch('/<select[^>]*data-vani-ship-to="vani_ship_to"/')
        ->toMatch('/<option value="AU"[^>]*selected[^>]*>Australia \(USD\)/')
        ->toMatch('/<option value="VN" data-currency="VND"\s*>Vietnam \(VND\)/');
});

describe('cache trang', function () {
    beforeEach(function () {
        config(['vanishop.storefront.page_cache.mode' => 'app']);
        ($this->open)();
        $this->artisan('vani:page-cache:invalidate')->assertSuccessful();
    });

    it('bản của thị trường này không phục vụ thị trường kia; HIT không truy vấn DB', function () {
        ($this->visit)($this->vi)->assertHeader('X-Vani-Cache', 'MISS')->assertSee('200.000 ₫');
        ($this->visit)($this->vi, 'US')->assertHeader('X-Vani-Cache', 'MISS')->assertSee('19,99 $')->assertDontSee('200.000 ₫');
        // Hai nước cùng thị trường dùng chung một bản.
        DB::enableQueryLog();
        ($this->visit)($this->vi, 'AU')->assertHeader('X-Vani-Cache', 'HIT')->assertSee('19,99 $');
        ($this->visit)($this->vi, 'VN')->assertHeader('X-Vani-Cache', 'HIT')->assertSee('200.000 ₫');
        expect(QueryLog::entries())->toBe([]);

        $api = '/api/storefront/v1/products/'.$this->s->product->slug;
        $this->getJson($api)->assertHeader('X-Vani-Cache', 'MISS');
        $this->withHeader('X-Vani-Market', 'intl')->getJson($api)->assertHeader('X-Vani-Cache', 'MISS');
    });

    it('tắt thị trường: trang hiện lại giá VND và bỏ ô chọn ngay sau lô xoá', function () {
        ($this->visit)($this->en)->assertSee('$19.99');
        ($this->visit)($this->vi)->assertSee('data-vani-ship-to', false);
        app(MarketSetup::class)->save('intl', ['US'], false);
        $this->artisan('vani:page-cache:invalidate')->assertSuccessful();

        ($this->visit)($this->en)->assertSee('200,000 ₫')->assertDontSee('$19.99');
        ($this->visit)($this->vi)->assertDontSee('data-vani-ship-to', false);
    });

    it('CDN chỉ giữ thị trường mặc định của URL; API theo header thì giữ được', function () {
        config(['vanishop.storefront.page_cache.mode' => 'cdn']);
        $cacheControl = fn ($response): string => (string) $response->headers->get('Cache-Control');

        expect($cacheControl(($this->visit)($this->vi)))->toContain('public')
            ->and($cacheControl(($this->visit)($this->vi, 'VN')))->toContain('public')
            ->and($cacheControl(($this->visit)($this->vi, 'US')))->toContain('no-store')
            ->and($cacheControl(($this->visit)($this->en, 'VN')))->toContain('no-store')
            // Trang HTML không đọc header: cache dùng chung không thể bị nhét bản của thị trường khác.
            ->and($this->withHeader('X-Vani-Market', 'intl')->get($this->vi)->assertHeader('X-Vani-Cache', 'HIT')->getContent())->toContain('200.000 ₫')
            ->and($cacheControl($this->withHeader('X-Vani-Market', 'intl')->getJson('/api/storefront/v1/products')))->toContain('public');
    });

    it('bật thị trường thứ hai không làm trang tốn thêm truy vấn', function () {
        $count = function (string $url): int {
            Cache::flush();
            ($this->visit)('/tim-kiem'); // làm nóng cache cấu hình
            DB::flushQueryLog();
            DB::enableQueryLog();
            ($this->visit)($url)->assertHeader('X-Vani-Cache', 'MISS');

            return count(QueryLog::entries());
        };
        $two = $count($this->vi);
        app(MarketSetup::class)->save('intl', ['US', 'AU'], false);

        expect($two)->toBeLessThanOrEqual($count($this->vi));
    });
});
