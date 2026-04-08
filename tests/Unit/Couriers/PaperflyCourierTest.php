<?php

namespace Zatiq\Courier\Tests\Unit\Couriers;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Facades\Courier;

class PaperflyCourierTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.drivers.paperfly', [
            'base_url' => 'https://api.paperfly.com.bd',
            'merchant_username' => 'test_user',
            'merchant_password' => 'test_password',
        ]);
    }

    public function test_create_delivery_request_success(): void
    {
        Http::fake([
            'api.paperfly.com.bd/*' => Http::response([
                'success' => [
                    'message' => 'successfully inserted',
                    'tracking_number' => 'Z-051125-63821-A3-A1',
                    'tracking_barcode' => '751820115459',
                ],
                'response_code' => 200,
            ], 200),
        ]);

        $result = Courier::driver('paperfly')->createDeliveryRequest([
            'recipient_name' => 'Liton Ovi',
            'recipient_phone' => '01610202717',
            'recipient_address' => 'Banani, Dhaka',
            'item_description' => 'Test Product',
            'package_price' => '10',
        ], null, null);

        $this->assertTrue($result['success']);
        $this->assertEquals('Z-051125-63821-A3-A1', $result['tracking_number']);
    }

    public function test_track_order_success(): void
    {
        Http::fake([
            'api.paperfly.com.bd/*' => Http::response([
                'success' => [
                    'message' => 'success',
                    'trackingStatus' => [
                        [
                            'Pick' => 'Package picked up',
                            'PickTime' => now()->toIso8601String(),
                            'inTransit' => 'Package in transit',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $result = Courier::driver('paperfly')->trackOrder('Z-051125-63821-A3-A1');

        $this->assertIsArray($result);
        $this->assertNotEmpty($result);
    }
}
