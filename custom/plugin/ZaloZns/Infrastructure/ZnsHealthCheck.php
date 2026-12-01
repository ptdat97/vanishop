<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Infrastructure;

use Modules\Extension\Contracts\Data\HealthStatus;
use Modules\Extension\Contracts\PluginHealthCheck;
use Modules\Tenancy\Contracts\Settings;
use Plugin\ZaloZns\ZaloZnsServiceProvider;

/**
 * Kiểm tra cấu hình Zalo ZNS (không gọi mạng): thiếu app/refresh token → không gửi được; chế độ thử → không tới khách.
 */
final class ZnsHealthCheck implements PluginHealthCheck
{
    public function __construct(private readonly Settings $settings) {}

    public function check(): HealthStatus
    {
        $appId = (string) $this->settings->get(ZaloZnsServiceProvider::ID, 'app_id', config('vani.zalo-zns.app_id'));
        $appSecret = (string) $this->settings->get(ZaloZnsServiceProvider::ID, 'app_secret', config('vani.zalo-zns.app_secret'));
        $refreshToken = (string) $this->settings->get(ZaloZnsServiceProvider::ID, 'refresh_token', config('vani.zalo-zns.refresh_token'));
        $mode = (string) $this->settings->get(ZaloZnsServiceProvider::ID, 'mode', config('vani.zalo-zns.mode', 'production'));

        if ($appId === '' || $appSecret === '') {
            return HealthStatus::error(__('vani-zalo-zns::texts.zalo_zns_health_check.app_credentials_missing'));
        }
        if ($refreshToken === '') {
            return HealthStatus::error(__('vani-zalo-zns::texts.zalo_zns_health_check.refresh_token_missing'));
        }
        if ($mode !== 'production') {
            return HealthStatus::warning(__('vani-zalo-zns::texts.zalo_zns_health_check.development_mode'));
        }

        return HealthStatus::ok();
    }
}
