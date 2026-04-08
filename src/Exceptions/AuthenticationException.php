<?php

namespace Zatiq\Courier\Exceptions;

class AuthenticationException extends CourierException
{
    public static function invalidCredentials(): self
    {
        return new self('Invalid courier credentials.', 401);
    }

    public static function tokenExpired(string $provider): self
    {
        return new self("Authentication token has expired for provider '{$provider}'.", 401);
    }

    public static function tokenNotFound(string $provider): self
    {
        return new self("Authentication token not found for provider '{$provider}'.", 401);
    }

    public static function cannotRefreshToken(string $provider, string $reason): self
    {
        return new self("Cannot refresh token for provider '{$provider}': {$reason}", 401);
    }

    public static function tokenRefreshFailed(string $provider, string $reason): self
    {
        return new self("Token refresh failed for provider '{$provider}': {$reason}", 401);
    }

    public static function unauthorized(): self
    {
        return new self('Unauthorized access to courier service.', 401);
    }
}
