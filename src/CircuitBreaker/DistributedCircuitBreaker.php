<?php

namespace Zatiq\Courier\CircuitBreaker;

use Illuminate\Contracts\Cache\Repository as Cache;
use Zatiq\Courier\Exceptions\ApiException;

/**
 * Distributed Circuit Breaker Service
 *
 * Provides circuit breaker functionality with distributed state management
 * for multi-server deployments using Redis or other distributed cache backends.
 */
class DistributedCircuitBreaker
{
    protected Cache $cache;

    protected array $config;

    /**
     * Create a new distributed circuit breaker instance
     */
    public function __construct(Cache $cache, array $config = [])
    {
        $this->cache = $cache;
        $this->config = $config;
    }

    /**
     * Execute a callback with distributed circuit breaker protection
     *
     * @param  string  $service  The service name
     * @param  callable  $callback  The callback to execute
     * @return array The callback result
     *
     * @throws ApiException
     */
    public function call(string $service, callable $callback): array
    {
        // Use distributed lock for multi-server safety
        $lockKey = "circuit_breaker:{$service}:distributed_lock";
        $lock = $this->cache->lock($lockKey, 10);

        try {
            if (! $lock->get()) {
                throw ApiException::serviceUnavailable("{$service} (lock contention)");
            }

            return $this->executeWithDistributedCircuitBreaker($service, $callback);
        } finally {
            $lock?->release();
        }
    }

    /**
     * Execute with distributed circuit breaker logic
     */
    protected function executeWithDistributedCircuitBreaker(string $service, callable $callback): array
    {
        $state = $this->getDistributedState($service);

        switch ($state) {
            case 'open':
                if ($this->shouldAttemptReset($service)) {
                    return $this->attemptRecovery($service, $callback);
                }
                throw ApiException::serviceUnavailable($service);
            case 'half_open':
                return $this->handleHalfOpenRequest($service, $callback);

            case 'closed':
            default:
                return $this->handleClosedRequest($service, $callback);
        }
    }

    /**
     * Handle request when circuit is closed
     */
    protected function handleClosedRequest(string $service, callable $callback): array
    {
        try {
            $result = $callback();

            // Success - reset failure count
            $this->resetDistributedFailures($service);

            return $result;
        } catch (ApiException $e) {
            $this->recordDistributedFailure($service);

            // Check if we should open the circuit
            if ($this->hasReachedDistributedThreshold($service)) {
                $this->openDistributedCircuit($service);
            }

            throw $e;
        }
    }

    /**
     * Handle request when circuit is half-open
     */
    protected function handleHalfOpenRequest(string $service, callable $callback): array
    {
        try {
            $result = $callback();

            // Recovery successful - close circuit
            $this->closeDistributedCircuit($service);
            $this->resetDistributedFailures($service);

            return $result;
        } catch (ApiException $e) {
            // Recovery failed - open circuit again
            $this->openDistributedCircuit($service);
            throw $e;
        }
    }

    /**
     * Attempt recovery by transitioning to half-open
     */
    protected function attemptRecovery(string $service, callable $callback): array
    {
        $this->setDistributedState($service, 'half_open');

        try {
            $result = $callback();

            // Recovery successful - close circuit
            $this->closeDistributedCircuit($service);
            $this->resetDistributedFailures($service);

            return $result;
        } catch (ApiException $e) {
            // Recovery failed - keep circuit open
            $timeout = $this->config['retry_timeout'] ?? 60;
            $this->cache->put("circuit_breaker:{$service}:opened_at", time(), $timeout + 3600);
            throw $e;
        }
    }

    /**
     * Get the distributed circuit state
     */
    protected function getDistributedState(string $service): string
    {
        $state = $this->cache->get("circuit_breaker:{$service}:state");

        return $state ?? 'closed';
    }

    /**
     * Set the distributed circuit state
     */
    protected function setDistributedState(string $service, string $state, int $ttl = 3600): void
    {
        $this->cache->put("circuit_breaker:{$service}:state", $state, $ttl);
    }

    /**
     * Record a distributed failure with atomic increment
     */
    protected function recordDistributedFailure(string $service): void
    {
        $key = "circuit_breaker:{$service}:failures";

        // Use atomic increment for distributed safety
        $newFailures = $this->cache->increment($key);

        // Set expiration if first failure
        if ($newFailures === 1) {
            $this->cache->put($key, 1, 3600);
        }
    }

    /**
     * Reset distributed failure count
     */
    protected function resetDistributedFailures(string $service): void
    {
        $this->cache->forget("circuit_breaker:{$service}:failures");
    }

    /**
     * Open the distributed circuit
     */
    protected function openDistributedCircuit(string $service): void
    {
        $timeout = $this->config['retry_timeout'] ?? 60;

        $this->setDistributedState($service, 'open', $timeout);

        // Store opening timestamp for recovery attempts
        $this->cache->put("circuit_breaker:{$service}:opened_at", time(), $timeout + 3600);

        // Log circuit opening
        logger()->warning('Circuit breaker opened', [
            'service' => $service,
            'threshold' => $this->config['failure_threshold'] ?? 5,
            'timeout' => $timeout,
        ]);
    }

    /**
     * Close the distributed circuit
     */
    protected function closeDistributedCircuit(string $service): void
    {
        $this->setDistributedState($service, 'closed');
        $this->cache->forget("circuit_breaker:{$service}:opened_at");

        // Log circuit closing
        logger()->info('Circuit breaker closed', [
            'service' => $service,
        ]);
    }

    /**
     * Check if distributed failure threshold is reached
     */
    protected function hasReachedDistributedThreshold(string $service): bool
    {
        $threshold = $this->config['failure_threshold'] ?? 5;
        $failures = $this->cache->get("circuit_breaker:{$service}:failures", 0);

        return $failures >= $threshold;
    }

    /**
     * Check if we should attempt to reset the circuit
     */
    protected function shouldAttemptReset(string $service): bool
    {
        $timeout = $this->config['retry_timeout'] ?? 60;

        $openedAt = $this->cache->get("circuit_breaker:{$service}:opened_at");

        if ($openedAt === null) {
            return false;
        }

        return (time() - $openedAt) >= $timeout;
    }

    /**
     * Get circuit breaker metrics for a service
     */
    public function getMetrics(string $service): array
    {
        return [
            'service' => $service,
            'state' => $this->getDistributedState($service),
            'failures' => $this->cache->get("circuit_breaker:{$service}:failures", 0),
            'threshold' => $this->config['failure_threshold'] ?? 5,
            'opened_at' => $this->cache->get("circuit_breaker:{$service}:opened_at"),
            'last_failure' => $this->getLastFailureTime($service),
        ];
    }

    /**
     * Get the last failure time for a service
     */
    protected function getLastFailureTime(string $service): ?int
    {
        return $this->cache->get("circuit_breaker:{$service}:last_failure");
    }

    /**
     * Reset circuit breaker for a service (admin function)
     */
    public function reset(string $service): void
    {
        $this->closeDistributedCircuit($service);
        $this->resetDistributedFailures($service);

        logger()->info('Circuit breaker manually reset', [
            'service' => $service,
        ]);
    }
}
