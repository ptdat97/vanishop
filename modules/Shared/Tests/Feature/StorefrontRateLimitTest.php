<?php

use Modules\Shared\Http\RateLimits;

/*
| G23 (0.5.162): máy chủ storefront ngoài (Next.js dựng trang phía server) gửi X-Vani-Storefront-Key → hạn mức riêng theo
| khoá; không có/sai khoá → theo IP như cũ.
*/

beforeEach(function () {
    config([
        'vanishop.rate_limits.storefront_api' => 2,
        'vanishop.rate_limits.storefront_trusted' => 4,
        'vanishop.storefront.trusted_keys' => [str_repeat('k', 32)],
    ]);
});

it('không khoá hoặc sai khoá: tính theo IP; khoá đúng: hạn mức riêng của khoá, không chung với IP', function () {
    $this->getJson('/api/storefront/v1/store')->assertOk();
    $this->getJson('/api/storefront/v1/store', [RateLimits::STOREFRONT_KEY_HEADER => 'sai'])->assertOk();
    $this->getJson('/api/storefront/v1/store')->assertStatus(429);

    foreach (range(1, 4) as $ignored) {
        $this->getJson('/api/storefront/v1/store', [RateLimits::STOREFRONT_KEY_HEADER => str_repeat('k', 32)])->assertOk();
    }
    $this->getJson('/api/storefront/v1/store', [RateLimits::STOREFRONT_KEY_HEADER => str_repeat('k', 32)])->assertStatus(429)
        ->assertJsonPath('error.code', 'http.429');
});

it('khóa máy chủ chỉ nâng hạn mức cho lượt đọc công khai không kèm token', function () {
    $key = [RateLimits::STOREFRONT_KEY_HEADER => str_repeat('k', 32)];
    $this->getJson('/api/storefront/v1/store', $key)->assertOk()->assertHeader('X-RateLimit-Limit', '4');
    $this->getJson('/api/storefront/v1/store', $key + ['X-Vani-Cart-Token' => 'cart-token'])
        ->assertOk()->assertHeader('X-RateLimit-Limit', '2');
    $this->postJson('/api/storefront/v1/products/views', ['product_id' => 0], $key)
        ->assertNoContent()->assertHeader('X-RateLimit-Limit', '2');
});

it('chỉ công nhận khóa qua HTTPS ở production', function () {
    $this->app->instance('env', 'production');
    $headers = [RateLimits::STOREFRONT_KEY_HEADER => str_repeat('k', 32)];

    $this->getJson('/api/storefront/v1/store', $headers)->assertOk()->assertHeader('X-RateLimit-Limit', '2');
    $this->withServerVariables(['HTTPS' => 'on'])
        ->getJson('https://localhost/api/storefront/v1/store', $headers)->assertOk()->assertHeader('X-RateLimit-Limit', '4');
});

it('xem sản phẩm không trừ vào hạn mức huỷ đơn, thanh toán lại (G50); mỗi thao tác vẫn giữ hạn mức của mình', function () {
    config(['vanishop.rate_limits.storefront_api' => 100]);
    $order = '/api/storefront/v1/orders/'.str_repeat('0', 26);
    foreach (range(1, 12) as $ignored) {
        $this->postJson('/api/storefront/v1/products/views', ['product_id' => 0])->assertNoContent();
    }
    foreach (['cancel', 'payment/retry', 'received'] as $action) {
        expect($this->postJson("{$order}/{$action}")->headers->get('X-RateLimit-Remaining'))->toBe('9');
    }

    foreach (range(1, 9) as $ignored) {
        $this->postJson("{$order}/cancel");
    }
    $this->postJson("{$order}/cancel")->assertTooManyRequests();
    expect($this->postJson("{$order}/payment/retry")->status())->not->toBe(429);
});
