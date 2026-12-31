<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Mail;

use Illuminate\Support\Facades\App;
use Modules\Shared\Support\LocalizedUrls;
use Modules\Shared\Support\StorefrontOrigin;
use Modules\Storefront\Application\Seo\PageMeta;
use Modules\Storefront\Application\Seo\StoreShare;
use Modules\Storefront\Application\Theme\Themes;
use Modules\Storefront\Application\Theme\ThemeSettings;

/**
 * Bản HTML của email theo giao diện cửa hàng: logo, màu, góc bo từ token theme; liên hệ từ Đầu & chân trang. Mẫu tin vẫn chỉ
 * là chữ ({@see MailBody}), nên nhân viên sửa mẫu không đụng tới HTML.
 */
final class MailTheme
{
    /** Trình đọc email không hiểu biến CSS: token không phải mã hex thì dùng màu này. */
    private const array COLORS = [
        'color-primary' => '#181816',
        'color-surface' => '#ffffff',
        'color-subtle' => '#f4f3ef',
        'color-border' => '#e5e3dc',
        'color-accent' => '#6e6e66',
    ];

    public function __construct(
        private readonly Themes $themes,
        private readonly ThemeSettings $themeSettings,
        private readonly StoreShare $share,
    ) {}

    /**
     * @param  array<string, mixed>  $itemImages  dòng danh sách trong `$text` (không có `- `) => URL ảnh món
     */
    public function html(string $subject, string $text, array $itemImages = []): string
    {
        $locale = App::getLocale();
        $tokens = $this->themes->tokens();
        $colors = [];
        foreach (self::COLORS as $token => $default) {
            $colors[substr($token, 6)] = preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $tokens[$token] ?? '') === 1 ? $tokens[$token] : $default;
        }
        $footer = $this->themeSettings->values($locale)['footer'] ?? [];

        return view('storefront::mail.message', [
            'locale' => $locale,
            'subject' => $subject,
            'store' => (string) config('app.name'),
            'homeUrl' => LocalizedUrls::route('storefront.home'),
            'logo' => PageMeta::absoluteUrl($this->share->logo()),
            'colors' => [...$colors, 'on_primary' => self::readableOn($colors['primary'])],
            'radius' => preg_match('/^\d{1,2}px$/', $tokens['radius'] ?? '') === 1 ? $tokens['radius'] : '8px',
            'blocks' => MailBody::blocks($text, self::storeHosts()),
            'images' => array_filter(array_map(PageMeta::absoluteUrl(...), $itemImages)),
            'contacts' => array_values(array_filter(
                [$footer['contact_address'] ?? null, $footer['contact_phone'] ?? null, $footer['contact_email'] ?? null],
                fn (mixed $value): bool => is_string($value) && $value !== '',
            )),
        ])->render();
    }

    /**
     * @return list<string>
     */
    private static function storeHosts(): array
    {
        $hosts = array_map(fn (?string $url): string => strtolower((string) parse_url((string) $url, PHP_URL_HOST)), [(string) config('app.url'), url('/'), StorefrontOrigin::url()]);

        return array_values(array_unique(array_filter($hosts)));
    }

    /** Chữ trên nút: trắng hoặc đen tuỳ độ sáng của màu chính. */
    private static function readableOn(string $hex): string
    {
        $hex = ltrim($hex, '#');
        $hex = strlen($hex) === 3 ? $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2] : $hex;
        [$red, $green, $blue] = array_map(hexdec(...), str_split($hex, 2));

        return $red * 299 + $green * 587 + $blue * 114 > 150_000 ? '#181816' : '#ffffff';
    }
}
