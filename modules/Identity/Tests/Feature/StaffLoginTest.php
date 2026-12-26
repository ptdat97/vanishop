<?php

use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Persistence\Models\AuditLog;
use Modules\Identity\Persistence\Models\StaffUser;

it('hiển thị trang đăng nhập', function () {
    $this->get('/admin/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Identity::Auth/Login')->where('action', route('admin.login.store')));
});

it('chuyển khách chưa đăng nhập về trang đăng nhập Admin', function () {
    $this->get('/admin')->assertRedirect(route('admin.login'));
});

it('đăng nhập thành công và ghi audit', function () {
    $staff = StaffUser::factory()->withPermissions(['admin.access'])->create(['password' => 'secret-password']);

    $this->post('/admin/login', ['email' => $staff->email, 'password' => 'secret-password'])
        ->assertRedirect(route('admin.dashboard'));

    $this->assertAuthenticatedAs($staff, 'staff');
    expect($staff->refresh()->last_login_at)->not->toBeNull();
    expect(AuditLog::query()->where('action', 'identity.staff.login')->where('actor_id', $staff->id)->exists())->toBeTrue();
});

it('từ chối sai mật khẩu', function () {
    $staff = StaffUser::factory()->create(['password' => 'secret-password']);

    $this->post('/admin/login', ['email' => $staff->email, 'password' => 'wrong'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('staff');
});

it('ghi nhật ký lần đăng nhập sai và hiện ở màn mặc định: gắn nhân viên khi email có thật, không ghi mật khẩu', function () {
    $staff = StaffUser::factory()->create(['email' => 'lan@example.com', 'password' => 'secret-password']);
    $locked = StaffUser::factory()->inactive()->create(['password' => 'secret-password']);
    $login = fn (string $email, string $password) => $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/admin/login', ['email' => $email, 'password' => $password])->assertSessionHasErrors('email');

    $login($staff->email, 'doan-mat-khau');
    $login('nguoi-la@example.com', 'doan-mat-khau');
    $login($locked->email, 'secret-password');

    $logs = AuditLog::query()->where('action', 'identity.staff.login_failed')->orderBy('id')->get();
    expect($logs->pluck('subject_id')->all())->toBe([(string) $staff->id, null, (string) $locked->id])
        ->and($logs->pluck('ip_address')->unique()->all())->toBe(['203.0.113.9'])
        ->and($logs->toJson())->not->toContain('doan-mat-khau', 'secret-password');

    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'audit.view'])->create(), 'staff');
    $rows = $this->get('/admin/audit')->assertOk()->inertiaProps('logs');
    expect(array_column($rows, 'action'))->toBe(['Đăng nhập Admin sai', 'Đăng nhập Admin sai', 'Đăng nhập Admin sai'])
        ->and(array_unique(array_column($rows, 'actor')))->toBe(['Chưa đăng nhập'])
        ->and(json_encode($rows))->not->toContain('nguoi-la@example.com');
    expect($this->get('/admin/audit?action=identity.staff.login_failed')->inertiaProps('logs'))->toHaveCount(3)
        ->and($this->get("/admin/audit?actor={$staff->id}")->inertiaProps('logs'))->toBe([]);
});

it('bị chặn vì sai quá nhiều lần thì không ghi thêm dòng nhật ký', function () {
    $this->freezeTime();
    foreach (range(1, 8) as $attempt) {
        $this->post('/admin/login', ['email' => 'nguoi-la@example.com', 'password' => 'wrong']);
    }

    expect(AuditLog::query()->where('action', 'identity.staff.login_failed')->count())->toBe(5);
});

it('từ chối nhân viên đã bị khoá', function () {
    $staff = StaffUser::factory()->inactive()->create(['password' => 'secret-password']);

    $this->post('/admin/login', ['email' => $staff->email, 'password' => 'secret-password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('staff');
});

it('khoá tạm sau 5 lần sai', function () {
    $this->freezeTime();
    $staff = StaffUser::factory()->create(['password' => 'secret-password']);
    RateLimiter::clear('staff-login:'.$staff->email.'|127.0.0.1');

    foreach (range(1, 5) as $attempt) {
        $this->post('/admin/login', ['email' => $staff->email, 'password' => 'wrong']);
    }

    $this->post('/admin/login', ['email' => $staff->email, 'password' => 'secret-password'])
        ->assertSessionHasErrors(['email' => __('identity::auth.throttle', ['seconds' => 60])]);

    $this->assertGuest('staff');
});

it('khoá tạm theo IP khi thử một mật khẩu trên nhiều tài khoản; IP khác và đăng nhập đúng vài lần sai trước đó không bị ảnh hưởng', function () {
    $this->freezeTime();
    $staff = StaffUser::factory()->withPermissions(['admin.access'])->create(['password' => 'secret-password']);
    $login = fn (string $email, string $password, string $ip = '203.0.113.7') => $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/admin/login', ['email' => $email, 'password' => $password]);

    foreach (range(1, 19) as $attempt) {
        $login("nhan-vien-{$attempt}@example.com", 'wrong')->assertSessionHasErrors(['email' => __('identity::auth.failed')]);
    }
    $login($staff->email, 'secret-password')->assertRedirect(route('admin.dashboard'));
    $this->post('/admin/logout');

    $login('nhan-vien-20@example.com', 'wrong');
    $login($staff->email, 'secret-password')->assertSessionHasErrors(['email' => __('identity::auth.throttle', ['seconds' => 600])]);
    $this->assertGuest('staff');

    $login($staff->email, 'secret-password', '203.0.113.8')->assertRedirect(route('admin.dashboard'));
});

it('validate dữ liệu đăng nhập', function (array $payload, string $field) {
    $this->post('/admin/login', $payload)->assertSessionHasErrors($field);
})->with([
    'thiếu email' => [['password' => 'x'], 'email'],
    'email sai định dạng' => [['email' => 'not-an-email', 'password' => 'x'], 'email'],
    'thiếu mật khẩu' => [['email' => 'a@example.com'], 'password'],
]);

it('đăng xuất', function () {
    $staff = StaffUser::factory()->withPermissions(['admin.access'])->create();

    $this->actingAs($staff, 'staff')->post('/admin/logout')->assertRedirect(route('admin.login'));

    $this->assertGuest('staff');
    expect(AuditLog::query()->where('action', 'identity.staff.logout')->exists())->toBeTrue();
});
