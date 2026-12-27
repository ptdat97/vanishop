<?php

use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Contracts\CustomerSegments;
use Modules\Extension\Application\Plugins\PluginActivation;
use Modules\Extension\Application\Plugins\PluginManager;
use Plugin\Workflow\Domain\Steps;
use Plugin\Workflow\Persistence\WorkflowRule;
use Plugin\Workflow\Tests\Feature\WorkflowTestHelpers as W;
use Plugin\Workflow\WorkflowServiceProvider;

require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

it('vani.workflow: tạo luật mẫu, mở form, thử luật trên đơn thật, lưu; màn lượt chạy không lỗi JS', function () {
    ['s' => $variant] = C::store();
    T::seed(function () {
        app(PluginManager::class)->install(WorkflowServiceProvider::ID);
        app(PluginManager::class)->enable(WorkflowServiceProvider::ID);
    });
    app()->register(WorkflowServiceProvider::class);
    app(PluginActivation::class)->flush();
    $order = W::placeOrder($this, $variant->id, '0912345678');
    $this->actingAs(T::staff(['admin.access', 'workflow.view', 'workflow.manage']), 'staff');

    $page = visit('/admin/plugins/vani-workflow')->assertSee('Tự động hoá')->assertNoJavaScriptErrors();
    $page->press('Tạo từ mẫu')
        ->waitForText('Đã tạo 5 luật mẫu ở trạng thái tắt.')
        ->assertSee('Ghi chú đơn COD giá trị cao')
        ->assertNoJavaScriptErrors();

    $rule = WorkflowRule::query()->where('template', 'high_value_cod')->sole();
    $page->navigate("/admin/plugins/vani-workflow/{$rule->id}")
        ->assertSee('Phương thức thanh toán là')
        ->assertSee('Tổng đơn từ')
        ->fill('[data-workflow-dry-run] input', $order->number)
        ->press('Thử')
        ->waitForText('Luật sẽ bỏ qua (không đủ điều kiện). Các bước:')
        ->assertSeeIn('[data-workflow-dry-result]', 'Sai')
        ->assertNoJavaScriptErrors();

    $page->fill('#wf-name', 'COD lớn')
        ->press('Lưu')
        ->waitForText('Đã lưu luật.')
        ->assertNoJavaScriptErrors();
    expect($rule->refresh()->name)->toBe('COD lớn');

    // "Sửa nội dung" của bước Gửi tin: màn Mẫu tin của Core mở sẵn form với mẫu mặc định của loại tin.
    $welcome = WorkflowRule::query()->where('template', 'welcome_voucher')->sole();
    $this->actingAs(T::staff(['admin.access', 'workflow.view', 'workflow.manage', 'notifications.view', 'notifications.manage']), 'staff');
    $page->navigate('/admin/notifications/templates?type='.Steps::notificationType($welcome->actions[1]['id']))
        ->assertVisible('[data-template-form]')
        ->assertValue('[data-template-form] textarea >> nth=0', __('vani-workflow::texts.default_body'))
        ->assertNoJavaScriptErrors();

    // Ô tag gợi ý tag đang dùng (CustomerSegments::tags) qua datalist; vẫn gõ tag mới được.
    app(CustomerSegments::class)->tag($order->customerId, 'Khách thân', 'staff');
    $tagged = W::rule('order_delivered', [['type' => 'tag', 'config' => ['tag' => 'kh']]]);
    $page->navigate("/admin/plugins/vani-workflow/{$tagged->id}")
        ->click('input[list="vani-workflow-tags"]')
        ->wait(0.6)
        ->assertPresent('#vani-workflow-tags option[value="khach-than"]')
        ->assertNoJavaScriptErrors();

    $page->navigate('/admin/plugins/vani-workflow/create')->assertSee('Luật mới')->assertNoJavaScriptErrors();
    $page->navigate('/admin/plugins/vani-workflow/runs')->assertSee('Lượt chạy tự động hoá')->assertNoJavaScriptErrors();
});
