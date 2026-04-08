<?php

namespace Zatiq\Courier\CircuitBreaker\States;

/**
 * Circuit State Interface
 *
 * Defines the contract for circuit breaker states.
 */
interface CircuitState
{
    /**
     * Get the state name
     */
    public function getName(): string;

    /**
     * Check if requests should be allowed in this state
     */
    public function allowRequest(): bool;

    /**
     * Handle a successful request
     */
    public function handleSuccess(): CircuitState;

    /**
     * Handle a failed request
     */
    public function handleFailure(): CircuitState;
}
