<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Inventory\Tests\Feature\InventoryTestHelpers as I;
use Plugin\BackInStock\BackInStockServiceProvider;
use Plugin\BackInStock\Persistence\Subscription;

require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    ['s' => $this->s, 'm' => $this->m, 'location' => $location] = C::store();
    I::stock($location, $this->m->id, 0);
    T::seed(function (): void {
        app(PluginManager::class)->install(BackInStockServiceProvider::ID);
        app(PluginManager::class)->enable(BackInStockServiceProvider::ID);
        app()->register(BackInStockServiceProvider::class);
    });
});

it('chọn size hết hàng mới hiện form, gửi xong báo đã nhận; đổi sang size còn hàng thì ẩn; huỷ bằng link', function () {
    [$small, $medium] = T::seed(fn () => [$this->s->valueOf('size')->code, $this->m->valueOf('size')->code]);
    $form = '[data-vani-back-in-stock]';
    $page = visit('/san-pham/'.$this->s->product->slug)->on()->mobile()->assertMissing($form);

    $page->click("label:has(input[name=\"axis[size]\"][value=\"{$medium}\"])")
        ->assertVisible($form)
        ->assertSeeIn($form, 'Báo khi')
        ->type('#vani-bis-email', 'lan@example.test')
        ->click("{$form} button[type=\"submit\"]")
        ->assertSeeIn("{$form} [data-bis-done]", 'Chúng tôi sẽ báo bạn khi')
        ->assertMissing('#vani-bis-email')
        ->click("label:has(input[name=\"axis[size]\"][value=\"{$small}\"])")
        ->assertMissing($form)
        ->assertNoJavaScriptErrors();
    $subscription = Subscription::query()->sole();
    expect($subscription->variant_id)->toBe($this->m->id);

    visit('/huy-bao-co-hang?token='.$subscription->token)
        ->click('[data-bis-confirm]')
        ->assertSee('Đã huỷ.')
        ->assertNoJavaScriptErrors();
    expect($subscription->refresh()->status)->toBe('cancelled');
});

it('Admin: mở SKU từ danh sách khách chờ, huỷ một đăng ký', function () {
    $subscription = Subscription::query()->create([
        'variant_id' => $this->m->id, 'product_id' => $this->m->product_id, 'email' => 'lan@example.test', 'locale' => 'vi', 'currency_code' => 'VND',
        'token' => 'token-lan', 'waiting_key' => hash('sha256', 'lan'), 'status' => 'waiting',
    ]);
    $this->actingAs(T::staff(['admin.access', 'back_in_stock.view', 'back_in_stock.manage']), 'staff');

    visit('/admin/plugins/vani-back-in-stock')
        ->assertSee('Khách chờ hàng')
        ->click($this->m->sku)
        ->assertSee('l***@example.test')
        ->click('table button >> text=Huỷ')
        ->click('[role="alertdialog"] button[type="submit"]')
        ->assertSee('Đã huỷ đăng ký.')
        ->assertNoJavaScriptErrors();
    expect($subscription->refresh()->status)->toBe('cancelled');
});
