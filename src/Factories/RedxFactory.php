<?php

namespace Zatiq\Courier\Factories;

use Zatiq\Courier\Contracts\CourierFactoryInterface;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Providers\RedxCourier;
use Zatiq\Courier\Services\ConnectionPoolManager;

class RedxFactory implements CourierFactoryInterface
{
    public function create(array $config, ?ConnectionPoolManager $connectionPool = null): CourierInterface
    {
        $this->validateConfig($config);

        return new RedxCourier($config, connectionPool: $connectionPool);
    }

    protected function validateConfig(array $config): void
    {
        $required = ['base_url', 'access_token'];

        foreach ($required as $key) {
            if (! isset($config[$key]) || empty($config[$key])) {
                throw ConfigurationException::invalidConfiguration('redx', "Missing required field: {$key}");
            }
        }
    }
}
