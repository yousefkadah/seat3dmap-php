<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

use Throwable;

/**
 * No response arrived: the connection failed (errorCode network_error) or the request timed out
 * (errorCode timeout). $status is 0. A booking may or may not have been made, so retry with the
 * same idempotency key rather than refunding.
 */
class NetworkException extends Seat3DMapException
{
    public function __construct(string $message, bool $timedOut = false, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $timedOut ? 'timeout' : 'network_error', [], [], $previous);
    }
}
