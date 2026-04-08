<?php

namespace Zatiq\Courier\Providers;

use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\Contracts\WebhookHandlerInterface;
use Zatiq\Courier\Exceptions\ApiException;

class SteadfastCourier extends AbstractCourier implements ExtendedCourierInterface
{
    protected function getHeaders(): array
    {
        return [
            'Api-Key' => $this->config['api_key'],
            'Secret-Key' => $this->config['secret_key'],
            'Content-Type' => 'application/json',
        ];
    }

    protected function getDriverName(): string
    {
        return 'steadfast';
    }

    public function createDeliveryRequest(array $data, mixed $receipt, mixed $deliveryService): array
    {
        $this->validateDeliveryData($data);

        $payload = [
            'invoice' => $data['invoice'] ?? uniqid('STD-'),
            'recipient_name' => $data['recipient_name'],
            'recipient_phone' => $this->normalizePhone($data['recipient_phone']),
            'recipient_address' => $data['recipient_address'],
            'cod_amount' => $data['amount_to_collect'] ?? 0,
            'note' => $data['note'] ?? null,
            'item_description' => $data['item_description'] ?? null,
            'delivery_type' => $data['delivery_type'] ?? 0,
        ];

        $response = $this->makeRequest('POST', '/create_order', $payload);

        return $this->transformCreateResponse($response);
    }

    public function trackOrder(string $trackingNumber): array
    {
        $response = $this->makeRequest('GET', "/status_by_trackingcode/{$trackingNumber}");

        return $this->transformTrackingResponse($response);
    }

    public function calculatePricing(array $data): array
    {
        // Steadfast doesn't have a pricing calculation endpoint
        return [
            'error' => true,
            'message' => 'Pricing calculation not supported by Steadfast API',
        ];
    }

    public function getAvailableServices(): array
    {
        // Steadfast doesn't have a services listing endpoint
        return [
            'error' => true,
            'message' => 'Service listing not supported by Steadfast API',
        ];
    }

    public function getWebhookHandler(): ?WebhookHandlerInterface
    {
        // Steadfast doesn't support webhooks
        return null;
    }

    protected function transformCreateResponse(array $response): array
    {
        if (! isset($response['consignment'])) {
            throw ApiException::requestFailed('Invalid response from Steadfast API: missing consignment data', 500);
        }

        return [
            'success' => true,
            'tracking_code' => $response['consignment']['tracking_code'] ?? null,
            'consignment_id' => $response['consignment']['consignment_id'] ?? null,
            'invoice' => $response['consignment']['invoice'] ?? null,
            'status' => $response['consignment']['status'] ?? null,
        ];
    }

    protected function transformTrackingResponse(array $response): array
    {
        return [
            'tracking_code' => $response['tracking_code'] ?? null,
            'status' => $response['delivery_status'] ?? null,
            'current_status' => $response['delivery_status'] ?? null,
        ];
    }
}
