<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * Nhận báo cáo CSP của trình duyệt, ghi log `csp.violation`. Ai cũng gửi được nên: giới hạn kích thước, mỗi vi phạm ghi
 * một lần mỗi giờ, trần tổng mỗi giờ. Không ghi URL đầy đủ (có mã đơn, token, từ khoá tìm kiếm) — chỉ tên route và origin.
 */
final class CspReportController
{
    private const int MAX_BYTES = 8192;

    private const int MAX_LOGS_PER_HOUR = 200;

    public function __invoke(Request $request): Response
    {
        $body = $request->getContent();
        $report = strlen($body) <= self::MAX_BYTES ? (json_decode($body, true)['csp-report'] ?? null) : null;
        if (is_array($report)) {
            $this->record($report);
        }

        return response()->noContent();
    }

    /**
     * @param  array<array-key, mixed>  $report
     */
    private function record(array $report): void
    {
        $text = static fn (string $key): string => is_string($report[$key] ?? null) ? $report[$key] : '';
        // Tiện ích trình duyệt của khách chèn script: không phải lỗi của cửa hàng.
        if (preg_match('/^[a-z-]+-extension\b/i', $text('blocked-uri')) === 1 || preg_match('/^[a-z-]+-extension\b/i', $text('source-file')) === 1) {
            return;
        }
        $context = [
            'directive' => Str::limit(strtok($text('effective-directive') ?: $text('violated-directive'), ' ') ?: '', 40, ''),
            'blocked' => self::origin($text('blocked-uri')),
            'route' => self::routeName($text('document-uri')),
            'script' => self::scriptPath($text('source-file')),
        ];
        if ($context['directive'] === '' || ! Cache::add('csp-report:'.hash('xxh128', (string) json_encode($context)), true, 3600)) {
            return;
        }
        RateLimiter::attempt('csp-report-logs', self::MAX_LOGS_PER_HOUR, static fn () => Log::warning('csp.violation', $context), 3600);
    }

    /** `inline`, `eval`, `data`… giữ nguyên; URL chỉ giữ origin. */
    private static function origin(string $blocked): string
    {
        $parts = parse_url($blocked);

        return Str::limit(isset($parts['scheme'], $parts['host']) ? "{$parts['scheme']}://{$parts['host']}" : (preg_match('/^[a-z-]+$/i', $blocked) === 1 ? $blocked : 'other'), 120, '');
    }

    private static function routeName(string $documentUri): ?string
    {
        try {
            return Route::getRoutes()->match(Request::create((string) parse_url($documentUri, PHP_URL_PATH)))->getName();
        } catch (Throwable) {
            return null;
        }
    }

    /** Vi phạm trong mã inline có source-file là URL của trang: bỏ, chỉ giữ đường dẫn file `.js`. */
    private static function scriptPath(string $source): ?string
    {
        $path = (string) parse_url($source, PHP_URL_PATH);

        return str_ends_with($path, '.js') ? Str::limit($path, 160, '') : null;
    }
}
