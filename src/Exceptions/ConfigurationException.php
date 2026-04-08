<?php

namespace Zatiq\Courier\Exceptions;

class ConfigurationException extends CourierException
{
    public static function missingCredentials(string $driver): self
    {
        return new self("Missing credentials for driver '{$driver}'.", 500);
    }

    public static function invalidConfiguration(string $driver, string $message): self
    {
        return new self("Invalid configuration for driver '{$driver}': {$message}", 500);
    }

    public static function unsupportedDriver(string $driver): self
    {
        return new self("Unsupported driver: {$driver}", 400);
    }
}
