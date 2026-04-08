<?php

namespace Zatiq\Courier\Webhooks;

use Zatiq\Courier\Contracts\WebhookHandlerInterface;

class PathaoWebhookHandler implements WebhookHandlerInterface
{
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    /**
     * Verify the webhook signature
     *
     * Supports multiple signature formats:
     * - Simple string comparison (fallback)
     * - HMAC-SHA256 hex digest (recommended)
     * - HMAC-SHA256 base64 encoded
     */
    public function verifySignature(array $headers, string $payload): bool
    {
        $signature = $headers['x-pathao-signature'] ?? $headers['X-Pathao-Signature'] ?? null;

        if (! $signature) {
            return false;
        }

        $webhookSecret = $this->config['webhook_secret'] ?? null;

        // Check for null before timing-safe comparison
        if ($webhookSecret === null) {
            return false;
        }

        // Try HMAC verification first (most secure)
        $expectedHmac = hash_hmac('sha256', $payload, $webhookSecret);
        if (hash_equals($expectedHmac, $signature) || hash_equals($expectedHmac, trim($signature))) {
            return true;
        }

        // Try base64 encoded HMAC
        $expectedBase64 = base64_encode(hash_hmac('sha256', $payload, $webhookSecret, true));
        if (hash_equals($expectedBase64, $signature) || hash_equals($expectedBase64, trim($signature))) {
            return true;
        }

        // Fallback to simple comparison (for backward compatibility)
        // Note: This is less secure and should be phased out
        return hash_equals($webhookSecret, $signature);
    }

    /**
     * Handle the webhook payload
     */
    public function handle(array $payload, array $headers = []): array
    {
        // Verify signature first
        if (! $this->verifySignature($headers, json_encode($payload))) {
            return [
                'success' => false,
                'error' => 'Invalid signature',
            ];
        }

        // Process the webhook based on event type
        $event = $payload['event'] ?? null;

        return match ($event) {
            'order.created' => $this->handleOrderCreated($payload),
            'picked_up' => $this->handlePickedUp($payload),
            'in_transit' => $this->handleInTransit($payload),
            'delivered' => $this->handleDelivered($payload),
            'cancelled' => $this->handleCancelled($payload),
            'returned' => $this->handleReturned($payload),
            default => [
                'success' => false,
                'error' => 'Unknown event type',
            ],
        };
    }

    /**
     * Get supported webhook events
     */
    public function getSupportedEvents(): array
    {
        return [
            'order.created',
            'picked_up',
            'in_transit',
            'delivered',
            'cancelled',
            'returned',
        ];
    }

    /**
     * Handle order created event
     */
    protected function handleOrderCreated(array $payload): array
    {
        return [
            'success' => true,
            'event' => 'order.created',
            'consignment_id' => $payload['consignment_id'] ?? null,
            'merchant_order_id' => $payload['merchant_order_id'] ?? null,
            'status' => 'created',
        ];
    }

    /**
     * Handle picked up event
     */
    protected function handlePickedUp(array $payload): array
    {
        return [
            'success' => true,
            'event' => 'picked_up',
            'consignment_id' => $payload['consignment_id'] ?? null,
            'status' => 'picked_up',
        ];
    }

    /**
     * Handle in transit event
     */
    protected function handleInTransit(array $payload): array
    {
        return [
            'success' => true,
            'event' => 'in_transit',
            'consignment_id' => $payload['consignment_id'] ?? null,
            'status' => 'in_transit',
        ];
    }

    /**
     * Handle delivered event
     */
    protected function handleDelivered(array $payload): array
    {
        return [
            'success' => true,
            'event' => 'delivered',
            'consignment_id' => $payload['consignment_id'] ?? null,
            'collected_amount' => $payload['collected_amount'] ?? null,
            'status' => 'delivered',
        ];
    }

    /**
     * Handle cancelled event
     */
    protected function handleCancelled(array $payload): array
    {
        return [
            'success' => true,
            'event' => 'cancelled',
            'consignment_id' => $payload['consignment_id'] ?? null,
            'reason' => $payload['reason'] ?? null,
            'status' => 'cancelled',
        ];
    }

    /**
     * Handle returned event
     */
    protected function handleReturned(array $payload): array
    {
        return [
            'success' => true,
            'event' => 'returned',
            'consignment_id' => $payload['consignment_id'] ?? null,
            'reason' => $payload['reason'] ?? null,
            'status' => 'returned',
        ];
    }
}
