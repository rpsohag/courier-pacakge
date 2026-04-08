<?php

namespace Zatiq\Courier\Contracts;

interface WebhookHandlerInterface
{
    /**
     * Handle incoming webhook
     */
    public function handle(array $payload, array $headers): array;

    /**
     * Verify webhook signature
     */
    public function verifySignature(array $headers, string $secret): bool;

    /**
     * Get supported webhook events
     */
    public function getSupportedEvents(): array;
}
