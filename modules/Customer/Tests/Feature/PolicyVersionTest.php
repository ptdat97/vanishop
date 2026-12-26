<?php

use Illuminate\Support\Facades\DB;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Application\AccountLifecycle;
use Modules\Customer\Application\AuthService;
use Modules\Customer\Application\ConsentService;
use Modules\Customer\Application\PolicyVersionService;
use Modules\Customer\Contracts\CustomerRejected;
use Modules\Customer\Contracts\PolicyVersions;
use Modules\Customer\Persistence\Models\Customer;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Settings;

require_once __DIR__.'/CustomerTestHelpers.php';

/*
| Phiên bản điều khoản và chính sách: bản đã công bố giữ nguyên văn; đồng ý của khách ghi kèm số phiên bản; thay đổi quan trọng thì
| khách phải đồng ý lại.
*/

beforeEach(function () {
    C::store();
    $this->publish = fn (string $text, bool $important = false, ?string $note = null) => app(PolicyVersions::class)
        ->publish(['vi' => [['label' => 'Điều khoản', 'url' => '/p/dieu-khoan', 'html' => $text]]], $important, $note);
    $this->consents = app(ConsentService::class);
});

it('công bố: đánh số tăng dần, giữ nguyên văn bản cũ, bỏ script', function () {
    ($this->publish)('<p>Đổi trả 7 ngày</p><script>alert(1)</script>');
    $second = ($this->publish)('<p>Đổi trả 30 ngày</p>', true, 'Thêm ngày đổi trả');

    $versions = app(PolicyVersionService::class);
    expect($second->number)->toBe(2)->and($second->important)->toBeTrue()->and($second->note)->toBe('Thêm ngày đổi trả')
        ->and($versions->find(1)->documents['vi'][0]['html'])->toBe('<p>Đổi trả 7 ngày</p>')
        ->and($versions->current()->number)->toBe(2)
        ->and(array_column($versions->history(1, 30)['data'], 'number'))->toBe([2, 1]);
});

it('không công bố bản trống hoặc bản không đổi; bản nhỏ nâng thành quan trọng thì được', function () {
    expect(fn () => app(PolicyVersions::class)->publish(['vi' => [['label' => 'Ngoài', 'url' => 'https://example.com', 'html' => null]]], false))
        ->toThrow(CustomerRejected::class);

    ($this->publish)('<p>A</p>');
    expect(fn () => ($this->publish)('<p>A</p>'))->toThrow(CustomerRejected::class);
    expect(($this->publish)('<p>A</p>', true)->number)->toBe(2);
    expect(fn () => ($this->publish)('<p>A</p>', true))->toThrow(CustomerRejected::class);
});

it('đăng ký: ghi phiên bản khách thấy lúc gửi form, dù bấm link xác minh sau khi có bản mới', function () {
    app(Settings::class)->set('core', AuthService::VERIFICATION_SETTING, AuthService::VERIFY_EMAIL);
    ($this->publish)('<p>A</p>');
    $this->postJson(H::API.'/auth/register', [
        'full_name' => 'Lan', 'email' => 'lan@example.com', 'phone' => '0987000001', 'password' => H::PASSWORD, 'password_confirmation' => H::PASSWORD, 'accept_terms' => true,
    ])->assertStatus(202);
    ($this->publish)('<p>B</p>', true);
    $token = $this->postJson(H::API.'/auth/register/verify', ['token' => H::mailedToken('lan@example.com')])->assertOk()->json('meta.token');

    expect($this->consents->acceptedTermsVersion(Customer::query()->sole()->id))->toBe(1);
    $this->getJson(H::API.'/me/terms', H::auth($token))->assertOk()->assertJsonPath('data.required', true)
        ->assertJsonPath('data.accepted_version', 1)->assertJsonPath('data.current.version', 2)->assertJsonPath('data.current.documents.0.html', '<p>B</p>');
});

it('khách đồng ý trước khi có phiên bản: chỉ bị hỏi khi có thay đổi quan trọng', function () {
    $customer = H::account();
    $this->consents->acceptTerms($customer->id, 'storefront:register', '', $this->consents->currentTermsVersion());
    ($this->publish)('<p>A</p>');
    expect($this->consents->mustAcceptTerms($customer->id))->toBeFalse()->and($this->consents->termsHistory($customer->id)[0]['version'])->toBeNull();

    ($this->publish)('<p>B</p>', true);
    ($this->publish)('<p>B.</p>');
    expect($this->consents->mustAcceptTerms($customer->id))->toBeTrue();
});

it('PUT /me/terms: phải tích đồng ý, đúng phiên bản đang áp dụng; ghi thêm lịch sử, không ghi đè lần trước', function () {
    ($this->publish)('<p>A</p>');
    $token = H::login($this);
    $id = Customer::query()->sole()->id;
    $this->consents->acceptTerms($id, 'storefront:register', '', 1);
    ($this->publish)('<p>B</p>', true);

    $this->putJson(H::API.'/me/terms', ['version' => 2], H::auth($token))->assertStatus(422);
    $this->putJson(H::API.'/me/terms', ['version' => 1, 'accept_terms' => true], H::auth($token))->assertStatus(409)->assertJsonPath('error.code', 'customer.terms_outdated');
    expect($this->consents->mustAcceptTerms($id))->toBeTrue();
    $this->putJson(H::API.'/me/terms', ['version' => 2, 'accept_terms' => true], H::auth($token))->assertOk()
        ->assertJsonPath('data.required', false)->assertJsonPath('data.accepted_version', 2);
    $this->putJson(H::API.'/me/terms', ['version' => 2, 'accept_terms' => true], H::auth($token))->assertOk();

    expect(array_column($this->consents->termsHistory($id), 'version'))->toBe([2, 1])
        ->and(DB::table('customer_consent_events')->where('policy_version', 2)->value('ip'))->not->toBeNull()
        ->and(array_column($this->getJson(H::API.'/me/export', H::auth($token))->json('data.consent_history'), 'policy_version'))->toBe([1, 2]);
});

it('hợp nhất giữ phiên bản mới hơn; ẩn danh hoá rút đồng ý', function () {
    ($this->publish)('<p>A</p>');
    ($this->publish)('<p>B</p>', true);
    $target = H::account('0912345678');
    $source = H::account('0987654321');
    $this->consents->acceptTerms($target->id, 'storefront:register', '', 1);
    $this->consents->acceptTerms($source->id, 'storefront:register', '', 2);

    app(AccountLifecycle::class)->merge($source->id, $target->id);
    expect($this->consents->acceptedTermsVersion($target->id))->toBe(2);

    app(AccountLifecycle::class)->anonymize($target->id, 'staff');
    expect($this->consents->acceptedTermsVersion($target->id))->toBeNull();
});

it('Admin: trang khách có lịch sử phiên bản, mở lại đúng nội dung; không quyền thì 403', function () {
    ($this->publish)('<p>Nguyên văn A</p>');
    $customer = H::account();
    $this->consents->acceptTerms($customer->id, 'storefront:register', '', 1);
    ($this->publish)('<p>B</p>', true);

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'customers.view'])->create(), 'staff');
    $this->get("/admin/customers/{$customer->public_id}")->assertInertia(fn ($page) => $page
        ->where('terms.must_accept', true)->where('terms.history.0.version', 1)->where('terms.history.0.url', route('admin.policy-versions.show', 1)));
    $this->from("/admin/customers/{$customer->public_id}")->get('/admin/policy-versions/1')->assertInertia(fn ($page) => $page->component('Customer::PolicyVersions/Show')
        ->where('backUrl', url("/admin/customers/{$customer->public_id}"))->where('documents.0.items.0.html', '<p>Nguyên văn A</p>'));
    $this->get('/admin/policy-versions/9')->assertNotFound();

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access'])->create(), 'staff');
    $this->get('/admin/policy-versions/1')->assertForbidden();
});
