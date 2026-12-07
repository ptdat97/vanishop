<?php

declare(strict_types=1);

namespace Modules\Shared\Support;

use Illuminate\Support\Facades\Cache;
use Throwable;

final class StorefrontKeys
{
    /** @return list<string> */
    public static function hashes(mixed $value): array
    {
        if (is_array($value) && array_key_exists('sha256', $value)) {
            return array_values(array_filter((array) $value['sha256'], fn (mixed $hash): bool => is_string($hash) && preg_match('/\A[0-9a-f]{64}\z/', $hash) === 1));
        }

        $keys = is_string($value) ? explode(',', $value) : (array) $value;
        $hashes = [];
        foreach ($keys as $key) {
            if (is_string($key) && strlen(trim($key)) >= 32) {
                $hashes[] = hash('sha256', trim($key));
            }
        }

        return array_values(array_unique($hashes));
    }

    public static function id(string $hash): string
    {
        return substr($hash, 0, 24);
    }

    public static function recordUse(string $hash): void
    {
        try {
            if (Cache::add('vani:storefront-key:sample:'.$hash, true, 60)) {
                Cache::put('vani:storefront-key:last-used:'.$hash, now()->toISOString(), now()->addDays(90));
            }
        } catch (Throwable) {
            // Telemetry is advisory.
        }
    }

    public static function lastUsed(string $hash): ?string
    {
        try {
            $value = Cache::get('vani:storefront-key:last-used:'.$hash);

            return is_string($value) ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }
}
