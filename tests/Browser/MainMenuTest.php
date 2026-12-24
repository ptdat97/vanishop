<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Catalog\Application\Media\MediaLibrary;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Storefront\Application\Menus\MenuRepository;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/** Menu chính 3 cấp: "Danh mục" (có link) › Thương hiệu, Tìm kiếm, Nhóm › Tra cứu; "Tra đơn" (không con); "Bộ sưu tập" (không link) › Tất cả. */
beforeEach(function () {
    C::store();
    $item = fn (string $label, ?string $route, array $children = []): array => [
        'link' => $route === null ? null : ['type' => 'route', 'value' => $route],
        'label' => ['vi' => $label], 'badge' => null, 'enabled' => true, 'children' => $children,
    ];
    $menus = app(MenuRepository::class);
    $menus->saveDraft('header', [
        $item('Danh mục', 'storefront.categories', [
            $item('Thương hiệu', 'storefront.brands'),
            $item('Tìm kiếm', 'storefront.search'),
            $item('Nhóm', null, [$item('Tra cứu', 'storefront.track')]),
        ]),
        $item('Tra đơn', 'storefront.track'),
        $item('Bộ sưu tập', null, [$item('Tất cả', 'storefront.search')]),
    ]);
    $menus->publish('header');

    $this->nav = '[data-vani-header="desktop"] nav[aria-label="Menu chính"]';
    $this->parent = "{$this->nav} li:first-child:has(> ul)";
    $this->trigger = "{$this->parent} > :first-child";
    $this->panel = "{$this->parent} > ul";
});

it('máy tính: rê chuột vào mục có con thì mở cấp 2–3, rời ra thì đóng', function () {
    visit('/')->resize(1280, 800)
        ->assertMissing($this->panel)
        ->hover($this->trigger)->wait(0.2)
        ->assertVisible($this->panel)
        ->assertSeeIn($this->panel, 'Thương hiệu')
        ->assertSeeIn($this->panel, 'Tra cứu')
        ->assertSeeIn($this->panel, 'Xem tất cả Danh mục')
        ->assertScript("new URL(document.querySelector('{$this->panel} a[href$=\"/thuong-hieu\"]').href).pathname", '/thuong-hieu')
        ->hover('[data-vani-header="desktop"] > a')->wait(0.2)
        ->assertMissing($this->panel)
        ->assertNoJavaScriptErrors();
});

it('máy tính: mục có con là nút; Enter mở panel và focus link đầu ("Xem tất cả"), mũi tên đi trong panel, Escape đóng và trả focus', function () {
    $active = 'document.activeElement.textContent.trim()';

    visit('/')->resize(1280, 800)
        ->assertScript("document.querySelector('{$this->trigger}').tagName", 'BUTTON')
        ->assertAttribute($this->trigger, 'aria-expanded', 'false')
        ->assertScript("(() => { document.querySelector('{$this->trigger}').focus(); return true; })()", true)
        ->assertMissing($this->panel)
        ->keys($this->trigger, 'Enter')->wait(0.2)
        ->assertVisible($this->panel)
        ->assertAttribute($this->trigger, 'aria-expanded', 'true')
        ->assertScript($active, 'Xem tất cả Danh mục')
        ->assertScript('new URL(document.activeElement.href).pathname', '/danh-muc')
        ->keys($this->panel, 'ArrowDown')
        ->assertScript($active, 'Thương hiệu')
        ->keys($this->panel, 'Escape')
        ->assertMissing($this->panel)
        ->assertAttribute($this->trigger, 'aria-expanded', 'false')
        ->assertScript('document.activeElement.matches(\''.$this->trigger.'\')', true)
        ->keys($this->trigger, 'ArrowRight')
        ->assertScript($active, 'Tra đơn')
        ->assertNoJavaScriptErrors();
});

it('không JS: panel mở khi focus vào nút (group-focus-within), link mục cha nằm trong panel', function () {
    // Dựng lại trạng thái HTML server trả về (chưa có Basecoat) rồi focus.
    visit('/')->resize(1280, 800)
        ->assertScript("(() => { const root = document.querySelector('{$this->nav} .navigation-menu'); root._destroy(); root.querySelectorAll('[data-popover]').forEach((panel) => { panel.removeAttribute('aria-hidden'); panel.inert = false; }); document.querySelector('{$this->trigger}').focus(); return true; })()", true)
        ->assertVisible($this->panel)
        ->assertSeeIn($this->panel, 'Xem tất cả Danh mục');
});

it('mega-menu: panel rộng hết màn hình, có banner; rê chuột từ nút qua khe xuống panel không làm đóng', function () {
    Storage::fake('public');
    $media = app(MediaLibrary::class)->store(UploadedFile::fake()->image('banner.jpg', 800, 480));
    $link = fn (string $label, array $children = []): array => ['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => $label], 'children' => $children];
    $menus = app(MenuRepository::class);
    $menus->saveDraft('header', [
        [...$link('Nữ', [$link('Trang phục', [$link('Đầm')]), $link('Mới về')]), 'display' => 'mega', 'banners' => [['image_media_id' => $media->id, 'link' => ['type' => 'route', 'value' => 'storefront.brands'], 'label' => ['vi' => 'Ưu đãi hè']]]],
        $link('Nam', [$link('Áo')]),
    ]);
    $menus->publish('header');
    $panel = '[data-vani-mega-menu]';
    $trigger = "{$this->nav} li:first-child > button";
    $box = "document.querySelector('{$panel}').getBoundingClientRect()";

    visit('/')->resize(1280, 800)
        ->assertMissing($panel)
        ->hover($trigger)->wait(0.2)
        ->assertVisible($panel)
        ->assertScript("{$box}.left === 0 && {$box}.right === document.documentElement.clientWidth", true)
        ->assertScript("(() => { const box = document.querySelector('{$trigger}').getBoundingClientRect(); const hit = document.elementFromPoint(box.left + box.width / 2, {$box}.top - 3); return hit.closest('{$panel}') !== null; })()", true)
        ->assertSeeIn($panel, 'Xem tất cả Nữ')->assertSeeIn($panel, 'Đầm')
        ->hover("{$panel} a[href$='/thuong-hieu']")->wait(0.3)
        ->assertVisible($panel)
        ->assertSeeIn($panel, 'Ưu đãi hè')
        ->hover("{$this->nav} li:nth-child(2) > button")->wait(0.5)
        ->assertMissing($panel)
        ->assertNoJavaScriptErrors();
});

it('đổi từ mega-menu sang mục khác: panel hiện ngay đúng cỡ, không hiệu ứng; lướt qua mục khác không đổi panel', function () {
    $link = fn (string $label, array $children = []): array => ['link' => ['type' => 'route', 'value' => 'storefront.track'], 'label' => ['vi' => $label], 'children' => $children];
    $menus = app(MenuRepository::class);
    $menus->saveDraft('header', [[...$link('Nữ', [$link('Đầm')]), 'display' => 'mega'], $link('Nam', [$link('Áo')]), $link('Tra đơn')]);
    $menus->publish('header');
    $mega = '[data-vani-mega-menu]';
    $second = "{$this->nav} li:nth-child(2)";

    $page = visit('/')->resize(1280, 800)
        ->hover("{$this->nav} li:first-child > button")->wait(0.2)
        ->assertVisible($mega);
    $page->script(<<<JS
        () => {
            window.menuFrames = [];
            const panel = document.querySelector('{$second} > ul');
            const sample = () => {
                if (panel.checkVisibility()) window.menuFrames.push(panel.offsetWidth + ':' + panel.getAnimations({ subtree: true }).length);
                if (window.menuFrames.length < 10) requestAnimationFrame(sample);
            };
            sample();
        }
    JS);
    $page->hover("{$second} > button")->wait(0.5)
        ->assertMissing($mega)
        ->assertVisible("{$second} > ul")
        ->assertScript('new Set(window.menuFrames).size === 1 && window.menuFrames[0].endsWith(":0")', true)
        ->hover("{$this->nav} li:first-child > button")->wait(0.3)
        ->assertVisible($mega)
        // Lướt qua hai mục bên cạnh rồi vào panel.
        ->hover("{$second} > button")
        ->hover("{$this->nav} li:nth-child(3) > a")
        ->hover("{$mega} ul:last-child li:last-child a")->wait(0.3)
        ->assertVisible($mega)
        ->assertMissing("{$second} > ul")
        // Dừng ở mục không có con: panel đóng.
        ->hover("{$this->nav} li:nth-child(3) > a")->wait(0.4)
        ->assertMissing($mega)
        ->assertNoJavaScriptErrors();
});

it('Admin: chọn kiểu mega-menu cho mục, thêm banner từ Thư viện ảnh, lưu nháp', function () {
    Storage::fake('public');
    $media = app(MediaLibrary::class)->store(UploadedFile::fake()->image('banner-he.jpg', 800, 480));
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage', 'catalog.view', 'catalog.manage', 'media.view', 'media.manage'])->create(), 'staff');
    $item = '[data-menu-item]';

    visit('/admin/storefront/menus?location=header')->resize(1280, 900)
        ->click("{$item} button[aria-expanded] >> text=Danh mục")
        ->click("{$item} [role=\"combobox\"]:has-text(\"Thường\")")
        ->click('[role="option"]:has-text("Mega-menu")')
        ->click('[data-menu-banners] button:has-text("+ Banner")')
        ->click('[data-menu-banners] [data-media-field] button')
        ->click('[role="dialog"] img[alt*="banner-he"]')
        ->press('Chọn 1 ảnh')
        ->press('Lưu nháp')
        ->assertSee('Đã lưu')
        ->assertNoJavaScriptErrors();

    $draft = app(MenuRepository::class)->state('header')['draft'][0];
    expect($draft['display'])->toBe('mega')->and($draft['banners'][0]['image_media_id'])->toBe($media->id);
});
