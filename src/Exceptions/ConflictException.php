<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 409: idempotency_conflict (the same Idempotency-Key with a different request), event_not_on_sale, seat_numbers_unconfirmed or hall_changed. */
class ConflictException extends Seat3DMapException
{
}
