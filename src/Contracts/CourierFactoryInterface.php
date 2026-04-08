<?php

namespace Zatiq\Courier\Contracts;

use Zatiq\Courier\Services\ConnectionPoolManager;

interface CourierFactoryInterface
{
    /**
     * Create a courier instance with the given configuration
     *
     * @param  array<string, mixed>  $config
     */
    public function create(array $config, ?ConnectionPoolManager $connectionPool = null): CourierInterface;
}
