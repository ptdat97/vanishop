<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Modules\Extension\Contracts\ContentSources;
use Modules\Shared\Support\AdminPath;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nội dung CSP của trang HTML (security §5.1). Script chỉ nạp từ file cùng nguồn: không nonce, vì HTML trang công khai
 * nằm trong cache trang/CDN (ADR-051) nên mọi khách nhận cùng một nonce. `<script type="application/json|ld+json">` là
 * dữ liệu, CSP không chặn. Nguồn ngoài của plugin (`contentSources()`) chỉ thêm vào storefront, không thêm vào Admin. Style inline được phép: token theme, `@fonts` và thuộc tính `style` của Vue/Swiper/ECharts.
 */
final class ContentSecurityPolicy
{
    public const string REPORT_PATH = '/_vani/csp-report';

    /** Trang công cụ vận hành (Pulse, Livewire) dùng script inline của gói ngoài. */
    private const array SKIPPED_ROUTES = ['pulse', 'pulse.*', 'livewire.*', 'default-livewire.*'];

    public function __construct(private readonly ContentSources $plugins) {}

    /** Vite dev server chèn script/style từ origin khác: không gửi CSP khi `npm run dev` đang chạy. */
    public function appliesTo(Request $request, Response $response): bool
    {
        return str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html')
            && ! $response->headers->has('Content-Security-Policy')
            && ! $request->routeIs(...self::SKIPPED_ROUTES)
            && ! Vite::isRunningHot();
    }

    public function value(Request $request): string
    {
        $plugins = AdminPath::matches($request) ? ['script' => [], 'connect' => []] : $this->plugins->active();
        $assets = implode(' ', array_filter(["'self'", $this->assetOrigin()]));
        $directives = [
            'default-src' => "'self'",
            'script-src' => implode(' ', [$assets, ...$plugins['script']]),
            'style-src' => "{$assets} 'unsafe-inline'",
            'font-src' => "{$assets} data:",
            // Ảnh/video từ kho media (S3/CDN) và nguồn nhúng: chỉ yêu cầu HTTPS.
            'img-src' => "'self' https: data: blob:",
            'media-src' => "'self' https: blob:",
            'frame-src' => "'self' https:",
            'connect-src' => implode(' ', ["'self'", ...$plugins['connect']]),
            // Đặt hàng chuyển hướng sang trang của cổng thanh toán: trình duyệt kiểm form-action cả ở bước chuyển hướng.
            'form-action' => "'self' https:",
            'base-uri' => "'self'",
            'object-src' => "'none'",
            'report-uri' => self::REPORT_PATH,
        ];

        return implode('; ', array_map(static fn (string $name, string $sources): string => "{$name} {$sources}", array_keys($directives), $directives));
    }

    /** Origin của `ASSET_URL` (CDN phục vụ public/build); trống khi file tĩnh cùng nguồn. */
    private function assetOrigin(): ?string
    {
        $parts = parse_url((string) config('app.asset_url'));

        return isset($parts['scheme'], $parts['host']) ? "{$parts['scheme']}://{$parts['host']}".(isset($parts['port']) ? ":{$parts['port']}" : '') : null;
    }
}
