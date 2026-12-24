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
    'nước cửa hàng, có danh mục địa giới' => [[], ['province_code', 'ward_code', 'street_line']],
    'Mỹ cần bang và mã bưu chính' => [['country_code' => 'US'], ['street_line', 'city', 'region', 'postal_code']],
    'Pháp không cần vùng' => [['country_code' => 'FR'], ['street_line', 'city', 'postal_code']],
    'Hồng Kông không có mã bưu chính' => [['country_code' => 'HK', 'street_line' => '1 Nathan Rd', 'city' => 'Kowloon'], []],
]);

it('chuẩn hoá: mã nước viết hoa, nước ngoài để trống tỉnh/phường, nước cửa hàng bỏ trường quốc tế, mã lạ bị từ chối', function () {
    $addresses = app(ShippingAddresses::class);
    $us = $addresses->normalize(['country_code' => 'us', 'street_line' => '1 Market St', 'city' => ' Oakland ', 'province_code' => '01', 'ward_name' => 'x']);

    expect($us)->toMatchArray(['country_code' => 'US', 'city' => 'Oakland', 'region' => '', 'province_code' => '', 'ward_name' => ''])
        ->and($addresses->normalize(['province_code' => '01', 'ward_code' => '10101003', 'street_line' => '1', 'city' => 'x']))
        ->toEqual(['country_code' => 'VN', 'province_code' => '01', 'province_name' => 'Thành phố Hà Nội', 'ward_code' => '10101003', 'ward_name' => 'Phường Ba Đình', 'street_line' => '1'])
        ->and($addresses->normalize(['country_code' => 'XX', 'city' => 'x']))->toBeNull();
});

it('in địa chỉ thành dòng; tên nước chỉ hiện khi khác nước cửa hàng', function () {
    expect(AddressLines::inline(['street_line' => '12 Lê Lợi', 'ward_name' => 'Phường Bến Thành', 'province_name' => 'Thành phố Hồ Chí Minh', 'country_code' => 'VN']))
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
