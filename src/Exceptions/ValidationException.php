<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 400/422: validation_failed (see $fields, keyed by field path such as price_tiers.0.price) or max_seats_exceeded. */
class ValidationException extends Seat3DMapException
{
}
