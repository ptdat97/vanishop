<?php

declare(strict_types=1);

namespace Plugin\ZaloZns;

use Illuminate\Contracts\Foundation\Application;
use Modules\Customer\Contracts\OtpSender;
use Modules\Extension\Contracts\PluginHealthCheck;
use Modules\Extension\PluginServiceProvider;
use Modules\Notification\Contracts\NotificationChannel;
use Modules\Tenancy\Contracts\Settings;
use Plugin\ZaloZns\Infrastructure\ZnsChannel;
use Plugin\ZaloZns\Infrastructure\ZnsClient;
use Plugin\ZaloZns\Infrastructure\ZnsHealthCheck;
use Plugin\ZaloZns\Infrastructure\ZnsOtpSender;

final class ZaloZnsServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.zalo-zns';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function register(): void
    {
        $this->mergeConfigFrom($this->pluginPath('Config/zalo-zns.php'), 'vani.zalo-zns');

        $this->app->bind(ZnsClient::class, function (Application $app): ZnsClient {
            $settings = $app->make(Settings::class);
            $explicit = $settings->explicit(self::ID);
            $credentialsMatchDefaults = true;
            foreach (['app_id', 'app_secret', 'refresh_token'] as $key) {
                if (array_key_exists($key, $explicit) && (string) $explicit[$key] !== (string) config("vani.zalo-zns.{$key}", '')) {
                    $credentialsMatchDefaults = false;
                    break;
                }
            }
            $cacheStore = $settings->get(self::ID, 'cache_store', config('vani.zalo-zns.cache_store'));

            return new ZnsClient(
                $app->make('cache')->store($cacheStore === 'default' ? null : $cacheStore),
                (string) $settings->get(self::ID, 'api_base', config('vani.zalo-zns.api_base')),
                (string) $settings->get(self::ID, 'oauth_base', config('vani.zalo-zns.oauth_base')),
                (string) $settings->get(self::ID, 'app_id', config('vani.zalo-zns.app_id')),
                (string) $settings->get(self::ID, 'app_secret', config('vani.zalo-zns.app_secret')),
                (string) $settings->get(self::ID, 'refresh_token', config('vani.zalo-zns.refresh_token')),
                (string) $settings->get(self::ID, 'mode', config('vani.zalo-zns.mode', 'production')),
                $credentialsMatchDefaults,
            );
        });
        $this->app->bind(ZnsOtpSender::class, function (Application $app): ZnsOtpSender {
            $settings = $app->make(Settings::class);

            return new ZnsOtpSender(
                $app->make(ZnsClient::class),
                (string) $settings->get(self::ID, 'otp_template_id', config('vani.zalo-zns.otp_template_id')),
                (string) $settings->get(self::ID, 'otp_param', config('vani.zalo-zns.otp_param', 'otp')),
            );
        });
    }

    public function boot(): void
    {
        $this->translations($this->pluginPath('Resources/lang'), 'vani-zalo-zns');
        $cacheStoreOptions = ['default' => 'vani-zalo-zns::texts.zalo_zns_service_provider.application_default_cache_store'];
        foreach (array_keys((array) config('cache.stores', [])) as $store) {
            $cacheStoreOptions[$store] = $store;
        }
        $this->settings([
            ['key' => 'api_base', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.api_base', 'type' => 'secret', 'default' => config('vani.zalo-zns.api_base'), 'help' => 'vani-zalo-zns::texts.zalo_zns_service_provider.advanced_endpoint', 'rules' => ['url', 'regex:~^https://business\.openapi\.zalo\.me(?:/.*)?$~i']],
            ['key' => 'oauth_base', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.oauth_base', 'type' => 'secret', 'default' => config('vani.zalo-zns.oauth_base'), 'help' => 'vani-zalo-zns::texts.zalo_zns_service_provider.advanced_endpoint', 'rules' => ['url', 'regex:~^https://oauth\.zaloapp\.com(?:/.*)?$~i']],
            ['key' => 'app_id', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.app_id', 'default' => config('vani.zalo-zns.app_id', ''), 'help' => 'vani-zalo-zns::texts.zalo_zns_service_provider.app_id_help'],
            ['key' => 'app_secret', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.app_secret', 'type' => 'secret', 'default' => config('vani.zalo-zns.app_secret', ''), 'help' => 'vani-zalo-zns::texts.zalo_zns_service_provider.app_secret_help'],
            ['key' => 'refresh_token', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.refresh_token', 'type' => 'secret', 'default' => config('vani.zalo-zns.refresh_token', ''), 'help' => 'vani-zalo-zns::texts.zalo_zns_service_provider.refresh_token_help'],
            ['key' => 'cache_store', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.token_cache_store', 'type' => 'select', 'default' => config('vani.zalo-zns.cache_store', 'default'), 'options' => $cacheStoreOptions, 'help' => 'vani-zalo-zns::texts.zalo_zns_service_provider.cache_store_help'],
            ['key' => 'mode', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.mode', 'type' => 'select', 'options' => [
                'production' => 'vani-zalo-zns::texts.zalo_zns_service_provider.production',
                'development' => 'vani-zalo-zns::texts.zalo_zns_service_provider.development',
            ], 'default' => config('vani.zalo-zns.mode', 'production'), 'help' => 'vani-zalo-zns::texts.zalo_zns_service_provider.mode_help'],
            ['key' => 'otp_template_id', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.otp_template_id', 'default' => config('vani.zalo-zns.otp_template_id', '')],
            ['key' => 'otp_param', 'label' => 'vani-zalo-zns::texts.zalo_zns_service_provider.otp_param', 'default' => config('vani.zalo-zns.otp_param', 'otp')],
        ]);
        $this->contribute(PluginHealthCheck::TAG, ZnsHealthCheck::class);
        $this->contribute(NotificationChannel::TAG, ZnsChannel::class);
        $this->contribute(OtpSender::TAG, ZnsOtpSender::class);
    }
}
