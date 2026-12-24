<?php

use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Plugin\Cms\CmsServiceProvider;
use Plugin\Cms\Persistence\Page;

it('Admin nhập bản tiếng Anh của trang nội dung rồi khách xem được', function () {
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(CmsServiceProvider::ID);
        app(PluginManager::class)->enable(CmsServiceProvider::ID);
    });
    app()->register(CmsServiceProvider::class);
    $page = Page::query()->create(['slug' => 'giao-hang', 'title' => 'Giao hàng', 'body' => 'Giao toàn quốc.', 'status' => 'published', 'published_at' => now()->subHour()]);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'cms.view', 'cms.manage'])->create(), 'staff');

    visit("/admin/plugins/vani-cms/pages/{$page->id}")
        ->assertSee('Chưa dịch')
        ->click('[data-cms-translation="en"] summary')
        ->fill('[data-cms-translation="en"] input[maxlength="200"][lang="en"] >> nth=0', 'Shipping')
        ->fill('[data-cms-translation="en"] input[maxlength="120"]', 'Shipping to the US')
        ->click('button[type="submit"][form="cms-content-form"]')
        ->assertSee('Nhập nội dung')
        ->click('[data-toast] button')
        ->type('[data-cms-translation="en"] [contenteditable="true"]', 'We ship to the US.')
        ->click('button[type="submit"][form="cms-content-form"]')
        ->assertSee('Đã lưu')
        ->assertSee('Đã dịch')
        ->navigate('/en/pages/shipping-to-the-us')
        ->assertSee('We ship to the US.')
        ->assertDontSee('Giao toàn quốc.')
        ->assertNoJavaScriptErrors();
});
