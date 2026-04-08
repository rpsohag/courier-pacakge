<?php

namespace Zatiq\Courier\Tests\Unit\Couriers;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ApiException;
use Zatiq\Courier\Facades\Courier;

class SteadfastCourierTest extends TestCase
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
    }

    public function test_courier_driver_can_be_instantiated(): void
    {
        $courier = Courier::driver('steadfast');

        $this->assertInstanceOf(CourierInterface::class, $courier);
    }

    public function test_create_delivery_request_with_valid_data(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'message' => 'Consignment has been created successfully.',
                'consignment' => [
                    'consignment_id' => 1424107,
                    'invoice' => 'TEST-001',
                    'tracking_code' => '15BAEB8A',
                    'recipient_name' => 'John Doe',
                    'recipient_phone' => '01712345678',
                    'recipient_address' => 'Test Address',
                    'cod_amount' => 500,
                    'status' => 'pending',
                    'created_at' => now()->toIso8601String(),
                ],
            ], 200),
        ]);

        $result = Courier::driver('steadfast')->createDeliveryRequest([
            'recipient_name' => 'John Doe',
            'recipient_phone' => '01712345678',
            'recipient_address' => 'Test Address, Dhaka',
            'amount_to_collect' => 500,
            'item_description' => 'Test Product',
        ], null, null);

        $this->assertTrue($result['success']);
        $this->assertEquals('15BAEB8A', $result['tracking_code']);
        $this->assertEquals(1424107, $result['consignment_id']);
        $this->assertEquals('TEST-001', $result['invoice']);
        $this->assertEquals('pending', $result['status']);
    }

    public function test_create_delivery_request_with_minimal_data(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'consignment' => [
                    'tracking_code' => 'MINI001',
                    'consignment_id' => 12345,
                ],
            ], 200),
        ]);

        $result = Courier::driver('steadfast')->createDeliveryRequest([
            'recipient_name' => 'Jane Doe',
            'recipient_phone' => '01812345678',
            'recipient_address' => 'Another Address',
        ], null, null);

        $this->assertTrue($result['success']);
        $this->assertEquals('MINI001', $result['tracking_code']);
    }

    public function test_track_order_with_valid_tracking_code(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'tracking_code' => '15BAEB8A',
                'delivery_status' => 'delivered',
            ], 200),
        ]);

        $result = Courier::driver('steadfast')->trackOrder('15BAEB8A');

        $this->assertEquals('15BAEB8A', $result['tracking_code']);
        $this->assertEquals('delivered', $result['status']);
        $this->assertEquals('delivered', $result['current_status']);
    }

    public function test_track_order_with_pending_status(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'delivery_status' => 'pending',
            ], 200),
        ]);

        $result = Courier::driver('steadfast')->trackOrder('TRACK123');

        $this->assertEquals('pending', $result['status']);
    }

    public function test_track_order_with_transit_status(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'delivery_status' => 'in_transit',
            ], 200),
        ]);

        $result = Courier::driver('steadfast')->trackOrder('TRACK456');

        $this->assertEquals('in_transit', $result['status']);
    }

    public function test_api_failure_throws_exception(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'error' => 'Invalid credentials',
            ], 401),
        ]);

        $this->expectException(ApiException::class);

        Courier::driver('steadfast')->trackOrder('INVALID');
    }

    public function test_phone_number_normalization(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'consignment' => [
                    'tracking_code' => 'TEST',
                ],
            ], 200),
        ]);

        $result = Courier::driver('steadfast')->createDeliveryRequest([
            'recipient_name' => 'Test User',
            'recipient_phone' => '+880-171-234-5678', // Will be normalized
            'recipient_address' => 'Test',
        ], null, null);

        $this->assertTrue($result['success']);
    }

    public function test_calculate_pricing_not_supported(): void
    {
        $result = Courier::driver('steadfast')->calculatePricing([
            'weight' => 1.5,
            'city' => 'Dhaka',
        ]);

        $this->assertTrue($result['error']);
        $this->assertStringContainsString('not supported', $result['message']);
    }

    public function test_get_available_services_not_supported(): void
    {
        $result = Courier::driver('steadfast')->getAvailableServices();

        $this->assertTrue($result['error']);
        $this->assertStringContainsString('not supported', $result['message']);
    }

    public function test_webhook_handler_returns_null(): void
    {
        $handler = Courier::driver('steadfast')->getWebhookHandler();

        $this->assertNull($handler);
    }
}
