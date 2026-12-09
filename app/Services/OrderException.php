<?php

namespace App\Services;

use RuntimeException;

/** A checkout that cannot become an order (reason maps to FailedOrder::REASONS). */
class OrderException extends RuntimeException
{
    public function __construct(public string $reason, string $message)
    {
        parent::__construct($message);
    }
}
