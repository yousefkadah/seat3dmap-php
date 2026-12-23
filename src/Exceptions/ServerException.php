<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 5xx internal_error. GET and DELETE requests, and requests with an idempotency key, are retried before this is thrown. */
class ServerException extends Seat3DMapException
{
}
