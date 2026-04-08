<?php

namespace Zatiq\Courier\Factories;

use Zatiq\Courier\Contracts\CourierFactoryInterface;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Providers\SteadfastCourier;
use Zatiq\Courier\Services\ConnectionPoolManager;

class SteadfastFactory implements CourierFactoryInterface
{
    public function create(array $config, ?ConnectionPoolManager $connectionPool = null): CourierInterface
    {
        $this->validateConfig($config);

        return new SteadfastCourier($config, connectionPool: $connectionPool);
    }

    protected function validateConfig(array $config): void
    {
        $required = ['base_url', 'api_key', 'secret_key'];

        foreach ($required as $key) {
            if (! isset($config[$key]) || empty($config[$key])) {
                throw ConfigurationException::invalidConfiguration('steadfast', "Missing required field: {$key}");
            }
        }
    }
}
