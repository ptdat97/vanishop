<?php

use Illuminate\Support\Facades\DB;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Tests\Feature\CustomerTestHelpers as H;
use Tests\Support\QueryLog;

require_once __DIR__.'/../../../Checkout/Tests/Feature/CheckoutTestHelpers.php';
require_once __DIR__.'/../../../Customer/Tests/Feature/CustomerTestHelpers.php';

/*
| Trang tài khoản: route lồng `vani.customer-session` và `:required` — token của phiên xác thực một lần; controller đọc khách
| theo id đã nhận diện. GET tài khoản chạy trong phạm vi chỉ đọc: giỏ của khách (đầu trang) đọc một lần.
*/

it('trang tài khoản không lặp truy vấn: token xác thực một lần, giỏ của khách đọc một lần', function (string $path) {
    H::fakeOtp();
    ['s' => $s] = C::store();
    H::webLogin($this);
    $this->post('/gio-hang', ['variant_id' => $s->id, 'quantity' => 1]);
    $this->get($path)->assertOk();
    app()->forgetScopedInstances();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get($path)->assertOk();
    $queries = QueryLog::entries();
    $duplicates = collect($queries)->countBy(fn (array $query): string => serialize([$query['query'], $query['bindings']]))
        ->filter(fn (int $count): bool => $count > 1)->keys()->all();

    expect(count(array_filter($queries, fn (array $query): bool => str_contains($query['query'], 'from "personal_access_tokens"'))))->toBe(1)
        ->and($duplicates)->toBe([]);
})->with(['tổng quan' => '/tai-khoan', 'đơn hàng' => '/tai-khoan/don-hang', 'địa chỉ' => '/tai-khoan/dia-chi', 'hồ sơ' => '/tai-khoan/ho-so']);

it('trang tài khoản vẫn chuyển về đăng nhập khi token trong phiên không còn hiệu lực', function () {
    H::fakeOtp();
    H::webLogin($this);
    DB::table('personal_access_tokens')->delete();

    $this->get('/tai-khoan')->assertRedirect();
    $this->get('/tai-khoan/dang-nhap')->assertOk()->assertSee('name="password"', false);
});
