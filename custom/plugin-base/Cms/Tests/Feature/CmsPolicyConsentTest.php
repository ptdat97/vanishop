<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Testing\RegistrationConsentContract;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Extension\Testing\StorefrontApiContract as Api;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Storefront\Application\Menus\MenuRepository;
use Plugin\Cms\Application\PolicyVersions;
use Plugin\Cms\Infrastructure\PolicyConsent;
use Plugin\Cms\Persistence\Page;
use Plugin\Cms\Persistence\PolicyVersion;
use Plugin\Cms\Persistence\Translation;

require_once __DIR__.'/../../../../../modules/Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Trang được đánh dấu "Khách phải đồng ý khi mở tài khoản" và các phiên bản đã công bố (ADR-062).
*/

function policyPage(array $attributes = []): Page
{
    return Page::query()->create([
        'slug' => 'dieu-khoan', 'title' => 'Điều khoản', 'body' => 'Đổi trả 7 ngày', 'status' => 'published', 'published_at' => now()->subDay(), 'requires_consent' => true, ...$attributes,
    ]);
}

RegistrationConsentContract::define('vani.cms', fn () => app(PolicyConsent::class), require: function (): void {
    policyPage();
    app(PolicyVersions::class)->publish(null);
});

it('form mở tài khoản: ô đồng ý chưa tích sẵn kèm link trang đang công khai được đánh dấu; không tích thì không đăng ký được', function () {
    C::store();
    $page = policyPage();
    policyPage(['slug' => 'nhap', 'title' => 'Bản nháp', 'status' => 'draft']);
    policyPage(['slug' => 'gioi-thieu', 'title' => 'Không đánh dấu', 'requires_consent' => false]);

    $documents = $this->getJson(H::API.'/store')->assertOk()->json('data.registration_consent.documents');
    expect($documents)->toBe([['label' => 'Điều khoản', 'url' => url('/trang/dieu-khoan')]]);
    preg_match('/<input[^>]*name="accept_terms"[^>]*>/', (string) $this->get('/tai-khoan/dang-ky')->assertOk()->assertSee('/trang/dieu-khoan"', false)->getContent(), $input);
    expect($input[0])->toContain('required')->not->toContain('checked');
    $this->postJson(H::API.'/auth/register', ['full_name' => 'Lan', 'email' => 'lan@example.com', 'phone' => '0987000001', 'password' => H::PASSWORD, 'password_confirmation' => H::PASSWORD])
        ->assertStatus(422)->assertJsonPath('error.details.0.field', 'accept_terms');

    $page->update(['requires_consent' => false]);
    $this->getJson(H::API.'/store')->assertJsonPath('data.registration_consent', null);
});

it('Admin công bố: giữ nguyên văn bản cũ, bỏ script, báo khi nội dung đã khác; bản trống hoặc không đổi thì không tạo phiên bản', function () {
    C::store();
    $url = '/admin/plugins/vani-cms/policies';
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'cms.view', 'cms.manage'])->create(), 'staff');
    $this->post($url)->assertSessionHas('error');

    $page = policyPage(['body' => '<p>Đổi trả 7 ngày</p><script>alert(1)</script>']);
    $this->get($url)->assertInertia(fn (Assert $inertia) => $inertia->component('Cms::Policies/Index')->where('current', null)->where('hasChanges', true)->where('documents.0.label', 'Điều khoản'));
    $this->post($url, ['note' => 'Bản đầu'])->assertSessionHas('success');
    $this->post($url)->assertSessionHas('error');
    $this->get($url)->assertInertia(fn (Assert $inertia) => $inertia->where('current', 1)->where('hasChanges', false)->where('versions.0.note', 'Bản đầu')->has('versions', 1));

    $page->update(['body' => '<p>Đổi trả 30 ngày</p>']);
    $this->get($url)->assertInertia(fn (Assert $inertia) => $inertia->where('hasChanges', true));
    $this->post($url)->assertSessionHas('success');
    // toEqual: cột JSON của MySQL không giữ thứ tự khoá.
    expect(app(PolicyVersions::class)->find(1)['documents']['vi'][0])->toEqual(['label' => 'Điều khoản', 'url' => url('/trang/dieu-khoan'), 'html' => '<p>Đổi trả 7 ngày</p>'])
        ->and(app(PolicyVersions::class)->currentNumber())->toBe(2);
});

it('xem lại một phiên bản: người xem nội dung hoặc xem khách; công bố cần quyền soạn nội dung', function () {
    C::store();
    policyPage();
    app(PolicyVersions::class)->publish(null);
    $url = '/admin/plugins/vani-cms/policies';

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view'])->create(), 'staff');
    $this->get("{$url}/1")->assertInertia(fn (Assert $page) => $page->component('Cms::Policies/Show')->where('documents.0.items.0.html', '<p>Đổi trả 7 ngày</p>'));
    $this->get("{$url}/9")->assertNotFound();
    $this->get($url)->assertForbidden();

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'cms.view'])->create(), 'staff');
    $this->get($url)->assertOk();
    $this->post($url)->assertForbidden();

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff');
    $this->get("{$url}/1")->assertForbidden();
});

it('đã công bố thì khách đọc và đồng ý đúng bản đó, dù trang đã sửa hoặc ẩn; công bố tiếp mới sang bản mới', function () {
    C::store();
    $plugin = dirname(__DIR__, 2);
    $documents = fn (): array => $this->getJson(H::API.'/store')->assertOk()->json('data.registration_consent.documents');
    $page = policyPage(['body' => '<p>Đổi trả 7 ngày</p>']);
    $other = policyPage(['slug' => 'bao-mat', 'title' => 'Bảo mật']);
    app(PolicyVersions::class)->publish(null);
    $first = url('/trang/dieu-khoan/v1');

    $page->update(['title' => 'Điều khoản mới', 'body' => '<p>Đổi trả 30 ngày</p>']);
    $other->update(['status' => 'draft']);
    expect($documents())->toBe([['label' => 'Điều khoản', 'url' => $first], ['label' => 'Bảo mật', 'url' => url('/trang/bao-mat/v1')]]);
    $this->get('/tai-khoan/dang-ky')->assertOk()->assertSee($first, false);
    $this->get($first)->assertOk()->assertSee('Đổi trả 7 ngày')->assertDontSee('30 ngày')->assertSee('noindex', false)->assertDontSee('data-policy-outdated', false);
    $this->get('/trang/dieu-khoan')->assertOk()->assertSee('Đổi trả 30 ngày');
    $api = '/api/storefront/v1/x/vani-cms/pages/dieu-khoan/versions';
    Api::assertResponse($this->getJson("{$api}/1"), $plugin, '/pages/{slug}/versions/{number}', 'GET')->assertOk()
        ->assertJsonPath('data.html', '<p>Đổi trả 7 ngày</p>')->assertJsonPath('data.latest_url', null);
    Api::assertResponse($this->getJson("{$api}/2"), $plugin, '/pages/{slug}/versions/{number}', 'GET')->assertNotFound();
    $this->get('/trang/gioi-thieu/v1')->assertNotFound();

    app(PolicyVersions::class)->publish(null);
    expect($documents())->toBe([['label' => 'Điều khoản mới', 'url' => url('/trang/dieu-khoan/v2')]]);
    $this->getJson("{$api}/1")->assertJsonPath('data.latest_url', url('/trang/dieu-khoan/v2'));
    $this->getJson('/api/storefront/v1/x/vani-cms/pages/bao-mat/versions/1')->assertOk()->assertJsonPath('data.latest_url', null);

    // Bỏ đánh dấu mọi trang: thôi hỏi ngay, không cần công bố lại.
    Page::query()->update(['requires_consent' => false]);
    $this->getJson(H::API.'/store')->assertJsonPath('data.registration_consent', null);
});

it('trang của một phiên bản có đường dẫn riêng theo ngôn ngữ', function () {
    C::store();
    $page = policyPage();
    Translation::query()->create(['area' => Page::area(), 'content_type' => Page::contentType(), 'content_id' => $page->id, 'locale' => 'en', 'title' => 'Terms', 'slug' => 'terms', 'body' => 'Returns within 7 days']);
    app(PolicyVersions::class)->publish(null);

    $policy = app(PolicyVersions::class)->document(1, 'terms', 'en');
    expect($policy['title'])->toBe('Terms')->and(array_keys($policy['urls']))->toEqualCanonicalizing(['vi', 'en'])
        ->and($policy['urls']['vi'])->toEndWith('/trang/dieu-khoan/v1')->and($policy['urls']['en'])->toEndWith('/terms/v1')
        ->and(app(PolicyVersions::class)->document(1, 'dieu-khoan', 'en'))->toBeNull();
});

it('ảnh trong phiên bản đã công bố không xoá được khỏi Thư viện ảnh, kể cả khi trang đã bỏ ảnh', function () {
    Storage::fake('public');
    C::store();
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'media.view', 'media.manage'])->create(), 'staff');
    $image = $this->postJson('/admin/media/upload', ['images' => [UploadedFile::fake()->image('bang.jpg', 800, 600)]])->assertOk()->json('items.0');
    $page = policyPage(['body' => "Bảng cỡ\n\n![](media:{$image['id']})"]);
    app(PolicyVersions::class)->publish(null);
    $page->update(['body' => 'Không còn ảnh']);

    $this->postJson('/admin/media/items/delete', ['ids' => [$image['id']]])->assertOk()->assertJsonPath('in_use', 1);
});

it('phiên bản đã công bố không sửa, không xoá được', function () {
    policyPage();
    app(PolicyVersions::class)->publish(null);
    $version = PolicyVersion::query()->sole();
    expect(fn () => $version->update(['note' => 'sửa']))->toThrow(LogicException::class)
        ->and(fn () => $version->delete())->toThrow(LogicException::class);
});

it('tab Chính sách báo trang thiếu một trong ba nơi; trang chỉ ở chân trang thì không coi là thiếu', function () {
    C::store();
    $full = policyPage(['show_in_footer' => true]);
    policyPage(['slug' => 'gioi-thieu', 'title' => 'Giới thiệu', 'requires_consent' => false, 'show_in_footer' => true]);
    $inMenus = policyPage(['slug' => 'bao-mat', 'title' => 'Bảo mật', 'requires_consent' => false]);
    policyPage(['slug' => 'khong-noi-nao', 'title' => 'Không nơi nào', 'requires_consent' => false]);
    $nhap = policyPage(['slug' => 'nhap', 'title' => 'Nháp', 'status' => 'draft']);
    $menus = app(MenuRepository::class);
    $item = fn (Page $page): array => ['link' => ['type' => 'page', 'value' => (string) $page->id]];
    $menus->saveDraft('checkout', array_map($item, [$full, $inMenus, $nhap]));
    $menus->publish('checkout');
    $menus->saveDraft('footer_2', [$item($inMenus)]);
    $menus->publish('footer_2');

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'cms.view'])->create(), 'staff');
    $places = fn (): array => collect($this->get('/admin/plugins/vani-cms/policies')->assertOk()->inertiaProps('placements'))
        ->mapWithKeys(fn (array $page): array => [$page['title'] => [$page['footer'], $page['registration'], $page['checkout'], $page['incomplete']]])->all();
    // Trang thiếu đứng trước.
    expect($places())->toBe([
        'Bảo mật' => [true, false, true, true],
        'Điều khoản' => [true, true, true, false],
        'Giới thiệu' => [true, false, false, false],
    ]);

    $inMenus->update(['requires_consent' => true]);
    expect(array_filter(array_column($places(), 3)))->toBe([]);
    $menus->saveDraft('checkout', []);
    $menus->publish('checkout');
    expect(array_column($places(), 3))->toBe([true, true, false]);
});
