<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 409: idempotency_conflict (the same Idempotency-Key with a different request) or event_not_on_sale. */
class ConflictException extends Seat3DMapException
{
}
