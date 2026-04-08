<?php

namespace Zatiq\Courier\Cache;

use Illuminate\Contracts\Cache\Repository;

class CourierCacheManager
{
    protected Repository $cache;

    protected array $config;

    public function __construct(Repository $cache, array $config)
    {
        $this->cache = $cache;
        $this->config = $config;
    }

    /**
     * Remember a value in cache.
     */
    public function remember(string $key, callable $callback, ?int $ttl = null): mixed
    {
        if (! $this->isEnabled()) {
            return $callback();
        }

        $ttl = $ttl ?? $this->getTtl();

        return $this->cache->remember($key, $ttl, $callback);
    }

    /**
     * Forget a cached value.
     */
    public function forget(string $key): void
    {
        $this->cache->forget($key);
    }

    /**
     * Clear all courier cache.
     */
    public function clear(): void
    {
        // This is a simplified version - in production you might want
        // to only clear keys with a specific prefix
        $this->cache->clear();
    }

    /**
     * Check if caching is enabled.
     */
    protected function isEnabled(): bool
    {
        return $this->config['enabled'] ?? false;
    }

    /**
     * Get cache TTL.
     */
    protected function getTtl(): int
    {
        return $this->config['ttl'] ?? 3600;
    }

    /**
     * Generate a cache key.
     */
    public function getCacheKey(string $courier, string $type, string $identifier): string
    {
        return "courier:{$courier}:{$type}:{$identifier}";
    }
}
