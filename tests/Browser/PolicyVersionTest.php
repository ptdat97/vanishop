<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Contracts\Extensions;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Contracts\LinkType;
use Modules\Storefront\Tests\Feature\Fixtures\PolicyPageLinkType;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

it('Admin công bố phiên bản chính sách; trang khách mở lại đúng bản khách đã đồng ý', function () {
    C::store();
    PolicyPageLinkType::$pages = ['doi-tra' => '<h2>Đổi trả</h2><p>Đổi trả trong 30 ngày kể từ khi nhận hàng.</p>'];
    app(Extensions::class)->tag([PolicyPageLinkType::class], LinkType::TAG);
    app(MenuRepository::class)->saveDraft('checkout', [['link' => ['type' => 'policy_page', 'value' => 'doi-tra'], 'label' => ['vi' => 'Chính sách đổi trả'], 'badge' => null, 'enabled' => true, 'children' => []]]);
    app(MenuRepository::class)->publish('checkout');
    $customer = H::account();

    $this->actingAs(T::staff(['admin.access', 'storefront.manage', 'customers.view']), 'staff');
    visit('/admin/storefront/policies')
        ->assertSeeIn('[data-policy-documents]', 'Chính sách đổi trả')
        ->fill('[data-policy-publish] textarea', 'Kéo dài thời hạn đổi trả')
        ->screenshot(filename: 'policy-admin')
        ->click('[data-policy-publish] button[type="submit"]')
        ->click('[role="dialog"] button:has-text("Công bố phiên bản"), [role="alertdialog"] button:has-text("Công bố phiên bản")')
        ->assertSee('Đã công bố chính sách phiên bản 1.')
        ->assertVisible('[data-policy-publish] button[type="submit"]:disabled')
        ->assertNoJavaScriptErrors();

    $consents = app(ConsentService::class);
    $consents->acceptTerms($customer->id, 'storefront:register', '', $consents->currentTermsVersion());

    visit("/admin/customers/{$customer->public_id}")
        ->click('[data-terms-history] a')
        ->assertSee('Đổi trả trong 30 ngày')
        ->screenshot(filename: 'policy-version')
        ->assertNoJavaScriptErrors();
});
