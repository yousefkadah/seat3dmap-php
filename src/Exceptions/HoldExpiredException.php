<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 410 hold_expired: the hold is no longer active (expired, released or already booked). After a payment, refund the buyer. */
class HoldExpiredException extends Seat3DMapException
{
}
