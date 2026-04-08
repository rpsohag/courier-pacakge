<?php

namespace Zatiq\Courier\Tests\Unit\Webhooks;

use Orchestra\Testbench\TestCase;
use Zatiq\Courier\Contracts\WebhookHandlerInterface;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Facades\Courier;

class WebhookHandlerTest extends TestCase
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
            'webhook_secret' => 'test_secret',
        ]);

        $app['config']->set('courier.drivers.steadfast', [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'api_key' => 'test_api_key',
            'secret_key' => 'test_secret_key',
        ]);
    }

    public function test_webhook_handler_returns_instance_for_pathao(): void
    {
        $handler = Courier::driver('pathao')->getWebhookHandler();

        $this->assertInstanceOf(WebhookHandlerInterface::class, $handler);
    }

    public function test_webhook_handler_verify_signature(): void
    {
        $handler = Courier::driver('pathao')->getWebhookHandler();

        $headers = [
            'x-pathao-signature' => 'test_secret',
        ];

        $result = $handler->verifySignature($headers, 'test_secret');

        $this->assertTrue($result);
    }

    public function test_webhook_handler_gets_supported_events(): void
    {
        $handler = Courier::driver('pathao')->getWebhookHandler();

        $events = $handler->getSupportedEvents();

        $this->assertIsArray($events);
        $this->assertNotEmpty($events);
    }

    public function test_webhook_handler_processes_order_created_event(): void
    {
        $handler = Courier::driver('pathao')->getWebhookHandler();

        $payload = [
            'event' => 'order.created',
            'consignment_id' => 'DL121224VS8TTJ',
            'merchant_order_id' => 'TEST-001',
            'timestamp' => now()->toIso8601String(),
        ];

        $headers = [
            'x-pathao-signature' => 'test_secret',
        ];

        $result = $handler->handle($payload, $headers);

        $this->assertIsArray($result);
        $this->assertTrue($result['success'] ?? false);
    }

    public function test_webhook_handler_processes_delivered_event(): void
    {
        $handler = Courier::driver('pathao')->getWebhookHandler();

        $payload = [
            'event' => 'delivered',
            'consignment_id' => 'DL121224VS8TTJ',
            'collected_amount' => '500',
            'timestamp' => now()->toIso8601String(),
        ];

        $headers = [
            'x-pathao-signature' => 'test_secret',
        ];

        $result = $handler->handle($payload, $headers);

        $this->assertIsArray($result);
        $this->assertTrue($result['success'] ?? false);
    }

    public function test_webhook_handler_returns_null_for_steadfast(): void
    {
        $handler = Courier::driver('steadfast')->getWebhookHandler();

        $this->assertNull($handler);
    }

    public function test_webhook_signature_verification_fails_with_wrong_secret(): void
    {
        $handler = Courier::driver('pathao')->getWebhookHandler();

        $headers = [
            'x-pathao-signature' => 'wrong_secret',
        ];

        $result = $handler->verifySignature($headers, 'correct_secret');

        $this->assertFalse($result);
    }
}
