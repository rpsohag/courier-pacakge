<?php

namespace Zatiq\Courier\Tests\Unit\Exceptions;

use Orchestra\Testbench\TestCase;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ApiException;
use Zatiq\Courier\Exceptions\AuthenticationException;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Exceptions\RatelimitException;
use Zatiq\Courier\Exceptions\ValidationException;

class ExceptionsTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    public function test_configuration_exception_missing_credentials(): void
    {
        $exception = ConfigurationException::missingCredentials('steadfast');

        $this->assertEquals('Missing credentials for driver \'steadfast\'.', $exception->getMessage());
        $this->assertEquals(500, $exception->getCode());
    }

    public function test_configuration_exception_invalid_configuration(): void
    {
        $exception = ConfigurationException::invalidConfiguration('pathao', 'Missing client_id');

        $this->assertStringContainsString('Invalid configuration', $exception->getMessage());
        $this->assertStringContainsString('pathao', $exception->getMessage());
        $this->assertStringContainsString('Missing client_id', $exception->getMessage());
    }

    public function test_configuration_exception_unsupported_driver(): void
    {
        $exception = ConfigurationException::unsupportedDriver('unknown');

        $this->assertEquals('Unsupported driver: unknown', $exception->getMessage());
        $this->assertEquals(400, $exception->getCode());
    }

    public function test_api_exception_service_unavailable(): void
    {
        $exception = ApiException::serviceUnavailable('steadfast');

        $this->assertStringContainsString('steadfast', $exception->getMessage());
        $this->assertStringContainsString('unavailable', $exception->getMessage());
        $this->assertEquals(503, $exception->getCode());
    }

    public function test_api_exception_request_failed(): void
    {
        $exception = ApiException::requestFailed('Connection timeout', 504);

        $this->assertStringContainsString('API request failed', $exception->getMessage());
        $this->assertStringContainsString('Connection timeout', $exception->getMessage());
        $this->assertEquals(504, $exception->getCode());
    }

    public function test_authentication_exception_invalid_credentials(): void
    {
        $exception = AuthenticationException::invalidCredentials();

        $this->assertEquals('Invalid courier credentials.', $exception->getMessage());
        $this->assertEquals(401, $exception->getCode());
    }

    public function test_authentication_exception_token_expired(): void
    {
        $exception = AuthenticationException::tokenExpired();

        $this->assertEquals('Authentication token has expired.', $exception->getMessage());
        $this->assertEquals(401, $exception->getCode());
    }

    public function test_authentication_exception_unauthorized(): void
    {
        $exception = AuthenticationException::unauthorized();

        $this->assertEquals('Unauthorized access to courier service.', $exception->getMessage());
        $this->assertEquals(401, $exception->getCode());
    }

    public function test_ratelimit_exception_too_many_requests(): void
    {
        $exception = RatelimitException::tooManyRequests();

        $this->assertEquals('Too many requests. Rate limit exceeded.', $exception->getMessage());
        $this->assertEquals(429, $exception->getCode());
    }

    public function test_ratelimit_exception_retry_after(): void
    {
        $exception = RatelimitException::retryAfter(60);

        $this->assertStringContainsString('Rate limit exceeded', $exception->getMessage());
        $this->assertStringContainsString('60 seconds', $exception->getMessage());
        $this->assertEquals(429, $exception->getCode());
    }

    public function test_validation_exception_invalid_phone_number(): void
    {
        $exception = ValidationException::invalidPhoneNumber('123');

        $this->assertStringContainsString('Invalid phone number', $exception->getMessage());
        $this->assertStringContainsString('123', $exception->getMessage());
        $this->assertEquals(422, $exception->getCode());
    }

    public function test_validation_exception_missing_required_field(): void
    {
        $exception = ValidationException::missingRequiredField('recipient_name');

        $this->assertEquals('Missing required field: recipient_name', $exception->getMessage());
        $this->assertEquals(422, $exception->getCode());
    }

    public function test_validation_exception_invalid_weight(): void
    {
        $exception = ValidationException::invalidWeight(100.5);

        $this->assertStringContainsString('Invalid weight', $exception->getMessage());
        $this->assertStringContainsString('100.5', $exception->getMessage());
        $this->assertEquals(422, $exception->getCode());
    }
}
