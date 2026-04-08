<?php

namespace Zatiq\Courier\CircuitBreaker\States;

/**
 * Open State
 *
 * Circuit is open and blocking requests.
 * After timeout period, transitions to half-open for testing.
 */
class OpenState implements CircuitState
{
    protected int $openedAt;

    protected int $timeout;

    protected int $failureCount;

    public function __construct(int $timeout = 60, int $failureCount = 0)
    {
        $this->openedAt = time();
        $this->timeout = $timeout;
        $this->failureCount = $failureCount;
    }

    public function getName(): string
    {
        return 'open';
    }

    public function allowRequest(): bool
    {
        return false;
    }

    public function handleSuccess(): CircuitState
    {
        // Should not receive success in open state
        return $this;
    }

    public function handleFailure(): CircuitState
    {
        // Should not receive failures in open state
        return $this;
    }

    /**
     * Check if enough time has passed to attempt recovery
     */
    public function shouldAttemptReset(): bool
    {
        return (time() - $this->openedAt) >= $this->timeout;
    }

    /**
     * Transition to half-open state for recovery testing
     */
    public function transitionToHalfOpen(): CircuitState
    {
        return new HalfOpenState;
    }

    public function getOpenedAt(): int
    {
        return $this->openedAt;
    }

    public function getFailureCount(): int
    {
        return $this->failureCount;
    }
}
