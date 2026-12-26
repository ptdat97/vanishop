<?php

declare(strict_types=1);

namespace Modules\Storefront\Application;

use Modules\Customer\Contracts\CustomerSessions;
use Modules\Extension\Contracts\AccountPages;
use Modules\Extension\Contracts\PluginDirectory;
use Modules\Shared\Context\CurrentContext;
use Modules\Shared\Contracts\Markets;
use Modules\Shared\Contracts\Settings;
use Modules\Shared\Contracts\ShippingAddresses;
use Modules\Shared\Support\Countries;
use Modules\Shared\Support\MoneyFormatter;
use Modules\Shared\Support\StoreLocale;
use Modules\Storefront\Application\Theme\Themes;
use Modules\Storefront\Application\Theme\ThemeSettings;

/**
 * "Vỏ" của cửa hàng cho mọi kênh (ADR-044): thông tin cần để dựng đầu/chân trang và quyết định
 * cách hiển thị — Storefront API `GET /store` và layout Blade đọc cùng một chỗ. Chỉ dữ liệu công khai.
 */
final class StoreProfile
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Themes $themes,
        private readonly ThemeSettings $themeSettings,
        private readonly PriceVisibility $prices,
        private readonly MoneyFormatter $money,
        private readonly PluginDirectory $plugins,
        private readonly AccountPages $accountPages,
        private readonly Enrichment $enrichment,
        private readonly CurrentContext $context,
        private readonly Markets $markets,
        private readonly CustomerSessions $customers,
        private readonly ShippingAddresses $addresses,
    ) {}

    /**
     * @return array{
     *     name: string,
     *     locale: array{current: string, default: string, supported: list<array{code: string, label: string}>},
     *     currency: array{currency: string, exponent: int, thousands_separator: string, decimal_separator: string, symbol: string, symbol_first: bool, compact_units: list<string>},
     *     market: array{current: string, options: list<array{country: string, label: string, market: string, currency: string}>},
     *     prices: array{visibility: string, hidden: bool},
     *     guest_checkout: bool,
     *     phone_login: bool,
     *     registration_consent: array{documents: list<array{label: string, url: string}>}|null,
     *     popular_searches: list<string>,
     *     menu_locations: list<array{code: string, label: string, depth: int}>,
     *     theme: array{settings: array<string, array<string, mixed>>},
     *     plugins: object,
     *     account_pages: list<array{plugin: string, key: string, label: string, order: int}>,
     *     extensions?: array<string, array<string, mixed>>
     * }
     */
    public function present(string $locale): array
    {
        $market = $this->context->market() ?? $this->markets->default();
        $terms = $this->customers->registrationConsent($locale);

        $profile = [
            'name' => (string) config('app.name'),
            'locale' => ['current' => $locale, 'default' => StoreLocale::default(), 'supported' => StoreLocale::options()],
            // Quy tắc định dạng tiền của cửa hàng (ký hiệu, dấu phân cách, số chữ số lẻ) — client định dạng giống server.
            'currency' => $this->currencyRules($market->currencyCode, $locale),
            // "Giao đến" (ADR-061): client gửi mã thị trường qua header `X-Vani-Market`.
            'market' => ['current' => $market->code, 'options' => $this->shipTo($locale)],
            'prices' => [
                'visibility' => $this->prices->membersOnly() ? PriceVisibility::MEMBERS : PriceVisibility::PUBLIC,
                // Giá có bị ẩn với người đang xem (khách chưa đăng nhập khi cửa hàng chỉ hiện giá cho thành viên).
                'hidden' => $this->prices->hidden(),
            ],
            'guest_checkout' => (bool) $this->settings->get('core', 'storefront.guest_checkout', true),
            // Hiện lựa chọn đăng nhập bằng mã gửi tới SĐT không.
            'phone_login' => $this->customers->phoneLoginEnabled(),
            // Điều khoản khách phải tích đồng ý (`accept_terms`) khi mở tài khoản; null = không hỏi.
            'registration_consent' => $terms === null ? null : ['documents' => $terms->documents],
            'popular_searches' => $this->popularSearches(),
            'menu_locations' => array_map(fn (string $code, array $location): array => ['code' => $code, 'label' => (string) $location['label'], 'depth' => (int) $location['depth']], array_keys($this->themes->menuLocations()), $this->themes->menuLocations()),
            // Cài đặt đầu/chân trang của theme (Admin → Giao diện → Đầu & chân trang), đã chọn theo ngôn ngữ.
            'theme' => ['settings' => $this->themeSettings->values($locale)],
            // Plugin đang bật có mặt trên storefront → cài đặt công khai (G19): storefront ngoài biết tính năng nào đang bật.
            'plugins' => (object) array_map(fn (array $settings): object => (object) $settings, $this->plugins->storefrontFeatures()),
            // Mục plugin thêm vào menu tài khoản (G3): storefront ngoài hiện đúng nhãn/thứ tự, dữ liệu lấy qua API `/x/<plugin>`.
            'account_pages' => array_map(fn (array $page): array => ['plugin' => $page['plugin'], 'key' => $page['page'], 'label' => (string) __($page['label']), 'order' => $page['order']], $this->accountPages->active()),
        ];

        // Dữ liệu plugin cho cả cửa hàng (StorefrontEnricher resource `store`, 0.5.195), vd. thanh thông báo: `extensions.<plugin-id>`.
        $extensions = $this->enrichment->applyOne('store', ['id' => 'store', ...$profile])['extensions'] ?? [];

        return $extensions === [] ? $profile : [...$profile, 'extensions' => $extensions];
    }

    /**
     * Các nước cửa hàng đang giao tới, thị trường mặc định đứng đầu, kèm bộ ô địa chỉ và ô bắt buộc của từng nước.
     *
     * @return list<array{country: string, label: string, market: string, currency: string, directory: bool, region_required: bool, postal_code: bool, postal_code_required: bool}>
     */
    public function shipTo(string $locale): array
    {
        $options = [];
        foreach ($this->markets->active() as $market) {
            foreach ($market->countries as $country) {
                $options[] = [
                    'country' => $country, 'label' => Countries::name($country, $locale), 'market' => $market->code, 'currency' => $market->currencyCode,
                    ...$this->addresses->format($country),
                ];
            }
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public function popularSearches(): array
    {
        return PopularSearches::from($this->settings);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function themeSettings(string $locale): array
    {
        return $this->themeSettings->values($locale);
    }

    /**
     * `MoneyFormatter::rules()` (camelCase, dùng chung với Admin/Inertia) theo quy ước JSON `snake_case` của Storefront API.
     *
     * @return array{currency: string, exponent: int, thousands_separator: string, decimal_separator: string, symbol: string, symbol_first: bool, compact_units: list<string>}
     */
    private function currencyRules(string $currency, string $locale): array
    {
        $rules = $this->money->rules($currency, $locale);

        return [
            'currency' => $rules['currency'],
            'exponent' => $rules['exponent'],
            'thousands_separator' => $rules['thousandsSeparator'],
            'decimal_separator' => $rules['decimalSeparator'],
            'symbol' => $rules['symbol'],
            'symbol_first' => $rules['symbolFirst'],
            'compact_units' => $rules['compactUnits'],
        ];
    }
}
