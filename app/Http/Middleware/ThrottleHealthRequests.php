<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;

final class ThrottleHealthRequests extends ThrottleRequests
{
    public function __construct()
    {
        // Probe phải tới controller ngay cả khi cache database hoặc Redis không sử dụng được.
        $limiter = new RateLimiter(Cache::store('file'));
        $limiter->for('health', static fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->ip()));
        parent::__construct($limiter);
    }
}
