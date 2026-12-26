<?php

use Illuminate\Support\Facades\Log;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Support\AddressLines;
use Modules\Shared\Support\Phones;

/*
| Địa chỉ và số điện thoại theo nước (ADR-061 §6).
*/

it('trường bắt buộc theo nước', function (array $address, array $missing) {
    expect(app(ShippingAddresses::class)->missing($address))->toBe($missing);
})->with([
    'nước cửa hàng, có danh mục địa giới' => [[], ['region_code', 'city_code', 'street_line']],
    'Mỹ cần bang và mã bưu chính' => [['country_code' => 'US'], ['street_line', 'city', 'region', 'postal_code']],
    'Pháp không cần vùng' => [['country_code' => 'FR'], ['street_line', 'city', 'postal_code']],
    'Hồng Kông không có mã bưu chính' => [['country_code' => 'HK', 'street_line' => '1 Nathan Rd', 'city' => 'Kowloon'], []],
]);

it('chuẩn hoá về một khuôn: có danh mục thì tên lấy theo mã, không có thì bỏ mã; mã nước lạ bị từ chối', function () {
    $addresses = app(ShippingAddresses::class);

    expect($addresses->normalize(['country_code' => 'us', 'street_line' => '1 Market St', 'city' => ' Oakland ', 'region_code' => '01', 'postal_code' => '94601']))
        ->toEqual(['country_code' => 'US', 'region_code' => '', 'region' => '', 'city_code' => '', 'city' => 'Oakland', 'postal_code' => '94601', 'street_line' => '1 Market St'])
        ->and($addresses->normalize(['region_code' => '01', 'city_code' => '10101003', 'street_line' => '1', 'city' => 'x', 'postal_code' => '10000']))
        ->toEqual(['country_code' => 'VN', 'region_code' => '01', 'region' => 'Thành phố Hà Nội', 'city_code' => '10101003', 'city' => 'Phường Ba Đình', 'postal_code' => '', 'street_line' => '1'])
        ->and($addresses->normalize(['country_code' => 'XX', 'city' => 'x']))->toBeNull();
});

it('khuôn địa chỉ theo nước, không theo nước của cửa hàng: cửa hàng ở Pháp nhập tay, vẫn giao tới Việt Nam theo danh mục', function () {
    config(['vanishop.locale.country' => 'FR']);
    $addresses = app(ShippingAddresses::class);

    expect($addresses->format('FR'))->toBe(['directory' => false, 'region_required' => false, 'postal_code' => true, 'postal_code_required' => true])
        ->and($addresses->missing([]))->toBe(['street_line', 'city', 'postal_code'])
        ->and($addresses->format('VN'))->toBe(['directory' => true, 'region_required' => true, 'postal_code' => false, 'postal_code_required' => false]);
});

it('in địa chỉ thành dòng; tên nước chỉ hiện khi khác nước cửa hàng', function () {
    expect(AddressLines::inline(['street_line' => '12 Lê Lợi', 'city' => 'Phường Bến Thành', 'region' => 'Thành phố Hồ Chí Minh', 'country_code' => 'VN']))
        ->toBe('12 Lê Lợi, Phường Bến Thành, Thành phố Hồ Chí Minh')
        ->and(AddressLines::of(['street_line' => '1 Market St', 'city' => 'Oakland', 'region' => 'CA', 'postal_code' => '94601', 'country_code' => 'US'], 'en'))
        ->toBe(['1 Market St', 'Oakland, CA 94601', 'United States']);
});

it('số điện thoại theo nước giao: nước không có luật riêng chỉ nhận số dạng quốc tế, không ghi cảnh báo', function () {
    Log::spy();

    expect(Phones::parse('0912345678', 'VN')?->e164)->toBe('+84912345678')
        ->and(Phones::parse('0912345678', 'US'))->toBeNull()
        ->and(Phones::parse('+1 415 555 0123', 'US')?->e164)->toBe('+14155550123')
        ->and(Phones::parse('+14155550123'))->toBeNull()
        ->and(Phones::recognize('+14155550123')?->e164)->toBe('+14155550123');
    Log::shouldNotHaveReceived('warning');
});
