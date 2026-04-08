<?php

use Zatiq\Courier\Contracts\CourierInterface;
use Zatiq\Courier\CourierManager;
use Zatiq\Courier\Facades\Courier;

if (! function_exists('courier')) {
    /**
     * Get the courier manager instance.
     *
     * @return CourierInterface|CourierManager
     */
    function courier(?string $driver = null)
    {
        if ($driver !== null) {
            return Courier::driver($driver);
        }

        return Courier::getFacadeRoot();
    }
}

if (! function_exists('normalizePhoneNumber')) {
    /**
     * Normalize phone number to Bangladeshi format.
     */
    function normalizePhoneNumber(string $phone): string
    {
        // Remove all non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);

        // Add country code if missing
        if (strlen($phone) === 11 && str_starts_with($phone, '01')) {
            return '88'.$phone;
        }

        return $phone;
    }
}
