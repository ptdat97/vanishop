<?php

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Modules\Cart\Contracts\CartRejected;
use Modules\Catalog\Persistence\Models\Product;

/*
| Hợp đồng lỗi của /api/* (docs/06-api/api.md §2, ApiErrorRenderer): {"error": {code, message, details?, correlation_id}};
| mã ổn định, thông điệp theo locale, không lộ tên class/câu mặc định tiếng Anh, giữ header của lỗi HTTP.
*/

beforeEach(function () {
    config(['app.debug' => false]);
    Route::prefix('api/__contract')->group(function () {
        Route::get('model', fn () => Product::query()->findOrFail(999_999));
        Route::get('abort', fn () => abort(404, 'Không có đơn này.'));
        Route::get('forbidden', fn () => throw new AuthorizationException);
        Route::get('throttle', fn () => throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 30]));
        Route::get('auth', fn () => throw new AuthenticationException);
        Route::get('validation', fn () => throw ValidationException::withMessages(['email' => 'Email không hợp lệ.']));
        Route::get('deadlock', fn () => throw new QueryException('mysql', 'select * from stock_levels for update', [], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction')));
        Route::get('rule', fn () => throw CartRejected::closed());
        Route::get('crash', fn () => throw new RuntimeException('SQLSTATE secret detail'));
    });
});

it('lỗi HTTP chung: mã http.<status>, câu chung theo locale, không lộ tên class hay câu tiếng Anh của framework', function (string $path, int $status, string $message) {
    $response = $this->getJson("/api/__contract/{$path}")->assertStatus($status)
        ->assertJsonPath('error.code', "http.{$status}")
        ->assertJsonPath('error.message', $message)
        ->assertJsonStructure(['error' => ['code', 'message', 'correlation_id']]);

    expect($response->getContent())->not->toContain('Modules\\\\')->not->toContain('No query results');
})->with([
    'model không tồn tại' => ['model', 404, 'Không tìm thấy.'],
    'không có quyền' => ['forbidden', 403, 'Không có quyền thực hiện thao tác này.'],
    'quá tần suất' => ['throttle', 429, 'Quá nhiều yêu cầu, vui lòng thử lại sau.'],
]);

it('route không tồn tại / sai phương thức: câu chung theo locale, kể cả khi APP_DEBUG bật (G11)', function () {
    config(['app.debug' => true]);

    $this->getJson('/api/storefront/v1/menus/khong-ton-tai/x')->assertNotFound()
        ->assertJsonPath('error.code', 'http.404')->assertJsonPath('error.message', 'Không tìm thấy.');
    $this->deleteJson('/api/storefront/v1/store')->assertStatus(405)
        ->assertJsonPath('error.code', 'http.405')->assertJsonPath('error.message', 'Phương thức không được hỗ trợ.');
    $this->getJson('/api/__contract/abort')->assertNotFound()->assertJsonPath('error.message', 'Không có đơn này.');
});

it('thông điệp ứng dụng tự đặt khi abort được giữ; header Retry-After (429) và Allow (405) được giữ', function () {
    $this->getJson('/api/__contract/abort')->assertNotFound()->assertJsonPath('error.message', 'Không có đơn này.');
    $this->getJson('/api/__contract/throttle')->assertStatus(429)->assertHeader('Retry-After', '30');
    $this->postJson('/api/__contract/abort')->assertStatus(405)->assertJsonPath('error.code', 'http.405')->assertHeader('Allow');
});

it('chưa đăng nhập, dữ liệu không hợp lệ, lỗi máy chủ: mã riêng, lỗi máy chủ không lộ chi tiết', function () {
    $this->getJson('/api/__contract/auth')->assertUnauthorized()->assertJsonPath('error.code', 'auth.unauthenticated')->assertJsonPath('error.message', 'Cần đăng nhập.');
    $this->getJson('/api/__contract/validation')->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation.failed')
        ->assertJsonPath('error.details', [['field' => 'email', 'messages' => ['Email không hợp lệ.']]]);

    $crash = $this->getJson('/api/__contract/crash')->assertServerError()->assertJsonPath('error.code', 'server.error');
    expect($crash->getContent())->not->toContain('SQLSTATE');
});

it('vi phạm quy tắc nghiệp vụ (4xx cho khách) ghi log mức info; lỗi máy chủ vẫn mức error', function () {
    Log::spy();

    $this->getJson('/api/__contract/rule')->assertConflict()->assertJsonPath('error.code', 'cart.closed');
    $this->getJson('/api/__contract/crash')->assertServerError();

    Log::shouldHaveReceived('info')->withArgs(fn (string $message) => str_contains($message, 'đã đóng'))->once();
    Log::shouldHaveReceived('error')->withArgs(fn (string $message) => $message === 'SQLSTATE secret detail')->once();
});

it('deadlock / chờ khoá quá hạn → 503 server.busy kèm Retry-After, không lộ câu SQL', function () {
    $response = $this->getJson('/api/__contract/deadlock')->assertStatus(503)
        ->assertJsonPath('error.code', 'server.busy')
        ->assertJsonPath('error.message', 'Hệ thống đang bận, vui lòng thử lại.')
        ->assertHeader('Retry-After', '1');

    expect($response->getContent())->not->toContain('stock_levels')->not->toContain('Deadlock');
});
