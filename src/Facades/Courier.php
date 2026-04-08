<?php

namespace Zatiq\Courier\Facades;

use Illuminate\Support\Facades\Facade;
use Zatiq\Courier\Contracts\ExtendedCourierInterface;
use Zatiq\Courier\CourierManager;

/**
 * @method static ExtendedCourierInterface driver(string $driver)
 * @method static array createDeliveryRequest(array $data, mixed $receipt, mixed $deliveryService)
 * @method static array trackOrder(string $trackingNumber)
 * @method static array calculatePricing(array $data)
 * @method static array getAvailableServices()
 * @method static array handleWebhook(string $courier, array $payload, array $headers)
 *
 * @see CourierManager
 */
class Courier extends Facade
{
    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return 'courier';
    }
}
