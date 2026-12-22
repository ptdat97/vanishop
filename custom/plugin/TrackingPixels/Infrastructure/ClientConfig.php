<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels\Infrastructure;

use Modules\Extension\Contracts\PluginDirectory;
use Modules\Shared\Domain\Money\Currency;
use Modules\Shared\Support\StoreLocale;
use Plugin\TrackingPixels\TrackingPixelsServiceProvider;

/**
 * Cấu hình phía trình duyệt của `tracking.js` và chữ thanh đồng ý cookie — một nguồn cho head/thanh đồng ý của Blade và
 * `GET /x/vani-tracking-pixels/config` của storefront ngoài (G41). Không có khoá bí mật.
 */
final class ClientConfig
{
    public function __construct(
        private readonly TrackingSettings $tracking,
        private readonly PluginDirectory $plugins,
    ) {}

    /**
     * @return array{meta: string|null, ga4: string|null, gtm: string|null, consent: string, consent_cookie: array{name: string, value: string}|null, cookie: string, currency_exponent: int, debug: bool}|null null khi chưa cấu hình mã nào
     */
    public function config(): ?array
    {
        if (! $this->tracking->anyConfigured()) {
            return null;
        }

        return [
            'meta' => $this->tracking->metaPixelId(),
            'ga4' => $this->tracking->ga4Id(),
            'gtm' => $this->tracking->gtmId(),
            'consent' => $this->tracking->consentMode(),
            'consent_cookie' => $this->tracking->consentMode() === 'custom' ? $this->tracking->externalConsentCookie() : null,
            'cookie' => TrackingSettings::CONSENT_COOKIE,
            // Dữ liệu giỏ (`vani:cart-updated`) có tiền ở đơn vị nhỏ nhất; nền tảng nhận đơn vị chính.
            'currency_exponent' => Currency::of((string) config('vanishop.currency'))->exponent,
            'debug' => $this->tracking->debug(),
        ];
    }

    public function scriptUrl(): string
    {
        return $this->plugins->asset(TrackingPixelsServiceProvider::ID, 'tracking.js') ?? '';
    }

    /** Chữ thanh đồng ý cookie theo ngôn ngữ hiện tại (cài đặt → ngôn ngữ mặc định → câu mặc định của plugin). */
    public function consentText(string $locale): string
    {
        return $this->tracking->filled("consent_text.{$locale}")
            ?? $this->tracking->filled('consent_text.'.StoreLocale::default())
            ?? __('vani-tracking-pixels::texts.tracking_pixels_service_provider.we_use_cookies_measure_advertising');
    }
}
