<?php

namespace Zatiq\Courier\Services;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Connection Pool Manager
 *
 * Manages HTTP client connections efficiently to prevent connection pool exhaustion.
 * Reuses HTTP clients across requests while preventing resource leaks.
 */
class ConnectionPoolManager
{
    protected Cache $cache;

    protected array $pools = [];

    protected int $maxConnections = 100;

    protected int $connectionTtl = 3600;

    /**
     * Create a new connection pool manager instance.
     *
     * @param  array<string, mixed>  $config
     */
    public function __construct(Cache $cache, array $config = [])
    {
        $this->cache = $cache;
        $this->maxConnections = $config['max_connections'] ?? 100;
        $this->connectionTtl = $config['timeout'] ?? 3600;
    }

    /**
     * Acquire an HTTP client from the pool.
     */
    public function acquire(string $courier): PendingRequest
    {
        $poolKey = $this->getPoolKey($courier);

        if (! isset($this->pools[$poolKey])) {
            $this->pools[$poolKey] = [
                'clients' => [],
                'count' => 0,
            ];
        }

        $pool = &$this->pools[$poolKey];

        // Check if we have available clients in the pool
        foreach ($pool['clients'] as $index => $client) {
            if ($client['in_use'] === false) {
                // Mark as in-use
                $pool['clients'][$index]['in_use'] = true;

                return $client['instance'];
            }
        }

        // No available clients, create a new one if under limit
        if ($pool['count'] < $this->maxConnections) {
            $baseUrl = $this->getBaseUrl($courier);
            $client = $baseUrl ? Http::baseUrl($baseUrl) : Http::createPendingRequest();

            $pool['clients'][] = [
                'instance' => $client,
                'in_use' => true,
            ];
            $pool['count']++;

            return $client;
        }

        // Pool is exhausted, create a temporary client
        $baseUrl = $this->getBaseUrl($courier);

        return $baseUrl ? Http::baseUrl($baseUrl) : Http::createPendingRequest();
    }

    /**
     * Release an HTTP client back to the pool.
     */
    public function release(string $courier, PendingRequest $client): void
    {
        $poolKey = $this->getPoolKey($courier);

        if (! isset($this->pools[$poolKey])) {
            return;
        }

        $pool = &$this->pools[$poolKey];

        // Find and mark the client as available
        foreach ($pool['clients'] as $index => $pooledClient) {
            if ($pooledClient['instance'] === $client) {
                $pool['clients'][$index]['in_use'] = false;

                return;
            }
        }
    }

    /**
     * Clear all connections for a specific courier.
     */
    public function clear(string $courier): void
    {
        $poolKey = $this->getPoolKey($courier);

        if (isset($this->pools[$poolKey])) {
            $this->pools[$poolKey]['clients'] = [];
            $this->pools[$poolKey]['count'] = 0;
        }
    }

    /**
     * Clear all connection pools.
     */
    public function clearAll(): void
    {
        $this->pools = [];
    }

    /**
     * Get pool statistics.
     */
    public function getStats(string $courier): array
    {
        $poolKey = $this->getPoolKey($courier);

        if (! isset($this->pools[$poolKey])) {
            return [
                'total' => 0,
                'in_use' => 0,
                'available' => 0,
            ];
        }

        $pool = $this->pools[$poolKey];
        $inUse = 0;

        foreach ($pool['clients'] as $client) {
            if ($client['in_use'] === true) {
                $inUse++;
            }
        }

        return [
            'total' => $pool['count'],
            'in_use' => $inUse,
            'available' => $pool['count'] - $inUse,
        ];
    }

    /**
     * Get the pool key for a courier.
     */
    protected function getPoolKey(string $courier): string
    {
        return "connection_pool:{$courier}";
    }

    /**
     * Get the base URL for a courier.
     */
    protected function getBaseUrl(string $courier): string
    {
        $urls = [
            'steadfast' => config('courier.drivers.steadfast.base_url'),
            'pathao' => config('courier.drivers.pathao.base_url'),
            'redx' => config('courier.drivers.redx.base_url'),
            'carrybee' => config('courier.drivers.carrybee.base_url'),
            'paperfly' => config('courier.drivers.paperfly.base_url'),
        ];

        return $urls[$courier] ?? '';
    }
}
