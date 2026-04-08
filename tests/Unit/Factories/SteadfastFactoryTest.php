<?php

namespace Zatiq\Courier\Tests\Unit\Factories;

use Orchestra\Testbench\TestCase;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\CourierServiceProvider;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Factories\SteadfastFactory;
use Zatiq\Courier\Providers\SteadfastCourier;

class SteadfastFactoryTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            CourierServiceProvider::class,
        ];
    }

    public function test_factory_creates_courier_instance(): void
    {
        $factory = new SteadfastFactory;
        $config = [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'api_key' => 'test_key',
            'secret_key' => 'test_secret',
        ];

        $courier = $factory->create($config);

        $this->assertInstanceOf(CourierInterface::class, $courier);
        $this->assertInstanceOf(SteadfastCourier::class, $courier);
    }

    public function test_factory_throws_exception_on_missing_api_key(): void
    {
        $factory = new SteadfastFactory;
        $config = [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'secret_key' => 'test_secret',
        ];

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Missing required field: api_key');

        $factory->create($config);
    }

    public function test_factory_throws_exception_on_missing_secret_key(): void
    {
        $factory = new SteadfastFactory;
        $config = [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'api_key' => 'test_key',
        ];

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Missing required field: secret_key');

        $factory->create($config);
    }

    public function test_factory_throws_exception_on_missing_base_url(): void
    {
        $factory = new SteadfastFactory;
        $config = [
            'api_key' => 'test_key',
            'secret_key' => 'test_secret',
        ];

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Missing required field: base_url');

        $factory->create($config);
    }

    public function test_factory_throws_exception_on_empty_api_key(): void
    {
        $factory = new SteadfastFactory;
        $config = [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'api_key' => '',
            'secret_key' => 'test_secret',
        ];

        $this->expectException(ConfigurationException::class);

        $factory->create($config);
    }

    public function test_factory_accepts_valid_configuration(): void
    {
        $factory = new SteadfastFactory;
        $config = [
            'base_url' => 'https://portal.packzy.com/api/v1',
            'api_key' => 'valid_key',
            'secret_key' => 'valid_secret',
        ];

        $courier = $factory->create($config);

        $this->assertInstanceOf(SteadfastCourier::class, $courier);
    }
}
