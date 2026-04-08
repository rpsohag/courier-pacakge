<?php

namespace Zatiq\Courier\Middleware;

use Illuminate\Http\Client\ConnectionException;
use Zatiq\Courier\Exceptions\ApiException;

class RetryMiddleware
{
    protected ?string $courier = null;

    protected int $maxAttempts;

    protected int $baseDelay;

    protected array $retryOnStatuses;

    protected array $retryOnExceptions;

    public function __construct(?string $courier = null)
    {
        $this->courier = $courier;
        $this->loadConfig();
    }

    /**
     * Load configuration with fallback to global defaults.
     */
    protected function loadConfig(): void
    {
        if ($this->courier !== null) {
            $courierConfig = config("courier.courier_retry.{$this->courier}");

            if ($courierConfig !== null) {
                $this->maxAttempts = $courierConfig['max_attempts'] ?? config('courier.retry.max_attempts', 3);
                $this->baseDelay = $courierConfig['base_delay'] ?? config('courier.retry.base_delay', 1000);
                $this->retryOnStatuses = $courierConfig['retry_on_statuses'] ?? config('courier.retry.retry_on_statuses', [429, 500, 502, 503, 504]);
                $this->retryOnExceptions = $courierConfig['retry_on_exceptions'] ?? config('courier.retry.retry_on_exceptions', [
                    ConnectionException::class,
                ]);

                return;
            }
        }

        // Use global defaults
        $this->maxAttempts = config('courier.retry.max_attempts', 3);
        $this->baseDelay = config('courier.retry.base_delay', 1000);
        $this->retryOnStatuses = config('courier.retry.retry_on_statuses', [429, 500, 502, 503, 504]);
        $this->retryOnExceptions = config('courier.retry.retry_on_exceptions', [
            ConnectionException::class,
        ]);
    }

    /**
     * Execute a callback with retry logic.
     */
    public function retry(callable $callback): array
    {
        $lastException = null;

        for ($attempt = 1; $attempt <= $this->maxAttempts; $attempt++) {
            try {
                $result = $callback();

                // Check if we should retry based on status
                if (isset($result['status']) && in_array($result['status'], $this->retryOnStatuses)) {
                    throw ApiException::requestFailed(
                        "Request failed with status {$result['status']}",
                        $result['status']
                    );
                }

                return $result;
            } catch (ApiException $e) {
                $lastException = $e;

                // Don't retry if it's not a retryable status
                if (! in_array($e->getCode(), $this->retryOnStatuses)) {
                    throw $e;
                }

                // Don't sleep after the last attempt
                if ($attempt < $this->maxAttempts) {
                    $delay = $this->calculateDelay($attempt);
                    usleep($delay * 1000); // Convert to microseconds
                }
            } catch (\Exception $e) {
                $lastException = $e;

                // Check if this exception type should be retried
                $shouldRetry = false;
                foreach ($this->retryOnExceptions as $exceptionType) {
                    if ($e instanceof $exceptionType) {
                        $shouldRetry = true;
                        break;
                    }
                }

                if (! $shouldRetry) {
                    throw $e;
                }

                // Don't sleep after the last attempt
                if ($attempt < $this->maxAttempts) {
                    $delay = $this->calculateDelay($attempt);
                    usleep($delay * 1000); // Convert to microseconds
                }
            }
        }

        throw $lastException;
    }

    /**
     * Calculate delay with exponential backoff and jitter.
     */
    protected function calculateDelay(int $attempt): int
    {
        // Exponential backoff: base_delay * 2^(attempt-1)
        $exponentialDelay = $this->baseDelay * pow(2, $attempt - 1);

        // Add jitter to prevent thundering herd (±25%)
        $jitter = $exponentialDelay * 0.25;
        $randomJitter = mt_rand(-$jitter * 1000, $jitter * 1000) / 1000;

        return max($this->baseDelay, $exponentialDelay + $randomJitter);
    }
}
