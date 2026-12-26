<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

/*
| Trang kết quả tìm kiếm gửi từ khoá về máy chủ; Admin → Sản phẩm → Tìm kiếm lọc được từ không ra sản phẩm và lưu từ đồng nghĩa.
*/

it('khách tìm không ra, nhân viên thấy từ khoá và thêm từ đồng nghĩa', function () {
    T::product(Brand::factory()->create()->id, ['name' => 'Váy liền hoa', 'slug' => 'vay-lien-hoa']);
    visit('/tim-kiem?q='.urlencode('đầm'))->assertPresent('[data-vani-search-term]')->assertNoJavaScriptErrors();
    for ($i = 0; $i < 50 && DB::table('search_term_daily')->count() === 0; $i++) {
        usleep(100_000);
    }
    expect((array) DB::table('search_term_daily')->first(['term', 'searches', 'results']))->toEqual(['term' => 'đầm', 'searches' => 1, 'results' => 0]);

    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage']), 'staff');
    visit('/admin/catalog/search')
        ->assertPresent('[data-module-tab="search"][aria-current="page"]')
        ->assertSee('đầm')->assertSee('Không có')
        ->fill('synonyms', 'đầm, váy liền')
        ->press('Lưu')
        ->assertSee('Đã lưu từ đồng nghĩa')
        ->assertNoJavaScriptErrors();

    visit('/tim-kiem?q='.urlencode('đầm'))->assertSee('Váy liền hoa');
});
