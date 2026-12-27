<?php

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Testing\RegistrationConsentContract;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Identity\Persistence\Models\StaffUser;
use Plugin\Cms\Application\PolicyVersions;
use Plugin\Cms\Infrastructure\PolicyConsent;
use Plugin\Cms\Persistence\Page;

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
