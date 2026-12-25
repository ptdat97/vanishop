<?php

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Modules\Extension\Application\Hooks\HookManager;
use Modules\Storefront\Contracts\Data\SlotView;

/*
| View plugin ném lỗi giữa chừng: chỉ phần tử đó mất. Laravel xoá trạng thái dựng trang (section, component, stack) khi một view lỗi,
| nên phải khôi phục — nếu không cả trang hỏng theo (Modules\Storefront\View\IsolatedRender).
*/

beforeEach(function () {
    $this->views = storage_path('framework/testing/isolation-'.uniqid());
    File::ensureDirectoryExists($this->views);
    File::put($this->views.'/broken.blade.php', '@section("content")HỎNG @endsection @push("head")<meta name="hong">@endpush <x-theme::alert>{{ throw new RuntimeException("view hỏng") }}</x-theme::alert>');
    File::put($this->views.'/errors.blade.php', '<p data-errors>@error("phone", "otp"){{ $message }}@enderror</p>');
    View::addNamespace('isolation', $this->views);
});

afterEach(fn () => File::deleteDirectory($this->views));

it('view của plugin lỗi trong slot nằm trong component của layout: trang còn đủ nội dung, chân trang và phần tử khác', function () {
    $hooks = app(HookManager::class);
    $hooks->onSlot('vani.storefront.account.login', fn (): SlotView => new SlotView('isolation::broken', []));
    $hooks->onSlot('vani.storefront.account.login', fn (): Htmlable => new HtmlString('<p>CON-LAI</p>'));

    $html = $this->get('/thuong-hieu')->assertOk()->getContent();

    expect($html)->toContain('CON-LAI')->toContain('<footer')->toContain('<h1')->toContain('</html>')
        ->not->toContain('HỎNG')->not->toContain('name="hong"');
});

it('trang 404 của địa chỉ lạ: slot dùng @error vẫn render, trang theo theme', function () {
    app(HookManager::class)->onSlot('vani.storefront.account.login', fn (): SlotView => new SlotView('isolation::errors', []));

    $this->get('/khong-co-trang-nay')->assertNotFound()
        ->assertSee('<p data-errors></p>', false)
        ->assertSee('<footer', false)
        ->assertSee(__('theme::errors.not_found.title'));
});
