<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Shared\Contracts\ExchangeRates;
use Modules\Shared\Contracts\Markets;

/*
| Admin → Cài đặt → Thị trường & tỷ giá (ADR-061).
*/

beforeEach(function () {
    $this->as = fn (array $permissions) => $this->actingAs(T::staff(['admin.access', ...$permissions]), 'staff');
});

it('mặc định chỉ thị trường trong nước đang bật, theo tiền tệ và ngôn ngữ của cửa hàng', function () {
    $markets = app(Markets::class);

    expect(array_column($markets->active(), 'code'))->toBe(['vn'])
        ->and($markets->default()->currencyCode)->toBe('VND')
        ->and($markets->default()->countries)->toBe(['VN'])
        ->and($markets->forLocale('en')->code)->toBe('vn')
        ->and($markets->find('intl'))->toBeNull()
        ->and($markets->forCountry('US'))->toBeNull();
});

it('không bật được khi chưa có nước hoặc chưa có tỷ giá; đủ thì bật và tiếng Anh nhận thị trường này', function () {
    ($this->as)(['settings.markets']);
    $save = fn (array $countries) => $this->put('/admin/settings/markets/intl', ['countries' => $countries, 'is_active' => true]);

    $save([])->assertSessionHasErrors('business');
    $save(['US'])->assertSessionHasErrors('business');
    expect(app(Markets::class)->find('intl'))->toBeNull()->and(DB::table('market_countries')->count())->toBe(1);

    $this->post('/admin/settings/markets/intl/rates', ['amount' => 25_400])->assertSessionHasNoErrors();
    $save(['US', 'au'])->assertSessionHasNoErrors();

    $markets = app(Markets::class);
    expect($markets->find('intl')?->countries)->toBe(['AU', 'US'])
        ->and($markets->find('intl')?->currencyCode)->toBe('USD')
        ->and($markets->forLocale('en')->code)->toBe('intl')
        ->and($markets->forLocale('vi')->code)->toBe('vn')
        ->and($markets->forCountry('us')?->code)->toBe('intl')
        ->and(app(ExchangeRates::class)->current('USD')?->rateMicros)->toBe(25_400_000_000)
        ->and(AuditLog::query()->whereIn('action', ['settings.market_updated', 'settings.exchange_rate_added'])->count())->toBe(2);
});

it('không bật được khi cửa hàng chưa hỗ trợ ngôn ngữ mặc định của thị trường', function () {
    config(['vanishop.locale.supported' => ['vi']]);
    ($this->as)(['settings.markets']);
    $this->post('/admin/settings/markets/intl/rates', ['amount' => 25_400]);

    $this->put('/admin/settings/markets/intl', ['countries' => ['US'], 'is_active' => true])->assertSessionHasErrors('business');
});

it('một nước chỉ thuộc một thị trường; thị trường mặc định và mã nước lạ bị từ chối', function () {
    ($this->as)(['settings.markets']);

    $this->put('/admin/settings/markets/intl', ['countries' => ['VN'], 'is_active' => false])->assertSessionHasErrors('business');
    $this->put('/admin/settings/markets/intl', ['countries' => ['XX'], 'is_active' => false])->assertSessionHasErrors('business');
    $this->put('/admin/settings/markets/vn', ['countries' => ['US'], 'is_active' => false])->assertSessionHasErrors('business');
    $this->post('/admin/settings/markets/vn/rates', ['amount' => 1])->assertNotFound();
    expect(app(Markets::class)->default()->countries)->toBe(['VN']);
});

it('tỷ giá mới không sửa tỷ giá cũ; trang hiện tỷ giá mới nhất trước', function () {
    ($this->as)(['settings.manage']);
    $this->post('/admin/settings/markets/intl/rates', ['amount' => 25_000])->assertSessionHasNoErrors();
    $this->travel(1)->hours();
    $this->post('/admin/settings/markets/intl/rates', ['amount' => 26_000])->assertSessionHasNoErrors();
    $this->post('/admin/settings/markets/intl/rates', ['amount' => 0])->assertSessionHasErrors('amount');

    expect(DB::table('exchange_rates')->orderBy('id')->pluck('rate_micros')->map(intval(...))->all())->toBe([25_000_000_000, 26_000_000_000]);
    $this->get('/admin/settings/markets')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('markets.1.rates.0.amount', '26.000 ₫')->where('markets.1.rates.1.amount', '25.000 ₫')
        ->where('markets.0.is_default', true)->has('countries', 249));
});

it('cần quyền settings.markets hoặc settings.manage', function () {
    ($this->as)(['settings.seo']);
    $this->get('/admin/settings/markets')->assertForbidden();
    $this->put('/admin/settings/markets/intl', ['countries' => [], 'is_active' => false])->assertForbidden();
    $this->post('/admin/settings/markets/intl/rates', ['amount' => 25_000])->assertForbidden();
    $this->post('/admin/settings/markets', ['currency' => 'EUR', 'locale' => 'en'])->assertForbidden();
    $this->post('/admin/settings/markets/intl/prefer')->assertForbidden();
    $this->delete('/admin/settings/markets/intl')->assertForbidden();

    ($this->as)(['settings.markets']);
    $this->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page->where('system', fn (mixed $groups) => collect($groups)->pluck('code')->all() === ['markets']));
});

it('thêm nhiều thị trường với tiền tệ bất kỳ, tỷ giá có phần lẻ, rồi bán bằng tiền tệ đó', function () {
    ($this->as)(['settings.markets']);
    $this->get('/admin/settings/markets')->assertInertia(fn (Assert $page) => $page
        ->where('currencies', fn (mixed $options): bool => ! collect($options)->pluck('value')->contains('VND') && collect($options)->pluck('label', 'value')->get('KRW') === 'Won Hàn Quốc (KRW)'));

    $create = fn (string $currency, string $locale = 'en') => $this->post('/admin/settings/markets', ['currency' => $currency, 'locale' => $locale]);
    $create('KRW')->assertSessionHasNoErrors();
    $create('USD')->assertSessionHasNoErrors();
    $create('USD')->assertSessionHasNoErrors();
    expect(array_column(app(Markets::class)->all(), 'code'))->toBe(['vn', 'intl', 'krw', 'usd', 'usd-2']);
    $create('VND')->assertSessionHasErrors('business');
    $create('XYZ')->assertSessionHasErrors('business');
    $create('EUR', 'fr')->assertSessionHasErrors('business');

    foreach (['0', '-1', '1e3', '.5', '1.1234567', 'abc'] as $invalid) {
        $this->post('/admin/settings/markets/krw/rates', ['amount' => $invalid])->assertSessionHasErrors('amount');
    }
    $this->post('/admin/settings/markets/krw/rates', ['amount' => '18.9'])->assertSessionHasNoErrors();
    $this->put('/admin/settings/markets/krw', ['countries' => ['KR'], 'is_active' => true])->assertSessionHasNoErrors();

    expect(app(ExchangeRates::class)->current('KRW')?->rateMicros)->toBe(18_900_000)
        ->and(app(Markets::class)->currencies())->toBe(['VND', 'KRW']);
    $this->get('/admin/settings/markets')->assertInertia(fn (Assert $page) => $page->where('markets.2.rates.0.amount', '18,9 ₫'));
    $this->getJson('/api/storefront/v1/store', ['X-Vani-Market' => 'krw', 'X-Vani-Locale' => 'en'])->assertOk()
        ->assertJsonPath('data.currency.currency', 'KRW')->assertJsonPath('data.currency.exponent', 0)->assertJsonPath('data.currency.symbol', '₩');
});

it('nhiều thị trường cùng ngôn ngữ: thị trường thêm trước là mặc định cho tới khi chọn lại', function () {
    ($this->as)(['settings.markets']);
    $this->post('/admin/settings/markets', ['currency' => 'GBP', 'locale' => 'en']);
    foreach (['intl' => 'US', 'gbp' => 'GB'] as $market => $country) {
        $this->post("/admin/settings/markets/{$market}/rates", ['amount' => 30_000])->assertSessionHasNoErrors();
        $this->put("/admin/settings/markets/{$market}", ['countries' => [$country], 'is_active' => true])->assertSessionHasNoErrors();
    }
    expect(app(Markets::class)->forLocale('en')->code)->toBe('intl');

    $this->post('/admin/settings/markets/gbp/prefer')->assertSessionHasNoErrors();
    $markets = app(Markets::class);
    expect($markets->forLocale('en')->code)->toBe('gbp')->and($markets->forLocale('vi')->code)->toBe('vn')->and($markets->default()->code)->toBe('vn');
    $this->post('/admin/settings/markets/vn/prefer')->assertSessionHasErrors('business');
});

it('đổi tiền tệ và xoá chỉ được khi thị trường đang tắt; xoá giữ tỷ giá và trả lại nước', function () {
    ($this->as)(['settings.markets']);
    $this->post('/admin/settings/markets/intl/rates', ['amount' => 25_000]);
    $this->put('/admin/settings/markets/intl', ['countries' => ['US'], 'is_active' => true])->assertSessionHasNoErrors();

    $this->put('/admin/settings/markets/intl', ['countries' => ['US'], 'is_active' => false, 'currency' => 'EUR'])->assertSessionHasErrors('business');
    $this->delete('/admin/settings/markets/intl')->assertSessionHasErrors('business');
    $this->delete('/admin/settings/markets/vn')->assertSessionHasErrors('business');

    $this->put('/admin/settings/markets/intl', ['countries' => ['US'], 'is_active' => false])->assertSessionHasNoErrors();
    // Đổi sang tiền tệ chưa có tỷ giá thì không bật được ngay.
    $this->put('/admin/settings/markets/intl', ['countries' => ['US'], 'is_active' => true, 'currency' => 'EUR'])->assertSessionHasErrors('business');
    $this->put('/admin/settings/markets/intl', ['countries' => ['US'], 'is_active' => false, 'currency' => 'EUR', 'locale' => 'vi'])->assertSessionHasNoErrors();
    expect(DB::table('markets')->where('code', 'intl')->first(['currency_code', 'default_locale']))->toEqual((object) ['currency_code' => 'EUR', 'default_locale' => 'vi']);

    $this->delete('/admin/settings/markets/intl')->assertSessionHasNoErrors();
    expect(DB::table('markets')->pluck('code')->all())->toBe(['vn'])
        ->and(DB::table('market_countries')->pluck('country_code')->all())->toBe(['VN'])
        ->and(DB::table('exchange_rates')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'settings.market_deleted')->count())->toBe(1);
});
