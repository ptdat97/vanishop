<?php

declare(strict_types=1);

namespace Modules\Storefront\Application\Headless;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Modules\Shared\Support\ExternalCalls;
use RuntimeException;

final class DeliverCacheInvalidation implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 15;

    /** @param list<string> $resources  tài nguyên Storefront API cần làm mới, `*` = tất cả ({@see StaleResources}) */
    public function __construct(public readonly array $resources) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public static function configured(): bool
    {
        $url = (string) config('vanishop.storefront.revalidate_url');
        $secret = (string) config('vanishop.storefront.revalidate_secret');
        if (strlen($secret) < 32 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && in_array($parts['scheme'] ?? '', app()->isProduction() ? ['https'] : ['http', 'https'], true)
            && ! isset($parts['user']) && ! isset($parts['pass'])
            && ! isset($parts['query']) && ! isset($parts['fragment']);
    }

    public function handle(): void
    {
        if (! self::configured()) {
            return;
        }

        $timestamp = (string) now()->getTimestamp();
        $body = json_encode(['resources' => $this->resources], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, (string) config('vanishop.storefront.revalidate_secret'));
        ExternalCalls::guard('storefront.revalidate');
        $response = Http::withoutRedirecting()->connectTimeout(3)->timeout(8)
            ->withHeaders(['X-Vani-Timestamp' => $timestamp, 'X-Vani-Signature' => $signature])
            ->withBody($body, 'application/json')->post((string) config('vanishop.storefront.revalidate_url'));
        if (! $response->successful()) {
            throw new RuntimeException('Storefront revalidation failed with HTTP '.$response->status().'.');
        }
    }
}
