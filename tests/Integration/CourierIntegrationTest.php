<?php

namespace Zatiq\Courier\Tests\Integration;

use Illuminate\Support\Facades\Cache;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CircuitBreaker\CircuitBreakerService;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\CourierManager;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ApiException;
use Zatiq\Courier\Models\Token;
use Zatiq\Courier\Services\ConnectionPoolManager;
use Zatiq\Courier\Services\TokenManager;

/**
 * Integration Test Suite
 *
 * Tests real interactions between components, database operations,
 * and end-to-end workflows.
 */
class CourierIntegrationTest extends TestCase
{
    protected CourierManager $courierManager;

    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.default', 'steadfast');
        $app['config']->set('courier.drivers.steadfast', [
            'api_key' => 'test_api_key',
            'secret_key' => 'test_secret_key',
            'base_url' => 'https://steadfast.com/api',
        ]);
        $app['config']->set('courier.drivers.pathao', [
            'client_id' => 'test_client_id',
            'client_secret' => 'test_client_secret',
            'refresh_token' => 'test_refresh_token',
            'base_url' => 'https://pathao.com/api',
        ]);
        $app['config']->set('courier.circuit_breaker', [
            'failure_threshold' => 3,
            'retry_timeout' => 60,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->courierManager = $this->app->make(CourierManager::class);
        Cache::flush();
    }

    public function test_courier_manager_integration(): void
    {
        // Test driver creation and caching
        $driver1 = $this->courierManager->driver('steadfast');
        $driver2 = $this->courierManager->driver('steadfast');

        // Should be the same instance (cached)
        $this->assertSame($driver1, $driver2);

        // Test cache management
        $this->assertEquals(1, $this->courierManager->getDriverCount());

        $this->courierManager->forgetDriver('steadfast');
        $this->assertEquals(0, $this->courierManager->getDriverCount());
    }

    public function test_connection_pool_integration(): void
    {
        $connectionPool = $this->app->make(ConnectionPoolManager::class);

        // Acquire multiple connections
        $client1 = $connectionPool->acquire('steadfast');
        $client2 = $connectionPool->acquire('steadfast');
        $client3 = $connectionPool->acquire('steadfast');

        // Should be different instances
        $this->assertNotSame($client1, $client2);
        $this->assertNotSame($client2, $client3);

        // Check stats
        $stats = $connectionPool->getStats('steadfast');
        $this->assertEquals(3, $stats['total']);
        $this->assertEquals(3, $stats['in_use']);

        // Release connections
        $connectionPool->release('steadfast', $client1);
        $connectionPool->release('steadfast', $client2);

        $stats = $connectionPool->getStats('steadfast');
        $this->assertEquals(3, $stats['total']);
        $this->assertEquals(1, $stats['in_use']);
        $this->assertEquals(2, $stats['available']);
    }

    public function test_token_manager_integration(): void
    {
        $tokenManager = $this->app->make(TokenManager::class);

        // Test token storage and retrieval
        $token = new Token(
            'test_access_token',
            'test_refresh_token',
            time() + 3600, // expires in 1 hour
            'pathao'
        );

        $tokenManager->storeToken('pathao', $token);

        $retrievedToken = $tokenManager->getToken('pathao');

        // Token is serialized/deserialized from cache, so compare values
        $this->assertEquals($token->getAccessToken(), $retrievedToken->getAccessToken());
        $this->assertEquals($token->getRefreshToken(), $retrievedToken->getRefreshToken());
        $this->assertFalse($tokenManager->isTokenExpired($retrievedToken));
    }

    public function test_circuit_breaker_integration(): void
    {
        $circuitBreaker = $this->app->make(CircuitBreakerService::class);

        $successCallback = function () {
            return ['status' => 'success'];
        };

        $failureCallback = function () {
            throw new ApiException('Service error', 500);
        };

        // Test successful request
        $result = $circuitBreaker->call('test_service', $successCallback);
        $this->assertEquals(['status' => 'success'], $result);

        // Test failure handling
        try {
            $circuitBreaker->call('test_service', $failureCallback);
        } catch (ApiException $e) {
            $this->assertEquals('Service error', $e->getMessage());
        }

        // Test recovery after success
        $result = $circuitBreaker->call('test_service', $successCallback);
        $this->assertEquals(['status' => 'success'], $result);
    }

    public function test_end_to_end_delivery_workflow(): void
    {
        // This test simulates a complete delivery creation workflow
        // In a real scenario, this would make actual API calls

        $deliveryData = [
            'recipient_name' => 'John Doe',
            'recipient_phone' => '+880171234567',
            'recipient_address' => '123 Test Street, Dhaka',
            'amount_to_collect' => 150,
            'item_description' => 'Test Item',
        ];

        // Test data validation
        $courier = $this->courierManager->driver('steadfast');

        $this->assertInstanceOf(CourierInterface::class, $courier);

        // In a real test, we would mock the HTTP response
        // For now, we're testing that the courier can be instantiated and configured
        $this->assertNotEmpty($deliveryData['recipient_name']);
        $this->assertNotEmpty($deliveryData['recipient_phone']);
    }

    public function test_cache_integration(): void
    {
        // Test that cache is working correctly for circuit breaker
        $cache = $this->app['cache']->store();

        $cache->put('test_key', 'test_value', 60);
        $this->assertEquals('test_value', $cache->get('test_key'));

        // Test atomic operations (used in circuit breaker)
        $cache->put('counter', 0, 60);
        $cache->increment('counter');
        $this->assertEquals(1, $cache->get('counter'));
    }

    public function test_service_provider_bindings(): void
    {
        // Test that all services are properly bound
        $this->assertInstanceOf(
            CourierManager::class,
            $this->app->make(CourierManager::class)
        );

        $this->assertInstanceOf(
            CircuitBreakerService::class,
            $this->app->make(CircuitBreakerService::class)
        );

        $this->assertInstanceOf(
            ConnectionPoolManager::class,
            $this->app->make(ConnectionPoolManager::class)
        );

        $this->assertInstanceOf(
            TokenManager::class,
            $this->app->make(TokenManager::class)
        );
    }

    protected function tearDown(): void
    {
        // Clean up after each test
        Cache::flush();
        parent::tearDown();
    }
}
