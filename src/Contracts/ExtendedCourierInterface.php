<?php

namespace Zatiq\Courier\Contracts;

interface ExtendedCourierInterface extends CourierInterface
{
    /**
     * Calculate pricing for a delivery
     */
    public function calculatePricing(array $data): array;

    /**
     * Get available delivery services
     */
    public function getAvailableServices(): array;

    /**
     * Get webhook handler if supported
     */
    public function getWebhookHandler(): ?WebhookHandlerInterface;
}
