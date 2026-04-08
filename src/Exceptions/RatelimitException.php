<?php

namespace Zatiq\Courier\Exceptions;

class RatelimitException extends CourierException
{
    public static function tooManyRequests(): self
    {
        return new self('Too many requests. Rate limit exceeded.', 429);
    }

    public static function retryAfter(int $seconds): self
    {
        return new self("Rate limit exceeded. Retry after {$seconds} seconds.", 429);
    }
}
