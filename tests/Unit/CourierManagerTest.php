<?php

namespace Zatiq\Courier\Tests\Unit;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\CourierManager;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Facades\Courier;

class CourierManagerTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('courier.drivers', [
            'steadfast' => [
                'base_url' => 'https://portal.packzy.com/api/v1',
                'api_key' => 'test_key',
                'secret_key' => 'test_secret',
            ],
            'pathao' => [
                'base_url' => 'https://api-hermes.pathao.com',
                'client_id' => 'test_client_id',
                'client_secret' => 'test_client_secret',
                'username' => 'test@example.com',
                'password' => 'test_password',
                'access_token' => 'test_access_token',
                'webhook_secret' => 'test_secret',
            ],
        ]);

        $app['config']->set('courier.default', 'steadfast');
    }

    public function test_manager_returns_default_driver(): void
    {
        $manager = app(CourierManager::class);

        $driver = $manager->driver('steadfast');

        $this->assertInstanceOf(CourierInterface::class, $driver);
    }

    public function test_manager_returns_pathao_driver(): void
    {
        $manager = app(CourierManager::class);

        $driver = $manager->driver('pathao');

        $this->assertInstanceOf(CourierInterface::class, $driver);
    }

    public function test_manager_throws_exception_for_unknown_driver(): void
    {
        $manager = app(CourierManager::class);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Unsupported driver: unknown');

        $manager->driver('unknown');
    }

    public function test_manager_caches_driver_instances(): void
    {
        $manager = app(CourierManager::class);

        $driver1 = $manager->driver('steadfast');
        $driver2 = $manager->driver('steadfast');

        $this->assertSame($driver1, $driver2); // Same instance
    }

    public function test_manager_get_default_driver(): void
    {
        $manager = app(CourierManager::class);

        $defaultDriver = $manager->getDefaultDriver();

        $this->assertEquals('steadfast', $defaultDriver);
    }

    public function test_manager_set_default_driver(): void
    {
        $manager = app(CourierManager::class);

        $manager->setDefaultDriver('pathao');

        $this->assertEquals('pathao', config('courier.default'));
    }

    public function test_facade_returns_manager_instance(): void
    {
        $facade = Courier::getFacadeRoot();

        $this->assertInstanceOf(CourierManager::class, $facade);
    }

    public function test_facade_delegates_to_default_driver(): void
    {
        Http::fake([
            'portal.packzy.com/*' => Http::response([
                'status' => 200,
                'delivery_status' => 'pending',
            ], 200),
        ]);

        $result = Courier::trackOrder('TEST123');

        $this->assertIsArray($result);
    }

    public function test_manager_supports_all_courier_drivers(): void
    {
        $manager = app(CourierManager::class);

        $drivers = ['steadfast', 'pathao', 'redx', 'carrybee', 'paperfly'];

        foreach ($drivers as $driver) {
            $config = config("courier.drivers.{$driver}");
            if ($config) {
                $courier = $manager->driver($driver);
                $this->assertInstanceOf(CourierInterface::class, $courier);
            }
        }
    }

    public function test_helper_function_returns_manager(): void
    {
        $manager = courier();

        $this->assertInstanceOf(CourierManager::class, $manager);
    }

    public function test_helper_function_returns_specific_driver(): void
    {
        $driver = courier('steadfast');

        $this->assertInstanceOf(CourierInterface::class, $driver);
    }

    public function test_helper_function_normalizes_phone_number(): void
    {
        $phone1 = normalizePhoneNumber('01712345678');
        $phone2 = normalizePhoneNumber('+880-171-234-5678');

        $this->assertEquals('8801712345678', $phone1);
        $this->assertEquals('8801712345678', $phone2);
    }

    public function test_handle_webhook_for_supported_provider(): void
    {
        $manager = app(CourierManager::class);

        $payload = [
            'event' => 'order.created',
            'consignment_id' => 'TEST123',
            'merchant_order_id' => 'MERCHANT-001',
            'timestamp' => now()->toIso8601String(),
        ];

        $headers = [
            'x-pathao-signature' => 'test_secret',
        ];

        $result = $manager->handleWebhook('pathao', $payload, $headers);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
    }

    public function test_handle_webhook_for_unsupported_provider(): void
    {
        $manager = app(CourierManager::class);

        $payload = ['event' => 'test'];
        $headers = [];

        $result = $manager->handleWebhook('steadfast', $payload, $headers);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('not supported', $result['error']);
    }
}
