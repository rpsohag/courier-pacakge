<?php

namespace Zatiq\Courier\Tests\Unit\Couriers;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Facades\Courier;

class CarrybeeCourierTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.drivers.carrybee', [
            'base_url' => 'https://developers.carrybee.com',
            'client_id' => 'test_client_id',
            'client_secret' => 'test_client_secret',
            'client_context' => 'test_context',
        ]);
    }

    public function test_create_delivery_request_success(): void
    {
        Http::fake([
            'developers.carrybee.com/*' => Http::response([
                'error' => false,
                'message' => 'Order Created Successfully',
                'data' => [
                    'order' => [
                        'consignment_id' => 'FX1212124433',
                        'store_id' => 'a1b2c3d4',
                        'merchant_order_id' => 'order-1234',
                    ],
                ],
            ], 200),
        ]);

        $result = Courier::driver('carrybee')->createDeliveryRequest([
            'store_id' => 'a1b2c3d4',
            'recipient_name' => 'Test User',
            'recipient_phone' => '01652241276',
            'recipient_address' => 'Test Address',
            'city_id' => 14,
            'zone_id' => 5,
            'area_id' => 282,
            'item_weight' => 500,
        ], null, null);

        $this->assertTrue($result['success']);
        $this->assertEquals('FX1212124433', $result['consignment_id']);
    }

    public function test_track_order_success(): void
    {
        Http::fake([
            'developers.carrybee.com/*' => Http::response([
                'error' => false,
                'message' => 'Order details',
                'data' => [
                    'transfer_status' => 'In transit',
                    'consignment_id' => 'FX1212124433',
                    'merchant_order_id' => 'order-1234',
                ],
            ], 200),
        ]);

        $result = Courier::driver('carrybee')->trackOrder('FX1212124433');

        $this->assertIsArray($result);
        $this->assertEquals('In transit', $result['transfer_status']);
    }
}
