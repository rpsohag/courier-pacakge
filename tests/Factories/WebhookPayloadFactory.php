<?php

namespace Zatiq\Courier\Tests\Factories;

use Faker\Factory;
use Faker\Generator;

/**
 * Webhook Payload Factory
 *
 * Generates realistic test data for webhook payloads.
 */
class WebhookPayloadFactory
{
    protected Generator $faker;

    protected array $statuses = [
        'pending',
        'picked_up',
        'in_transit',
        'out_for_delivery',
        'delivered',
        'cancelled',
        'returned',
    ];

    public function __construct(?Generator $faker = null)
    {
        $this->faker = $faker ?? Factory::create();
    }

    /**
     * Create a webhook payload for Pathao.
     */
    public function createPathaoPayload(array $overrides = []): array
    {
        return array_merge([
            'consignment_id' => $this->faker->uuid(),
            'order_id' => $this->faker->numerify('ORD-########'),
            'status' => $this->faker->randomElement($this->statuses),
            'updated_at' => $this->faker->iso8601(),
        ], $overrides);
    }

    /**
     * Create a webhook payload for Steadfast.
     */
    public function createSteadfastPayload(array $overrides = []): array
    {
        return array_merge([
            'consignment_id' => $this->faker->numerify('CDF-########'),
            'tracking_code' => $this->faker->numerify('TRK-########'),
            'status' => $this->faker->randomElement($this->statuses),
            'timestamp' => $this->faker->unixTime(),
        ], $overrides);
    }

    /**
     * Create a webhook payload for RedX.
     */
    public function createRedxPayload(array $overrides = []): array
    {
        return array_merge([
            'parcel_id' => $this->faker->uuid(),
            'tracking_id' => $this->faker->numerify('REDX-########'),
            'delivery_status' => $this->faker->randomElement($this->statuses),
            'updated_timestamp' => $this->faker->iso8601(),
        ], $overrides);
    }

    /**
     * Create a webhook payload with signature headers.
     */
    public function createWithSignature(string $provider, string $secret): array
    {
        $payload = match ($provider) {
            'pathao' => $this->createPathaoPayload(),
            'steadfast' => $this->createSteadfastPayload(),
            'redx' => $this->createRedxPayload(),
            default => [],
        };

        $payloadJson = json_encode($payload);
        $signature = hash_hmac('sha256', $payloadJson, $secret);

        return [
            'payload' => $payload,
            'headers' => [
                'Content-Type' => 'application/json',
                'x-'.$provider.'-signature' => $signature,
            ],
        ];
    }

    /**
     * Create a bulk webhook payload with multiple events.
     */
    public function createBulkPayload(string $provider, int $count = 5): array
    {
        $events = [];

        for ($i = 0; $i < $count; $i++) {
            $events[] = match ($provider) {
                'pathao' => $this->createPathaoPayload(),
                'steadfast' => $this->createSteadfastPayload(),
                'redx' => $this->createRedxPayload(),
                default => [],
            };
        }

        return [
            'events' => $events,
            'total' => count($events),
        ];
    }

    /**
     * Create a webhook payload for delivery status update.
     */
    public function createStatusUpdate(string $provider, string $status): array
    {
        return match ($provider) {
            'pathao' => $this->createPathaoPayload(['status' => $status]),
            'steadfast' => $this->createSteadfastPayload(['status' => $status]),
            'redx' => $this->createRedxPayload(['delivery_status' => $status]),
            default => [],
        };
    }
}
