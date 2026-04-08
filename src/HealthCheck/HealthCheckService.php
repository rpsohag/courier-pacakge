<?php

namespace Zatiq\Courier\HealthCheck;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Zatiq\Courier\CircuitBreaker\DistributedCircuitBreaker;
use Zatiq\Courier\CourierManager;
use Zatiq\Courier\Services\ConnectionPoolManager;

/**
 * Health Check Service
 *
 * Provides health status for various components of the courier system.
 */
class HealthCheckService
{
    protected CourierManager $courierManager;

    protected array $checks = [];

    public function __construct(CourierManager $courierManager)
    {
        $this->courierManager = $courierManager;
    }

    /**
     * Get overall health status.
     */
    public function getHealthStatus(): array
    {
        return [
            'status' => $this->getOverallStatus(),
            'timestamp' => now()->toIso8601String(),
            'checks' => [
                'cache' => $this->checkCache(),
                'database' => $this->checkDatabase(),
                'couriers' => $this->checkCouriers(),
                'queue' => $this->checkQueue(),
                'memory' => $this->checkMemory(),
            ],
        ];
    }

    /**
     * Get detailed health status for all components.
     */
    public function getDetailedHealthStatus(): array
    {
        $status = $this->getHealthStatus();

        // Add courier-specific details
        $status['courier_details'] = $this->getCourierDetails();

        // Add circuit breaker status
        $status['circuit_breakers'] = $this->getCircuitBreakerStatus();

        // Add connection pool stats
        $status['connection_pools'] = $this->getConnectionPoolStats();

        return $status;
    }

    /**
     * Check cache connectivity.
     */
    protected function checkCache(): array
    {
        try {
            $key = 'health_check_'.time();
            Cache::put($key, 'ok', 60);
            $value = Cache::get($key);
            Cache::forget($key);

            if ($value === 'ok') {
                return [
                    'status' => 'healthy',
                    'message' => 'Cache is operational',
                ];
            }

            return [
                'status' => 'unhealthy',
                'message' => 'Cache write/read failed',
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'unhealthy',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Check database connectivity.
     */
    protected function checkDatabase(): array
    {
        try {
            DB::select('SELECT 1');

            return [
                'status' => 'healthy',
                'message' => 'Database is operational',
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'unhealthy',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Check courier services.
     */
    protected function checkCouriers(): array
    {
        $couriers = ['steadfast', 'pathao', 'redx', 'carrybee', 'paperfly'];
        $results = [];

        foreach ($couriers as $courier) {
            $results[$courier] = $this->checkCourier($courier);
        }

        $allHealthy = collect($results)->every(fn ($result) => $result['status'] === 'healthy');

        return [
            'status' => $allHealthy ? 'healthy' : 'degraded',
            'couriers' => $results,
        ];
    }

    /**
     * Check individual courier service.
     */
    protected function checkCourier(string $courier): array
    {
        try {
            $config = config("courier.drivers.{$courier}");

            if (! $config) {
                return [
                    'status' => 'unconfigured',
                    'message' => 'Courier not configured',
                ];
            }

            // Check required configuration
            $required = match ($courier) {
                'pathao' => ['client_id', 'client_secret', 'refresh_token'],
                default => ['api_key', 'secret_key'],
            };

            foreach ($required as $field) {
                if (empty($config[$field])) {
                    return [
                        'status' => 'unhealthy',
                        'message' => "Missing required field: {$field}",
                    ];
                }
            }

            return [
                'status' => 'healthy',
                'message' => 'Courier is configured',
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'unhealthy',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Check queue system.
     */
    protected function checkQueue(): array
    {
        try {
            $queue = config('queue.default');
            $connection = config("queue.connections.{$queue}");

            if (! $connection) {
                return [
                    'status' => 'unhealthy',
                    'message' => 'Queue connection not configured',
                ];
            }

            return [
                'status' => 'healthy',
                'message' => 'Queue is configured',
                'connection' => $queue,
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'unhealthy',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Check memory usage.
     */
    protected function checkMemory(): array
    {
        $memoryLimit = $this->getMemoryLimit();
        $currentUsage = memory_get_usage(true);
        $peakUsage = memory_get_peak_usage(true);
        $usagePercent = ($currentUsage / $memoryLimit) * 100;

        $status = 'healthy';
        if ($usagePercent > 90) {
            $status = 'unhealthy';
        } elseif ($usagePercent > 75) {
            $status = 'degraded';
        }

        return [
            'status' => $status,
            'memory_limit_mb' => round($memoryLimit / 1024 / 1024, 2),
            'current_usage_mb' => round($currentUsage / 1024 / 1024, 2),
            'peak_usage_mb' => round($peakUsage / 1024 / 1024, 2),
            'usage_percent' => round($usagePercent, 2),
        ];
    }

    /**
     * Get courier-specific details.
     */
    protected function getCourierDetails(): array
    {
        $couriers = ['steadfast', 'pathao', 'redx', 'carrybee', 'paperfly'];
        $details = [];

        foreach ($couriers as $courier) {
            $config = config("courier.drivers.{$courier}");
            $details[$courier] = [
                'configured' => ! empty($config),
                'base_url' => $config['base_url'] ?? null,
                'has_credentials' => $this->hasCredentials($courier, $config),
            ];
        }

        return $details;
    }

    /**
     * Get circuit breaker status.
     */
    protected function getCircuitBreakerStatus(): array
    {
        $couriers = ['steadfast', 'pathao', 'redx'];
        $status = [];

        foreach ($couriers as $courier) {
            $circuitBreaker = app(DistributedCircuitBreaker::class);
            $status[$courier] = $circuitBreaker->getMetrics($courier);
        }

        return $status;
    }

    /**
     * Get connection pool statistics.
     */
    protected function getConnectionPoolStats(): array
    {
        $couriers = ['steadfast', 'pathao', 'redx'];
        $stats = [];

        foreach ($couriers as $courier) {
            $pool = app(ConnectionPoolManager::class);
            $stats[$courier] = $pool->getStats($courier);
        }

        return $stats;
    }

    /**
     * Get overall system status.
     */
    protected function getOverallStatus(): string
    {
        // Will be calculated from individual checks
        $cacheStatus = $this->checkCache()['status'];
        $dbStatus = $this->checkDatabase()['status'];
        $memoryStatus = $this->checkMemory()['status'];

        if ($cacheStatus === 'unhealthy' || $dbStatus === 'unhealthy' || $memoryStatus === 'unhealthy') {
            return 'unhealthy';
        }

        if ($cacheStatus === 'degraded' || $dbStatus === 'degraded' || $memoryStatus === 'degraded') {
            return 'degraded';
        }

        return 'healthy';
    }

    /**
     * Check if courier has required credentials.
     */
    protected function hasCredentials(string $courier, ?array $config): bool
    {
        if (! $config) {
            return false;
        }

        $required = match ($courier) {
            'pathao' => ['client_id', 'client_secret', 'refresh_token'],
            default => ['api_key', 'secret_key'],
        };

        foreach ($required as $field) {
            if (empty($config[$field])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get memory limit in bytes.
     */
    protected function getMemoryLimit(): int
    {
        $memoryLimit = ini_get('memory_limit');

        if ($memoryLimit === '-1') {
            return 1024 * 1024 * 1024; // 1GB default
        }

        $memoryLimit = strtolower($memoryLimit);
        $multipliers = [
            'g' => 1024 * 1024 * 1024,
            'm' => 1024 * 1024,
            'k' => 1024,
        ];

        foreach ($multipliers as $suffix => $multiplier) {
            if (str_ends_with($memoryLimit, $suffix)) {
                return (int) $memoryLimit * $multiplier;
            }
        }

        return (int) $memoryLimit;
    }
}
