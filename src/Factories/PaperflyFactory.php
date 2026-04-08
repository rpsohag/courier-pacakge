<?php

namespace Zatiq\Courier\Factories;

use Zatiq\Courier\Contracts\CourierFactoryInterface;
use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\Exceptions\ConfigurationException;
use Zatiq\Courier\Providers\PaperflyCourier;
use Zatiq\Courier\Services\ConnectionPoolManager;

class PaperflyFactory implements CourierFactoryInterface
{
    public function create(array $config, ?ConnectionPoolManager $connectionPool = null): CourierInterface
    {
        $this->validateConfig($config);

        return new PaperflyCourier($config, connectionPool: $connectionPool);
    }

    protected function validateConfig(array $config): void
    {
        $required = ['base_url', 'merchant_username', 'merchant_password'];

        foreach ($required as $key) {
            if (! isset($config[$key]) || empty($config[$key])) {
                throw ConfigurationException::invalidConfiguration('paperfly', "Missing required field: {$key}");
            }
        }
    }
}
