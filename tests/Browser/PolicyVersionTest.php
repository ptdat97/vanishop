<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Plugin\Cms\Persistence\Page;

require_once __DIR__.'/../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

it('Admin đánh dấu trang khách phải đồng ý, công bố phiên bản; trang khách mở lại đúng bản khách đã đồng ý', function () {
    C::store();
    $page = Page::query()->create(['slug' => 'doi-tra', 'title' => 'Chính sách đổi trả', 'body' => "## Đổi trả\n\nĐổi trả trong 30 ngày kể từ khi nhận hàng.", 'status' => 'published', 'published_at' => now()->subDay()]);
    $customer = H::account();

    $this->actingAs(T::staff(['admin.access', 'cms.view', 'cms.manage', 'customers.view']), 'staff');
    visit("/admin/plugins/vani-cms/pages/{$page->id}")
        ->check('[name="requires_consent"]')
        ->screenshot(filename: 'policy-page-form')
        ->click('[data-form-save-bar] button[type="submit"]')
        ->assertSee(__('vani-cms::texts.content_controller.saved'))
        ->assertNoJavaScriptErrors();
    expect($page->refresh()->requires_consent)->toBeTrue();

    visit('/admin/plugins/vani-cms/policies')
        ->assertSeeIn('[data-policy-documents]', 'Chính sách đổi trả')
        ->fill('[data-policy-publish] textarea', 'Kéo dài thời hạn đổi trả')
        ->screenshot(filename: 'policy-admin')
        ->click('[data-policy-publish] button[type="submit"]')
        ->click('[role="dialog"] button:has-text("Công bố phiên bản"), [role="alertdialog"] button:has-text("Công bố phiên bản")')
        ->assertSee('Đã công bố chính sách phiên bản 1.')
        ->assertVisible('[data-policy-publish] button[type="submit"]:disabled')
        ->assertNoJavaScriptErrors();

    app(ConsentService::class)->acceptTerms($customer->id, 'storefront:register', '', '1');
    visit("/admin/customers/{$customer->public_id}")
        ->click('[data-terms-history] a')
        ->assertSee('Đổi trả trong 30 ngày')
        ->screenshot(filename: 'policy-version')
        ->assertNoJavaScriptErrors();
});
