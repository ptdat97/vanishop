<?php

/*
| Sanctum chỉ dùng cho phiên khách storefront (module Customer, ADR-057): personal access token Bearer. Không dùng
| xác thực SPA theo cookie của Sanctum — trang storefront cùng nguồn đọc token trong phiên web (Customer đăng ký
| `Sanctum::getAccessTokenFromRequestUsing`). Hạn token đặt khi tạo (`vanishop.customer.token_ttl_days`).
*/
return [
    'stateful' => [],

    'guard' => [],

    'expiration' => null,

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', ''),

    // Ghi `last_used_at` (CustomerAccessToken chỉ ghi tối đa 5 phút một lần).
    'last_used_at' => true,

    // Không cần route `/sanctum/csrf-cookie`.
    'routes' => false,
];
