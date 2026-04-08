<?php

namespace Zatiq\Courier\Tests\Unit\Services;

use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ApiException;
use Zatiq\Courier\Middleware\RetryMiddleware;

class RetryMiddlewareTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.retry', [
            'max_attempts' => 3,
            'base_delay' => 100, // 100ms for testing
            'retry_on_statuses' => [429, 500, 502, 503, 504],
        ]);
    }

    public function test_successful_request_on_first_attempt(): void
    {
        $middleware = app(RetryMiddleware::class);
        $attempts = 0;

        $result = $middleware->retry(function () use (&$attempts) {
            $attempts++;

            return ['success' => true, 'data' => 'test'];
        });

        $this->assertEquals(['success' => true, 'data' => 'test'], $result);
        $this->assertEquals(1, $attempts);
    }

    public function test_retry_on_500_status(): void
    {
        $middleware = app(RetryMiddleware::class);
        $attempts = 0;

        $result = $middleware->retry(function () use (&$attempts) {
            $attempts++;

            if ($attempts < 2) {
                throw ApiException::requestFailed('Server error', 500);
            }

            return ['success' => true];
        });

        $this->assertEquals(['success' => true], $result);
        $this->assertEquals(2, $attempts);
    }

    public function test_retry_on_429_rate_limit(): void
    {
        $middleware = app(RetryMiddleware::class);
        $attempts = 0;

        $result = $middleware->retry(function () use (&$attempts) {
            $attempts++;

            if ($attempts < 3) {
                throw ApiException::requestFailed('Rate limit exceeded', 429);
            }

            return ['success' => true];
        });

        $this->assertEquals(['success' => true], $result);
        $this->assertEquals(3, $attempts);
    }

    public function test_throws_exception_after_max_attempts(): void
    {
        $middleware = app(RetryMiddleware::class);
        $attempts = 0;

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Server error');

        try {
            $middleware->retry(function () use (&$attempts) {
                $attempts++;
                throw ApiException::requestFailed('Server error', 500);
            });
        } finally {
            $this->assertEquals(3, $attempts); // Should retry max 3 times
        }
    }

    public function test_does_not_retry_on_401_unauthorized(): void
    {
        $middleware = app(RetryMiddleware::class);
        $attempts = 0;

        $this->expectException(ApiException::class);

        try {
            $middleware->retry(function () use (&$attempts) {
                $attempts++;
                throw ApiException::requestFailed('Unauthorized', 401);
            });
        } finally {
            $this->assertEquals(1, $attempts); // Should not retry
        }
    }

    public function test_does_not_retry_on_404_not_found(): void
    {
        $middleware = app(RetryMiddleware::class);
        $attempts = 0;

        $this->expectException(ApiException::class);

        try {
            $middleware->retry(function () use (&$attempts) {
                $attempts++;
                throw ApiException::requestFailed('Not found', 404);
            });
        } finally {
            $this->assertEquals(1, $attempts); // Should not retry
        }
    }

    public function test_exponential_backoff_between_retries(): void
    {
        $middleware = app(RetryMiddleware::class);
        $timestamps = [];

        $result = $middleware->retry(function () use (&$timestamps) {
            $timestamps[] = microtime(true);

            if (count($timestamps) < 3) {
                throw ApiException::requestFailed('Temporary error', 503);
            }

            return ['success' => true];
        });

        // Verify delays between attempts (exponential backoff)
        $this->assertEquals(3, count($timestamps));

        // Check that delays increase exponentially
        $delay1 = ($timestamps[1] - $timestamps[0]) * 1000; // Convert to ms
        $delay2 = ($timestamps[2] - $timestamps[1]) * 1000;

        $this->assertGreaterThan(0, $delay1);
        $this->assertGreaterThan($delay1, $delay2); // Exponential increase
    }
}
