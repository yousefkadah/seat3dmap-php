<?php

declare(strict_types=1);

namespace Seat3DMap\Resources;

use Seat3DMap\Seat3DMap;

/** @internal The shared base of the API resources. */
abstract class Resource
{
    public function __construct(protected readonly Seat3DMap $client) {}

    protected static function id(string $id): string
    {
        if ($id === '') {
            throw new \InvalidArgumentException('Seat3DMap: an id is required');
        }

        return rawurlencode($id);
    }
}
