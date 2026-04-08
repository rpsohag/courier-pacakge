<?php

namespace Zatiq\Courier\Middleware;

use Illuminate\Contracts\Cache\Repository as Cache;
use Zatiq\Courier\Exceptions\RateLimitException;

class RateLimitMiddleware
{
    protected Cache $cache;

    protected array $config;

    public function __construct(Cache $cache)
    {
        $this->cache = $cache;
        $this->config = config('courier.metrics', []);
    }

    /**
     * Check rate limit for a specific courier.
     *
     * @throws RateLimitException
     */
    public function checkRateLimit(string $courier, int $maxRequests = 60, int $perSeconds = 60): bool
    {
        // Check if per-courier rate limiting is enabled
        if (! ($this->config['per_courier_rate_limiting'] ?? false)) {
            return true;
        }

        $key = "courier_rate_limit:{$courier}:".now()->format('YmdHis');

        $current = $this->cache->get($key, 0);

        if ($current >= $maxRequests) {
            throw RateLimitException::tooManyRequests($perSeconds);
        }

        // Increment the counter
        $this->cache->increment($key);

        // Set expiration if this is the first request
        if ($current === 0) {
            $this->cache->put($key, 1, $perSeconds);
        }

        return true;
    }

    /**
     * Reset rate limit for a specific courier.
     */
    public function resetRateLimit(string $courier): void
    {
        $pattern = "courier_rate_limit:{$courier}:*";

        // Note: This is a simplified implementation
        // In production, you might want to use a more efficient method
        // to clear multiple keys matching a pattern
        $keys = $this->cache->get("*{$courier}*") ?? [];

        foreach ($keys as $key) {
            if (str_starts_with($key, "courier_rate_limit:{$courier}:")) {
                $this->cache->forget($key);
            }
        }
    }

    /**
     * Get current rate limit usage for a courier.
     */
    public function getRateLimitUsage(string $courier): array
    {
        $key = "courier_rate_limit:{$courier}:".now()->format('YmdHis');
        $current = $this->cache->get($key, 0);

        return [
            'courier' => $courier,
            'current_requests' => $current,
            'max_requests' => $this->config["{$courier}_rate_limit"] ?? 60,
            'window_seconds' => 60,
        ];
    }
}
