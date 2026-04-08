<?php

namespace Zatiq\Courier\Exceptions;

use Exception;

/**
 * Webhook Verification Exception
 *
 * Thrown when webhook signature verification fails.
 */
class WebhookVerificationException extends CourierException
{
    /**
     * Create a new exception for invalid signature
     */
    public static function invalidSignature(string $provider): self
    {
        return new self(
            "Webhook signature verification failed for provider '{$provider}'",
            403
        );
    }

    /**
     * Create a new exception for missing signature
     */
    public static function missingSignature(string $provider): self
    {
        return new self(
            "Webhook signature is missing for provider '{$provider}'",
            403
        );
    }

    /**
     * Create a new exception for timestamp mismatch
     */
    public static function invalidTimestamp(string $provider): self
    {
        return new self(
            "Webhook timestamp is invalid or expired for provider '{$provider}'",
            403
        );
    }
}
