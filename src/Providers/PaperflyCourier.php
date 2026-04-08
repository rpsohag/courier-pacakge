<?php

namespace Zatiq\Courier\Providers;

use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\Contracts\WebhookHandlerInterface;

class PaperflyCourier extends AbstractCourier implements ExtendedCourierInterface
{
    protected function getHeaders(): array
    {
        $credentials = base64_encode(
            ($this->config['merchant_username'] ?? '').':'.
            ($this->config['merchant_password'] ?? '')
        );

        return [
            'paperflykey' => $this->config['api_key'] ?? 'Paperfly_~La?Rj73FcLm',
            'Content-Type' => 'application/json',
            'Authorization' => 'Basic '.$credentials,
        ];
    }

    protected function getDriverName(): string
    {
        return 'paperfly';
    }

    public function createDeliveryRequest(array $data, mixed $receipt, mixed $deliveryService): array
    {
        $this->validateDeliveryData($data);

        $payload = [
            'merchantOrderReference' => $data['invoice'] ?? uniqid('PF-'),
            'storeName' => $data['store_name'] ?? 'Default Store',
            'productBrief' => $data['item_description'] ?? 'Package',
            'packagePrice' => $data['package_price'] ?? 0,
            'max_weight' => $data['item_weight'] ?? '0.5',
            'customerName' => $data['recipient_name'],
            'customerAddress' => $data['recipient_address'],
            'customerPhone' => $this->normalizePhone($data['recipient_phone']),
        ];

        $response = $this->makeRequest('POST', '/merchant/api/service/new_order_v2.php', $payload);

        return [
            'success' => true,
            'tracking_number' => $response['success']['tracking_number'] ?? null,
        ];
    }

    public function trackOrder(string $trackingNumber): array
    {
        $payload = [
            'ReferenceNumber' => $trackingNumber,
        ];

        $response = $this->makeRequest('POST', '/API-Order-Tracking', $payload);

        return $response['success']['trackingStatus'] ?? [];
    }

    public function calculatePricing(array $data): array
    {
        // Paperfly doesn't have a pricing calculation endpoint
        return [
            'error' => true,
            'message' => 'Pricing calculation not supported by Paperfly API',
        ];
    }

    public function getAvailableServices(): array
    {
        // Paperfly doesn't have a services listing endpoint
        return [
            'error' => true,
            'message' => 'Service listing not supported by Paperfly API',
        ];
    }

    public function getWebhookHandler(): ?WebhookHandlerInterface
    {
        // Paperfly webhooks not implemented yet
        return null;
    }
}
