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
