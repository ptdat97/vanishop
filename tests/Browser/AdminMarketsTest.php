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
        ->click('[data-market="intl"] [data-market-countries] [role="combobox"]')
        ->type('[data-market="intl"] [data-market-countries] input[role="combobox"]', 'Hoa K')
        ->click('[role="option"][textvalue="Hoa Kỳ"]')
        ->keys('[data-market="intl"] [data-market-countries] input[role="combobox"]', 'Escape')
        ->click('[data-market-active]')
        ->click('[data-market="intl"] form:last-of-type button[type="submit"]')
        ->assertSee('Đã lưu cấu hình.')
        ->assertSeeIn('[data-market="intl"]', 'Đang bật')
        ->assertNoJavaScriptErrors();

    expect(app(Markets::class)->find('intl')?->countries)->toBe(['US']);
});

it('thêm thị trường won, nhập tỷ giá có phần lẻ, rồi xoá', function () {
    $this->actingAs(T::staff(['admin.access', 'settings.markets']), 'staff');

    $page = visit('/admin/settings/markets')
        ->click('[data-market-create] input[role="combobox"]')
        ->type('[data-market-create] input[role="combobox"]', 'won han')
        ->click('[role="option"][textvalue="Won Hàn Quốc (KRW)"]')
        ->click('[data-market-create] button[type="submit"]')
        ->assertSee('Đã thêm thị trường')
        ->assertSeeIn('[data-market="krw"]', 'Chưa chọn nước')
        ->fill('[data-market="krw"] [data-market-rate]', '18,9')
        ->click('[data-market="krw"] form:first-of-type button[type="submit"]')
        ->assertSeeIn('[data-market="krw"]', '18,9 ₫')
        ->click('[data-market="krw"] [data-market-delete]')
        ->assertSee('Đơn, bảng giá và tỷ giá đã có được giữ nguyên.')
        ->click('[role="alertdialog"] button:has-text("Xoá thị trường")')
        ->assertSee('Đã xoá thị trường.')
        ->assertMissing('[data-market="krw"]')
        ->assertNoJavaScriptErrors();

    expect(array_column(app(Markets::class)->all(), 'code'))->toBe(['vn', 'intl']);
});
