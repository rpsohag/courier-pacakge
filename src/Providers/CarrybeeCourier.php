<?php

namespace Zatiq\Courier\Providers;

use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\Contracts\WebhookHandlerInterface;

class CarrybeeCourier extends AbstractCourier implements ExtendedCourierInterface
{
    protected function getHeaders(): array
    {
        return [
            'Client-ID' => $this->config['client_id'] ?? '',
            'Client-Secret' => $this->config['client_secret'] ?? '',
            'Client-Context' => $this->config['client_context'] ?? '',
            'Content-Type' => 'application/json',
        ];
    }

    protected function getDriverName(): string
    {
        return 'carrybee';
    }

    public function createDeliveryRequest(array $data, mixed $receipt, mixed $deliveryService): array
    {
        $this->validateDeliveryData($data);

        $payload = [
            'store_id' => $data['store_id'] ?? null,
            'merchant_order_id' => $data['invoice'] ?? uniqid('CRB-'),
            'delivery_type' => $data['delivery_type'] ?? 1, // 1 for normal
            'product_type' => $data['product_type'] ?? 1, // 1 for parcel
            'recipient_phone' => $this->normalizePhone($data['recipient_phone']),
            'recipient_name' => $data['recipient_name'],
            'recipient_address' => $data['recipient_address'],
            'city_id' => $data['city_id'] ?? null,
            'zone_id' => $data['zone_id'] ?? null,
            'area_id' => $data['area_id'] ?? null,
            'item_weight' => $data['item_weight'] ?? 500,
            'collectable_amount' => $data['amount_to_collect'] ?? 0,
        ];

        $response = $this->makeRequest('POST', '/api/v2/orders', $payload);

        return [
            'success' => true,
            'consignment_id' => $response['data']['order']['consignment_id'] ?? null,
        ];
    }

    public function trackOrder(string $trackingNumber): array
    {
        $response = $this->makeRequest('GET', "/api/v2/orders/{$trackingNumber}/details");

        return $response['data'] ?? [];
    }

    public function calculatePricing(array $data): array
    {
        // Carrybee doesn't have a pricing calculation endpoint
        return [
            'error' => true,
            'message' => 'Pricing calculation not supported by Carrybee API',
        ];
    }

    public function getAvailableServices(): array
    {
        $response = $this->makeRequest('GET', '/api/v2/cities');

        return $response['data']['cities'] ?? [];
    }

    public function getWebhookHandler(): ?WebhookHandlerInterface
    {
        // Carrybee webhooks not implemented yet
        return null;
    }
}
