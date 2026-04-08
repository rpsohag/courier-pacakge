<?php

namespace Zatiq\Courier\Exceptions;

class ApiException extends CourierException
{
    public static function serviceUnavailable(string $service): self
    {
        return new self("The courier service '{$service}' is service unavailable.", 503);
    }

    public static function requestFailed(string $message, int $code = 0): self
    {
        return new self("API request failed: {$message}", $code);
    }
}
