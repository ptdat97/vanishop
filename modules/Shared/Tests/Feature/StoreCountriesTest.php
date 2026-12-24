<?php

use Modules\Shared\Contracts\MarketSetup;
use Modules\Shared\Contracts\StoreCountries;

/*
| Hàm chỉ đọc cho plugin (ADR-061): nước cửa hàng bán tới và tiền tệ của nước đó.
*/
it('chỉ bán trong nước: một nước với tiền tệ của cửa hàng', function () {
    expect(app(StoreCountries::class)->all())->toBe([['code' => 'VN', 'name' => 'Việt Nam', 'currency' => 'VND']]);
});

it('thị trường chưa bật vẫn có trong danh sách để chuẩn bị; tên nước theo ngôn ngữ đang dùng', function () {
    app(MarketSetup::class)->save('intl', ['US'], false);
    expect(app(StoreCountries::class)->all())->toBe([
        ['code' => 'VN', 'name' => 'Việt Nam', 'currency' => 'VND'],
        ['code' => 'US', 'name' => 'Hoa Kỳ', 'currency' => 'USD'],
    ]);

    app()->setLocale('en');
    expect(array_column(app(StoreCountries::class)->all(), 'name'))->toBe(['Vietnam', 'United States']);
});
