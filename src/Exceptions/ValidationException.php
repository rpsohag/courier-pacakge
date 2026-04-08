<?php

namespace Zatiq\Courier\Exceptions;

class ValidationException extends CourierException
{
    public static function invalidPhoneNumber(?string $phone = null): self
    {
        $message = 'Invalid Bangladesh phone number format';
        if ($phone !== null) {
            $message .= ": {$phone}";
        }
        $message .= '. Expected format: 01XXXXXXXXX or +8801XXXXXXXXX';

        return new self($message, 422);
    }

    public static function missingRequiredField(string $field): self
    {
        return new self("Missing required field: {$field}", 422);
    }

    public static function invalidWeight(float $weight): self
    {
        return new self("Invalid weight: {$weight}. Weight must be between 0.1 and 50 kg.", 422);
    }

    public static function invalidFieldValue(string $message): self
    {
        return new self($message, 422);
    }
}
