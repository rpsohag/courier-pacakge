<?php

namespace Zatiq\Courier\Exceptions;

use Exception;

abstract class CourierException extends Exception
{
    /**
     * Create a new exception instance
     */
    public function __construct(string $message = '', int $code = 0, ?Exception $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
