<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\AccountLifecycle;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Testing\RegistrationConsentContract;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Customer\Tests\Feature\Fixtures\FakeRegistrationConsent;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/CustomerTestHelpers.php';

/*
| Điều khoản khách phải đồng ý khi mở tài khoản do plugin khai (`RegistrationConsent`); Core hỏi, từ chối khi thiếu và ghi phiên bản.
*/

RegistrationConsentContract::define('giả', function (): FakeRegistrationConsent {
    return new FakeRegistrationConsent;
}, require: function (): void {
    FakeRegistrationConsent::$required = true;
    FakeRegistrationConsent::$version = 'v1';
});

beforeEach(function () {
    FakeRegistrationConsent::$required = false;
    FakeRegistrationConsent::$version = null;
    C::store();
    $this->consents = app(ConsentService::class);
    $this->form = ['full_name' => 'Lan', 'email' => 'lan@example.com', 'phone' => '0987000001', 'password' => H::PASSWORD, 'password_confirmation' => H::PASSWORD];
});

it('không plugin nào yêu cầu: mở tài khoản không bị hỏi và không ghi đồng ý', function () {
    $this->get('/tai-khoan/dang-ky')->assertOk()->assertDontSee('name="accept_terms"', false);
    $this->getJson(H::API.'/store')->assertOk()->assertJsonPath('data.registration_consent', null);
    $this->postJson(H::API.'/auth/register', $this->form)->assertSuccessful();
    if (Customer::query()->count() === 0) {
        $this->postJson(H::API.'/auth/register/verify', ['token' => H::mailedToken('lan@example.com')])->assertOk();
    }

    expect(Customer::query()->count())->toBe(1)->and(DB::table('customer_consent_events')->count())->toBe(0);
});

it('đăng ký: ghi phiên bản khách thấy lúc gửi form, dù bấm link xác minh sau khi có bản mới', function () {
    app(Settings::class)->set('core', AuthService::VERIFICATION_SETTING, AuthService::VERIFY_EMAIL);
    H::requireTerms('1');
    $this->getJson(H::API.'/store')->assertJsonPath('data.registration_consent.documents.0.label', 'Chính sách bảo mật');
    $this->postJson(H::API.'/auth/register', [...$this->form, 'accept_terms' => true])->assertStatus(202);
    FakeRegistrationConsent::$version = '2';
    $token = $this->postJson(H::API.'/auth/register/verify', ['token' => H::mailedToken('lan@example.com')])->assertOk()->json('meta.token');

    expect($this->consents->acceptedTermsVersion(Customer::query()->sole()->id))->toBe('1')
        ->and(array_column($this->getJson(H::API.'/me/export', H::auth($token))->assertOk()->json('data.consent_history'), 'policy_version'))->toBe(['1']);
});

it('đồng ý khi chưa có phiên bản ghi là chưa rõ; bản khác thì thêm lịch sử, đúng bản đang giữ thì không ghi lại', function () {
    $id = H::account()->id;
    foreach ([null, '1', '1'] as $version) {
        $this->consents->acceptTerms($id, 'storefront:register', '', $version);
    }

    expect(array_column($this->consents->termsHistory($id), 'version'))->toBe(['1', null]);
});

it('hợp nhất giữ lần đồng ý sau cùng; ẩn danh hoá rút đồng ý', function (bool $sourceLater, string $kept) {
    $target = H::account('0912345678');
    $source = H::account('0987654321');
    foreach ($sourceLater ? [[$target, 'a'], [$source, 'b']] : [[$source, 'b'], [$target, 'a']] as [$customer, $version]) {
        $this->consents->acceptTerms($customer->id, 'storefront:register', '', $version);
    }

    app(AccountLifecycle::class)->merge($source->id, $target->id);
    expect($this->consents->acceptedTermsVersion($target->id))->toBe($kept);

    app(AccountLifecycle::class)->anonymize($target->id, 'staff');
    expect($this->consents->acceptedTermsVersion($target->id))->toBeNull();
})->with(['khách nguồn đồng ý sau' => [true, 'b'], 'khách đích đồng ý sau' => [false, 'a']]);

it('Admin: trang khách có lịch sử phiên bản kèm link của plugin; phiên bản plugin không còn thì không có link', function () {
    $customer = H::account();
    $this->consents->acceptTerms($customer->id, 'storefront:register', '', 'cu');
    $this->consents->acceptTerms($customer->id, 'storefront:register', '', '1');
    H::requireTerms('1');

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view'])->create(), 'staff');
    $this->get("/admin/customers/{$customer->public_id}")->assertInertia(fn (Assert $page) => $page
        ->where('terms.history.0.version', '1')->where('terms.history.0.url', 'https://shop.test/admin/terms/1')
        ->where('terms.history.1.version', 'cu')->where('terms.history.1.url', null));
});
