<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Connection;

use Modules\Extension\Contracts\Data\HealthStatus;
use Modules\Extension\Contracts\PluginHealthCheck;
use Plugin\ZaloZns\Persistence\Template;

/** Kiểm tra cấu hình và kết nối, không gọi mạng. */
final class ZaloHealthCheck implements PluginHealthCheck
{
    public function __construct(private readonly ZaloSettings $settings, private readonly ZaloAccount $account) {}

    public function check(): HealthStatus
    {
        if ($this->settings->appId() === '' || $this->settings->appSecret() === '') {
            return HealthStatus::error(__('vani-zalo-zns::texts.health.credentials_missing'));
        }
        $connection = $this->account->connection();
        if (! $this->account->connected() || $connection?->refresh_expires_at?->isPast() === true) {
            return HealthStatus::error(__('vani-zalo-zns::texts.health.not_connected'));
        }
        if ($connection?->last_error !== null) {
            return HealthStatus::error(__('vani-zalo-zns::texts.health.last_error', ['error' => $connection->last_error]));
        }
        if ($this->settings->otpEnabled() && Template::query()->where('template_id', $this->settings->otpTemplateId())->where('status', Template::ENABLED)->doesntExist()) {
            return HealthStatus::warning(__('vani-zalo-zns::texts.health.otp_template'));
        }
        if ($this->settings->developmentMode()) {
            return HealthStatus::warning(__('vani-zalo-zns::texts.health.development_mode'));
        }
        if ($this->settings->webhookSecret() === '') {
            return HealthStatus::warning(__('vani-zalo-zns::texts.health.webhook_secret_missing'));
        }

        return HealthStatus::ok();
    }
}
