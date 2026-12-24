<?php

use Illuminate\Support\Facades\Route;
use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Contracts\StoreCurrencies;
use Modules\Shared\Domain\Money\ExchangeRate;
use Modules\Shared\Domain\Money\Money;

/*
| Hai hàm chỉ đọc cho plugin (ADR-061): tiền tệ khách đang xem và các tiền tệ cửa hàng bán.
*/

beforeEach(function () {
    Route::middleware(['api', 'vani.storefront-context'])->get('/api/storefront/v1/_test/currency', fn (StoreCurrencies $currencies): array => ['currency' => $currencies->current()]);
    $this->current = fn (?string $market = null): string => $this->withHeaders($market === null ? [] : ['X-Vani-Market' => $market])
        ->getJson('/api/storefront/v1/_test/currency')->assertOk()->json('currency');
});

it('chỉ bán trong nước: một tiền tệ', function () {
    expect(app(StoreCurrencies::class)->all())->toBe(['VND'])
        ->and(app(StoreCurrencies::class)->current())->toBe('VND');
});

it('thị trường đã chọn nước nhưng chưa bật: có trong danh sách để chuẩn bị, khách vẫn xem bằng tiền tệ cửa hàng', function () {
    app(MarketSetup::class)->save('intl', ['US'], false);

    expect(app(StoreCurrencies::class)->all())->toBe(['VND', 'USD'])
        ->and(($this->current)('intl'))->toBe('VND');
});

it('thị trường đang bật: tiền tệ đang xem theo thị trường của khách, ngoài storefront là tiền tệ cửa hàng', function () {
    app(MarketSetup::class)->addRate(ExchangeRate::perUnit('USD', Money::vnd(25_000)));
    app(MarketSetup::class)->save('intl', ['US'], true);

    expect(app(StoreCurrencies::class)->current())->toBe('VND')
        ->and(($this->current)('intl'))->toBe('USD');
});
