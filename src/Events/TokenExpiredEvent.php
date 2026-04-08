<?php

namespace Zatiq\Courier\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Token Expired Event
 *
 * Fired when a courier provider's token has expired.
 */
class TokenExpiredEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $provider,
        public readonly string $message = 'Token has expired'
    ) {}

    /**
     * Get the provider name
     */
    public function getProvider(): string
    {
        return $this->provider;
    }

    /**
     * Get the expiration message
     */
    public function getMessage(): string
    {
        return $this->message;
    }
}
