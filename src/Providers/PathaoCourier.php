<?php

namespace Zatiq\Courier\Providers;

use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\Contracts\TokenManagerInterface;
use Zatiq\Courier\Contracts\WebhookHandlerInterface;
use Zatiq\Courier\Exceptions\ApiException;
use Zatiq\Courier\Exceptions\AuthenticationException;
use Zatiq\Courier\Webhooks\PathaoWebhookHandler;

class PathaoCourier extends AbstractCourier implements ExtendedCourierInterface
{
    protected function getHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->getAccessToken(),
            'Content-Type' => 'application/json',
        ];
    }

    protected function getDriverName(): string
    {
        return 'pathao';
    }

    public function createDeliveryRequest(array $data, mixed $receipt, mixed $deliveryService): array
    {
        $this->validateDeliveryData($data);

        $payload = [
            'store_id' => $this->config['store_id'] ?? null,
            'recipient_name' => $data['recipient_name'],
            'recipient_phone' => $this->normalizePhone($data['recipient_phone']),
            'recipient_address' => $data['recipient_address'],
            'amount_to_collect' => $data['amount_to_collect'] ?? 0,
            'item_type' => $data['item_type'] ?? 2, // 2 for parcel
            'delivery_type' => $data['delivery_type'] ?? 48, // 48 for normal delivery
            'item_weight' => $data['item_weight'] ?? 0.5,
            'item_quantity' => $data['item_quantity'] ?? 1,
        ];

        $response = $this->makeRequest('POST', '/aladdin/api/v1/orders', $payload);

        return $this->transformCreateResponse($response);
    }

    public function trackOrder(string $trackingNumber): array
    {
        $response = $this->makeRequest('GET', "/aladdin/api/v1/orders/{$trackingNumber}/info");

        return $this->transformTrackingResponse($response);
    }

    public function calculatePricing(array $data): array
    {
        $payload = [
            'item_type' => $data['item_type'] ?? 2,
            'delivery_type' => $data['delivery_type'] ?? 48,
            'item_weight' => $data['weight'] ?? 0.5,
            'recipient_city' => $data['city_id'],
            'recipient_zone' => $data['zone_id'],
        ];

        $response = $this->makeRequest('POST', '/aladdin/api/v1/merchant/price-plan', $payload);

        return $response['data'] ?? [];
    }

    public function getAvailableServices(): array
    {
        $response = $this->makeRequest('GET', '/aladdin/api/v1/city-list');

        return $response['data']['data'] ?? [];
    }

    public function getWebhookHandler(): ?WebhookHandlerInterface
    {
        return new PathaoWebhookHandler($this->config);
    }

    /**
     * Get access token with automatic refresh if needed.
     *
     * Uses the TokenManager to automatically refresh expired tokens.
     */
    protected function getAccessToken(): string
    {
        $tokenManager = app(TokenManagerInterface::class);

        try {
            return $tokenManager->getFreshAccessToken($this->getDriverName());
        } catch (AuthenticationException $e) {
            // Fallback to configured access token if token manager fails
            $fallbackToken = $this->config['access_token'] ?? '';

            if (empty($fallbackToken)) {
                throw ApiException::requestFailed(
                    'Access token not configured for Pathao and token refresh failed: '.$e->getMessage(),
                    401
                );
            }

            return $fallbackToken;
        }
    }

    protected function transformCreateResponse(array $response): array
    {
        return [
            'success' => true,
            'consignment_id' => $response['data']['consignment_id'] ?? null,
            'tracking_code' => $response['data']['consignment_id'] ?? null,
            'status' => $response['data']['order_status'] ?? null,
        ];
    }

    protected function transformTrackingResponse(array $response): array
    {
        return [
            'consignment_id' => $response['data']['consignment_id'] ?? null,
            'status' => $response['data']['order_status'] ?? null,
            'updated_at' => $response['data']['updated_at'] ?? null,
        ];
    }
}
