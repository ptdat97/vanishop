<?php

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Persistence\Models\Brand;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\SearchTerms\Infrastructure\SearchTermStats;
use Plugin\SearchTerms\SearchTermsServiceProvider;

/*
| Trang kết quả tìm kiếm gửi từ khoá về máy chủ; plugin vani.search-terms hiện từ không ra sản phẩm, nhân viên thêm từ đồng nghĩa.
*/

it('khách tìm không ra, nhân viên thấy từ khoá và thêm từ đồng nghĩa', function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function (): void {
        app(PluginManager::class)->install(SearchTermsServiceProvider::ID);
        app(PluginManager::class)->enable(SearchTermsServiceProvider::ID);
        app()->register(SearchTermsServiceProvider::class);
    });
    T::product(Brand::factory()->create()->id, ['name' => 'Váy liền hoa', 'slug' => 'vay-lien-hoa']);
    visit('/tim-kiem?q='.urlencode('đầm'))->assertPresent('[data-vani-search-term]')->assertNoJavaScriptErrors();
    for ($i = 0; $i < 50 && DB::table(SearchTermStats::TABLE)->count() === 0; $i++) {
        usleep(100_000);
    }
    expect((array) DB::table(SearchTermStats::TABLE)->first(['term', 'searches', 'results']))->toEqual(['term' => 'đầm', 'searches' => 1, 'results' => 0]);

    $this->actingAs(T::staff(['admin.access', 'catalog.view', 'catalog.manage']), 'staff');
    visit('/admin/plugins/vani-search-terms')
        ->assertPresent('[data-module-tab="search-terms"][aria-current="page"]')
        ->assertSee('đầm')->assertSee('Không có')
        ->assertNoJavaScriptErrors();
    visit('/admin/catalog/search')
        ->assertPresent('[data-module-tab="search"][aria-current="page"]')
        ->fill('synonyms', 'đầm, váy liền')
        ->press('Lưu')
        ->assertSee('Đã lưu từ đồng nghĩa')
        ->assertNoJavaScriptErrors();

    visit('/tim-kiem?q='.urlencode('đầm'))->assertSee('Váy liền hoa');
});
