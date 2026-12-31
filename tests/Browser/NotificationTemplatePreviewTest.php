<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;

require_once __DIR__.'/../../modules/Catalog/Tests/Feature/CatalogTestHelpers.php';

it('mẫu tin: xem trước nội dung đang gõ, chưa lưu; đổi khổ điện thoại; biến lạ được báo', function () {
    $this->actingAs(T::staff(['admin.access', 'notifications.view', 'notifications.manage']), 'staff');

    $page = visit('/admin/notifications/templates?type=order_placed')
        ->fill('[data-template-form] textarea >> nth=0', "Chào {{ customer_name }}\n{{ items }}\nMã {{ ma_la }}\nXem đơn: {{ order_url }}")
        ->click('[data-preview]')
        ->assertPresent('[data-template-preview] iframe')
        ->assertSee('ma_la')
        ->assertSee(__('notification::admin.templates_index.preview_help'));
    expect($page->script("document.querySelector('[data-template-preview] iframe').srcdoc.includes('Nguyễn Thị Lan')"))->toBeTrue();

    $page->screenshot(filename: 'template-preview')
        ->click(__('notification::admin.templates_index.preview_phone'))
        ->screenshot(filename: 'template-preview-phone');
    expect($page->script("document.querySelector('[data-template-preview] iframe').offsetWidth"))->toBe(375);
    $page->assertNoJavaScriptErrors();
})->group('browser');
