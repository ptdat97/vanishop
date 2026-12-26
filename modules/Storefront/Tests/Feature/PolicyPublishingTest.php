<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\PolicyVersionService;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Contracts\LinkType;
use Modules\Storefront\Tests\Feature\Fixtures\PolicyPageLinkType;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| Admin → Giao diện → Chính sách chụp lại các trang trong menu vị trí `checkout`.
*/

beforeEach(function () {
    C::store();
    PolicyPageLinkType::$pages = ['dieu-khoan' => '<p>Đổi trả 7 ngày</p>'];
    app(Extensions::class)->tag([PolicyPageLinkType::class], LinkType::TAG);
    $this->menu = function (array $links): void {
        $items = array_map(fn (array $link): array => ['link' => ['type' => $link[0], 'value' => $link[1]], 'label' => ['vi' => $link[2]], 'badge' => null, 'enabled' => $link[3] ?? true, 'children' => []], $links);
        app(MenuRepository::class)->saveDraft('checkout', $items);
        app(MenuRepository::class)->publish('checkout');
    };
    ($this->menu)([['policy_page', 'dieu-khoan', 'Điều khoản'], ['url', 'https://example.com/bao-mat', 'Bảo mật'], ['policy_page', 'dieu-khoan', 'Đang tắt', false]]);
    $this->staff = StaffUser::factory()->withPermissions(['admin.access', 'storefront.manage'])->create();
});

it('Admin công bố: chụp đúng các mục đang hiện, báo khi nội dung cửa hàng khác bản đã công bố', function () {
    $url = '/admin/storefront/policies';
    $this->actingAs($this->staff, 'staff');
    $this->get($url)->assertInertia(fn ($page) => $page->component('Storefront::Design/Policies')->where('current', null)->where('hasChanges', true)
        ->where('documents', fn ($documents) => collect($documents)->pluck('has_content', 'label')->all() === ['Điều khoản' => true, 'Bảo mật' => false]));
    $this->post($url, ['note' => 'Bản đầu'])->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn ($page) => $page->where('current.number', 1)->where('hasChanges', false)->has('versions', 1));

    PolicyPageLinkType::$pages['dieu-khoan'] = '<p>Đổi trả 30 ngày</p>';
    $this->get($url)->assertInertia(fn ($page) => $page->where('hasChanges', true));
    expect(app(PolicyVersionService::class)->find(1)->documents['vi'][0])->toBe(['label' => 'Điều khoản', 'url' => '/p/chinh-sach', 'html' => '<p>Đổi trả 7 ngày</p>']);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff');
    $this->post($url, [])->assertForbidden();
});
