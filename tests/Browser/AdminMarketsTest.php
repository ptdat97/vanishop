<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Shared\Contracts\Markets;

it('nhập tỷ giá, chọn nước rồi bật thị trường nước ngoài', function () {
    $this->actingAs(T::staff(['admin.access', 'settings.markets']), 'staff');

    visit('/admin/settings/markets')
        ->assertSeeIn('[data-market="vn"]', 'Việt Nam')
        ->assertSeeIn('[data-market="intl"]', 'Chưa có tỷ giá')
        ->fill('[data-market-rate]', '25400')
        ->click('Lưu tỷ giá')
        ->assertSeeIn('[data-market="intl"]', '25.400 ₫')
        ->click('[data-market="intl"] [role="combobox"]')
        ->type('[data-market="intl"] input[role="combobox"]', 'Hoa K')
        ->click('[role="option"][textvalue="Hoa Kỳ"]')
        ->keys('[data-market="intl"] input[role="combobox"]', 'Escape')
        ->click('[data-market-active]')
        ->click('[data-market="intl"] form:last-of-type button[type="submit"]')
        ->assertSee('Đã lưu cấu hình.')
        ->assertSeeIn('[data-market="intl"]', 'Đang bật')
        ->assertNoJavaScriptErrors();

    expect(app(Markets::class)->find('intl')?->countries)->toBe(['US']);
});
