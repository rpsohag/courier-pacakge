<?php

namespace Zatiq\Courier\Providers;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Zatiq\Courier\CircuitBreaker\CircuitBreakerService;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\Contracts\InputSanitizationInterface;
use Zatiq\Courier\Exceptions\ApiException;
use Zatiq\Courier\Logging\CourierLogger;
use Zatiq\Courier\Middleware\RetryMiddleware;
use Zatiq\Courier\Services\ConnectionPoolManager;
use Zatiq\Courier\Services\ResourceManager;

abstract class AbstractCourier implements CourierInterface
{
    protected array $config;

    protected RetryMiddleware $retryMiddleware;

    protected CircuitBreakerService $circuitBreaker;

    protected CourierLogger $logger;

    protected ?ConnectionPoolManager $connectionPool;

    protected ?ResourceManager $resourceManager;

    public function __construct(
        array $config,
        ?RetryMiddleware $retryMiddleware = null,
        ?CircuitBreakerService $circuitBreaker = null,
        ?CourierLogger $logger = null,
        ?ConnectionPoolManager $connectionPool = null,
        ?ResourceManager $resourceManager = null
    ) {
        $this->config = $config;

        // Create retry middleware with driver-specific config if not provided
        if ($retryMiddleware === null) {
            $driverName = $this->getDriverName();
            $this->retryMiddleware = new RetryMiddleware($driverName);
        } else {
            $this->retryMiddleware = $retryMiddleware;
        }

        $this->circuitBreaker = $circuitBreaker ?? app(CircuitBreakerService::class);
        $this->logger = $logger ?? app(CourierLogger::class);
        $this->connectionPool = $connectionPool;
        $this->resourceManager = $resourceManager;
    }

    /**
     * Make an HTTP request with retry and circuit breaker.
     */
    protected function makeRequest(string $method, string $endpoint, array $data = []): array
    {
        return $this->circuitBreaker->call($this->getDriverName(), function () use ($method, $endpoint, $data) {
            return $this->retryMiddleware->retry(function () use ($method, $endpoint, $data) {
                return $this->executeRequest($method, $endpoint, $data);
            });
        });
    }

    /**
     * Execute the actual HTTP request.
     */
    protected function executeRequest(string $method, string $endpoint, array $data = []): array
    {
        $url = $this->getBaseUrl().'/'.ltrim($endpoint, '/');

        $this->logger->logApiCall($this->getDriverName(), $method, $url, [
            'data' => $this->sanitizeSensitiveData($data),
        ]);

        $httpClient = $this->getHttpClient();

        try {
            $timeout = config('courier.timeouts.http_request', 30);

            $response = $httpClient->withHeaders($this->getHeaders())
                ->timeout($timeout)
                ->send($method, $url, [
                    $method === 'GET' ? 'query' : 'json' => $data,
                ]);

            if ($response->failed()) {
                throw ApiException::requestFailed(
                    $response->body(),
                    $response->status()
                );
            }

            return $response->json();
        } finally {
            // Release the HTTP client back to the pool
            if ($this->connectionPool !== null) {
                $this->connectionPool->release($this->getDriverName(), $httpClient);
            }

            // Cleanup resources if needed
            if ($this->resourceManager !== null) {
                $this->resourceManager->cleanupIfNeeded();
            }
        }
    }

    /**
     * Get HTTP client for the request.
     */
    protected function getHttpClient(): PendingRequest
    {
        if ($this->connectionPool !== null) {
            return $this->connectionPool->acquire($this->getDriverName());
        }

        return Http::baseUrl($this->getBaseUrl());
    }

    /**
     * Get the base URL for the courier.
     */
    protected function getBaseUrl(): string
    {
        return $this->config['base_url'] ?? '';
    }

    /**
     * Get HTTP headers for the request.
     */
    abstract protected function getHeaders(): array;

    /**
     * Get the driver name.
     */
    abstract protected function getDriverName(): string;

    /**
     * Sanitize sensitive data for logging.
     */
    protected function sanitizeSensitiveData(array $data): array
    {
        $sensitiveKeys = [
            'password', 'api_key', 'secret_key', 'client_secret',
            'access_token', 'authorization', 'token',
        ];

        foreach ($sensitiveKeys as $key) {
            if (isset($data[$key])) {
                $data[$key] = '***REDACTED***';
            }
        }

        return $data;
    }

    /**
     * Normalize phone number with strict Bangladesh mobile validation.
     *
     * @throws \Zatiq\Courier\Exceptions\ValidationException
     */
    protected function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // Handle +880 prefix
        if (str_starts_with($phone, '880') && strlen($phone) === 13) {
            $phone = substr($phone, 3); // Remove 880
        }

        // Validate Bangladesh mobile number format
        if (strlen($phone) === 11 && str_starts_with($phone, '01')) {
            $prefix = substr($phone, 0, 3);
            $validPrefixes = ['013', '014', '015', '016', '017', '018', '019'];

            if (in_array($prefix, $validPrefixes, true)) {
                return $phone;
            }
        }

        throw \Zatiq\Courier\Exceptions\ValidationException::invalidPhoneNumber($phone);
    }

    /**
     * Validate delivery request data.
     */
    protected function validateDeliveryData(array $data): void
    {
        $sanitizer = app(InputSanitizationInterface::class);

        // Validate required fields
        $required = ['recipient_name', 'recipient_phone', 'recipient_address'];
        $sanitizer->validateRequired($data, $required);

        // Sanitize all data
        $sanitizedData = $sanitizer->sanitizeDeliveryData($data);

        // Validate phone number format
        $sanitizer->sanitizePhoneNumber($data['recipient_phone']);
    }

    /**
     * Create a delivery request.
     */
    abstract public function createDeliveryRequest(array $data, mixed $receipt, mixed $deliveryService): array;

    /**
     * Track an order.
     */
    abstract public function trackOrder(string $trackingNumber): array;
}
