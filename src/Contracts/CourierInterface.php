<?php

namespace Zatiq\Courier\Contracts;

interface CourierInterface
{
    /**
     * Create a delivery request
     */
    public function createDeliveryRequest(array $data, mixed $receipt, mixed $deliveryService): array;

    /**
     * Track a delivery order
     */
    public function trackOrder(string $trackingNumber): array;
}
