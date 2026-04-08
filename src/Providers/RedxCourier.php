<?php

namespace Zatiq\Courier\Providers;

use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\Contracts\WebhookHandlerInterface;

class RedxCourier extends AbstractCourier implements ExtendedCourierInterface
{
    protected function getHeaders(): array
    {
        return [
            'API-ACCESS-TOKEN' => 'Bearer '.($this->config['access_token'] ?? ''),
            'Content-Type' => 'application/json',
        ];
    }

    protected function getDriverName(): string
    {
        return 'redx';
    }

    public function createDeliveryRequest(array $data, mixed $receipt, mixed $deliveryService): array
    {
        $this->validateDeliveryData($data);

        $payload = [
            'customer_name' => $data['recipient_name'],
            'customer_phone' => $this->normalizePhone($data['recipient_phone']),
            'customer_address' => $data['recipient_address'],
            'delivery_area' => $data['delivery_area'] ?? null,
            'delivery_area_id' => $data['delivery_area_id'] ?? null,
            'cash_collection_amount' => $data['amount_to_collect'] ?? 0,
            'parcel_weight' => $data['item_weight'] ?? 500,
            'merchant_invoice_id' => $data['invoice'] ?? uniqid('REDX-'),
        ];

        $response = $this->makeRequest('POST', '/parcel', $payload);

        return [
            'success' => true,
            'tracking_id' => $response['tracking_id'] ?? null,
        ];
    }

    public function trackOrder(string $trackingNumber): array
    {
        $response = $this->makeRequest('GET', "/parcel/track/{$trackingNumber}");

        return $response;
    }

    public function calculatePricing(array $data): array
    {
        $response = $this->makeRequest('GET', '/charge/charge_calculator', [
            'delivery_area_id' => $data['area_id'],
            'pickup_area_id' => $data['pickup_area_id'],
            'cash_collection_amount' => $data['amount_to_collect'],
            'weight' => $data['weight'],
        ]);

        return $response;
    }

    public function getAvailableServices(): array
    {
        $response = $this->makeRequest('GET', '/areas');

        return $response['areas'] ?? [];
    }

    public function getWebhookHandler(): ?WebhookHandlerInterface
    {
        // RedX webhooks not implemented yet
        return null;
    }
}
