<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 403: forbidden, origin_not_allowed, account_restricted (new events are refused while billing restricts the account) or plan_limit_reached. */
class PermissionDeniedException extends Seat3DMapException
{
}
