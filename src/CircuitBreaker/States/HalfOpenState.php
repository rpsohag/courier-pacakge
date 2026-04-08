<?php

namespace Zatiq\Courier\CircuitBreaker\States;

/**
 * Half-Open State
 *
 * Circuit is testing recovery by allowing a limited request through.
 * On success, transitions to closed. On failure, returns to open.
 */
class HalfOpenState implements CircuitState
{
    protected int $successCount = 0;

    protected int $requiredSuccesses = 1;

    public function __construct(int $requiredSuccesses = 1)
    {
        $this->requiredSuccesses = $requiredSuccesses;
    }

    public function getName(): string
    {
        return 'half_open';
    }

    public function allowRequest(): bool
    {
        return true;
    }

    public function handleSuccess(): CircuitState
    {
        $this->successCount++;

        // Transition to closed if enough successes
        if ($this->successCount >= $this->requiredSuccesses) {
            return new ClosedState;
        }

        return $this;
    }

    public function handleFailure(): CircuitState
    {
        // Recovery failed - go back to open state
        return new OpenState;
    }
}
