<?php

namespace App\Exceptions;

/**
 * Class SubscriptionException
 *
 * Custom exception for subscription-related errors.
 *
 * @package App\Exceptions
 */
class SubscriptionException extends \Exception
{
    public function __construct(string $message = "", int $code = 400, \Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}