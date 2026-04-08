<?php

namespace Zatiq\Courier\CircuitBreaker;

use Illuminate\Contracts\Cache\Repository as Cache;
use Zatiq\Courier\Exceptions\ApiException;

class CircuitBreakerService
{
    protected Cache $cache;

    protected array $config;

    public function __construct(Cache $cache, array $config)
    {
        $this->cache = $cache;
        $this->config = $config;
    }

    /**
     * Execute a callback with circuit breaker protection.
     */
    public function call(string $service, callable $callback): array
    {
        // Use distributed lock to prevent race conditions
        $lock = $this->cache->lock("circuit_breaker:{$service}:lock", 10);

        try {
            if ($lock->get()) {
                return $this->executeWithCircuitBreaker($service, $callback);
            }

            throw ApiException::serviceUnavailable($service);
        } finally {
            $lock?->release();
        }
    }

    /**
     * Execute callback with circuit breaker logic (called within lock)
     */
    protected function executeWithCircuitBreaker(string $service, callable $callback): array
    {
        $state = $this->getCircuitState($service);

        // Check if circuit is open
        if ($state === 'open') {
            if ($this->shouldAttemptReset($service)) {
                // Transition to half-open to test recovery
                $this->transitionToHalfOpen($service);

                return $this->attemptReset($service, $callback);
            }

            throw ApiException::serviceUnavailable($service);
        }

        // Check if circuit is half-open (testing recovery)
        if ($state === 'half_open') {
            try {
                $result = $callback();

                // Success - close the circuit and reset failures
                $this->closeCircuit($service);
                $this->resetFailures($service);

                return $result;
            } catch (ApiException $e) {
                // Recovery failed - open circuit again
                $this->openCircuit($service);
                throw $e;
            }
        }

        // Circuit is closed - proceed with normal execution
        try {
            $result = $callback();

            // Success - reset failure count
            $this->resetFailures($service);

            return $result;
        } catch (ApiException $e) {
            $this->recordFailure($service);

            // Check if we should open the circuit
            if ($this->hasReachedFailureThreshold($service)) {
                $this->openCircuit($service);
            }

            throw $e;
        }
    }

    /**
     * Open the circuit for a service.
     */
    protected function openCircuit(string $service): void
    {
        $timeout = $this->config['retry_timeout'] ?? 60;

        // Set circuit state to open
        $this->cache->put("circuit_breaker:{$service}:state", 'open', $timeout);

        // Store failure timestamp for persistence across cache clears
        $this->cache->put("circuit_breaker:{$service}:opened_at", time(), $timeout + 3600);

        // Optionally store in database for persistence
        if (($this->config['storage'] ?? 'cache') === 'database') {
            $this->storeInDatabase($service, 'open', $timeout);
        }
    }

    /**
     * Store circuit state in database for persistence.
     */
    protected function storeInDatabase(string $service, string $state, int $timeout): void
    {
        try {
            $tableName = config('courier.circuit_breaker.table_name', 'circuit_breaker_states');

            \Illuminate\Support\Facades\DB::table($tableName)->updateOrInsert(
                ['service' => $service],
                [
                    'state' => $state,
                    'opened_at' => now(),
                    'timeout' => $timeout,
                    'updated_at' => now(),
                ]
            );
        } catch (\Exception $e) {
            // Log but don't fail - cache is sufficient
            if (function_exists('logger')) {
                logger()->warning('Failed to store circuit breaker state in database', [
                    'service' => $service,
                    'state' => $state,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Attempt to reset the circuit by trying the request.
     */
    protected function attemptReset(string $service, callable $callback): array
    {
        try {
            $result = $callback();

            // Success - close the circuit
            $this->closeCircuit($service);
            $this->resetFailures($service);

            return $result;
        } catch (ApiException $e) {
            // Still failing - keep circuit open and update timeout
            $timeout = $this->config['retry_timeout'] ?? 60;
            $this->cache->put("circuit_breaker:{$service}:open", true, $timeout);
            throw $e;
        }
    }

    /**
     * Close the circuit for a service.
     */
    protected function closeCircuit(string $service): void
    {
        $this->cache->forget("circuit_breaker:{$service}:state");
    }

    /**
     * Record a failure for a service with atomic increment
     */
    protected function recordFailure(string $service): void
    {
        $key = "circuit_breaker:{$service}:failures";

        // Use atomic increment to prevent race conditions
        $newFailures = $this->cache->increment($key);

        // Set expiration if this is the first failure
        if ($newFailures === 1) {
            $this->cache->put($key, 1, 3600);
        }
    }

    /**
     * Get the current circuit state for a service
     */
    protected function getCircuitState(string $service): string
    {
        $state = $this->cache->get("circuit_breaker:{$service}:state");

        return $state ?? 'closed';
    }

    /**
     * Transition circuit to half-open state for recovery testing
     */
    protected function transitionToHalfOpen(string $service): void
    {
        $this->cache->put("circuit_breaker:{$service}:state", 'half_open', 60);
    }

    /**
     * Reset failure count for a service.
     */
    protected function resetFailures(string $service): void
    {
        $this->cache->forget("circuit_breaker:{$service}:failures");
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

        // Check if enough time has passed since opening
        return (time() - $openedAt) >= $timeout;
    }

    /**
     * Check if service has reached failure threshold.
     */
    protected function hasReachedFailureThreshold(string $service): bool
    {
        $threshold = $this->config['failure_threshold'] ?? 5;
        $failures = $this->cache->get("circuit_breaker:{$service}:failures", 0);

        return $failures >= $threshold;
    }
}
