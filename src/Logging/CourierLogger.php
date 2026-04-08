<?php

namespace Zatiq\Courier\Logging;

use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;

class CourierLogger
{
    protected LoggerInterface $logger;

    protected array $config;

    public function __construct(LoggerInterface $logger, array $config)
    {
        $this->logger = $logger;
        $this->config = $config;
    }

    /**
     * Log an API call.
     */
    public function logApiCall(string $courier, string $method, string $endpoint, array $context = []): void
    {
        $this->log('info', 'API Call', [
            'courier' => $courier,
            'method' => $method,
            'endpoint' => $endpoint,
            'context' => $context,
        ]);
    }

    /**
     * Log API response.
     */
    public function logApiResponse(string $courier, int $statusCode, array $data = []): void
    {
        $level = $statusCode >= 400 ? 'error' : 'info';

        $this->log($level, 'API Response', [
            'courier' => $courier,
            'status_code' => $statusCode,
            'data' => $data,
        ]);
    }

    /**
     * Log webhook received.
     */
    public function logWebhookReceived(string $courier, array $payload): void
    {
        $this->log('info', 'Webhook Received', [
            'courier' => $courier,
            'event' => $payload['event'] ?? 'unknown',
            'tracking_id' => $payload['consignment_id'] ?? $payload['tracking_id'] ?? null,
        ]);
    }

    /**
     * Log webhook processing result.
     */
    public function logWebhookProcessed(string $courier, bool $success, ?string $error = null): void
    {
        $level = $success ? 'info' : 'error';

        $this->log($level, 'Webhook Processed', [
            'courier' => $courier,
            'success' => $success,
            'error' => $error,
        ]);
    }

    /**
     * Log circuit breaker state change.
     */
    public function logCircuitBreakerState(string $service, string $state, array $context = []): void
    {
        $this->log('warning', 'Circuit Breaker', [
            'service' => $service,
            'state' => $state,
            'context' => $context,
        ]);
    }

    /**
     * Log a message at the specified level.
     */
    protected function log(string $level, string $message, array $context = []): void
    {
        if (! $this->shouldLog()) {
            return;
        }

        // Always add correlation ID if enabled
        $correlationIdEnabled = $this->config['include_correlation_id'] ?? true;
        if ($correlationIdEnabled && $correlationId = $this->getCorrelationId()) {
            $context['correlation_id'] = $correlationId;
        }

        // Add timestamp for better debugging
        $context['timestamp'] = now()->toIso8601String();

        // Sanitize sensitive data
        $context = $this->sanitizeSensitiveData($context);

        $this->logger->log($level, $message, $context);
    }

    /**
     * Check if logging should occur based on configuration.
     */
    protected function shouldLog(): bool
    {
        // Always log - log level filtering is handled by the Monolog channel itself
        return true;
    }

    /**
     * Get or generate correlation ID.
     */
    protected function getCorrelationId(): ?string
    {
        // Check if we're in an HTTP context
        if (function_exists('request') && $request = request()) {
            return $request->header('X-Correlation-ID') ?? (string) Str::uuid();
        }

        return (string) Str::uuid();
    }

    /**
     * Sanitize sensitive data from context.
     */
    protected function sanitizeSensitiveData(array $context): array
    {
        if ($this->config['include_sensitive_data'] ?? false) {
            return $context;
        }

        $sensitiveKeys = [
            'password', 'api_key', 'secret_key', 'client_secret',
            'access_token', 'authorization', 'token',
            'api_secret', 'app_secret', 'credentials',
        ];

        foreach ($sensitiveKeys as $key) {
            if (isset($context[$key])) {
                $context[$key] = '***REDACTED***';
            }

            // Check nested arrays
            foreach ($context as $k => $v) {
                if (is_array($v) && isset($v[$key])) {
                    $context[$k][$key] = '***REDACTED***';
                }
            }
        }

        return $context;
    }
}
