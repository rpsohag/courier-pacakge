<?php

namespace Zatiq\Courier\Factories;

use Zatiq\Courier\Contracts\CourierFactoryInterface;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Providers\PathaoCourier;
use Zatiq\Courier\Services\ConnectionPoolManager;

class PathaoFactory implements CourierFactoryInterface
{
    public function create(array $config, ?ConnectionPoolManager $connectionPool = null): CourierInterface
    {
        $this->validateConfig($config);

        return new PathaoCourier($config, connectionPool: $connectionPool);
    }

    protected function validateConfig(array $config): void
    {
        $required = ['base_url', 'client_id', 'client_secret', 'username', 'password'];

        foreach ($required as $key) {
            if (! isset($config[$key]) || empty($config[$key])) {
                throw ConfigurationException::invalidConfiguration('pathao', "Missing required field: {$key}");
            }
        }
    }
}
