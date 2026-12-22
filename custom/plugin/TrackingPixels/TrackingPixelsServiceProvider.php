<?php

declare(strict_types=1);

namespace Plugin\TrackingPixels;

use Modules\Extension\PluginServiceProvider;
use Modules\Identity\Contracts\PermissionRegistry;
use Modules\Ordering\Events\OrderPlaced;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Contracts\Data\SlotView;
use Modules\Storefront\Contracts\StorefrontEnricher;
use Plugin\TrackingPixels\Infrastructure\CartEventsEnricher;
use Plugin\TrackingPixels\Infrastructure\ClientConfig;
use Plugin\TrackingPixels\Infrastructure\OrderEventsEnricher;
use Plugin\TrackingPixels\Infrastructure\Payloads;
use Plugin\TrackingPixels\Infrastructure\ProductCardEventsEnricher;
use Plugin\TrackingPixels\Infrastructure\ProductEventsEnricher;
use Plugin\TrackingPixels\Infrastructure\QueueServerPurchase;
use Plugin\TrackingPixels\Infrastructure\TrackingSettings;

/**
 * Theo dõi quảng cáo: Meta Pixel, GA4, GTM ở trình duyệt (sau khi khách đồng ý cookie) + sự kiện mua từ server
 * (Meta Conversions API, GA4 Measurement Protocol). Đặc tả: docs/05-plugin/specs/tracking-pixels.md.
 */
final class TrackingPixelsServiceProvider extends PluginServiceProvider
{
    public const string ID = 'vani.tracking-pixels';

    protected function pluginId(): string
    {
        return self::ID;
    }

    public function boot(): void
    {
        // Chuỗi giao diện storefront của plugin theo ngôn ngữ (khoá = câu tiếng Việt, ADR-038); theme ghi đè được.
        $this->translations($this->pluginPath('Resources/lang'), 'vani-tracking-pixels');
        $this->settings($this->definitions(), [PermissionRegistry::PRESET_MARKETING]);
        $this->storefrontViews($this->pluginPath('Resources/views'), 'vani-tracking-pixels');
        // Nguồn của gtm.js/gtag.js, fbevents.js và nơi chúng gửi số liệu (CSP storefront, security §5.1).
        $this->contentSources(
            script: ['https://*.googletagmanager.com', 'https://connect.facebook.net'],
            connect: ['https://*.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.google.com', 'https://*.google.com.vn', 'https://*.g.doubleclick.net', 'https://*.facebook.com', 'https://connect.facebook.net'],
        );
        // Một nguồn cho Blade và storefront ngoài (G41): dữ liệu sự kiện qua enricher (`extensions.vani.tracking-pixels`),
        // script `tracking.js` dùng chung, cấu hình qua `GET /x/vani-tracking-pixels/config`.
        $this->contribute(StorefrontEnricher::TAG, ProductEventsEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, ProductCardEventsEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, CartEventsEnricher::class);
        $this->contribute(StorefrontEnricher::TAG, OrderEventsEnricher::class);
        $this->storefrontRoutes($this->pluginPath('Http/routes/storefront-api.php'));

        $client = fn (): ClientConfig => $this->app->make(ClientConfig::class);
        $this->onSlot('vani.storefront.layout.head', fn (): ?SlotView => ($config = $client()->config()) === null
            ? null
            : new SlotView('vani-tracking-pixels::head', ['config' => $config, 'scriptSrc' => $client()->scriptUrl()]));
        $this->onSlot('vani.storefront.layout.body_end', fn (): ?SlotView => $this->tracking()->anyConfigured() && $this->tracking()->consentMode() === 'banner'
            ? new SlotView('vani-tracking-pixels::consent-banner', ['text' => $client()->consentText(app()->getLocale())])
            : null);

        $this->onSlot('vani.storefront.pdp.after_details', fn (array $product): ?SlotView => isset($product['extensions'][self::ID]['view_item'])
            ? $this->events([['view_item', $product['extensions'][self::ID]['view_item']]])
            : null);
        $this->onSlot('vani.storefront.plp.before_listing', function (array $context, array $listing): ?SlotView {
            $events = [['view_item_list', Payloads::viewItemList($context, $listing)]];
            if ($context['type'] === 'search' && ($term = trim((string) request()->query('q', ''))) !== '') {
                array_unshift($events, ['search', ['search_term' => $term]]);
            }

            return $this->events($events);
        });
        $this->onSlot('vani.storefront.checkout.before_submit', fn (array $quote): ?SlotView => $quote['lines'] === [] ? null : $this->events([['begin_checkout', Payloads::beginCheckout($quote)]]));
        $this->onSlot('vani.storefront.order.after_summary', fn (array $order): ?SlotView => isset($order['extensions'][self::ID]['purchase'])
            ? $this->events([['purchase', $order['extensions'][self::ID]['purchase']]])
            : null);

        $this->onEvent(OrderPlaced::class, QueueServerPurchase::class);
    }

    private function tracking(): TrackingSettings
    {
        return $this->app->make(TrackingSettings::class);
    }

    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $events
     */
    private function events(array $events): ?SlotView
    {
        return $this->tracking()->anyConfigured() ? new SlotView('vani-tracking-pixels::events', ['events' => $events]) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function definitions(): array
    {
        $definitions = [
            ['key' => 'meta_pixel_id', 'label' => 'Meta Pixel ID', 'help' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.example_123456789012345_empty_meta_off', 'rules' => ['regex:/^\d{5,20}$/']],
            ['key' => 'ga4_measurement_id', 'label' => 'GA4 Measurement ID', 'help' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.example_xxxxxxxxxx_empty_ga4_off', 'rules' => ['regex:/^G-[A-Z0-9]{4,20}$/']],
            ['key' => 'gtm_container_id', 'label' => 'Google Tag Manager ID', 'help' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.example_gtm_xxxxxxx_empty_gtm', 'rules' => ['regex:/^GTM-[A-Z0-9]{4,12}$/']],
            ['key' => 'consent_mode', 'label' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.cookie_consent', 'type' => 'select', 'default' => 'banner',
                'options' => ['banner' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.show_plugin_s_consent_bar', 'custom' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.cookie_another_consent_tool', 'none' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.do_not_ask_always_run'],
                'help' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.without_consent_ad_scripts_not'],
            ['key' => 'consent_cookie_name', 'label' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.consent_cookie_name', 'help' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.consent_cookie_name_help', 'rules' => ['max:100', 'regex:/^[A-Za-z0-9_.-]+$/']],
            ['key' => 'consent_cookie_value', 'label' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.consent_cookie_value', 'help' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.consent_cookie_value_help', 'rules' => ['max:200']],
            ['key' => 'meta_capi_enabled', 'label' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.send_purchase_events_from_server', 'type' => 'bool'],
            ['key' => 'meta_access_token', 'label' => 'Meta Conversions API access token', 'type' => 'secret'],
            ['key' => 'meta_test_event_code', 'label' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.meta_test_event_code', 'help' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.only_when_testing_events_manager'],
            ['key' => 'ga4_mp_enabled', 'label' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.send_purchase_events_from_server_2', 'type' => 'bool'],
            ['key' => 'ga4_api_secret', 'label' => 'GA4 API secret', 'type' => 'secret'],
            ['key' => 'debug', 'label' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.debug_mode', 'type' => 'bool', 'help' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.logs_send_errors_uses_ga4'],
        ];
        foreach (StoreLocale::supported() as $locale) {
            $definitions[] = ['key' => "consent_text.{$locale}", 'label' => 'vani-tracking-pixels::texts.tracking_pixels_service_provider.consent_bar_text_locale', 'type' => 'text'];
        }

        return $definitions;
    }
}
