<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/**
 * A webhook delivery that cannot be trusted. $errorCode is webhook_secret_missing,
 * signature_missing, signature_malformed, signature_invalid, signature_expired or
 * payload_invalid. $status is 400: answer the delivery with it.
 */
class InvalidSignatureException extends Seat3DMapException
{
    public function __construct(string $errorCode, string $message)
    {
        parent::__construct($message, 400, $errorCode);
    }
}
