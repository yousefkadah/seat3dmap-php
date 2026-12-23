<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

/** 401 unauthorized: the secret key is missing, wrong or revoked. */
class AuthenticationException extends Seat3DMapException
{
}
