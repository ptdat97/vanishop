<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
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
