<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 429 rate_limited. GET and DELETE requests, and requests with an idempotency key, are retried before this is thrown. */
class RateLimitException extends Seat3DMapException
{
}
