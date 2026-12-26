<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Application\PolicyVersionService;
use Modules\Customer\Contracts\PolicyVersions;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Contracts\Extensions;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Storefront\Application\Menus\MenuRepository;
use Modules\Storefront\Contracts\LinkType;
use Modules\Storefront\Tests\Feature\Fixtures\PolicyPageLinkType;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Admin → Giao diện → Chính sách chụp lại các trang trong menu vị trí `checkout`; khách đã đăng nhập phải đồng ý lại khi có thay đổi
| quan trọng nhưng vẫn xem được đơn, tải dữ liệu, xoá tài khoản.
*/

beforeEach(function () {
    H::fakeOtp();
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
    $this->post($url, [])->assertSessionHasErrors('important');
    $this->post($url, ['important' => false])->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn ($page) => $page->where('current.number', 1)->where('hasChanges', false)->has('versions', 1));

    PolicyPageLinkType::$pages['dieu-khoan'] = '<p>Đổi trả 30 ngày</p>';
    $this->get($url)->assertInertia(fn ($page) => $page->where('hasChanges', true));
    expect(app(PolicyVersionService::class)->find(1)->documents['vi'][0])->toBe(['label' => 'Điều khoản', 'url' => '/p/chinh-sach', 'html' => '<p>Đổi trả 7 ngày</p>']);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff');
    $this->post($url, ['important' => true])->assertForbidden();
});

it('thay đổi quan trọng: trang tài khoản chuyển sang trang đồng ý; đơn, xuất dữ liệu, xoá tài khoản vẫn mở; đồng ý xong về đúng trang', function () {
    $customer = H::webLogin($this);
    $publish = fn (string $html, bool $important, ?string $note = null) => app(PolicyVersions::class)->publish(['vi' => [['label' => 'Điều khoản', 'url' => '/p/x', 'html' => $html]]], $important, $note);
    $publish('<p>A</p>', false);
    $this->get('/tai-khoan')->assertOk();
    $this->get('/tai-khoan/chinh-sach')->assertRedirect('/tai-khoan');

    $publish('<p>Bản mới B</p>', true, 'Thêm ngày đổi trả');
    $this->get('/tai-khoan/ho-so')->assertRedirect('/tai-khoan/chinh-sach');
    foreach (['/tai-khoan/don-hang', '/tai-khoan/xoa', '/tai-khoan/tai-du-lieu', '/gio-hang'] as $open) {
        $this->get($open)->assertOk();
    }
    $this->get('/tai-khoan/chinh-sach')->assertOk()->assertSee('<p>Bản mới B</p>', false)->assertSee('Thêm ngày đổi trả')->assertSee('name="version" value="2"', false);

    $this->put('/tai-khoan/chinh-sach', ['version' => 2])->assertSessionHasErrors('accept_terms');
    $this->put('/tai-khoan/chinh-sach', ['version' => 1, 'accept_terms' => '1'])->assertSessionHasErrors('business');
    $this->put('/tai-khoan/chinh-sach', ['version' => 2, 'accept_terms' => '1'])->assertRedirect('/tai-khoan/ho-so');
    $this->get('/tai-khoan')->assertOk();
    expect(app(ConsentService::class)->acceptedTermsVersion($customer->id))->toBe(2);
});
