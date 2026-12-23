<?php

declare(strict_types=1);

namespace Seat3DMap\Http;

/**
 * Sends one HTTP request. The client picks an implementation: Psr18Transport around a PSR-18
 * client, or CurlTransport when none is available.
 *
 * @internal Pass a PSR-18 client to Seat3DMap's constructor instead of implementing this.
 */
interface Transport
{
    /**
     * @param array<string, string> $headers
     *
     * @throws TransportException when no response arrived
     */
    public function send(string $method, string $url, array $headers, ?string $body): HttpResponse;
}
