<?php

declare(strict_types=1);

namespace Plugin\ZaloZns\Connection;

use Modules\Shared\Contracts\Settings;
use Plugin\ZaloZns\ZaloZnsServiceProvider;

/** Cấu hình plugin ở Admin → Plugin. */
final class ZaloSettings
{
    public function __construct(private readonly Settings $settings) {}

    public function appId(): string
    {
        return $this->text('app_id');
    }

    public function appSecret(): string
    {
        return $this->text('app_secret');
    }

    /** Khoá bí mật của OA dùng ký webhook (khác khoá bí mật của ứng dụng). */
    public function webhookSecret(): string
    {
        return $this->text('webhook_secret');
    }

    public function developmentMode(): bool
    {
        return $this->text('mode') === 'development';
    }

    public function otpEnabled(): bool
    {
        return (bool) $this->settings->get(ZaloZnsServiceProvider::ID, 'otp_enabled', false);
    }

    public function otpTemplateId(): string
    {
        return $this->text('otp_template_id');
    }

    private function text(string $key): string
    {
        return trim((string) $this->settings->get(ZaloZnsServiceProvider::ID, $key, ''));
    }
}
