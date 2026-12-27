<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Contracts\Data\TotalsContext;
use Modules\Checkout\Testing\Samples;
use Modules\Checkout\Testing\ShippingRateProviderContract;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Settings;
use Plugin\ShippingFlatRate\Infrastructure\FlatRateShipping;

ShippingRateProviderContract::define('vani.shipping-flat-rate', fn () => app(FlatRateShipping::class));

it('phí theo cấu hình; Admin ghi đè giá trị mặc định; không còn ngưỡng miễn phí (1.3.0)', function () {
    config(['vani.shipping-flat-rate.fee' => 30_000]);
    $options = fn () => app(FlatRateShipping::class)->options(Samples::totalsContext());

    expect($options()[0]->code)->toBe('standard')
        ->and($options()[0]->fee->amount)->toBe(30_000)
        ->and($options()[0]->source)->toBe('vani.shipping-flat-rate');

    T::seed(fn () => app(Settings::class)->set('vani.shipping-flat-rate', 'fee', 25_000));
    expect($options()[0]->fee->amount)->toBe(25_000);

    // Cài đặt `free_over` cũ còn trong DB không còn tác dụng — miễn phí giao là khuyến mãi (vani.promotion-rules).
    T::seed(fn () => app(Settings::class)->set('vani.shipping-flat-rate', 'free_over', 1));
    expect($options()[0]->fee->amount)->toBe(25_000);
});

it('phụ phí theo khối lượng giỏ (1.2.0): mỗi kg vượt mức gồm sẵn, làm tròn lên; chưa cấu hình thì không tính', function () {
    config(['vani.shipping-flat-rate.fee' => 30_000]);
    $fee = fn () => app(FlatRateShipping::class)->options(Samples::totalsContext())[0]->fee->amount;
    expect(Samples::totalsContext()->weight()->grams)->toBe(1_100)->and($fee())->toBe(30_000);

    T::seed(function () {
        app(Settings::class)->set('vani.shipping-flat-rate', 'included_grams', 500);
        app(Settings::class)->set('vani.shipping-flat-rate', 'fee_per_extra_kg', 5_000);
    });
    expect($fee())->toBe(35_000);

    T::seed(fn () => app(Settings::class)->set('vani.shipping-flat-rate', 'included_grams', 2_000));
    expect($fee())->toBe(30_000);
});

it('Admin không lưu được phí giao âm (làm giảm tổng đơn); để trống thì về mặc định', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');

    $this->put('/admin/settings', ['namespace' => 'vani.shipping-flat-rate', 'values' => ['fee' => -30_000]])->assertSessionHasErrors('values.fee');
    $this->put('/admin/settings', ['namespace' => 'vani.shipping-flat-rate', 'values' => ['fee' => 0]])->assertSessionHasNoErrors();
    $this->put('/admin/settings', ['namespace' => 'vani.shipping-flat-rate', 'values' => ['fee' => '']])->assertSessionHasNoErrors();
});

it('đơn dùng tiền tệ khác tiền tệ cửa hàng không có phương thức này: phí nhập bằng VND (ADR-061)', function () {
    $sample = Samples::totalsContext();
    $dollars = new TotalsContext(customerId: null, currencyCode: 'USD', lines: [], adjustments: [], voucherCodes: [], shippingMethod: null, shippingAddress: ['country_code' => 'US'], now: $sample->now);

    expect(app(FlatRateShipping::class)->options($dollars))->toBe([])
        ->and(app(FlatRateShipping::class)->options($sample))->toHaveCount(1);
});
