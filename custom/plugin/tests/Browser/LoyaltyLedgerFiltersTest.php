<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Plugin\Loyalty\LoyaltyServiceProvider;

/*
| L102: sổ điểm vani.loyalty lọc bằng thanh lọc chung, chỉ tải lại phần sổ điểm (`useListQuery` + `only`): bảng hạng đang sửa
| không mất; lọc không ra dòng → "không có kết quả khớp bộ lọc"; bỏ chip / Xoá bộ lọc đưa ô lọc về trống.
*/

it('lọc sổ điểm: chip, không khớp bộ lọc, Xoá bộ lọc; không tải lại bảng hạng', function () {
    T::seed(function () {
        app(PluginManager::class)->install(LoyaltyServiceProvider::ID);
        app(PluginManager::class)->enable(LoyaltyServiceProvider::ID);
    });
    app()->register(LoyaltyServiceProvider::class);
    app(PluginActivation::class)->flush();
    $this->actingAs(T::staff(['admin.access', 'loyalty.view', 'loyalty.manage']), 'staff');

    $page = visit('/admin/plugins/vani-loyalty?type=revert')
        ->assertSeeIn('[data-filter-chip="type"]', 'Thu hồi điểm')
        ->assertPresent('[data-filtered-empty]');
    $page->script('() => { window.__notReloaded = true; }');

    $page->click('[data-filter-chip="type"] button')->assertMissing('[data-filter-chips]');
    expect($page->script('() => location.search'))->not->toContain('type=')
        ->and($page->script('() => window.__notReloaded === true'))->toBeTrue();

    $page->type('[data-loyalty-ledger] input[type="tel"]', '0900000000')->keys('[data-loyalty-ledger] input[type="tel"]', 'Enter')
        ->assertPresent('[data-filter-chip="phone"]')
        ->click('[data-filter-clear]')
        ->assertMissing('[data-filter-chips]')
        ->assertValue('[data-loyalty-ledger] input[type="tel"]', '')
        ->assertNoJavaScriptErrors();
});
