<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Extension\Application\Admin\AdminGuide;
use Modules\Identity\Contracts\AdminNavigation;
use Modules\Identity\Persistence\Models\StaffUser;

/*
| Admin → Hướng dẫn: bài viết Markdown trong `modules/Extension/resources/guides`.
*/
beforeEach(function () {
    $this->as = fn (array $permissions) => $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', ...$permissions])->create(), 'staff');
});

it('mọi nhân viên đọc được hướng dẫn thao tác, không thấy phần hệ thống khi thiếu quyền', function () {
    ($this->as)([]);

    $this->get('/admin/guide')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Extension::Guide/Show')
        ->where('section.key', 'vai-tro-va-quyen')->where('section.number', 1)
        ->has('documents', 1)->has('documents.0.sections', 9)
        ->where('navigation', fn (mixed $items) => collect($items)->contains('key', 'guide')));
    $this->get('/admin/guide/tac-vu-van-hanh')->assertNotFound();
});

it('phần hệ thống hiện cho người có một trong các quyền đã khai', function (string $permission) {
    ($this->as)([$permission]);

    $this->get('/admin/guide/tac-vu-van-hanh')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('documents', 2)->where('section.title', 'Tác vụ vận hành'));
})->with(['system.monitor', 'settings.cache']);

it('chỉ dẫn tới màn hình nhân viên mở được; "mục N" thành link; chú thích điều khiển không lộ ra', function () {
    ($this->as)(['orders.view']);

    $this->get('/admin/guide/don-cod-tu-dat-hang-den-thu-tien')->assertInertia(fn (Assert $page) => $page
        ->has('section.screens', 1)->where('section.screens.0.url', route('admin.orders.home')));
    $this->get('/admin/guide/sua-va-huy-don')->assertInertia(fn (Assert $page) => $page
        ->where('section.html', fn (string $html) => str_contains($html, '<a href="'.route('admin.guide.show', 'hoan-tien-owner-quan-ly').'">mục 7</a>')
            && str_contains($html, '<table>') && ! str_contains($html, 'admin.orders.home')));
});

it('khách chưa đăng nhập không xem được; mục không có trả 404', function () {
    $this->get('/admin/guide')->assertRedirect();
    ($this->as)([]);
    $this->get('/admin/guide/khong-co')->assertNotFound();
});

it('ngôn ngữ chưa có bản dịch vẫn đọc được bản có sẵn kèm thông báo', function () {
    ($this->as)([]);
    app()->setLocale('xx');

    $guide = app(AdminGuide::class);

    expect($guide->translated())->toBeFalse()->and($guide->firstKey())->toBe('vai-tro-va-quyen');
});

it('mọi route khai trong bài có trên menu Admin, mục không trùng khoá và không dẫn tới file Markdown', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['*'])->create(), 'staff');
    $navigation = app(AdminNavigation::class);
    $urls = [...array_column($navigation->visibleItems(), 'url'), ...array_column($navigation->visibleTabs(), 'url')];
    $keys = [];

    foreach (File::allFiles(dirname(__DIR__, 2).'/resources/guides') as $file) {
        $sections = preg_split('/^## /m', $file->getContents());
        array_shift($sections);
        foreach ($sections as $section) {
            $keys[] = $file->getRelativePath().'/'.Str::slug(preg_replace('/^\d+\. /', '', strtok($section, "\n")));
            expect($section)->not->toContain('.md)');
            preg_match('/^<!-- admin: (.+) -->$/m', $section, $match);
            foreach (explode(', ', $match[1] ?? '') as $route) {
                expect(Route::has($route))->toBeTrue("Route {$route} không có")->and($urls)->toContain(route($route));
            }
        }
    }

    expect($keys)->not->toBeEmpty()->and(array_unique($keys))->toHaveCount(count($keys));
});
