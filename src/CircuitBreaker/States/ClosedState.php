<?php

namespace Zatiq\Courier\CircuitBreaker\States;

/**
 * Closed State
 *
 * Circuit is closed and allowing requests through.
 * Failures are tracked and circuit opens when threshold is reached.
 */
class ClosedState implements CircuitState
{
    protected int $failureCount = 0;

    protected int $failureThreshold;

    public function __construct(int $failureThreshold = 5)
    {
        $this->failureThreshold = $failureThreshold;
    }

    public function getName(): string
    {
        return 'closed';
    }

    public function allowRequest(): bool
    {
        return true;
    }

    public function handleSuccess(): CircuitState
    {
        // Reset failure count on success
        $this->failureCount = 0;

        return $this;
    }

    public function handleFailure(): CircuitState
    {
        $this->failureCount++;

        // Open circuit if threshold reached
        if ($this->failureCount >= $this->failureThreshold) {
            return new OpenState(60, $this->failureCount);
        }

        return $this;
    }

    public function getFailureCount(): int
    {
        return $this->failureCount;
    }
}
