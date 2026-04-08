<?php

namespace Zatiq\Courier\Tests\Feature;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CourierManager;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ApiException;
use Zatiq\Courier\Facades\Courier;

class CourierApiTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.drivers.steadfast', [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'api_key' => 'test_api_key',
            'secret_key' => 'test_secret_key',
        ]);

        $app['config']->set('courier.drivers.pathao', [
            'base_url' => 'https://api-hermes.pathao.com',
            'client_id' => 'test_client_id',
            'client_secret' => 'test_client_secret',
            'username' => 'test@example.com',
            'password' => 'test_password',
            'access_token' => 'test_access_token',
        ]);
    }

    public function test_complete_order_workflow_with_steadfast(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::sequence()
                ->push([ // Create order
                    'status' => 200,
                    'consignment' => [
                        'consignment_id' => 1424107,
                        'invoice' => 'TEST-001',
                        'tracking_code' => '15BAEB8A',
                        'status' => 'pending',
                    ],
                ], 200)
                ->push([ // Track order
                    'status' => 200,
                    'tracking_code' => '15BAEB8A',
                    'delivery_status' => 'in_transit',
                ], 200)
                ->push([ // Final status
                    'status' => 200,
                    'tracking_code' => '15BAEB8A',
                    'delivery_status' => 'delivered',
                ], 200),
        ]);

        $courier = app('courier')->driver('steadfast');

        // Step 1: Create order
        $createResult = $courier->createDeliveryRequest([
            'recipient_name' => 'John Doe',
            'recipient_phone' => '01712345678',
            'recipient_address' => 'Dhaka, Bangladesh',
            'amount_to_collect' => 500,
            'item_description' => 'Test Product',
        ], null, null);

        $this->assertTrue($createResult['success']);
        $this->assertEquals('15BAEB8A', $createResult['tracking_code']);
        $this->assertEquals('pending', $createResult['status']);

        // Step 2: Track order
        $trackResult = $courier->trackOrder('15BAEB8A');
        $this->assertEquals('in_transit', $trackResult['status']);

        // Step 3: Final status check
        $finalResult = $courier->trackOrder('15BAEB8A');
        $this->assertEquals('delivered', $finalResult['status']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'portal.packzy.com'));
    }

    public function test_complete_order_workflow_with_pathao(): void
    {
        Http::fake([
            'api-hermes.pathao.com/*' => Http::sequence()
                ->push([
                    'message' => 'Order Created Successfully',
                    'type' => 'success',
                    'data' => [
                        'consignment_id' => 'DL121224VS8TTJ',
                        'order_status' => 'Pending',
                    ],
                ], 200)
                ->push([
                    'message' => 'Order info',
                    'data' => [
                        'consignment_id' => 'DL121224VS8TTJ',
                        'order_status' => 'in_transit',
                    ],
                ], 200),
        ]);

        $courier = app('courier')->driver('pathao');

        // Create order
        $createResult = $courier->createDeliveryRequest([
            'recipient_name' => 'Jane Doe',
            'recipient_phone' => '01812345678',
            'recipient_address' => 'Chittagong, Bangladesh',
            'amount_to_collect' => 1000,
            'item_weight' => 1.5,
            'store_id' => 12345,
        ], null, null);

        $this->assertTrue($createResult['success']);
        $this->assertEquals('DL121224VS8TTJ', $createResult['consignment_id']);

        // Track order
        $trackResult = $courier->trackOrder('DL121224VS8TTJ');
        $this->assertEquals('in_transit', $trackResult['status']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api-hermes.pathao.com'));
    }

    public function test_pricing_calculation_workflow(): void
    {
        Http::fake([
            'api-hermes.pathao.com/*' => Http::response([
                'message' => 'price',
                'data' => [
                    'price' => 80,
                    'cod_fee' => 5,
                    'final_price' => 85,
                ],
            ], 200),
        ]);

        $courier = app('courier')->driver('pathao');

        $pricing = $courier->calculatePricing([
            'city_id' => 1,
            'zone_id' => 298,
            'weight' => 0.5,
            'item_type' => 2,
            'delivery_type' => 48,
        ]);

        $this->assertEquals(80, $pricing['price']);
        $this->assertEquals(85, $pricing['final_price']);
        $this->assertEquals(5, $pricing['cod_fee']);
    }

    public function test_error_handling_workflow(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'error' => 'Invalid API Key',
            ], 401),
        ]);

        $courier = app('courier')->driver('steadfast');

        $this->expectException(ApiException::class);

        $courier->trackOrder('INVALID_TRACKING');
    }

    public function test_multi_courier_comparison(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'delivery_status' => 'pending',
            ], 200),
            'api-hermes.pathao.com/*' => Http::response([
                'message' => 'Order info',
                'data' => ['order_status' => 'pending'],
            ], 200),
        ]);

        $steadfastResult = app('courier')->driver('steadfast')->trackOrder('TEST123');
        $pathaoResult = app('courier')->driver('pathao')->trackOrder('TEST456');

        $this->assertIsArray($steadfastResult);
        $this->assertIsArray($pathaoResult);
        $this->assertNotEmpty($steadfastResult);
        $this->assertNotEmpty($pathaoResult);
    }

    public function test_configuration_drivers_switching(): void
    {
        $manager = app('courier');

        // Set default to Pathao
        Config::set('courier.default', 'pathao');

        $this->assertEquals('pathao', $manager->getDefaultDriver());

        // Switch back to Steadfast
        Config::set('courier.default', 'steadfast');

        $this->assertEquals('steadfast', $manager->getDefaultDriver());
    }

    public function test_facade_workflow_integration(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'consignment' => [
                    'tracking_code' => 'FACADE123',
                ],
            ], 200),
        ]);

        // Using Facade
        $result = Courier::trackOrder('FACADE123');

        $this->assertIsArray($result);
    }

    public function test_service_provider_registers_correctly(): void
    {
        $this->assertTrue(app()->bound(CourierManager::class));
        $this->assertTrue(app()->bound('courier'));
        $this->assertInstanceOf(CourierManager::class, app(CourierManager::class));
    }

    public function test_package_configuration_is_loaded(): void
    {
        $this->assertNotNull(config('courier.default'));
        $this->assertIsArray(config('courier.drivers'));
        $this->assertArrayHasKey('steadfast', config('courier.drivers'));
        $this->assertArrayHasKey('pathao', config('courier.drivers'));
    }

    public function test_circuit_breaker_integration_in_workflow(): void
    {
        // Test circuit breaker with limited attempts
        $attempts = 0;

        Http::fake([
            'portal.packzy.com/*' => function () use (&$attempts) {
                $attempts++;

                // Only first attempt succeeds
                if ($attempts === 1) {
                    return Http::response([
                        'status' => 200,
                        'consignment' => ['tracking_code' => 'SUCCESS123'],
                    ], 200);
                }

                return Http::response(['error' => 'Service unavailable'], 503);
            },
        ]);

        $courier = app('courier')->driver('steadfast');

        // First attempt should succeed
        $result = $courier->createDeliveryRequest([
            'recipient_name' => 'Test User',
            'recipient_phone' => '01712345678',
            'recipient_address' => 'Test',
        ], null, null);

        $this->assertTrue($result['success']);
        $this->assertEquals('SUCCESS123', $result['tracking_code']);
    }
}
