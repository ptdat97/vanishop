<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Identity\Persistence\Models\StaffUser;
use Modules\Shared\Support\StoreClock;
use Modules\Tenancy\Contracts\Settings;

/*
| Múi giờ cửa hàng đặt trong Admin → Cài đặt → Cửa hàng (`core` · `locale.timezone`); chưa đặt → `vanishop.locale.timezone`
| (`VANI_TIMEZONE`). Lịch chạy theo múi giờ cửa hàng khi `APP_SCHEDULE_TIMEZONE` không đặt.
*/

beforeEach(function () {
    config(['vanishop.locale.timezone' => 'Asia/Ho_Chi_Minh']);
    $this->actingAs(StaffUser::factory()->withPermissions(['admin.access', 'settings.manage'])->create(), 'staff');
});

it('chưa đặt trong Admin: theo VANI_TIMEZONE; ô chọn ở nhóm Cửa hàng, mặc định là giá trị đó', function () {
    expect(StoreClock::timezone())->toBe('Asia/Ho_Chi_Minh');

    $this->get('/admin/settings/store')->assertInertia(fn (Assert $page) => $page
        ->where('fields', fn (mixed $fields) => ($field = collect($fields)->firstWhere('key', 'locale.timezone')) !== null
            && $field['type'] === 'select'
            && $field['options']['Asia/Ho_Chi_Minh'] === 'Asia/Ho_Chi_Minh (UTC+07:00)'
            && $field['options']['UTC'] === 'UTC (UTC+00:00)'));
});

it('đặt trong Admin: giờ hiển thị / nhập, giờ hiện tại và giao diện Admin theo múi giờ mới; xoá thì về VANI_TIMEZONE', function () {
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => ['locale.timezone' => 'Asia/Tokyo']])->assertSessionHasNoErrors();

    $this->travelTo(Carbon::parse('2026-12-11 18:30:00', 'UTC'));
    expect(StoreClock::timezone())->toBe('Asia/Tokyo')
        ->and(StoreClock::format('2026-12-11 18:30:00', 'datetime'))->toBe('12/12/2026 03:30')
        ->and(StoreClock::fromInput('2026-12-12T03:30')->toDateTimeString())->toBe('2026-12-11 18:30:00')
        ->and(StoreClock::now()->format('Y-m-d H:i P'))->toBe('2026-12-12 03:30 +09:00');
    $this->get('/admin/settings/store')->assertInertia(fn (Assert $page) => $page->where('app.clock.timezone', 'Asia/Tokyo'));

    $this->put('/admin/settings', ['namespace' => 'core', 'values' => ['locale.timezone' => '']])->assertSessionHasNoErrors();
    expect(StoreClock::timezone())->toBe('Asia/Ho_Chi_Minh');
});

it('chỉ nhận múi giờ IANA trong danh sách; giá trị lưu sai (sửa thẳng DB) bị bỏ qua', function () {
    $this->put('/admin/settings', ['namespace' => 'core', 'values' => ['locale.timezone' => 'Sao_Hoa/Can_Cu']])->assertSessionHasErrors('values.locale.timezone');
    expect(StoreClock::timezone())->toBe('Asia/Ho_Chi_Minh');

    app(Settings::class)->set('core', 'locale.timezone', 'Asia/Tokyo');
    DB::table('settings')->where(['namespace' => 'core', 'key' => 'locale.timezone'])->update(['value' => json_encode('Khong/Ton_Tai')]);
    app()->forgetScopedInstances();
    expect(StoreClock::timezone())->toBe('Asia/Ho_Chi_Minh');
});

it('lịch chạy theo múi giờ cửa hàng khi APP_SCHEDULE_TIMEZONE không đặt; đặt thì giữ', function (?string $scheduleTimezone, string $expected) {
    config(['app.schedule_timezone' => $scheduleTimezone]);
    app(Settings::class)->set('core', 'locale.timezone', 'Asia/Bangkok');
    app()->forgetInstance(Schedule::class);

    $events = app(Schedule::class)->events();

    expect($events)->not->toBeEmpty()
        ->and(collect($events)->pluck('timezone')->unique()->values()->all())->toBe([$expected]);
})->with([
    'không đặt' => [null, 'Asia/Bangkok'],
    'đặt riêng' => ['UTC', 'UTC'],
]);
