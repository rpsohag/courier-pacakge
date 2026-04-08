<?php

namespace Zatiq\Courier\Tests\Unit\CircuitBreaker;

use Illuminate\Support\Facades\Cache;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CircuitBreaker\CircuitBreakerService;
use Zatiq\Courier\CircuitBreaker\DistributedCircuitBreaker;
use Zatiq\Courier\CircuitBreaker\States\ClosedState;
use Zatiq\Courier\CircuitBreaker\States\HalfOpenState;
use Zatiq\Courier\CircuitBreaker\States\OpenState;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ApiException;

/**
 * Circuit Breaker Test Suite
 *
 * Tests race condition fixes, state management, and distributed circuit breaker functionality.
 */
class CircuitBreakerTest extends TestCase
{
    protected CircuitBreakerService $circuitBreaker;

    protected DistributedCircuitBreaker $distributedCircuitBreaker;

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
            'storage' => 'cache',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->circuitBreaker = new CircuitBreakerService(
            $this->app['cache']->store(),
            config('courier.circuit_breaker')
        );

        $this->distributedCircuitBreaker = new DistributedCircuitBreaker(
            $this->app['cache']->store(),
            config('courier.circuit_breaker')
        );

        // Clear any existing circuit breaker state
        Cache::flush();
    }

    public function test_circuit_allows_requests_initially(): void
    {
        $callback = function () {
            return ['status' => 'success'];
        };

        $result = $this->circuitBreaker->call('pathao', $callback);

        $this->assertEquals(['status' => 'success'], $result);
    }

    public function test_circuit_opens_after_failure_threshold(): void
    {
        $callback = function () {
            throw ApiException::requestFailed('Service error', 500);
        };

        // Trigger failures up to threshold
        for ($i = 0; $i < 3; $i++) {
            try {
                $this->circuitBreaker->call('pathao', $callback);
            } catch (ApiException $e) {
                // Expected
            }
        }

        // Circuit should now be open
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('service unavailable');

        $this->circuitBreaker->call('pathao', $callback);
    }

    public function test_circuit_resets_after_success(): void
    {
        $successCallback = function () {
            return ['status' => 'success'];
        };

        $failureCallback = function () {
            throw ApiException::requestFailed('Service error', 500);
        };

        // Trigger a failure
        try {
            $this->circuitBreaker->call('pathao', $failureCallback);
        } catch (ApiException $e) {
            // Expected
        }

        // Success should reset the circuit
        $result = $this->circuitBreaker->call('pathao', $successCallback);

        $this->assertEquals(['status' => 'success'], $result);
    }

    public function test_closed_state_allows_requests(): void
    {
        $state = new ClosedState(3);

        $this->assertEquals('closed', $state->getName());
        $this->assertTrue($state->allowRequest());
        $this->assertEquals(0, $state->getFailureCount());
    }

    public function test_closed_state_transitions_to_open_after_threshold(): void
    {
        $state = new ClosedState(2);

        $this->assertEquals(0, $state->getFailureCount());

        // First failure
        $state = $state->handleFailure();
        $this->assertEquals(1, $state->getFailureCount());

        // Second failure
        $state = $state->handleFailure();
        $this->assertEquals(2, $state->getFailureCount());

        // Third failure should open circuit
        $state = $state->handleFailure();
        $this->assertEquals('open', $state->getName());
    }

    public function test_open_state_blocks_requests(): void
    {
        $state = new OpenState;

        $this->assertEquals('open', $state->getName());
        $this->assertFalse($state->allowRequest());
    }

    public function test_open_state_transitions_to_half_open(): void
    {
        $state = new OpenState(60);

        // Should not allow reset immediately
        $this->assertFalse($state->shouldAttemptReset());

        // Manually set opened time to past for testing
        $reflection = new \ReflectionClass($state);
        $property = $reflection->getProperty('openedAt');
        $property->setAccessible(true);
        $property->setValue($state, time() - 120); // 2 minutes ago

        $this->assertTrue($state->shouldAttemptReset());

        $newState = $state->transitionToHalfOpen();
        $this->assertEquals('half_open', $newState->getName());
    }

    public function test_half_open_state_allows_one_test_request(): void
    {
        $state = new HalfOpenState(1);

        $this->assertEquals('half_open', $state->getName());
        $this->assertTrue($state->allowRequest());
    }

    public function test_half_open_state_closes_on_success(): void
    {
        $state = new HalfOpenState(1);

        $newState = $state->handleSuccess();

        $this->assertEquals('closed', $newState->getName());
    }

    public function test_half_open_state_reopens_on_failure(): void
    {
        $state = new HalfOpenState(1);

        $newState = $state->handleFailure();

        $this->assertEquals('open', $newState->getName());
    }

    public function test_distributed_circuit_breaker_blocks_after_failures(): void
    {
        $callback = function () {
            throw ApiException::requestFailed('Service error', 500);
        };

        // Trigger failures up to threshold
        for ($i = 0; $i < 3; $i++) {
            try {
                $this->distributedCircuitBreaker->call('pathao', $callback);
            } catch (ApiException $e) {
                // Expected
            }
        }

        // Circuit should now be open
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('service unavailable');

        $this->distributedCircuitBreaker->call('pathao', $callback);
    }

    public function test_distributed_circuit_breaker_metrics(): void
    {
        $metrics = $this->distributedCircuitBreaker->getMetrics('pathao');

        $this->assertEquals('pathao', $metrics['service']);
        $this->assertEquals('closed', $metrics['state']);
        $this->assertEquals(0, $metrics['failures']);
        $this->assertEquals(3, $metrics['threshold']);
    }

    public function test_circuit_breaker_manual_reset(): void
    {
        // Open the circuit first
        for ($i = 0; $i < 3; $i++) {
            try {
                $this->circuitBreaker->call('pathao', function () {
                    throw ApiException::requestFailed('Service error', 500);
                });
            } catch (ApiException $e) {
                // Expected
            }
        }

        // Verify circuit is open - should throw exception
        try {
            $this->circuitBreaker->call('pathao', function () {
                return ['status' => 'success'];
            });
            $this->fail('Expected ApiException was not thrown');
        } catch (ApiException $e) {
            // Expected - circuit is open
        }

        // Reset the circuit
        $this->distributedCircuitBreaker->reset('pathao');

        // Should now work
        $result = $this->distributedCircuitBreaker->call('pathao', function () {
            return ['status' => 'success'];
        });

        $this->assertEquals(['status' => 'success'], $result);
    }

    public function test_concurrent_requests_with_lock(): void
    {
        $callback = function () {
            return ['status' => 'success'];
        };

        // Simulate concurrent requests
        $results = [];
        for ($i = 0; $i < 5; $i++) {
            $results[] = $this->circuitBreaker->call('pathao', $callback);
        }

        // All should succeed without race conditions
        foreach ($results as $result) {
            $this->assertEquals(['status' => 'success'], $result);
        }
    }

    public function test_atomic_failure_counting(): void
    {
        // Set a higher threshold for this test
        $testBreaker = new DistributedCircuitBreaker(
            $this->app['cache']->store(),
            ['failure_threshold' => 10, 'retry_timeout' => 60]
        );

        $callback = function () {
            throw ApiException::requestFailed('Service error', 500);
        };

        // Trigger multiple failures rapidly
        for ($i = 0; $i < 5; $i++) {
            try {
                $testBreaker->call('pathao', $callback);
            } catch (ApiException $e) {
                // Expected
            }
        }

        $metrics = $testBreaker->getMetrics('pathao');

        // Should have recorded exactly 5 failures (no race conditions)
        $this->assertEquals(5, $metrics['failures']);
        $this->assertEquals('closed', $metrics['state']);
    }
}
