<?php

namespace Zatiq\Courier\Tests\Unit\Couriers;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Facades\Courier;

class RedxCourierTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.drivers.redx', [
            'base_url' => 'https://openapi.redx.com.bd/v1.0.0-beta',
            'access_token' => 'test_access_token',
        ]);
    }

    public function test_create_delivery_request_success(): void
    {
        Http::fake([
            'openapi.redx.com.bd/*' => Http::response([
                'tracking_id' => '20A312THJDJ8',
            ], 200),
        ]);

        $result = Courier::driver('redx')->createDeliveryRequest([
            'recipient_name' => 'Test Customer',
            'recipient_phone' => '01987654321',
            'recipient_address' => 'Test Address',
            'delivery_area' => 'Dhanmondi',
            'delivery_area_id' => 2,
            'amount_to_collect' => 1000,
        ], null, null);

        $this->assertTrue($result['success']);
        $this->assertEquals('20A312THJDJ8', $result['tracking_id']);
    }

    public function test_track_order_success(): void
    {
        Http::fake([
            'openapi.redx.com.bd/*' => Http::response([
                'tracking' => [
                    [
                        'message_en' => 'Package is created successfully',
                        'time' => now()->toIso8601String(),
                    ],
                ],
            ], 200),
        ]);

        $result = Courier::driver('redx')->trackOrder('20A312THJDJ8');

        $this->assertIsArray($result);
        $this->assertNotEmpty($result['tracking']);
    }

    public function test_calculate_pricing(): void
    {
        Http::fake([
            'openapi.redx.com.bd/*' => Http::response([
                'deliveryCharge' => 60,
                'codCharge' => 0,
            ], 200),
        ]);

        $result = Courier::driver('redx')->calculatePricing([
            'area_id' => 2,
            'pickup_area_id' => 1,
            'amount_to_collect' => 500,
            'weight' => 500,
        ]);

        $this->assertEquals(60, $result['deliveryCharge']);
        $this->assertEquals(0, $result['codCharge']);
    }

    public function test_get_available_services(): void
    {
        Http::fake([
            'openapi.redx.com.bd/*' => Http::response([
                'areas' => [
                    ['id' => 1, 'name' => 'Mohammadpur(Dhaka)'],
                    ['id' => 2, 'name' => 'Dhanmondi'],
                ],
            ], 200),
        ]);

        $result = Courier::driver('redx')->getAvailableServices();

        $this->assertCount(2, $result);
    }
}
