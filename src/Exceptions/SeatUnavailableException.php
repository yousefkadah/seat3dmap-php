<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 409 seat_unavailable: some seats are held, sold or blocked. $seatIds lists them. After a payment, refund the buyer. */
class SeatUnavailableException extends Seat3DMapException
{
}
