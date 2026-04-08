<?php

namespace Zatiq\Courier\Factories;

use Zatiq\Courier\Contracts\CourierFactoryInterface;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Providers\CarrybeeCourier;
use Zatiq\Courier\Services\ConnectionPoolManager;

class CarrybeeFactory implements CourierFactoryInterface
{
    public function create(array $config, ?ConnectionPoolManager $connectionPool = null): CourierInterface
    {
        $this->validateConfig($config);

        return new CarrybeeCourier($config, connectionPool: $connectionPool);
    }

    protected function validateConfig(array $config): void
    {
        $required = ['base_url', 'client_id', 'client_secret', 'client_context'];

        foreach ($required as $key) {
            if (! isset($config[$key]) || empty($config[$key])) {
                throw ConfigurationException::invalidConfiguration('carrybee', "Missing required field: {$key}");
            }
        }
    }
}
