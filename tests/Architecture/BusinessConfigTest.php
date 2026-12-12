<?php

/*
| `.env` chỉ chứa cấu hình hệ thống; kinh doanh và vận hành có một nguồn duy nhất là Admin → Cài đặt (Owner 2026-12-12).
*/

it('cấu hình kinh doanh, vận hành không đọc từ .env', function () {
    $files = [
        base_path('.env.example'),
        ...glob(base_path('config/*.php')),
        ...glob(base_path('custom/plugin/*/Config/*.php')),
    ];
    $business = '/\bVANI_(CART|PRICING|TAX|PROMOTION|INVENTORY|FULFILLMENT|SHIPPING|ORDER|LOW_STOCK|CONFIRM_RECEIPT|PAYMENT_CAPTURE|RETURN_(WINDOW|POLICY|ATTACHMENTS_RETENTION)|THEME\b|TIMEZONE)\w*/';

    $found = [];
    foreach ($files as $file) {
        preg_match_all($business, (string) file_get_contents($file), $matches);
        foreach (array_unique($matches[0]) as $name) {
            $found[] = str_replace(base_path().'/', '', $file).": {$name}";
        }
    }

    expect($found)->toBe([]);
});
