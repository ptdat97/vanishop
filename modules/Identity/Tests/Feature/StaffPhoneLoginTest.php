<?php

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\Role;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Contracts\Data\OtpAudience;
use Modules\Shared\Contracts\Data\OtpPurpose;
use Modules\Shared\Contracts\Data\OtpRecipient;
use Modules\Shared\Contracts\Data\OtpRequest;
use Modules\Shared\Contracts\OneTimeCodes;
use Modules\Shared\Contracts\OtpDeliveryFailed;
use Modules\Shared\Contracts\OtpSender;
use Modules\Shared\Contracts\OtpSenders;
use Modules\Shared\Persistence\Models\OtpChallenge;

/*
| Nhân viên xác minh số điện thoại ở Hồ sơ và đăng nhập Admin bằng mã (ADR-020): chỉ tài khoản đủ điều kiện nhận được mã,
| người xin mã không biết số nào đủ điều kiện, vai trò và trạng thái được kiểm lại lúc nhập mã.
*/

beforeEach(function () {
    $this->sender = new class implements OtpSender
    {
        /** @var array<string, string> số|việc => mã gần nhất */
        public array $codes = [];

        public bool $fails = false;

        public bool $available = true;

        public function channel(): string
        {
            return 'fake';
        }

        public function priority(): int
        {
            return 1;
        }

        public function isAvailable(OtpRecipient $recipient): bool
        {
            return $this->available;
        }

        public function send(OtpRecipient $recipient, string $code, OtpPurpose $purpose): ?string
        {
            if ($this->fails) {
                throw new OtpDeliveryFailed('nhà cung cấp hết thời gian chờ');
            }
            $this->codes[$recipient->phone.'|'.$purpose->value] = $code;

            return null;
        }
    };
    $sender = $this->sender;
    app()->instance(OtpSenders::class, new class($sender) implements OtpSenders
    {
        public function __construct(private readonly OtpSender $sender) {}

        public function active(): array
        {
            return [$this->sender];
        }
    });

    $this->role = function (array $permissions = ['admin.access'], bool $phoneLogin = true): Role {
        $role = Role::query()->create(['code' => 'vt-'.fake()->unique()->numberBetween(1, 1_000_000), 'name' => 'Vai trò', 'phone_login' => $phoneLogin]);
        $role->syncPermissions($permissions);

        return $role;
    };
    $this->staffWith = function (string $phone, array $roles, array $attributes = []): StaffUser {
        $staff = StaffUser::factory()->create(['phone' => $phone, 'phone_verified_at' => now(), ...$attributes]);
        foreach ($roles as $role) {
            $staff->roleAssignments()->create(['role_id' => $role->id]);
        }

        return $staff;
    };
    $this->askCode = fn (string $phone = '0912345678') => $this->post('/admin/login/ma', ['phone' => $phone]);
    $this->enter = fn (?string $code) => $this->post('/admin/login/ma/xac-nhan', ['code' => $code ?? '000000']);
    $this->codeOf = fn (string $phone = '+84912345678', string $purpose = 'login'): ?string => $this->sender->codes["{$phone}|{$purpose}"] ?? null;
});

it('mặc định tắt: chưa vai trò nào bật hoặc chưa có kênh gửi thì trang đăng nhập không có lựa chọn này và không gửi được mã', function () {
    ($this->staffWith)('+84912345678', [($this->role)(phoneLogin: false)]);
    $this->get('/admin/login')->assertInertia(fn (Assert $page) => $page->where('phoneLogin', null));
    ($this->askCode)()->assertNotFound();

    ($this->role)();
    $this->get('/admin/login')->assertInertia(fn (Assert $page) => $page->where('phoneLogin.pending', null));
    $this->sender->available = false;
    $this->get('/admin/login')->assertInertia(fn (Assert $page) => $page->where('phoneLogin', null));
    expect($this->sender->codes)->toBe([]);
});

it('nhân viên đủ điều kiện nhập đúng mã thì vào Admin: phiên đổi mã định danh, không ghi nhớ đăng nhập, có nhật ký, mã dùng một lần', function () {
    $staff = ($this->staffWith)('+84912345678', [($this->role)()]);
    ($this->askCode)()->assertRedirect(route('admin.login'))->assertSessionHasNoErrors();
    $this->get('/admin/login')->assertInertia(fn (Assert $page) => $page
        ->where('phoneLogin.pending.phone', '0912345678')->where('phoneLogin.pending.resend_in', fn (int $seconds): bool => $seconds > 0));

    $pending = session('admin.phone_login');
    $before = session()->getId();
    ($this->enter)(($this->codeOf)())->assertRedirect(route('admin.dashboard'))->assertCookieMissing(auth('staff')->getRecallerName());
    $this->assertAuthenticatedAs($staff, 'staff');
    $this->assertGuest('web');
    $this->assertGuest('sanctum');
    expect(session()->getId())->not->toBe($before)
        ->and(AuditLog::query()->where('action', 'identity.staff.login')->where('actor_id', $staff->id)->sole()->changes)->toBe(['via' => 'phone_code'])
        ->and(AuditLog::query()->where('action', 'identity.staff.login_code_sent')->count())->toBe(1);

    // Dùng lại đúng mã và lần xác thực cũ: không vào được.
    auth('staff')->logout();
    $this->withSession(['admin.phone_login' => $pending]);
    ($this->enter)(($this->codeOf)())->assertSessionHasErrors(['code' => __('identity::auth.code_invalid')]);
    $this->assertGuest('staff');
});

it('số không đủ điều kiện nhận cùng câu trả lời với số đủ điều kiện nhưng không có tin nào được gửi', function (Closure $prepare) {
    ($this->role)();
    $prepare->call($this);

    ($this->askCode)()->assertRedirect(route('admin.login'))->assertSessionHasNoErrors();
    $this->get('/admin/login')->assertInertia(fn (Assert $page) => $page->where('phoneLogin.pending.phone', '0912345678'));
    expect($this->sender->codes)->toBe([])
        ->and(OtpChallenge::query()->where('subject', '+84912345678')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'like', 'identity.staff.login_code%')->count())->toBe(0);
    ($this->enter)(null)->assertSessionHasErrors(['code' => __('identity::auth.code_invalid')]);
    $this->assertGuest('staff');
    expect(StaffUser::query()->where('phone', '+84912345678')->where('status', 'active')->whereNotNull('last_login_at')->exists())->toBeFalse();
})->with([
    'số lạ' => [function () {}],
    'tài khoản bị khoá' => [function () {
        ($this->staffWith)('+84912345678', [($this->role)()], ['status' => StaffUser::STATUS_LOCKED]);
    }],
    'chưa xác minh số' => [function () {
        ($this->staffWith)('+84912345678', [($this->role)()], ['phone_verified_at' => null]);
    }],
    'không có vai trò' => [function () {
        ($this->staffWith)('+84912345678', []);
    }],
    'Owner' => [function () {
        ($this->staffWith)('+84912345678', [($this->role)(['*'])]);
    }],
    'người quản lý nhân viên' => [function () {
        ($this->staffWith)('+84912345678', [($this->role)(['admin.access', 'staff.manage'])]);
    }],
    'một trong các vai trò chưa bật' => [function () {
        ($this->staffWith)('+84912345678', [($this->role)(), ($this->role)(phoneLogin: false)]);
    }],
]);

it('khoá tài khoản hoặc tắt ở vai trò sau khi gửi mã: mã đúng cũng không vào được', function (Closure $change) {
    $role = ($this->role)();
    ($this->role)();
    $staff = ($this->staffWith)('+84912345678', [$role]);
    ($this->askCode)();
    $change($staff, $role);

    ($this->enter)(($this->codeOf)())->assertSessionHasErrors(['code' => __('identity::auth.code_invalid')]);
    $this->assertGuest('staff');
})->with([
    'khoá tài khoản' => [fn (StaffUser $staff, Role $role) => $staff->update(['status' => StaffUser::STATUS_LOCKED])],
    'tắt ở vai trò' => [fn (StaffUser $staff, Role $role) => $role->update(['phone_login' => false])],
    'thêm quyền quản lý nhân viên' => [fn (StaffUser $staff, Role $role) => $role->syncPermissions(['admin.access', 'staff.manage'])],
]);

it('mã của khách và mã xác minh số không mở được Admin', function () {
    $staff = ($this->staffWith)('+84912345678', [($this->role)()]);
    ($this->askCode)();
    $pending = session('admin.phone_login');
    foreach ([[OtpAudience::Customer, OtpPurpose::Login], [OtpAudience::Staff, OtpPurpose::VerifyPhone]] as [$audience, $purpose]) {
        $issued = app(OneTimeCodes::class)->issue(new OtpRequest($audience, $purpose, '+84912345678', new OtpRecipient('+84912345678'), '198.51.100.9'));
        $this->withSession(['admin.phone_login' => [...$pending, 'challenge_id' => $issued->challengeId]]);
        ($this->enter)(($this->codeOf)(purpose: $purpose->value))->assertSessionHasErrors('code');
    }
    $this->assertGuest('staff');
    expect($staff->refresh()->last_login_at)->toBeNull();
});

it('nhập sai 3 lần thì mã bị khoá; mỗi lần sai được ghi nhật ký; quá nhiều lần sai từ một IP thì chặn cả hai cách đăng nhập', function () {
    $staff = ($this->staffWith)('+84912345678', [($this->role)()], ['password' => 'mat-khau-123']);
    ($this->askCode)();
    $wrong = ($this->codeOf)() === '111111' ? '222222' : '111111';
    foreach (range(1, 3) as $attempt) {
        ($this->enter)($wrong)->assertSessionHasErrors(['code' => __('identity::auth.code_invalid')]);
    }
    ($this->enter)(($this->codeOf)())->assertSessionHasErrors('code');
    expect(AuditLog::query()->where('action', 'identity.staff.login_code_failed')->where('subject_id', $staff->id)->count())->toBe(4);

    foreach (range(5, 20) as $attempt) {
        ($this->enter)($wrong);
    }
    ($this->enter)($wrong)->assertSessionHasErrors(['code' => __('identity::auth.throttle', ['seconds' => 600])]);
    $this->post('/admin/login', ['email' => $staff->email, 'password' => 'mat-khau-123'])->assertSessionHasErrors('email');
    $this->assertGuest('staff');
})->freezeTime();

it('gửi lại phải đợi; kênh gửi lỗi không làm lộ số có tài khoản; huỷ thì quay về nhập số', function () {
    ($this->staffWith)('+84912345678', [($this->role)()]);
    $this->sender->fails = true;
    ($this->askCode)()->assertSessionHasNoErrors();
    ($this->askCode)()->assertSessionHasErrors('phone');
    expect(OtpChallenge::query()->sole()->status)->toBe(OtpChallenge::FAILED);
    ($this->askCode)('khong-phai-so')->assertSessionHasErrors(['phone' => __('identity::auth.phone_invalid')]);

    $this->delete('/admin/login/ma')->assertRedirect(route('admin.login'));
    $this->get('/admin/login')->assertInertia(fn (Assert $page) => $page->where('phoneLogin.pending', null));
});

it('mã không xuất hiện trong phản hồi, phiên, log, nhật ký hay cơ sở dữ liệu', function () {
    ($this->staffWith)('+84912345678', [($this->role)()]);
    $logs = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs): void {
        $logs[] = $event->message.json_encode($event->context);
    });
    $sent = ($this->askCode)()->getContent();
    $code = (string) ($this->codeOf)();
    $page = $this->withHeaders(['X-Inertia' => 'true'])->get('/admin/login')->getContent();

    expect($code)->toMatch('/^\d{6}$/');
    foreach ([$sent, $page, json_encode(session()->all()), implode("\n", $logs), OtpChallenge::query()->get()->toJson(), AuditLog::query()->get(['changes'])->toJson()] as $text) {
        expect(preg_match("/(?<!\\d){$code}(?!\\d)/", (string) $text))->toBe(0);
    }
});

it('Hồ sơ: số chỉ được lưu sau khi nhập đúng mã; cần mật khẩu hiện tại; không trùng nhân viên khác; bỏ được số', function () {
    ($this->staffWith)('+84987654321', []);
    $staff = StaffUser::factory()->withPermissions(['admin.access'])->create(['password' => 'mat-khau-123']);
    $this->actingAs($staff, 'staff');
    $ask = fn (string $phone, string $password = 'mat-khau-123') => $this->post('/admin/ho-so/so-dien-thoai/gui-ma', ['phone' => $phone, 'current_password' => $password]);

    $ask('0912345678', 'sai')->assertSessionHasErrors('current_password');
    $ask('123')->assertSessionHasErrors('phone');
    $ask('0987654321')->assertSessionHasErrors(['phone' => __('identity::staff.phone_taken')]);
    expect($this->sender->codes)->toBe([]);

    $ask('0912345678')->assertSessionHasNoErrors();
    expect($staff->refresh()->phone)->toBeNull();
    $this->get('/admin/ho-so')->assertInertia(fn (Assert $page) => $page->where('phone.number', null)->where('phone.pending.phone', '0912345678'));
    $this->put('/admin/ho-so/so-dien-thoai', ['code' => 'abc'])->assertSessionHasErrors('code');
    $this->put('/admin/ho-so/so-dien-thoai', ['code' => ($this->codeOf)(purpose: 'verify_phone')])->assertSessionHasNoErrors();
    expect($staff->refresh())->phone->toBe('+84912345678')->phone_verified_at->not->toBeNull();
    $this->get('/admin/ho-so')->assertInertia(fn (Assert $page) => $page->where('phone.number', '0912345678')->where('phone.pending', null)->where('phone.login_allowed', false));

    $this->delete('/admin/ho-so/so-dien-thoai', ['current_password' => 'sai'])->assertSessionHasErrors('current_password');
    $this->delete('/admin/ho-so/so-dien-thoai', ['current_password' => 'mat-khau-123'])->assertSessionHasNoErrors();
    expect($staff->refresh())->phone->toBeNull()->phone_verified_at->toBeNull()
        ->and(AuditLog::query()->whereIn('action', ['identity.staff.phone_verified', 'identity.staff.phone_removed'])->count())->toBe(2)
        ->and(AuditLog::query()->get(['changes'])->toJson())->not->toContain('912345678');
});

it('hai nhân viên cùng xác minh một số: người xác minh sau bị từ chối', function () {
    $staff = StaffUser::factory()->withPermissions(['admin.access'])->create(['password' => 'mat-khau-123']);
    $this->actingAs($staff, 'staff')->post('/admin/ho-so/so-dien-thoai/gui-ma', ['phone' => '0912345678', 'current_password' => 'mat-khau-123']);
    ($this->staffWith)('+84912345678', []);

    $this->put('/admin/ho-so/so-dien-thoai', ['code' => ($this->codeOf)(purpose: 'verify_phone')])->assertSessionHasErrors(['phone' => __('identity::staff.phone_taken')]);
    expect($staff->refresh()->phone)->toBeNull();
});

it('khoá nhân viên thì trả số điện thoại để người khác dùng được', function () {
    $staff = ($this->staffWith)('+84912345678', [($this->role)()]);
    $this->actingAs(StaffUser::factory()->withPermissions(['*'])->create(), 'staff')->post(route('admin.staff.lock', $staff))->assertSessionHasNoErrors();
    expect($staff->refresh())->status->toBe(StaffUser::STATUS_LOCKED)->phone->toBeNull()->phone_verified_at->toBeNull();
});

it('vai trò: bật đăng nhập bằng mã được ghi nhật ký; vai trò quản lý nhân viên không bật được; người bật phải có đủ quyền của vai trò', function () {
    $this->actingAs(StaffUser::factory()->withPermissions(['*'])->create(), 'staff');
    $role = ($this->role)(['admin.access'], false);
    $url = route('admin.staff.roles.update', $role);

    $this->put($url, ['name' => 'Kho', 'permissions' => ['admin.access', 'staff.manage'], 'phone_login' => true])->assertSessionHasErrors('phone_login');
    $this->put($url, ['name' => 'Kho', 'permissions' => ['admin.access'], 'phone_login' => true])->assertSessionHasNoErrors();
    expect($role->refresh()->phone_login)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'identity.role.updated')->sole()->changes)->toMatchArray(['phone_login' => true]);

    $other = ($this->role)(['admin.access', 'audit.view'], false);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'staff.manage'])->create(), 'staff')
        ->put(route('admin.staff.roles.update', $other), ['name' => 'Khác', 'permissions' => ['admin.access', 'audit.view'], 'phone_login' => true])->assertSessionHasErrors();
    expect($other->refresh()->phone_login)->toBeFalse();
});
