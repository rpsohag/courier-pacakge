<?php

namespace Zatiq\Courier\Tests\Unit\Services;

use Illuminate\Support\Facades\Cache;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CircuitBreaker\CircuitBreakerService;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ApiException;

class CircuitBreakerTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.circuit_breaker', [
            'failure_threshold' => 3,
            'retry_timeout' => 60,
        ]);
    }

    public function test_circuit_breaker_opens_after_threshold(): void
    {
        $circuitBreaker = app(CircuitBreakerService::class);

        // Record failures up to threshold
        for ($i = 0; $i < 3; $i++) {
            try {
                $circuitBreaker->call('test_service', function () {
                    throw ApiException::serviceUnavailable('test_service');
                });
            } catch (ApiException $e) {
                // Expected
            }
        }

        // Circuit should be open now
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('currently unavailable');

        $circuitBreaker->call('test_service', function () {
            return ['success' => true];
        });
    }

    public function test_circuit_breaker_allows_request_after_timeout(): void
    {
        $circuitBreaker = $this->getMockBuilder(CircuitBreakerService::class)
            ->setConstructorArgs([app('cache')->store(), ['failure_threshold' => 2, 'retry_timeout' => 1]])
            ->onlyMethods(['isCircuitOpen', 'shouldAttemptReset'])
            ->getMock();

        $circuitBreaker->method('isCircuitOpen')->willReturn(true);
        $circuitBreaker->method('shouldAttemptReset')->willReturn(true);

        // Should attempt reset when timeout has passed
        $result = $circuitBreaker->call('test_service', function () {
            return ['success' => true];
        });

        $this->assertEquals(['success' => true], $result);
    }

    public function test_successful_request_resets_failure_count(): void
    {
        $circuitBreaker = app(CircuitBreakerService::class);

        // Add some failures
        Cache::put('circuit_breaker:test_service:failures', 2, 3600);

        // Successful request should reset
        $result = $circuitBreaker->call('test_service', function () {
            return ['success' => true];
        });

        $this->assertEquals(['success' => true], $result);
        $this->assertNull(Cache::get('circuit_breaker:test_service:failures'));
    }

    public function test_circuit_breaker_tracks_failures(): void
    {
        $circuitBreaker = app(CircuitBreakerService::class);

        try {
            $circuitBreaker->call('test_service', function () {
                throw ApiException::serviceUnavailable('test_service');
            });
        } catch (ApiException $e) {
            // Expected
        }

        $failures = Cache::get('circuit_breaker:test_service:failures');
        $this->assertEquals(1, $failures);
    }

    public function test_non_api_exceptions_dont_count_as_failures(): void
    {
        $circuitBreaker = app(CircuitBreakerService::class);

        try {
            $circuitBreaker->call('test_service', function () {
                throw new \InvalidArgumentException('Invalid data');
            });
        } catch (\InvalidArgumentException $e) {
            // Expected
        }

        // Should not track as circuit breaker failure
        $failures = Cache::get('circuit_breaker:test_service:failures');
        $this->assertNull($failures);
    }
}
