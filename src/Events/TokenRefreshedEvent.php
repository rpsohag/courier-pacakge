<?php

namespace Zatiq\Courier\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Zatiq\Courier\Contracts\TokenInterface;

/**
 * Token Refreshed Event
 *
 * Fired when a courier provider's token is successfully refreshed.
 */
class TokenRefreshedEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $provider,
        public readonly TokenInterface $oldToken,
        public readonly TokenInterface $newToken
    ) {}

    /**
     * Get the provider name
     */
    public function getProvider(): string
    {
        return $this->provider;
    }

    /**
     * Get the old token
     */
    public function getOldToken(): TokenInterface
    {
        return $this->oldToken;
    }

    /**
     * Get the new token
     */
    public function getNewToken(): TokenInterface
    {
        return $this->newToken;
    }
}
