<?php

namespace Zatiq\Courier\Tests\Unit\Couriers;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\Contracts\WebhookHandlerInterface;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Facades\Courier;

class PathaoCourierTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.drivers.pathao', [
            'base_url' => 'https://api-hermes.pathao.com',
            'client_id' => 'test_client_id',
            'client_secret' => 'test_client_secret',
            'username' => 'test@example.com',
            'password' => 'test_password',
            'access_token' => 'test_access_token',
            'environment' => 'sandbox',
        ]);
    }

    public function test_courier_driver_can_be_instantiated(): void
    {
        $courier = Courier::driver('pathao');

        $this->assertInstanceOf(ExtendedCourierInterface::class, $courier);
    }

    public function test_create_delivery_request_with_valid_data(): void
    {
        Http::fake([
            'api-hermes.pathao.com/*' => Http::response([
                'message' => 'Order Created Successfully',
                'type' => 'success',
                'code' => 200,
                'data' => [
                    'consignment_id' => 'DL121224VS8TTJ',
                    'merchant_order_id' => 'TEST-001',
                    'order_status' => 'Pending',
                    'delivery_fee' => 80,
                ],
            ], 200),
        ]);

        $result = Courier::driver('pathao')->createDeliveryRequest([
            'recipient_name' => 'John Doe',
            'recipient_phone' => '01712345678',
            'recipient_address' => 'Test Address, Dhaka',
            'amount_to_collect' => 500,
            'item_weight' => 0.5,
            'store_id' => 12345,
        ], null, null);

        $this->assertTrue($result['success']);
        $this->assertEquals('DL121224VS8TTJ', $result['consignment_id']);
        $this->assertEquals('Pending', $result['status']);
    }

    public function test_track_order_with_valid_consignment_id(): void
    {
        Http::fake([
            'api-hermes.pathao.com/*' => Http::response([
                'message' => 'Order info',
                'type' => 'success',
                'code' => 200,
                'data' => [
                    'consignment_id' => 'DL121224VS8TTJ',
                    'merchant_order_id' => 'TEST-001',
                    'order_status' => 'in_transit',
                    'updated_at' => now()->toIso8601String(),
                ],
            ], 200),
        ]);

        $result = Courier::driver('pathao')->trackOrder('DL121224VS8TTJ');

        $this->assertEquals('DL121224VS8TTJ', $result['consignment_id']);
        $this->assertEquals('in_transit', $result['status']);
    }

    public function test_calculate_pricing_with_valid_data(): void
    {
        Http::fake([
            'api-hermes.pathao.com/*' => Http::response([
                'message' => 'price',
                'type' => 'success',
                'code' => 200,
                'data' => [
                    'price' => 80,
                    'discount' => 0,
                    'cod_enabled' => 1,
                    'cod_percentage' => 0.01,
                    'final_price' => 80,
                ],
            ], 200),
        ]);

        $result = Courier::driver('pathao')->calculatePricing([
            'city_id' => 1,
            'zone_id' => 298,
            'weight' => 0.5,
            'item_type' => 2,
            'delivery_type' => 48,
        ]);

        $this->assertEquals(80, $result['price']);
        $this->assertEquals(80, $result['final_price']);
    }

    public function test_get_available_services_returns_cities(): void
    {
        Http::fake([
            'api-hermes.pathao.com/*' => Http::response([
                'message' => 'City successfully fetched.',
                'type' => 'success',
                'code' => 200,
                'data' => [
                    'data' => [
                        ['city_id' => 1, 'city_name' => 'Dhaka'],
                        ['city_id' => 2, 'city_name' => 'Chittagong'],
                        ['city_id' => 4, 'city_name' => 'Rajshahi'],
                    ],
                ],
            ], 200),
        ]);

        $result = Courier::driver('pathao')->getAvailableServices();

        $this->assertCount(3, $result);
        $this->assertEquals('Dhaka', $result[0]['city_name']);
        $this->assertEquals('Chittagong', $result[1]['city_name']);
    }

    public function test_webhook_handler_returns_instance(): void
    {
        $handler = Courier::driver('pathao')->getWebhookHandler();

        $this->assertInstanceOf(WebhookHandlerInterface::class, $handler);
    }
}
