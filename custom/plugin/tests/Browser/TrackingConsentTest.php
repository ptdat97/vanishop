<?php

use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Shared\Context\ContextScope;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Settings;
use Plugin\TrackingPixels\TrackingPixelsServiceProvider;

require_once __DIR__.'/../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

/*
| vani.tracking-pixels, đồng ý theo cookie của công cụ khác (L130): chỉ nạp mã quảng cáo khi cookie có đúng mục đồng ý; khách
| rút đồng ý thì cookie của cửa hàng (server đọc khi gửi sự kiện mua) đổi theo. Thẻ script bị giữ lại, không gọi mạng thật.
*/

it('chỉ nạp GA4 khi cookie có đúng mục đồng ý; rút đồng ý thì vani_consent thành denied', function () {
    C::store();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(TrackingPixelsServiceProvider::ID);
        app(PluginManager::class)->enable(TrackingPixelsServiceProvider::ID);
    });
    app()->register(TrackingPixelsServiceProvider::class);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        foreach (['ga4_measurement_id' => 'G-TEST1234', 'consent_mode' => 'custom', 'consent_cookie_name' => 'CookieConsent', 'consent_cookie_value' => 'marketing:true'] as $key => $value) {
            app(Settings::class)->set(TrackingPixelsServiceProvider::ID, $key, $value);
        }
    });

    $page = visit('/');
    $page->script('() => { window.loaded = []; document.head.appendChild = (node) => { window.loaded.push(node.src); return node; }; }');
    $try = fn (string $cookie): array => $page->script("() => { document.cookie = 'CookieConsent=' + encodeURIComponent('{$cookie}') + '; path=/'; window.vaniTracking.track('search', {}); return [window.loaded.length, document.cookie.match(/vani_consent=(\\w+)/)[1]]; }");

    expect($try('{necessary:true,marketing:false}'))->toBe([0, 'denied'])
        ->and($try('{no-marketing:true}'))->toBe([0, 'denied'])
        ->and($try('{marketing:trueish}'))->toBe([0, 'denied'])
        ->and($try('{necessary:true,marketing:true}'))->toBe([1, 'granted'])
        ->and($page->script('() => window.loaded[0]'))->toStartWith('https://www.googletagmanager.com/gtag/js?id=G-TEST1234')
        ->and($try('{necessary:true,marketing:false}'))->toBe([1, 'denied']);
    $page->assertNoJavaScriptErrors();
});

it('sự kiện thêm giỏ gửi đúng số tiền của tiền tệ trong giỏ, không theo tiền tệ cửa hàng (ADR-061)', function () {
    C::store();
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(PluginManager::class)->install(TrackingPixelsServiceProvider::ID);
        app(PluginManager::class)->enable(TrackingPixelsServiceProvider::ID);
    });
    app()->register(TrackingPixelsServiceProvider::class);
    app(CurrentContext::class)->runAs(ContextScope::system('test'), function () {
        app(Settings::class)->set(TrackingPixelsServiceProvider::ID, 'ga4_measurement_id', 'G-TEST1234');
        app(Settings::class)->set(TrackingPixelsServiceProvider::ID, 'consent_mode', 'none');
    });

    $page = visit('/');
    $value = fn (int $amount, string $currency): mixed => $page->script("() => {
        document.head.appendChild = (node) => node;
        const before = (window.dataLayer || []).length;
        document.dispatchEvent(new CustomEvent('vani:cart-updated', { detail: { action: 'add', variant_id: 1, name: 'Áo', quantity: 2, unit_amount: {$amount}, currency: '{$currency}' } }));
        const sent = Array.from(window.dataLayer).slice(before).map((entry) => Array.from(entry)).find((entry) => entry[1] === 'add_to_cart');
        return [sent[2].currency, sent[2].value];
    }");

    expect($value(2_550, 'USD'))->toBe(['USD', 51])->and($value(300_000, 'VND'))->toBe(['VND', 600_000]);
});
