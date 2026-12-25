<?php

use Illuminate\Support\Facades\Http;
use Modules\Catalog\Tests\Feature\CatalogTestHelpers as T;
use Modules\Checkout\Tests\Feature\CheckoutTestHelpers as C;
use Modules\Customer\Testing\OtpSenderContract;
use Modules\Extension\Application\Plugins\PluginManager;
use Modules\Extension\Testing\PluginHealthCheckContract;
use Modules\Notification\Contracts\Data\OutgoingMessage;
use Modules\Notification\Contracts\Data\Recipient;
use Modules\Notification\Testing\NotificationChannelContract;
use Modules\Shared\Contracts\Settings;
use Plugin\ZaloZns\Authentication\ZnsOtpSender;
use Plugin\ZaloZns\Connection\ZaloHealthCheck;
use Plugin\ZaloZns\Messaging\ZnsChannel;
use Plugin\ZaloZns\Persistence\Connection;
use Plugin\ZaloZns\ZaloZnsServiceProvider;

require_once __DIR__.'/../../../../../modules/Checkout/Tests/Feature/CheckoutTestHelpers.php';

beforeEach(function () {
    C::store();
    T::seed(function (): void {
        app(PluginManager::class)->install(ZaloZnsServiceProvider::ID);
        app(PluginManager::class)->enable(ZaloZnsServiceProvider::ID);
        app()->register(ZaloZnsServiceProvider::class);
        foreach (['app_id' => 'app', 'app_secret' => 'secret', 'otp_enabled' => true, 'otp_template_id' => 'OTP'] as $key => $value) {
            app(Settings::class)->set(ZaloZnsServiceProvider::ID, $key, $value);
        }
    });
    Connection::query()->create(['app_id' => 'app', 'access_token' => 'token', 'refresh_token' => 'refresh', 'access_expires_at' => now()->addDay()]);
});

PluginHealthCheckContract::define('vani.zalo-zns', fn () => app(ZaloHealthCheck::class));

NotificationChannelContract::define(
    'vani.zalo-zns',
    fn () => app(ZnsChannel::class),
    fn () => new OutgoingMessage(1, 'order_placed:1:zns', 'order_placed', new Recipient(phone: '+84912345678'), null, null, ['template_id' => 'T1', 'params' => ['order_code' => 'LU-01']], 1),
    new Recipient(email: 'lan@example.com'),
    succeed: fn () => Http::fake(['business.openapi.zalo.me/*' => Http::response(['error' => 0, 'data' => ['msg_id' => 'm']])]),
    failTemporarily: fn () => Http::fake(['business.openapi.zalo.me/*' => Http::response('down', 503)]),
);

OtpSenderContract::define(
    'vani.zalo-zns',
    fn () => app(ZnsOtpSender::class),
    succeed: fn () => Http::fake(['business.openapi.zalo.me/*' => Http::response(['error' => 0, 'data' => ['msg_id' => 'm']])]),
    fail: fn () => Http::fake(['business.openapi.zalo.me/*' => Http::response(['error' => -118, 'message' => 'Zalo account not existed'])]),
);
