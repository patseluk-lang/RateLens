<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Log;
use RedisException;

/**
 * The rate limiter keeps its counters in Redis. If Redis is unreachable, the request
 * is served without rate limiting instead of failing with a 500: rate data does not
 * depend on Redis, only caching and limiting do.
 */
class ThrottleUnlessCacheIsDown extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        $response = null;
        $passed = false;

        $guardedNext = function ($request) use ($next, &$response, &$passed) {
            $passed = true;

            return $response = $next($request);
        };

        try {
            return parent::handle($request, $guardedNext, $maxAttempts, $decayMinutes, $prefix);
        } catch (RedisException $exception) {
            Log::warning('Rate limiting skipped: the cache store is unavailable.', [
                'error' => $exception->getMessage(),
            ]);

            // The limiter can also fail after the request was handled (while adding headers).
            return $passed ? $response : $next($request);
        }
    }
}
